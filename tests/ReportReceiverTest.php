<?php

declare(strict_types=1);

namespace Yilmazmurad\ReportSink\Tests;

use PHPUnit\Framework\TestCase;
use Yilmazmurad\ReportSink\Receipt;
use Yilmazmurad\ReportSink\ReportFilter;
use Yilmazmurad\ReportSink\ReportParser;
use Yilmazmurad\ReportSink\ReportReceiver;

final class ReportReceiverTest extends TestCase
{
    public function test_preflight(): void
    {
        $receipt = (new ReportReceiver())->handle('options', null, '');

        self::assertSame(204, $receipt->status);
        self::assertSame([
            'Access-Control-Allow-Origin' => '*',
            'Access-Control-Allow-Methods' => 'POST, OPTIONS',
            'Access-Control-Allow-Headers' => 'Content-Type',
            'Access-Control-Max-Age' => '86400',
        ], $receipt->headers);
        self::assertTrue($receipt->isSuccessful());
    }

    public function test_wrong_method(): void
    {
        $receipt = (new ReportReceiver(allowOrigin: 'https://example.com'))->handle('GET', null, '');

        self::assertSame(405, $receipt->status);
        self::assertSame('POST, OPTIONS', $receipt->headers['Allow']);
        self::assertSame('https://example.com', $receipt->headers['Access-Control-Allow-Origin']);
        self::assertFalse($receipt->isSuccessful());
    }

    public function test_accepts_and_filters_reports(): void
    {
        $receiver = new ReportReceiver(filter: ReportFilter::create()->allowOrigins('https://example.com')->ignoreTypes('deprecation'));
        $receipt = $receiver->handle('POST', 'application/reports+json', Fixtures::mixed());

        self::assertSame(204, $receipt->status);
        self::assertCount(5, $receipt->reports);
        self::assertSame(2, $receipt->rejected, 'deprecation + foreign www.example.com NEL report');
        self::assertSame([], $receipt->errors);
    }

    public function test_without_filter_everything_is_accepted(): void
    {
        $receipt = (new ReportReceiver())->handle('POST', 'application/csp-report', Fixtures::cspLegacy(), 'UA');

        self::assertSame(204, $receipt->status);
        self::assertCount(1, $receipt->reports);
        self::assertSame('UA', $receipt->reports[0]->userAgent);
        self::assertSame(0, $receipt->rejected);
    }

    public function test_error_status_codes(): void
    {
        $receiver = new ReportReceiver(new ReportParser(maxBodyBytes: 100));

        self::assertSame(413, $receiver->handle('POST', null, Fixtures::mixed())->status);
        self::assertSame(415, $receiver->handle('POST', 'text/html', '[]')->status);
        $bad = $receiver->handle('POST', 'application/reports+json', '[{');
        self::assertSame(400, $bad->status);
        self::assertStringStartsWith('Malformed JSON', $bad->errors[0]);
        self::assertSame('*', $bad->headers['Access-Control-Allow-Origin']);
    }

    public function test_receipt_defaults(): void
    {
        $receipt = new Receipt(204);

        self::assertSame([], $receipt->headers);
        self::assertSame([], $receipt->reports);
        self::assertSame(0, $receipt->rejected);
    }
}
