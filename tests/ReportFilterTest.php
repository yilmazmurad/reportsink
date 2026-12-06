<?php

declare(strict_types=1);

namespace Yilmazmurad\ReportSink\Tests;

use PHPUnit\Framework\TestCase;
use Yilmazmurad\ReportSink\Body\CoepViolation;
use Yilmazmurad\ReportSink\Body\CspViolation;
use Yilmazmurad\ReportSink\Body\Deprecation;
use Yilmazmurad\ReportSink\Body\GenericBody;
use Yilmazmurad\ReportSink\Report;
use Yilmazmurad\ReportSink\ReportFilter;

final class ReportFilterTest extends TestCase
{
    private static function csp(string $url, ?string $blocked = null, ?string $source = null, ?int $age = null): Report
    {
        return new Report('csp-violation', $url, new CspViolation($url, $blocked, 'script-src', sourceFile: $source), $age);
    }

    public function test_drops_extension_noise_by_default(): void
    {
        $filter = ReportFilter::create();

        self::assertSame(ReportFilter::REASON_EXTENSION, $filter->rejectionReason(self::csp('https://e.com/', 'chrome-extension')));
        self::assertSame(ReportFilter::REASON_EXTENSION, $filter->rejectionReason(self::csp('https://e.com/', 'inline', 'moz-extension://abc/content.js')));
        self::assertSame(ReportFilter::REASON_EXTENSION, $filter->rejectionReason(new Report('deprecation', 'https://e.com/', new Deprecation(sourceFile: 'Safari-Web-Extension://x/y.js'))));
        self::assertSame(ReportFilter::REASON_EXTENSION, $filter->rejectionReason(new Report('coep', 'https://e.com/', new CoepViolation(blockedUrl: 'chrome-extension://id/img.png'))));
        self::assertTrue($filter->accepts(self::csp('https://e.com/', 'https://cdn.test/x.js')));
        self::assertTrue($filter->accepts(new Report('x', 'https://e.com/', new GenericBody())));
        self::assertTrue($filter->keepExtensionNoise()->accepts(self::csp('https://e.com/', 'chrome-extension')));
    }

    public function test_allowed_origins(): void
    {
        $filter = ReportFilter::create()->allowOrigins('https://example.com', 'https://www.example.com:443/');

        self::assertTrue($filter->accepts(self::csp('https://example.com/a?b')));
        self::assertTrue($filter->accepts(self::csp('https://WWW.example.com/')));
        self::assertSame(ReportFilter::REASON_FOREIGN_ORIGIN, $filter->rejectionReason(self::csp('https://evil.test/')));
        self::assertSame(ReportFilter::REASON_FOREIGN_ORIGIN, $filter->rejectionReason(self::csp('http://example.com/')));
        self::assertSame(ReportFilter::REASON_FOREIGN_ORIGIN, $filter->rejectionReason(self::csp('garbage')));
    }

    public function test_invalid_origin_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ReportFilter::create()->allowOrigins('example.com');
    }

    public function test_ignored_types_and_max_age(): void
    {
        $filter = ReportFilter::create()->ignoreTypes('deprecation')->maxAge(60_000);

        self::assertSame(ReportFilter::REASON_IGNORED_TYPE, $filter->rejectionReason(new Report('deprecation', 'https://e.com/', new Deprecation())));
        self::assertSame(ReportFilter::REASON_STALE, $filter->rejectionReason(self::csp('https://e.com/', age: 60_001)));
        self::assertNull($filter->rejectionReason(self::csp('https://e.com/', age: 60_000)));
        self::assertNull($filter->rejectionReason(self::csp('https://e.com/')));
    }

    public function test_negative_max_age_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ReportFilter::create()->maxAge(-1);
    }

    public function test_filter_is_immutable_and_filters_lists(): void
    {
        $base = ReportFilter::create();
        $strict = $base->ignoreTypes('csp-violation');
        $reports = [self::csp('https://e.com/'), new Report('x', 'https://e.com/', new GenericBody())];

        self::assertCount(2, $base->filter($reports));
        self::assertCount(1, $strict->filter($reports));
    }
}
