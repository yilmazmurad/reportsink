<?php

declare(strict_types=1);

namespace Yilmazmurad\ReportSink\Header;

use Yilmazmurad\ReportSink\Exception\InvalidHeader;

/**
 * Builds the reporting directives to append to a Content-Security-Policy value. Sending both
 * lets modern browsers use "report-to" while older ones fall back to "report-uri".
 */
final class CspReporting
{
    public static function directives(?string $group = null, ?string $reportUri = null): string
    {
        if (null === $group && null === $reportUri) {
            throw new InvalidHeader('Give a report-to group, a report-uri, or both');
        }
        $directives = [];
        if (null !== $group) {
            if (1 !== preg_match('/^[A-Za-z0-9_\-.*]+$/', $group)) {
                throw new InvalidHeader(\sprintf('Invalid report-to group "%s"', $group));
            }
            $directives[] = 'report-to '.$group;
        }
        if (null !== $reportUri) {
            if (1 !== preg_match('/^[\x21-\x7E]+$/', $reportUri) || str_contains($reportUri, ';') || str_contains($reportUri, ',')) {
                throw new InvalidHeader(\sprintf('Invalid report-uri "%s"', $reportUri));
            }
            $directives[] = 'report-uri '.$reportUri;
        }

        return implode('; ', $directives);
    }
}
