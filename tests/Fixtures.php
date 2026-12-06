<?php

declare(strict_types=1);

namespace Yilmazmurad\ReportSink\Tests;

final class Fixtures
{
    public const string UA = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';

    public static function cspReportingApi(): string
    {
        return <<<'JSON'
            [{"age":53531,"body":{"blockedURL":"inline","columnNumber":39,"disposition":"enforce","documentURL":"https://example.com/checkout?token=secret#pay","effectiveDirective":"script-src-elem","lineNumber":121,"originalPolicy":"default-src 'self'; report-to csp","referrer":"https://www.google.com/","sample":"console.log(\"lo\")","sourceFile":"https://example.com/checkout?token=secret","statusCode":200},"type":"csp-violation","url":"https://example.com/checkout?token=secret#pay","user_agent":"Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36"}]
            JSON;
    }

    public static function cspLegacy(): string
    {
        return <<<'JSON'
            {"csp-report":{"document-uri":"https://example.com/signup?email=a%40b.c","referrer":"","violated-directive":"img-src https://cdn.example.com","effective-directive":"img-src","original-policy":"img-src https://cdn.example.com; report-uri /csp","disposition":"report","blocked-uri":"https://tracker.evil.test/pixel.gif?id=42","line-number":"17","column-number":5,"source-file":"https://example.com/app.js","status-code":0,"script-sample":""}}
            JSON;
    }

    public static function mixed(): string
    {
        return <<<'JSON'
            [
              {"type":"deprecation","age":10,"url":"https://example.com/","user_agent":"UA","body":{"id":"WebSQL","message":"WebSQL is deprecated","sourceFile":"https://example.com/db.js","lineNumber":3,"columnNumber":9,"anticipatedRemoval":"2025-01-01T00:00:00Z"}},
              {"type":"intervention","age":20,"url":"https://example.com/","body":{"id":"HeavyAdIntervention","message":"Ad was removed","sourceFile":"https://ads.example.net/ad.js","lineNumber":1,"columnNumber":2}},
              {"type":"crash","age":30,"url":"https://example.com/heavy","body":{"reason":"oom","is_top_level":true}},
              {"type":"network-error","age":0,"url":"https://www.example.com/api","body":{"sampling_fraction":0.5,"referrer":"https://example.com/page?q=1","server_ip":"2001:db8::1","protocol":"h2","method":"GET","request_headers":{},"response_headers":{},"status_code":0,"elapsed_time":823,"phase":"dns","type":"dns.name_not_resolved"}},
              {"type":"permissions-policy-violation","age":5,"url":"https://example.com/","body":{"featureId":"geolocation","disposition":"enforce","message":"Geolocation is blocked","sourceFile":"https://example.com/map.js","lineNumber":44,"columnNumber":7}},
              {"type":"coep","age":6,"url":"https://example.com/","body":{"type":"corp","blockedURL":"https://img.example.net/a.png?sig=x","destination":"image","disposition":"reporting"}},
              {"type":"document-policy-violation","age":7,"url":"https://example.com/","body":{"featureId":"oversized-images","disposition":"report"}}
            ]
            JSON;
    }
}
