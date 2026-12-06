<?php

declare(strict_types=1);

namespace Yilmazmurad\ReportSink;

use Yilmazmurad\ReportSink\Body\CoepViolation;
use Yilmazmurad\ReportSink\Body\Crash;
use Yilmazmurad\ReportSink\Body\CspViolation;
use Yilmazmurad\ReportSink\Body\Deprecation;
use Yilmazmurad\ReportSink\Body\GenericBody;
use Yilmazmurad\ReportSink\Body\Intervention;
use Yilmazmurad\ReportSink\Body\NetworkError;
use Yilmazmurad\ReportSink\Body\PermissionsPolicyViolation;
use Yilmazmurad\ReportSink\Body\RedactableBody;
use Yilmazmurad\ReportSink\Body\ReportBody;
use Yilmazmurad\ReportSink\Exception\InvalidReport;
use Yilmazmurad\ReportSink\Exception\ReportTooLarge;
use Yilmazmurad\ReportSink\Exception\UnsupportedMediaType;
use Yilmazmurad\ReportSink\Internal\Fields;

/**
 * Decodes the body of a report delivery request into typed {@see Report} objects.
 *
 * Accepts the W3C Reporting API format ("application/reports+json", also used by the legacy
 * Report-To header and NEL) and the CSP Level 2 "report-uri" format ("application/csp-report").
 * With "application/json" or no Content-Type the format is detected from the payload shape.
 */
final class ReportParser
{
    public const string REPORTS_JSON = 'application/reports+json';
    public const string CSP_REPORT = 'application/csp-report';
    public const string JSON = 'application/json';

    public function __construct(
        public readonly int $maxBodyBytes = 65536,
        public readonly int $maxReports = 100,
        public readonly bool $redactUrls = false,
    ) {
        if ($maxBodyBytes < 1 || $maxReports < 1) {
            throw new \InvalidArgumentException('maxBodyBytes and maxReports must be positive');
        }
    }

    /**
     * @param string|null $userAgent User-Agent request header; used for legacy CSP reports,
     *                               whose payload does not carry one
     *
     * @throws ReportTooLarge       when the body exceeds maxBodyBytes
     * @throws UnsupportedMediaType when the Content-Type is not a report media type
     * @throws InvalidReport        when the body is not valid JSON or not a report payload
     */
    public function parse(string $body, ?string $contentType = null, ?string $userAgent = null): ParseResult
    {
        if (\strlen($body) > $this->maxBodyBytes) {
            throw new ReportTooLarge(\sprintf('Report body is %d bytes, limit is %d', \strlen($body), $this->maxBodyBytes));
        }
        $media = self::mediaType($contentType);
        if (null !== $media && !\in_array($media, [self::REPORTS_JSON, self::CSP_REPORT, self::JSON], true)) {
            throw new UnsupportedMediaType(\sprintf('Unsupported Content-Type "%s"', $media));
        }

        try {
            $decoded = json_decode($body, true, 64, \JSON_THROW_ON_ERROR | \JSON_INVALID_UTF8_SUBSTITUTE | \JSON_BIGINT_AS_STRING);
        } catch (\JsonException $e) {
            throw new InvalidReport('Malformed JSON: '.$e->getMessage(), 0, $e);
        }
        if (!\is_array($decoded)) {
            throw new InvalidReport('Report payload must be a JSON array or object');
        }
        if (array_is_list($decoded) && self::CSP_REPORT !== $media) {
            return $this->parseList($decoded);
        }
        $csp = $decoded['csp-report'] ?? null;
        if (\is_array($csp) && self::REPORTS_JSON !== $media) {
            return new ParseResult([$this->finish(new Report(
                type: 'csp-violation',
                url: Fields::string($csp, 'document-uri', 'documentURL') ?? '',
                body: CspViolation::fromArray($csp),
                userAgent: null === $userAgent || '' === $userAgent ? null : $userAgent,
                format: ReportFormat::LegacyCsp,
            ))]);
        }

        throw new InvalidReport(self::CSP_REPORT === $media ? 'application/csp-report payload must be an object with a "csp-report" member' : 'Unrecognised report payload: expected a JSON array of reports or a {"csp-report": {...}} object');
    }

    /**
     * Lower-cased media type without parameters, or null when absent.
     */
    public static function mediaType(?string $contentType): ?string
    {
        if (null === $contentType) {
            return null;
        }
        $media = strtolower(trim(explode(';', $contentType, 2)[0]));

        return '' === $media ? null : $media;
    }

    /**
     * Builds the typed body for a report type.
     *
     * @param array<mixed> $data
     */
    public static function body(string $type, array $data): ReportBody
    {
        return match ($type) {
            'csp-violation' => CspViolation::fromArray($data),
            'deprecation' => Deprecation::fromArray($data),
            'intervention' => Intervention::fromArray($data),
            'crash' => Crash::fromArray($data),
            'network-error' => NetworkError::fromArray($data),
            'permissions-policy-violation', 'potential-permissions-policy-violation' => PermissionsPolicyViolation::fromArray($data),
            'coep' => CoepViolation::fromArray($data),
            default => new GenericBody($data),
        };
    }

    /**
     * @param list<mixed> $entries
     */
    private function parseList(array $entries): ParseResult
    {
        $reports = [];
        $errors = [];
        foreach (\array_slice($entries, 0, $this->maxReports) as $i => $entry) {
            if (!\is_array($entry)) {
                $errors[] = \sprintf('Report #%d: not an object', $i);
                continue;
            }
            $type = Fields::string($entry, 'type');
            $url = Fields::string($entry, 'url');
            $body = $entry['body'] ?? [];
            if (null === $type) {
                $errors[] = \sprintf('Report #%d: missing "type"', $i);
                continue;
            }
            if (null === $url) {
                $errors[] = \sprintf('Report #%d: missing "url"', $i);
                continue;
            }
            if (!\is_array($body)) {
                $errors[] = \sprintf('Report #%d: "body" is not an object', $i);
                continue;
            }
            $reports[] = $this->finish(new Report(
                type: $type,
                url: $url,
                body: self::body($type, $body),
                age: Fields::int($entry, 'age'),
                userAgent: Fields::string($entry, 'user_agent'),
            ));
        }
        if (\count($entries) > $this->maxReports) {
            $errors[] = \sprintf('%d report(s) beyond maxReports=%d were dropped', \count($entries) - $this->maxReports, $this->maxReports);
        }

        return new ParseResult($reports, $errors);
    }

    private function finish(Report $report): Report
    {
        if (!$this->redactUrls) {
            return $report;
        }
        $body = $report->body instanceof RedactableBody ? $report->body->withRedactedUrls() : $report->body;

        return new Report($report->type, UrlRedactor::redact($report->url), $body, $report->age, $report->userAgent, $report->format);
    }
}
