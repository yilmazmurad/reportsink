<?php

declare(strict_types=1);

// A complete report endpoint. Try it with:  php -S 127.0.0.1:8000 examples/endpoint.php
// Every accepted report is appended to reports.ndjson as one JSON line.

require __DIR__.'/../vendor/autoload.php';

use Yilmazmurad\ReportSink\ReportFilter;
use Yilmazmurad\ReportSink\ReportParser;
use Yilmazmurad\ReportSink\ReportReceiver;

$limit = 64 * 1024;
$parser = new ReportParser(maxBodyBytes: $limit, redactUrls: true);
$receiver = new ReportReceiver($parser, ReportFilter::create()->allowOrigins('http://127.0.0.1:8000', 'https://example.com'));

$server = $_SERVER;
$method = is_string($server['REQUEST_METHOD'] ?? null) ? $server['REQUEST_METHOD'] : 'GET';
$contentType = is_string($server['CONTENT_TYPE'] ?? null) ? $server['CONTENT_TYPE'] : null;
$userAgent = is_string($server['HTTP_USER_AGENT'] ?? null) ? $server['HTTP_USER_AGENT'] : null;
// Read at most one byte more than the limit, so oversized bodies are detected without buffering them.
$body = (string) file_get_contents('php://input', length: $limit + 1);

$receipt = $receiver->handle($method, $contentType, $body, $userAgent);

foreach ($receipt->reports as $report) {
    $line = ['fingerprint' => $report->fingerprint(), 'receivedAt' => gmdate(\DATE_ATOM)] + $report->toArray();
    file_put_contents(__DIR__.'/reports.ndjson', json_encode($line, \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR)."\n", \FILE_APPEND | \LOCK_EX);
}
foreach ($receipt->errors as $error) {
    error_log('reportsink: '.$error);
}

$receipt->emit();
