<?php

declare(strict_types=1);

// Run: php examples/demo.php

require __DIR__.'/../vendor/autoload.php';

use Yilmazmurad\ReportSink\Header\CspReporting;
use Yilmazmurad\ReportSink\Header\Nel;
use Yilmazmurad\ReportSink\Header\ReportingEndpoints;
use Yilmazmurad\ReportSink\Header\ReportTo;
use Yilmazmurad\ReportSink\ReportFilter;
use Yilmazmurad\ReportSink\ReportParser;
use Yilmazmurad\ReportSink\ReportReceiver;

echo "== Response headers ==\n";
echo ReportingEndpoints::NAME.': '.ReportingEndpoints::build(['csp' => 'https://example.com/reports', 'default' => 'https://example.com/reports']), "\n";
echo "Content-Security-Policy: default-src 'self'; ".CspReporting::directives('csp', '/reports'), "\n";
echo ReportTo::NAME.': '.ReportTo::build('nel', 2592000, ['https://example.com/reports']), "\n";
echo Nel::NAME.': '.Nel::build('nel', 2592000, failureFraction: 1.0), "\n\n";

$body = <<<'JSON'
    [
      {"type":"csp-violation","age":120,"url":"https://example.com/checkout?token=secret","user_agent":"Chrome/131",
       "body":{"documentURL":"https://example.com/checkout?token=secret","blockedURL":"https://evil.test/x.js","effectiveDirective":"script-src-elem","disposition":"enforce","sourceFile":"https://example.com/app.js","lineNumber":12}},
      {"type":"csp-violation","age":80,"url":"https://example.com/","body":{"documentURL":"https://example.com/","blockedURL":"chrome-extension","effectiveDirective":"script-src"}},
      {"type":"network-error","age":0,"url":"https://example.com/api","body":{"type":"tcp.timed_out","phase":"connection","elapsed_time":30000,"method":"POST","sampling_fraction":1.0}},
      {"type":"deprecation","age":5,"url":"https://spam.test/","body":{"id":"WebSQL","message":"WebSQL is deprecated"}}
    ]
    JSON;

$receiver = new ReportReceiver(
    new ReportParser(redactUrls: true),
    ReportFilter::create()->allowOrigins('https://example.com'),
);
$receipt = $receiver->handle('POST', 'application/reports+json', $body);

echo "== Receipt ==\n";
printf("HTTP %d, accepted %d, rejected %d\n", $receipt->status, count($receipt->reports), $receipt->rejected);
foreach ($receipt->reports as $report) {
    printf("- %-14s %s [%s]\n", $report->type, $report->url, substr($report->fingerprint(), 0, 12));
    echo '  ', json_encode($report->body->toArray(), \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR), "\n";
}
