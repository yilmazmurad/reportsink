<?php

declare(strict_types=1);

namespace Yilmazmurad\ReportSink\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yilmazmurad\ReportSink\Exception\InvalidHeader;
use Yilmazmurad\ReportSink\Header\CspReporting;
use Yilmazmurad\ReportSink\Header\Nel;
use Yilmazmurad\ReportSink\Header\ReportingEndpoints;
use Yilmazmurad\ReportSink\Header\ReportTo;

final class HeaderTest extends TestCase
{
    public function test_build_reporting_endpoints(): void
    {
        self::assertSame(
            'csp="https://example.com/reports/csp", default="/reports", dev="http://localhost:8000/r"',
            ReportingEndpoints::build(['csp' => 'https://example.com/reports/csp', 'default' => '/reports', 'dev' => 'http://localhost:8000/r']),
        );
        self::assertSame('a="https://e.com/\\"q"', ReportingEndpoints::build(['a' => 'https://e.com/"q']));
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function invalidEndpoints(): iterable
    {
        yield 'empty' => [[]];
        yield 'uppercase name' => [['CSP' => 'https://e.com/']];
        yield 'plain http' => [['csp' => 'http://example.com/r']];
        yield 'protocol-relative' => [['csp' => '//example.com/r']];
        yield 'space' => [['csp' => 'https://e.com/a b']];
        yield 'non ascii' => [['csp' => 'https://e.com/ğ']];
        yield 'not a url' => [['csp' => 'reports']];
        yield 'ftp' => [['csp' => 'ftp://e.com/']];
    }

    /**
     * @param array<string, string> $endpoints
     */
    #[DataProvider('invalidEndpoints')]
    public function test_build_rejects_invalid_endpoints(array $endpoints): void
    {
        $this->expectException(InvalidHeader::class);
        ReportingEndpoints::build($endpoints);
    }

    public function test_parse_round_trip_and_spec_rules(): void
    {
        $built = ReportingEndpoints::build(['csp' => 'https://e.com/c?a=1', 'default' => '/r']);
        self::assertSame(['csp' => 'https://e.com/c?a=1', 'default' => '/r'], ReportingEndpoints::parse($built));

        self::assertSame(
            ['b' => 'https://e.com/b', 'esc' => 'x"y\\z'],
            ReportingEndpoints::parse(' a=1, b="https://e.com/b";p=1;q="s";flag, c=?1, d=(1 2), esc="x\"y\\\\z",a=token '),
        );
        self::assertSame(['a' => 'two'], ReportingEndpoints::parse('a="one",a="two"'));
        self::assertSame([], ReportingEndpoints::parse('a="one", a=1'));
        self::assertSame([], ReportingEndpoints::parse('   '));
        self::assertSame([], ReportingEndpoints::parse('flag'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidHeaders(): iterable
    {
        yield 'bad key' => ['Csp="x"'];
        yield 'trailing comma' => ['a="x",'];
        yield 'unterminated' => ['a="x'];
        yield 'bad escape' => ['a="\\n"'];
        yield 'control char' => ["a=\"x\ty\""];
        yield 'garbage after member' => ['a="x" b="y"'];
        yield 'missing value' => ['a=,b="x"'];
    }

    #[DataProvider('invalidHeaders')]
    public function test_parse_rejects_invalid_headers(string $header): void
    {
        $this->expectException(InvalidHeader::class);
        ReportingEndpoints::parse($header);
    }

    public function test_report_to(): void
    {
        self::assertSame(
            '{"group":"nel","max_age":86400,"endpoints":[{"url":"https://e.com/r"}],"include_subdomains":true}',
            ReportTo::build('nel', 86400, ['https://e.com/r'], true),
        );
        self::assertSame('{"group":"g","max_age":0,"endpoints":[{"url":"https://e.com/r"}]}', ReportTo::build('g', 0, ['https://e.com/r']));
    }

    /**
     * @return iterable<string, array{string, int, list<string>}>
     */
    public static function invalidReportTo(): iterable
    {
        yield 'empty group' => [' ', 1, ['https://e.com/']];
        yield 'negative age' => ['g', -1, ['https://e.com/']];
        yield 'no urls' => ['g', 1, []];
        yield 'relative url' => ['g', 1, ['/r']];
    }

    /**
     * @param list<string> $urls
     */
    #[DataProvider('invalidReportTo')]
    public function test_report_to_validation(string $group, int $maxAge, array $urls): void
    {
        $this->expectException(InvalidHeader::class);
        ReportTo::build($group, $maxAge, $urls);
    }

    public function test_nel(): void
    {
        self::assertSame('{"report_to":"nel","max_age":2592000}', Nel::build('nel', 2592000));
        self::assertSame(
            '{"report_to":"nel","max_age":60,"include_subdomains":true,"success_fraction":0.01,"failure_fraction":1.0}',
            Nel::build('nel', 60, true, 0.01, 1.0),
        );
    }

    /**
     * @return iterable<string, array{string, int, float|null}>
     */
    public static function invalidNel(): iterable
    {
        yield 'empty group' => ['', 1, null];
        yield 'negative age' => ['g', -5, null];
        yield 'fraction above one' => ['g', 1, 1.5];
        yield 'negative fraction' => ['g', 1, -0.1];
        yield 'nan' => ['g', 1, \NAN];
    }

    #[DataProvider('invalidNel')]
    public function test_nel_validation(string $group, int $maxAge, ?float $fraction): void
    {
        $this->expectException(InvalidHeader::class);
        Nel::build($group, $maxAge, failureFraction: $fraction);
    }

    public function test_csp_reporting_directives(): void
    {
        self::assertSame('report-to csp; report-uri /csp-report', CspReporting::directives('csp', '/csp-report'));
        self::assertSame('report-to csp', CspReporting::directives('csp'));
        self::assertSame('report-uri https://e.com/r', CspReporting::directives(reportUri: 'https://e.com/r'));
    }

    /**
     * @return iterable<string, array{string|null, string|null}>
     */
    public static function invalidCsp(): iterable
    {
        yield 'nothing' => [null, null];
        yield 'group with space' => ['a b', null];
        yield 'uri with semicolon' => [null, '/r;script-src *'];
        yield 'uri with comma' => [null, '/r,x'];
        yield 'empty uri' => [null, ''];
    }

    #[DataProvider('invalidCsp')]
    public function test_csp_reporting_validation(?string $group, ?string $uri): void
    {
        $this->expectException(InvalidHeader::class);
        CspReporting::directives($group, $uri);
    }
}
