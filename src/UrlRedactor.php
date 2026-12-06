<?php

declare(strict_types=1);

namespace Yilmazmurad\ReportSink;

/**
 * Removes the parts of a URL that commonly carry personal data (user info, query string and
 * fragment) while keeping scheme, host, port and path. Non-URL values that browsers put in
 * URL fields ("inline", "eval", "data", relative paths) are returned unchanged.
 */
final class UrlRedactor
{
    public static function redact(string $url): string
    {
        if (!str_contains($url, '://')) {
            return $url;
        }
        $parts = parse_url($url);
        if (false === $parts || !isset($parts['scheme'], $parts['host'])) {
            return preg_replace('/[?#].*$/s', '', $url) ?? $url;
        }
        $out = strtolower($parts['scheme']).'://'.strtolower($parts['host']);
        if (isset($parts['port'])) {
            $out .= ':'.$parts['port'];
        }

        return $out.($parts['path'] ?? '');
    }

    /**
     * Serialised origin ("https://example.com", "http://localhost:8080") or null when the value
     * is not an absolute URL with a host. Default ports are dropped.
     */
    public static function origin(string $url): ?string
    {
        $parts = parse_url(trim($url));
        if (false === $parts || !isset($parts['scheme'], $parts['host']) || '' === $parts['host']) {
            return null;
        }
        $scheme = strtolower($parts['scheme']);
        $origin = $scheme.'://'.strtolower($parts['host']);
        $port = $parts['port'] ?? null;
        $default = ['http' => 80, 'https' => 443, 'ws' => 80, 'wss' => 443][$scheme] ?? null;
        if (null !== $port && $port !== $default) {
            $origin .= ':'.$port;
        }

        return $origin;
    }
}
