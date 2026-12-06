[English](README.md) | [Türkçe](README.tr.md)

# reportsink

[![CI](https://github.com/yilmazmurad/reportsink/actions/workflows/ci.yml/badge.svg)](https://github.com/yilmazmurad/reportsink/actions/workflows/ci.yml)
![PHP](https://img.shields.io/badge/php-8.3%20%7C%208.4-777bb4)
![License](https://img.shields.io/badge/license-MIT-green)

**PHP 8.3+ için bağımlılıksız W3C Reporting API araç seti.** Tarayıcılar bir sayfada bir şeyler
ters gittiğinde sunucunuza haber verebilir: Content Security Policy bir script'i engelledi,
kullanımdan kalkmış bir API çağrıldı, bir reklam kaldırıldı, sekme çöktü, bir istek size hiç
ulaşmadı (Network Error Logging), bir Permissions Policy veya COEP kuralı devreye girdi.
**reportsink**, bu raporları düz PHP ile toplamak için gereken her şeyi sağlar:

- tarayıcıların gerçekten gönderdiği tüm rapor biçimlerinin **tipli ayrıştırılması**,
- `Reporting-Endpoints`, `Report-To`, `NEL` ve CSP raporlama direktifleri için **güvenli başlık üreticileri**,
- **gürültü ve kötüye kullanım filtresi** (tarayıcı eklentileri, yabancı origin'ler, eski raporlar),
- **gizlilik**: rapor URL'lerinden query string / fragment / kullanıcı bilgisini isteğe bağlı temizleme,
- raporları gruplamak ve tekilleştirmek için **parmak izi (fingerprint)**,
- CORS preflight isteğini yanıtlayan ve hataları 400/405/413/415'e eşleyen **framework'ten bağımsız alıcı**.

PSR paketi yok, framework yok: Laravel, Symfony, Slim ya da çıplak bir `php -S` betiğine takılabilir.

## Neden?

Rapor endpoint'i yazana kadar basit görünür. Chrome camelCase gövdeli `application/reports+json`
dizileri gönderir; Firefox ve Safari hâlâ kebab-case anahtarlı CSP Level 2 `application/csp-report`
nesneleri yollar; NEL snake_case kullanır; sayılar bazen string, boş değerler `""` olarak gelir.
Tarayıcılar rapor göndermeden önce CORS preflight yapar. Herkese açık endpoint'lere eklenti
gürültüsü ve spam gelir; doküman URL'leri sıklıkla token veya e-posta adresi içerir. Mevcut PHP
paketleri tek bir framework'e ve yalnızca CSP'ye bağlıdır; reportsink hepsini küçük ve tamamen
test edilmiş tek bir kütüphanede çözer.

## Kurulum

```bash
composer config repositories.reportsink vcs https://github.com/yilmazmurad/reportsink
composer require yilmazmurad/reportsink:^1.0
```

PHP 8.3 veya üstü ve JSON eklentisi (PHP ile birlikte gelir) gerekir. Çalışma zamanı bağımlılığı yoktur.

## Hızlı başlangıç

### 1. Tarayıcılardan rapor göndermelerini isteyin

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

// Network Error Logging hâlâ eski Report-To başlığını kullanır:
header('Report-To: '.ReportTo::build('nel', 2592000, ['https://example.com/reports']));
header('NEL: '.Nel::build('nel', 2592000, failureFraction: 1.0, successFraction: 0.01));
```

Çıktı:

```text
Reporting-Endpoints: csp="https://example.com/reports", default="https://example.com/reports"
Content-Security-Policy: default-src 'self'; report-to csp; report-uri /reports
Report-To: {"group":"nel","max_age":2592000,"endpoints":[{"url":"https://example.com/reports"}]}
NEL: {"report_to":"nel","max_age":2592000,"success_fraction":0.01,"failure_fraction":1.0}
```

Üreticiler girdiyi doğrular: endpoint adları geçerli structured-field anahtarı olmalı, URL'ler
https (http yalnızca localhost için) ya da kök-göreli yol olmalı, değerler kaçışlanır, oranlar 0
ile 1 arasında olmalıdır. Geçersiz girdi, tarayıcının sessizce yok sayacağı bir başlık üretmek
yerine `InvalidHeader` fırlatır.

### 2. Raporları alın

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
$receipt->emit(); // 204 / 400 / 405 / 413 / 415 + CORS başlıkları
```

Çalışmaya hazır bir endpoint [`examples/endpoint.php`](examples/endpoint.php) dosyasında
(`php -S 127.0.0.1:8000 examples/endpoint.php`); kabul edilen raporları bir NDJSON dosyasına ekler.

Bir framework içinde isteğin metodunu, `Content-Type` değerini, ham gövdesini ve `User-Agent`
başlığını `handle()`'a verin; ardından `$receipt->status` ve `$receipt->headers` değerlerini yanıtınıza kopyalayın.

### 3. Tipli raporlarla çalışın

```php
use Yilmazmurad\ReportSink\Body\CspViolation;
use Yilmazmurad\ReportSink\Body\NetworkError;

$result = (new ReportParser())->parse($body, $contentType);

foreach ($result as $report) {
    match (true) {
        $report->body instanceof CspViolation => printf(
            "%s, %s adresini engelledi (%s)\n",
            $report->body->effectiveDirective,
            $report->body->blockedUrl,
            $report->body->isEnforced() ? 'zorunlu' : 'yalnızca rapor',
        ),
        $report->body instanceof NetworkError => printf(
            "%s başarısız: %s (%s aşaması)\n", $report->url, $report->body->type, $report->body->phase,
        ),
        default => null,
    };
}
$result->errors;          // ayrıştırmayı durdurmayan, kayıt bazındaki sorunlar
$result->ofType('crash'); // list<Report>
```

## Özellikler

| Rapor türü | Gövde sınıfı | Notlar |
|---|---|---|
| `csp-violation` | `CspViolation` | Reporting API **ve** eski `report-uri` (`application/csp-report`); `isEnforced()`, `isInline()` |
| `deprecation` | `Deprecation` | `anticipatedRemoval` ISO tarih ya da epoch ms olarak çözülür |
| `intervention` | `Intervention` | |
| `crash` | `Crash` | `isOutOfMemory()`, `isUnresponsive()`, bilinmeyen alanlar `extra` içinde |
| `network-error` | `NetworkError` | NEL snake_case anahtarları; `category()` (`dns`, `tcp`, `tls`, `http`…), `isSuccess()` |
| `permissions-policy-violation`, `potential-permissions-policy-violation` | `PermissionsPolicyViolation` | |
| `coep` | `CoepViolation` | |
| diğer her şey | `GenericBody` | çözülen veri olduğu gibi saklanır |

- **Zarf**: `Report` nesnesinde `type`, `url`, `age` (ms), `userAgent`, `format` (`ReportingApi` / `LegacyCsp`), `body` bulunur.
- **İçerik türü**: `application/reports+json`, `application/csp-report`, `application/json` veya Content-Type
  olmadan (biçim yükten algılanır). Diğerleri → `UnsupportedMediaType` (415).
- **Sınırlar**: `maxBodyBytes` → `ReportTooLarge` (413); `maxReports` üstündeki raporlar atılır ve `errors`'a not düşülür.
- **Tarayıcıların özensiz olduğu yerde esnek**: sayısal string'ler int olur, `""` `null` olur, bilinmeyen anahtarlar yok sayılır.
- **Maskeleme** (`redactUrls: true`): rapor URL'sinden ve CSP, NEL, COEP gövdelerindeki URL alanlarından query,
  fragment ve kullanıcı bilgisini siler. `UrlRedactor::redact()` / `UrlRedactor::origin()` public yardımcılardır.
- **Parmak izi**: `$report->fingerprint()`; tür, query'siz URL ve gövdenin ayırt edici alanları (ör. direktif +
  engellenen URL + kaynak satırı) üzerinden SHA-256'dır; 10 000 aynı ihlal tek grup olur.
- **Filtre** (değişmez): varsayılan olarak `chrome-extension:`, `moz-extension:`, `safari-web-extension:`… gürültüsünü atar;
  `allowOrigins()`, `ignoreTypes()`, `maxAge()`, `keepExtensionNoise()`; `rejectionReason()` nedenini söyler.
- **Alıcı**: CORS preflight (`OPTIONS` → `Access-Control-Allow-*` ile 204), `Allow` ile `405`, hata kodları,
  ayarlanabilir `allowOrigin`.
- **Başlık ayrıştırma**: `ReportingEndpoints::parse()` başlığı spesifikasyona uygun okur (string olmayan üyeler ve
  parametreler yok sayılır, son tekrar kazanır).

## Testleri çalıştırma

```bash
composer install
composer test      # PHPUnit (84 test)
composer analyse   # PHPStan level max
composer lint      # PHP-CS-Fixer (PER-CS 2.0 + Symfony)
composer ci        # hepsi birden
php examples/demo.php
```

CI, GitHub Actions üzerinde PHP 8.3 ve 8.4 ile çalışır.

## Spesifikasyonlar

- [W3C Reporting API](https://w3c.github.io/reporting/) (`Reporting-Endpoints`, `application/reports+json`)
- [Content Security Policy Level 3](https://w3c.github.io/webappsec-csp/#reporting) ve CSP Level 2 `report-uri`
- [Network Error Logging](https://w3c.github.io/network-error-logging/)
- [Deprecation / Intervention / Crash raporları](https://wicg.github.io/intervention-reporting/)
- [Permissions Policy raporlama](https://w3c.github.io/webappsec-permissions-policy/#reporting), COEP (HTML)
- [RFC 9651](https://www.rfc-editor.org/rfc/rfc9651) Structured Field Values (`Reporting-Endpoints` sözlük sözdizimi)

## Lisans

[MIT](LICENSE)
