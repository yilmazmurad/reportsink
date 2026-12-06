[English](README.md) | [Türkçe](README.tr.md)

# reportsink

[![CI](https://github.com/yilmazmurad/reportsink/actions/workflows/ci.yml/badge.svg)](https://github.com/yilmazmurad/reportsink/actions/workflows/ci.yml)
![PHP](https://img.shields.io/badge/php-8.3%20%7C%208.4-777bb4)
![License](https://img.shields.io/badge/license-MIT-green)

**Zero-dependency W3C Reporting API toolkit for PHP 8.3+.** Browsers can tell your server when
something goes wrong on a page: a Content Security Policy blocked a script, a deprecated API was
used, an ad was removed, the tab crashed, a request never reached you (Network Error Logging),
a Permissions Policy or COEP rule fired. **reportsink** gives you everything needed to collect
those reports in plain PHP:

- **typed parsing** of every report format browsers actually send,
- **safe header builders** for `Reporting-Endpoints`, `Report-To`, `NEL` and CSP reporting directives,
- **noise and abuse filtering** (browser extensions, foreign origins, stale reports),
- **privacy**: optional redaction of query strings / fragments / user info from report URLs,
- **fingerprints** for grouping and deduplicating reports,
- a **framework-agnostic receiver** that answers the CORS preflight and maps errors to 400/405/413/415.

No PSR packages, no framework: plug it into Laravel, Symfony, Slim or a bare `php -S` script.

## Why?

Report endpoints look trivial until you write one. Chrome sends `application/reports+json` arrays
with camelCase bodies, Firefox and Safari still send CSP Level 2 `application/csp-report` objects
with kebab-case keys, NEL uses snake_case, numbers sometimes arrive as strings and empty values as
`""`. Browsers send a CORS preflight before delivering reports. Public endpoints receive
extension noise and spam, and document URLs often contain tokens or e-mail addresses. Existing
PHP packages are tied to one framework and to CSP only; reportsink handles all of it in one small,
fully tested library.

## Installation

```bash
composer config repositories.reportsink vcs https://github.com/yilmazmurad/reportsink
composer require yilmazmurad/reportsink:^1.0
```

Requires PHP 8.3 or newer and the JSON extension (bundled with PHP). No runtime dependencies.

## Quick start

### 1. Ask browsers to send reports

```php
use Yilmazmurad\ReportSink\Header\CspReporting;
use Yilmazmurad\ReportSink\Header\Nel;
use Yilmazmurad\ReportSink\Header\ReportingEndpoints;
use Yilmazmurad\ReportSink\Header\ReportTo;

header('Reporting-Endpoints: '.ReportingEndpoints::build([
    'csp' => 'https://example.com/reports',
    'default' => 'https://example.com/reports', // deprecation, intervention, crash…
]));
header("Content-Security-Policy: default-src 'self'; ".CspReporting::directives('csp', '/reports'));

// Network Error Logging still uses the legacy Report-To header:
header('Report-To: '.ReportTo::build('nel', 2592000, ['https://example.com/reports']));
header('NEL: '.Nel::build('nel', 2592000, failureFraction: 1.0, successFraction: 0.01));
```

Output:

```text
Reporting-Endpoints: csp="https://example.com/reports", default="https://example.com/reports"
Content-Security-Policy: default-src 'self'; report-to csp; report-uri /reports
Report-To: {"group":"nel","max_age":2592000,"endpoints":[{"url":"https://example.com/reports"}]}
NEL: {"report_to":"nel","max_age":2592000,"success_fraction":0.01,"failure_fraction":1.0}
```

Builders validate their input: endpoint names must be valid structured-field keys, endpoint URLs
must be https (http only for localhost) or path-absolute, values are escaped, fractions must be
between 0 and 1. Invalid input throws `InvalidHeader` instead of producing a header browsers
silently ignore.

### 2. Receive them

```php
use Yilmazmurad\ReportSink\ReportFilter;
use Yilmazmurad\ReportSink\ReportParser;
use Yilmazmurad\ReportSink\ReportReceiver;

$receiver = new ReportReceiver(
    new ReportParser(maxBodyBytes: 65536, maxReports: 100, redactUrls: true),
    ReportFilter::create()->allowOrigins('https://example.com')->maxAge(24 * 3600 * 1000),
);

$receipt = $receiver->handle(
    $_SERVER['REQUEST_METHOD'],
    $_SERVER['CONTENT_TYPE'] ?? null,
    file_get_contents('php://input', length: 65537),
    $_SERVER['HTTP_USER_AGENT'] ?? null,
);

foreach ($receipt->reports as $report) {
    $logger->warning($report->type, ['fingerprint' => $report->fingerprint()] + $report->toArray());
}
$receipt->emit(); // 204 / 400 / 405 / 413 / 415 + CORS headers
```

A ready-to-run endpoint is in [`examples/endpoint.php`](examples/endpoint.php)
(`php -S 127.0.0.1:8000 examples/endpoint.php`); it appends accepted reports to an NDJSON file.

In a framework, pass the request's method, `Content-Type`, raw body and `User-Agent` to
`handle()`, then copy `$receipt->status` and `$receipt->headers` onto your response.

### 3. Work with typed reports

```php
use Yilmazmurad\ReportSink\Body\CspViolation;
use Yilmazmurad\ReportSink\Body\NetworkError;

$result = (new ReportParser())->parse($body, $contentType);

foreach ($result as $report) {
    match (true) {
        $report->body instanceof CspViolation => printf(
            "%s blocked %s (%s)\n",
            $report->body->effectiveDirective,
            $report->body->blockedUrl,
            $report->body->isEnforced() ? 'enforced' : 'report-only',
        ),
        $report->body instanceof NetworkError => printf(
            "%s failed: %s in %s phase\n", $report->url, $report->body->type, $report->body->phase,
        ),
        default => null,
    };
}
$result->errors;          // per-entry problems that did not abort parsing
$result->ofType('crash'); // list<Report>
```

## Features

| Report type | Body class | Notes |
|---|---|---|
| `csp-violation` | `CspViolation` | Reporting API **and** legacy `report-uri` (`application/csp-report`); `isEnforced()`, `isInline()` |
| `deprecation` | `Deprecation` | `anticipatedRemoval` parsed from ISO date or epoch ms |
| `intervention` | `Intervention` | |
| `crash` | `Crash` | `isOutOfMemory()`, `isUnresponsive()`, unknown members kept in `extra` |
| `network-error` | `NetworkError` | NEL snake_case keys; `category()` (`dns`, `tcp`, `tls`, `http`…), `isSuccess()` |
| `permissions-policy-violation`, `potential-permissions-policy-violation` | `PermissionsPolicyViolation` | |
| `coep` | `CoepViolation` | |
| anything else | `GenericBody` | decoded data kept as is |

- **Envelope**: `Report` has `type`, `url`, `age` (ms), `userAgent`, `format` (`ReportingApi` / `LegacyCsp`), `body`.
- **Content negotiation**: `application/reports+json`, `application/csp-report`, `application/json` or no
  Content-Type (format detected from the payload). Anything else → `UnsupportedMediaType` (415).
- **Limits**: `maxBodyBytes` → `ReportTooLarge` (413); reports beyond `maxReports` are dropped and noted in `errors`.
- **Lenient where browsers are sloppy**: numeric strings become ints, `""` becomes `null`, unknown keys are ignored.
- **Redaction** (`redactUrls: true`): removes query, fragment and user info from the report URL and from URL
  fields of CSP, NEL and COEP bodies. `UrlRedactor::redact()` / `UrlRedactor::origin()` are public helpers.
- **Fingerprint**: `$report->fingerprint()` is a SHA-256 over type, URL without query and the body's identifying
  fields (e.g. directive + blocked URL + source line), so 10 000 identical violations become one group.
- **Filter** (immutable): drops `chrome-extension:`, `moz-extension:`, `safari-web-extension:`… noise by default;
  `allowOrigins()`, `ignoreTypes()`, `maxAge()`, `keepExtensionNoise()`; `rejectionReason()` tells you why.
- **Receiver**: CORS preflight (`OPTIONS` → 204 with `Access-Control-Allow-*`), `405` with `Allow`, error codes,
  configurable `allowOrigin`.
- **Header parsing**: `ReportingEndpoints::parse()` reads a header back, following the spec (non-string members
  and parameters ignored, last duplicate wins).

## Running the tests

```bash
composer install
composer test      # PHPUnit (84 tests)
composer analyse   # PHPStan level max
composer lint      # PHP-CS-Fixer (PER-CS 2.0 + Symfony)
composer ci        # all of the above
php examples/demo.php
```

CI runs on PHP 8.3 and 8.4 with GitHub Actions.

## Specifications

- [W3C Reporting API](https://w3c.github.io/reporting/) (`Reporting-Endpoints`, `application/reports+json`)
- [Content Security Policy Level 3](https://w3c.github.io/webappsec-csp/#reporting) and CSP Level 2 `report-uri`
- [Network Error Logging](https://w3c.github.io/network-error-logging/)
- [Deprecation / Intervention / Crash reports](https://wicg.github.io/intervention-reporting/)
- [Permissions Policy reporting](https://w3c.github.io/webappsec-permissions-policy/#reporting), COEP (HTML)
- [RFC 9651](https://www.rfc-editor.org/rfc/rfc9651) Structured Field Values (dictionary syntax of `Reporting-Endpoints`)

## License

[MIT](LICENSE)
