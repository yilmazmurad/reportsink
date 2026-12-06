<?php

declare(strict_types=1);

namespace Yilmazmurad\ReportSink\Header;

use Yilmazmurad\ReportSink\Exception\InvalidHeader;

/**
 * The legacy "Report-To" JSON header (Reporting API v0). Superseded by Reporting-Endpoints, but
 * still required by Network Error Logging, whose NEL header names a Report-To group.
 */
final class ReportTo
{
    public const string NAME = 'Report-To';

    /**
     * @param list<string> $urls absolute https endpoint URLs
     */
    public static function build(string $group, int $maxAge, array $urls, bool $includeSubdomains = false): string
    {
        if ('' === trim($group)) {
            throw new InvalidHeader('Group name must not be empty');
        }
        if ($maxAge < 0) {
            throw new InvalidHeader('max_age must not be negative');
        }
        if ([] === $urls) {
            throw new InvalidHeader('At least one endpoint URL is required');
        }
        $endpoints = [];
        foreach ($urls as $url) {
            ReportingEndpoints::assertUrl($url, allowRelative: false);
            $endpoints[] = ['url' => $url];
        }
        $value = ['group' => $group, 'max_age' => $maxAge, 'endpoints' => $endpoints];
        if ($includeSubdomains) {
            $value['include_subdomains'] = true;
        }

        return json_encode($value, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES);
    }
}
