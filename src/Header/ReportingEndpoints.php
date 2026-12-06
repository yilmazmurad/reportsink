<?php

declare(strict_types=1);

namespace Yilmazmurad\ReportSink\Header;

use Yilmazmurad\ReportSink\Exception\InvalidHeader;

/**
 * The "Reporting-Endpoints" response header (W3C Reporting API, a Structured Field Dictionary
 * of strings): build it safely and parse it back.
 */
final class ReportingEndpoints
{
    public const string NAME = 'Reporting-Endpoints';

    private const string KEY = '/\G[a-z*][a-z0-9_\-.*]*/';

    /**
     * @param array<string, string> $endpoints endpoint name => URL, e.g. ['csp' => 'https://example.com/r']
     */
    public static function build(array $endpoints): string
    {
        if ([] === $endpoints) {
            throw new InvalidHeader('At least one endpoint is required');
        }
        $members = [];
        foreach ($endpoints as $name => $url) {
            if (1 !== preg_match('/^[a-z*][a-z0-9_\-.*]*$/', $name)) {
                throw new InvalidHeader(\sprintf('Invalid endpoint name "%s": use lowercase letters, digits, "_", "-", ".", "*"', $name));
            }
            self::assertUrl($url);
            $members[] = $name.'="'.addcslashes($url, '"\\').'"';
        }

        return implode(', ', $members);
    }

    /**
     * Validates an endpoint URL: printable ASCII, and either a path-absolute reference ("/r")
     * or a potentially trustworthy absolute URL (https, or http on localhost).
     */
    public static function assertUrl(string $url, bool $allowRelative = true): void
    {
        if (1 !== preg_match('/^[\x21-\x7E]+$/', $url)) {
            throw new InvalidHeader('Endpoint URL must be non-empty printable ASCII without spaces');
        }
        if (str_starts_with($url, '/') && !str_starts_with($url, '//')) {
            if ($allowRelative) {
                return;
            }
            throw new InvalidHeader(\sprintf('Endpoint URL "%s" must be absolute', $url));
        }
        $parts = parse_url($url);
        if (false === $parts || !isset($parts['scheme'], $parts['host'])) {
            throw new InvalidHeader(\sprintf('Endpoint URL "%s" is not a valid URL', $url));
        }
        $scheme = strtolower($parts['scheme']);
        $host = strtolower(trim($parts['host'], '[]'));
        $local = \in_array($host, ['localhost', '127.0.0.1', '::1'], true) || str_ends_with($host, '.localhost');
        if ('https' === $scheme || ('http' === $scheme && $local)) {
            return;
        }
        throw new InvalidHeader(\sprintf('Endpoint URL "%s" must use https (http is only allowed for localhost)', $url));
    }

    /**
     * Parses a Reporting-Endpoints value. Members whose value is not a string are ignored, as the
     * Reporting API requires; parameters are ignored.
     *
     * @return array<string, string>
     */
    public static function parse(string $header): array
    {
        $s = trim($header, ' ');
        $n = \strlen($s);
        $out = [];
        if (0 === $n) {
            return $out;
        }
        $i = 0;
        while (true) {
            $key = self::key($s, $i);
            $value = null;
            if ($i < $n && '=' === $s[$i]) {
                ++$i;
                $value = self::bareValue($s, $i);
            }
            while ($i < $n && ';' === $s[$i]) {
                ++$i;
                while ($i < $n && ' ' === $s[$i]) {
                    ++$i;
                }
                self::key($s, $i);
                if ($i < $n && '=' === $s[$i]) {
                    ++$i;
                    self::bareValue($s, $i);
                }
            }
            unset($out[$key]);
            if (null !== $value) {
                $out[$key] = $value;
            }
            while ($i < $n && (' ' === $s[$i] || "\t" === $s[$i])) {
                ++$i;
            }
            if ($i >= $n) {
                return $out;
            }
            if (',' !== $s[$i]) {
                throw new InvalidHeader(\sprintf('Expected "," at offset %d', $i));
            }
            ++$i;
            while ($i < $n && (' ' === $s[$i] || "\t" === $s[$i])) {
                ++$i;
            }
            if ($i >= $n) {
                throw new InvalidHeader('Trailing comma');
            }
        }
    }

    private static function key(string $s, int &$i): string
    {
        if (1 !== preg_match(self::KEY, $s, $m, 0, $i)) {
            throw new InvalidHeader(\sprintf('Invalid key at offset %d', $i));
        }
        $i += \strlen($m[0]);

        return $m[0];
    }

    /**
     * Parses a value; returns the string for an sf-string and null for any other bare item.
     */
    private static function bareValue(string $s, int &$i): ?string
    {
        $n = \strlen($s);
        if ($i < $n && '"' === $s[$i]) {
            $out = '';
            ++$i;
            while ($i < $n) {
                $c = $s[$i++];
                if ('\\' === $c) {
                    if ($i >= $n || ('"' !== $s[$i] && '\\' !== $s[$i])) {
                        throw new InvalidHeader('Invalid escape in string');
                    }
                    $out .= $s[$i++];
                    continue;
                }
                if ('"' === $c) {
                    return $out;
                }
                $ord = \ord($c);
                if ($ord < 0x20 || $ord > 0x7E) {
                    throw new InvalidHeader('Invalid character in string');
                }
                $out .= $c;
            }
            throw new InvalidHeader('Unterminated string');
        }
        if (1 !== preg_match('/\G(?:\([^)]*\)|[^;,\s]+)/', $s, $m, 0, $i)) {
            throw new InvalidHeader(\sprintf('Missing value at offset %d', $i));
        }
        $i += \strlen($m[0]);

        return null;
    }
}
