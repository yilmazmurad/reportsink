<?php

declare(strict_types=1);

namespace Yilmazmurad\ReportSink\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yilmazmurad\ReportSink\UrlRedactor;

final class UrlRedactorTest extends TestCase
{
    /**
     * @return iterable<array{string, string}>
     */
    public static function redactions(): iterable
    {
        yield ['https://user:pw@Example.COM:8443/a/b?x=1#frag', 'https://example.com:8443/a/b'];
        yield ['https://example.com', 'https://example.com'];
        yield ['inline', 'inline'];
        yield ['eval', 'eval'];
        yield ['data', 'data'];
        yield ['/relative?x=1', '/relative?x=1'];
        yield ['blob:https://example.com/uuid?x=1', 'blob:https://example.com/uuid'];
    }

    #[DataProvider('redactions')]
    public function test_redact(string $in, string $out): void
    {
        self::assertSame($out, UrlRedactor::redact($in));
    }

    /**
     * @return iterable<array{string, string|null}>
     */
    public static function origins(): iterable
    {
        yield ['https://Example.com:443/path?q', 'https://example.com'];
        yield ['http://localhost:8080/', 'http://localhost:8080'];
        yield ['http://example.com:80', 'http://example.com'];
        yield ['https://[::1]:8443/x', 'https://[::1]:8443'];
        yield ['/relative', null];
        yield ['inline', null];
    }

    #[DataProvider('origins')]
    public function test_origin(string $in, ?string $out): void
    {
        self::assertSame($out, UrlRedactor::origin($in));
    }
}
