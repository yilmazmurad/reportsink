<?php

declare(strict_types=1);

namespace Yilmazmurad\ReportSink\Tests;

use PHPUnit\Framework\TestCase;
use Yilmazmurad\ReportSink\Body\Crash;
use Yilmazmurad\ReportSink\Body\CspViolation;
use Yilmazmurad\ReportSink\Body\GenericBody;
use Yilmazmurad\ReportSink\Body\NetworkError;
use Yilmazmurad\ReportSink\Report;
use Yilmazmurad\ReportSink\ReportParser;

final class ReportTest extends TestCase
{
    public function test_fingerprint_ignores_query_strings_and_age(): void
    {
        $a = new Report('csp-violation', 'https://e.com/p?a=1', new CspViolation('https://e.com/p?a=1', 'https://x.test/s.js?v=1', 'script-src-elem'), 10);
        $b = new Report('csp-violation', 'https://e.com/p?a=2#f', new CspViolation('https://e.com/p?a=2', 'https://x.test/s.js?v=2', 'script-src-elem'), 99);
        $c = new Report('csp-violation', 'https://e.com/p', new CspViolation('https://e.com/p', 'https://x.test/s.js', 'img-src'));

        self::assertSame($a->fingerprint(), $b->fingerprint());
        self::assertNotSame($a->fingerprint(), $c->fingerprint());
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $a->fingerprint());
    }

    public function test_fingerprint_is_stable_for_every_body_type(): void
    {
        $result = (new ReportParser())->parse(Fixtures::mixed());
        $again = (new ReportParser())->parse(Fixtures::mixed());
        $prints = array_map(static fn (Report $r): string => $r->fingerprint(), $result->reports);

        self::assertSame($prints, array_map(static fn (Report $r): string => $r->fingerprint(), $again->reports));
        self::assertCount(7, array_unique($prints));
    }

    public function test_to_array_is_normalised_and_null_free(): void
    {
        $report = (new ReportParser())->parse(Fixtures::cspLegacy(), null, 'UA')->reports[0];

        self::assertSame([
            'type' => 'csp-violation',
            'url' => 'https://example.com/signup?email=a%40b.c',
            'age' => null,
            'userAgent' => 'UA',
            'format' => 'csp-report',
            'body' => [
                'documentUrl' => 'https://example.com/signup?email=a%40b.c',
                'blockedUrl' => 'https://tracker.evil.test/pixel.gif?id=42',
                'effectiveDirective' => 'img-src',
                'originalPolicy' => 'img-src https://cdn.example.com; report-uri /csp',
                'disposition' => 'report',
                'sourceFile' => 'https://example.com/app.js',
                'lineNumber' => 17,
                'columnNumber' => 5,
                'statusCode' => 0,
            ],
        ], $report->toArray());
    }

    public function test_every_body_serialises(): void
    {
        $bodies = array_map(static fn (Report $r): array => $r->body->toArray(), (new ReportParser())->parse(Fixtures::mixed())->reports);

        self::assertSame('2025-01-01T00:00:00+00:00', $bodies[0]['anticipatedRemoval']);
        self::assertSame('HeavyAdIntervention', $bodies[1]['id']);
        self::assertSame(['reason' => 'oom', 'is_top_level' => true], $bodies[2]);
        self::assertSame('dns.name_not_resolved', $bodies[3]['type']);
        self::assertSame(823, $bodies[3]['elapsedTime']);
        self::assertSame('geolocation', $bodies[4]['featureId']);
        self::assertSame('corp', $bodies[5]['type']);
        self::assertSame('oversized-images', $bodies[6]['featureId']);
    }

    public function test_small_body_helpers(): void
    {
        self::assertSame([], (new Crash())->toArray());
        self::assertSame([null], (new Crash())->fingerprintParts());
        self::assertTrue((new Crash('unresponsive'))->isUnresponsive());
        self::assertTrue((new NetworkError('ok'))->isSuccess());
        self::assertSame('ok', (new NetworkError('ok'))->category());
        self::assertSame('unknown', NetworkError::fromArray([])->type);
        self::assertSame([], (new GenericBody())->toArray());
        self::assertSame(['[]'], (new GenericBody())->fingerprintParts());
    }
}
