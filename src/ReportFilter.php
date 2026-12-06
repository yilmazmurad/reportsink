<?php

declare(strict_types=1);

namespace Yilmazmurad\ReportSink;

use Yilmazmurad\ReportSink\Body\CoepViolation;
use Yilmazmurad\ReportSink\Body\CspViolation;
use Yilmazmurad\ReportSink\Body\Deprecation;
use Yilmazmurad\ReportSink\Body\Intervention;
use Yilmazmurad\ReportSink\Body\PermissionsPolicyViolation;

/**
 * Immutable noise and abuse filter. By default it drops reports caused by browser extensions;
 * add allowed origins to drop reports about pages that are not yours (report endpoints are
 * public and attract junk), ignore whole report types, or drop reports older than a limit.
 */
final class ReportFilter
{
    public const string REASON_IGNORED_TYPE = 'ignored-type';
    public const string REASON_FOREIGN_ORIGIN = 'foreign-origin';
    public const string REASON_EXTENSION = 'browser-extension';
    public const string REASON_STALE = 'stale';

    private const array EXTENSION_SCHEMES = [
        'chrome-extension', 'moz-extension', 'safari-extension', 'safari-web-extension', 'ms-browser-extension',
    ];

    /** @var list<string> */
    private array $allowedOrigins = [];

    /** @var list<string> */
    private array $ignoredTypes = [];

    private bool $dropExtensionNoise = true;

    private ?int $maxAgeMs = null;

    public static function create(): self
    {
        return new self();
    }

    /**
     * Keep only reports whose URL belongs to one of these origins ("https://example.com").
     */
    public function allowOrigins(string ...$origins): self
    {
        $clone = clone $this;
        foreach ($origins as $origin) {
            $normalised = UrlRedactor::origin($origin);
            if (null === $normalised) {
                throw new \InvalidArgumentException(\sprintf('"%s" is not an origin', $origin));
            }
            $clone->allowedOrigins[] = $normalised;
        }

        return $clone;
    }

    public function ignoreTypes(string ...$types): self
    {
        $clone = clone $this;
        array_push($clone->ignoredTypes, ...array_values($types));

        return $clone;
    }

    /**
     * Keep reports caused by browser extensions (dropped by default).
     */
    public function keepExtensionNoise(): self
    {
        $clone = clone $this;
        $clone->dropExtensionNoise = false;

        return $clone;
    }

    /**
     * Drop reports whose "age" exceeds the given number of milliseconds.
     */
    public function maxAge(int $milliseconds): self
    {
        if ($milliseconds < 0) {
            throw new \InvalidArgumentException('maxAge must not be negative');
        }
        $clone = clone $this;
        $clone->maxAgeMs = $milliseconds;

        return $clone;
    }

    /**
     * Why the report would be dropped (one of the REASON_* constants), or null to keep it.
     */
    public function rejectionReason(Report $report): ?string
    {
        if (\in_array($report->type, $this->ignoredTypes, true)) {
            return self::REASON_IGNORED_TYPE;
        }
        if ([] !== $this->allowedOrigins && !\in_array(UrlRedactor::origin($report->url), $this->allowedOrigins, true)) {
            return self::REASON_FOREIGN_ORIGIN;
        }
        if ($this->dropExtensionNoise && self::isExtensionNoise($report)) {
            return self::REASON_EXTENSION;
        }
        if (null !== $this->maxAgeMs && null !== $report->age && $report->age > $this->maxAgeMs) {
            return self::REASON_STALE;
        }

        return null;
    }

    public function accepts(Report $report): bool
    {
        return null === $this->rejectionReason($report);
    }

    /**
     * @param iterable<Report> $reports
     *
     * @return list<Report>
     */
    public function filter(iterable $reports): array
    {
        $kept = [];
        foreach ($reports as $report) {
            if ($this->accepts($report)) {
                $kept[] = $report;
            }
        }

        return $kept;
    }

    /**
     * True when the report was triggered by code or resources of a browser extension.
     */
    public static function isExtensionNoise(Report $report): bool
    {
        $body = $report->body;
        $candidates = match (true) {
            $body instanceof CspViolation => [$body->blockedUrl, $body->sourceFile],
            $body instanceof Deprecation, $body instanceof Intervention, $body instanceof PermissionsPolicyViolation => [$body->sourceFile],
            $body instanceof CoepViolation => [$body->blockedUrl],
            default => [],
        };
        foreach ($candidates as $url) {
            if (null === $url) {
                continue;
            }
            $url = strtolower($url);
            foreach (self::EXTENSION_SCHEMES as $scheme) {
                if ($url === $scheme || str_starts_with($url, $scheme.':')) {
                    return true;
                }
            }
        }

        return false;
    }
}
