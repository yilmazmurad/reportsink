<?php

declare(strict_types=1);

namespace Yilmazmurad\ReportSink\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yilmazmurad\ReportSink\Body\CoepViolation;
use Yilmazmurad\ReportSink\Body\Crash;
use Yilmazmurad\ReportSink\Body\CspViolation;
use Yilmazmurad\ReportSink\Body\Deprecation;
use Yilmazmurad\ReportSink\Body\GenericBody;
use Yilmazmurad\ReportSink\Body\Intervention;
use Yilmazmurad\ReportSink\Body\NetworkError;
use Yilmazmurad\ReportSink\Body\PermissionsPolicyViolation;
use Yilmazmurad\ReportSink\Exception\InvalidReport;
use Yilmazmurad\ReportSink\Exception\ReportTooLarge;
use Yilmazmurad\ReportSink\Exception\UnsupportedMediaType;
use Yilmazmurad\ReportSink\ReportFormat;
use Yilmazmurad\ReportSink\ReportParser;

final class ReportParserTest extends TestCase
{
    public function test_parses_reporting_api_csp_violation(): void
    {
        $result = (new ReportParser())->parse(Fixtures::cspReportingApi(), 'application/reports+json');

        self::assertCount(1, $result);
        self::assertSame([], $result->errors);
        $report = $result->reports[0];
        self::assertSame('csp-violation', $report->type);
        self::assertSame('https://example.com/checkout?token=secret#pay', $report->url);
        self::assertSame(53531, $report->age);
        self::assertSame(Fixtures::UA, $report->userAgent);
        self::assertSame(ReportFormat::ReportingApi, $report->format);
        $body = $report->body;
        self::assertInstanceOf(CspViolation::class, $body);
        self::assertSame('inline', $body->blockedUrl);
        self::assertSame('script-src-elem', $body->effectiveDirective);
        self::assertSame(121, $body->lineNumber);
        self::assertSame(39, $body->columnNumber);
        self::assertSame(200, $body->statusCode);
        self::assertSame('console.log("lo")', $body->sample);
        self::assertTrue($body->isEnforced());
        self::assertTrue($body->isInline());
    }

    public function test_parses_legacy_csp_report(): void
    {
        $result = (new ReportParser())->parse(Fixtures::cspLegacy(), 'application/csp-report', 'LegacyUA/1.0');

        self::assertCount(1, $result);
        $report = $result->reports[0];
        self::assertSame(ReportFormat::LegacyCsp, $report->format);
        self::assertSame('csp-violation', $report->type);
        self::assertSame('https://example.com/signup?email=a%40b.c', $report->url);
        self::assertNull($report->age);
        self::assertSame('LegacyUA/1.0', $report->userAgent);
        $body = $report->body;
        self::assertInstanceOf(CspViolation::class, $body);
        self::assertSame('img-src', $body->effectiveDirective);
        self::assertSame('report', $body->disposition);
        self::assertFalse($body->isEnforced());
        self::assertFalse($body->isInline());
        self::assertNull($body->referrer, 'empty strings become null');
        self::assertNull($body->sample);
        self::assertSame(17, $body->lineNumber, 'numeric strings become ints');
        self::assertSame(0, $body->statusCode);
    }

    public function test_legacy_violated_directive_is_reduced_to_its_name(): void
    {
        $json = '{"csp-report":{"document-uri":"https://example.com/","violated-directive":"Script-Src \'self\'"}}';
        $body = (new ReportParser())->parse($json)->reports[0]->body;

        self::assertInstanceOf(CspViolation::class, $body);
        self::assertSame('script-src', $body->effectiveDirective);
    }

    public function test_parses_every_known_report_type(): void
    {
        $result = (new ReportParser())->parse(Fixtures::mixed(), 'application/reports+json; charset=utf-8');
        self::assertCount(7, $result);
        [$dep, $int, $crash, $nel, $pp, $coep, $generic] = array_map(static fn ($r) => $r->body, $result->reports);

        self::assertInstanceOf(Deprecation::class, $dep);
        self::assertSame('WebSQL', $dep->id);
        self::assertSame('2025-01-01T00:00:00+00:00', $dep->anticipatedRemoval?->format(\DATE_ATOM));
        self::assertSame(3, $dep->lineNumber);

        self::assertInstanceOf(Intervention::class, $int);
        self::assertSame('HeavyAdIntervention', $int->id);

        self::assertInstanceOf(Crash::class, $crash);
        self::assertTrue($crash->isOutOfMemory());
        self::assertFalse($crash->isUnresponsive());
        self::assertSame(['is_top_level' => true], $crash->extra);

        self::assertInstanceOf(NetworkError::class, $nel);
        self::assertSame('dns.name_not_resolved', $nel->type);
        self::assertSame('dns', $nel->category());
        self::assertSame('dns', $nel->phase);
        self::assertSame(823, $nel->elapsedTime);
        self::assertSame(0.5, $nel->samplingFraction);
        self::assertSame('2001:db8::1', $nel->serverIp);
        self::assertSame(0, $nel->statusCode);
        self::assertFalse($nel->isSuccess());

        self::assertInstanceOf(PermissionsPolicyViolation::class, $pp);
        self::assertSame('geolocation', $pp->featureId);
        self::assertSame('enforce', $pp->disposition);

        self::assertInstanceOf(CoepViolation::class, $coep);
        self::assertSame('corp', $coep->type);
        self::assertSame('image', $coep->destination);
        self::assertSame('report', $coep->disposition);

        self::assertInstanceOf(GenericBody::class, $generic);
        self::assertSame(['featureId' => 'oversized-images', 'disposition' => 'report'], $generic->data);
        self::assertCount(1, $result->ofType('crash'));
    }

    public function test_potential_permissions_policy_violation_uses_same_body(): void
    {
        $json = '[{"type":"potential-permissions-policy-violation","url":"https://e.com/","body":{"featureId":"camera","disposition":"report"}}]';
        $body = (new ReportParser())->parse($json)->reports[0]->body;

        self::assertInstanceOf(PermissionsPolicyViolation::class, $body);
        self::assertSame('report', $body->disposition);
    }

    public function test_deprecation_accepts_epoch_milliseconds_and_ignores_garbage_dates(): void
    {
        $json = '[{"type":"deprecation","url":"https://e.com/","body":{"anticipatedRemoval":1735689600000}},'
            .'{"type":"deprecation","url":"https://e.com/","body":{"anticipatedRemoval":"not a date"}}]';
        $result = (new ReportParser())->parse($json);
        $a = $result->reports[0]->body;
        $b = $result->reports[1]->body;

        self::assertInstanceOf(Deprecation::class, $a);
        self::assertInstanceOf(Deprecation::class, $b);
        self::assertSame('2025-01-01T00:00:00+00:00', $a->anticipatedRemoval?->format(\DATE_ATOM));
        self::assertNull($b->anticipatedRemoval);
    }

    public function test_auto_detects_format_without_content_type(): void
    {
        $parser = new ReportParser();

        self::assertSame(ReportFormat::ReportingApi, $parser->parse(Fixtures::cspReportingApi())->reports[0]->format);
        self::assertSame(ReportFormat::LegacyCsp, $parser->parse(Fixtures::cspLegacy(), 'application/json')->reports[0]->format);
    }

    public function test_empty_array_and_empty_object_yield_no_reports(): void
    {
        $parser = new ReportParser();

        self::assertCount(0, $parser->parse('[]'));
        self::assertCount(0, $parser->parse('{}', 'application/reports+json'));
    }

    public function test_bad_entries_are_reported_without_aborting(): void
    {
        $json = '[1,{"url":"https://e.com/"},{"type":"x"},{"type":"x","url":"https://e.com/","body":"nope"},{"type":"x","url":"https://e.com/"}]';
        $result = (new ReportParser())->parse($json);

        self::assertCount(1, $result);
        self::assertSame([
            'Report #0: not an object',
            'Report #1: missing "type"',
            'Report #2: missing "url"',
            'Report #3: "body" is not an object',
        ], $result->errors);
        self::assertInstanceOf(GenericBody::class, $result->reports[0]->body);
    }

    public function test_reports_beyond_limit_are_dropped(): void
    {
        $entry = '{"type":"x","url":"https://e.com/"}';
        $json = '['.implode(',', array_fill(0, 5, $entry)).']';
        $result = (new ReportParser(maxReports: 3))->parse($json);

        self::assertCount(3, $result);
        self::assertSame(['2 report(s) beyond maxReports=3 were dropped'], $result->errors);
    }

    public function test_body_over_limit_throws(): void
    {
        $this->expectException(ReportTooLarge::class);
        (new ReportParser(maxBodyBytes: 10))->parse(Fixtures::cspReportingApi());
    }

    public function test_unsupported_media_type_throws(): void
    {
        $this->expectException(UnsupportedMediaType::class);
        (new ReportParser())->parse('[]', 'text/plain');
    }

    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function invalidPayloads(): iterable
    {
        yield 'malformed json' => ['[{', null];
        yield 'scalar' => ['"hello"', null];
        yield 'unknown object' => ['{"foo":1}', null];
        yield 'list sent as csp-report' => ['[]', 'application/csp-report'];
        yield 'csp-report sent as reports+json' => [Fixtures::cspLegacy(), 'application/reports+json'];
    }

    #[DataProvider('invalidPayloads')]
    public function test_invalid_payloads_throw(string $body, ?string $contentType): void
    {
        $this->expectException(InvalidReport::class);
        (new ReportParser())->parse($body, $contentType);
    }

    public function test_redaction_strips_query_fragment_and_userinfo(): void
    {
        $parser = new ReportParser(redactUrls: true);
        $csp = $parser->parse(Fixtures::cspReportingApi())->reports[0];
        $legacy = $parser->parse(Fixtures::cspLegacy())->reports[0];
        $nel = $parser->parse(Fixtures::mixed())->reports[3];
        $coep = $parser->parse(Fixtures::mixed())->reports[5];

        self::assertSame('https://example.com/checkout', $csp->url);
        self::assertInstanceOf(CspViolation::class, $csp->body);
        self::assertSame('https://example.com/checkout', $csp->body->documentUrl);
        self::assertSame('https://example.com/checkout', $csp->body->sourceFile);
        self::assertSame('inline', $csp->body->blockedUrl);
        self::assertSame('https://example.com/signup', $legacy->url);
        self::assertInstanceOf(CspViolation::class, $legacy->body);
        self::assertSame('https://tracker.evil.test/pixel.gif', $legacy->body->blockedUrl);
        self::assertInstanceOf(NetworkError::class, $nel->body);
        self::assertSame('https://example.com/page', $nel->body->referrer);
        self::assertInstanceOf(CoepViolation::class, $coep->body);
        self::assertSame('https://img.example.net/a.png', $coep->body->blockedUrl);
    }

    public function test_constructor_rejects_non_positive_limits(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new ReportParser(maxReports: 0);
    }

    public function test_media_type_normalisation(): void
    {
        self::assertNull(ReportParser::mediaType(null));
        self::assertNull(ReportParser::mediaType(' ; charset=utf-8'));
        self::assertSame('application/reports+json', ReportParser::mediaType('Application/Reports+JSON; charset=UTF-8'));
    }
}
