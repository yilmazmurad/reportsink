<?php

declare(strict_types=1);

namespace Yilmazmurad\ReportSink;

use Yilmazmurad\ReportSink\Body\ReportBody;

/**
 * One browser report: the Reporting API envelope plus a typed body.
 */
final readonly class Report
{
    /**
     * @param string      $type      report type, e.g. "csp-violation", "deprecation", "network-error"
     * @param string      $url       URL of the document (or request, for NEL) the report is about
     * @param int|null    $age       milliseconds between the event and the delivery attempt
     * @param string|null $userAgent User-Agent of the reporting browser
     */
    public function __construct(
        public string $type,
        public string $url,
        public ReportBody $body,
        public ?int $age = null,
        public ?string $userAgent = null,
        public ReportFormat $format = ReportFormat::ReportingApi,
    ) {
    }

    /**
     * SHA-256 hex digest identifying "the same problem": the type, the URL without query/fragment
     * and the body's fingerprint parts. Use it to group or deduplicate reports.
     */
    public function fingerprint(): string
    {
        $parts = [$this->type, UrlRedactor::redact($this->url), ...$this->body->fingerprintParts()];

        return hash('sha256', json_encode($parts, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_INVALID_UTF8_SUBSTITUTE));
    }

    /**
     * @return array{type: string, url: string, age: int|null, userAgent: string|null, format: string, body: array<array-key, mixed>}
     */
    public function toArray(): array
    {
        return [
            'type' => $this->type,
            'url' => $this->url,
            'age' => $this->age,
            'userAgent' => $this->userAgent,
            'format' => $this->format->value,
            'body' => $this->body->toArray(),
        ];
    }
}
