<?php

declare(strict_types=1);

namespace Yilmazmurad\ReportSink\Body;

use Yilmazmurad\ReportSink\Internal\Fields;
use Yilmazmurad\ReportSink\UrlRedactor;

/**
 * Content Security Policy violation ("csp-violation"), from either the Reporting API
 * (camelCase keys) or a legacy "report-uri" payload (kebab-case keys).
 */
final readonly class CspViolation implements RedactableBody
{
    public function __construct(
        public string $documentUrl,
        public ?string $blockedUrl = null,
        public ?string $effectiveDirective = null,
        public ?string $originalPolicy = null,
        public string $disposition = 'enforce',
        public ?string $referrer = null,
        public ?string $sourceFile = null,
        public ?int $lineNumber = null,
        public ?int $columnNumber = null,
        public ?int $statusCode = null,
        public ?string $sample = null,
    ) {
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $directive = Fields::string($data, 'effectiveDirective', 'effective-directive', 'violatedDirective', 'violated-directive');
        if (null !== $directive) {
            $directive = strtolower(explode(' ', trim($directive), 2)[0]);
            $directive = '' === $directive ? null : $directive;
        }
        $disposition = strtolower(Fields::string($data, 'disposition') ?? 'enforce');

        return new self(
            documentUrl: Fields::string($data, 'documentURL', 'documentUrl', 'document-uri') ?? '',
            blockedUrl: Fields::string($data, 'blockedURL', 'blockedUrl', 'blocked-uri'),
            effectiveDirective: $directive,
            originalPolicy: Fields::string($data, 'originalPolicy', 'original-policy'),
            disposition: 'report' === $disposition ? 'report' : 'enforce',
            referrer: Fields::string($data, 'referrer'),
            sourceFile: Fields::string($data, 'sourceFile', 'source-file'),
            lineNumber: Fields::int($data, 'lineNumber', 'line-number'),
            columnNumber: Fields::int($data, 'columnNumber', 'column-number'),
            statusCode: Fields::int($data, 'statusCode', 'status-code'),
            sample: Fields::string($data, 'sample', 'script-sample'),
        );
    }

    public function isEnforced(): bool
    {
        return 'enforce' === $this->disposition;
    }

    /**
     * True for an inline script/style or eval violation (blockedURL "inline" / "eval").
     */
    public function isInline(): bool
    {
        return \in_array($this->blockedUrl, ['inline', 'eval', 'wasm-eval', 'trusted-types-policy', 'trusted-types-sink'], true);
    }

    public function toArray(): array
    {
        return array_filter([
            'documentUrl' => $this->documentUrl,
            'blockedUrl' => $this->blockedUrl,
            'effectiveDirective' => $this->effectiveDirective,
            'originalPolicy' => $this->originalPolicy,
            'disposition' => $this->disposition,
            'referrer' => $this->referrer,
            'sourceFile' => $this->sourceFile,
            'lineNumber' => $this->lineNumber,
            'columnNumber' => $this->columnNumber,
            'statusCode' => $this->statusCode,
            'sample' => $this->sample,
        ], static fn (mixed $v): bool => null !== $v);
    }

    public function fingerprintParts(): array
    {
        return [
            $this->effectiveDirective,
            null === $this->blockedUrl ? null : UrlRedactor::redact($this->blockedUrl),
            null === $this->sourceFile ? null : UrlRedactor::redact($this->sourceFile),
            $this->lineNumber,
            $this->disposition,
        ];
    }

    public function withRedactedUrls(): self
    {
        $redact = static fn (?string $url): ?string => null === $url ? null : UrlRedactor::redact($url);

        return new self(
            documentUrl: UrlRedactor::redact($this->documentUrl),
            blockedUrl: $redact($this->blockedUrl),
            effectiveDirective: $this->effectiveDirective,
            originalPolicy: $this->originalPolicy,
            disposition: $this->disposition,
            referrer: $redact($this->referrer),
            sourceFile: $redact($this->sourceFile),
            lineNumber: $this->lineNumber,
            columnNumber: $this->columnNumber,
            statusCode: $this->statusCode,
            sample: $this->sample,
        );
    }
}
