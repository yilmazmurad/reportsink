<?php

declare(strict_types=1);

namespace Yilmazmurad\ReportSink\Header;

use Yilmazmurad\ReportSink\Exception\InvalidHeader;

/**
 * The "NEL" response header (W3C Network Error Logging).
 */
final class Nel
{
    public const string NAME = 'NEL';

    /**
     * @param string     $reportTo        Report-To group that receives the reports
     * @param int        $maxAge          policy lifetime in seconds (0 removes the policy)
     * @param float|null $successFraction share of successful requests to report (0.0–1.0)
     * @param float|null $failureFraction share of failed requests to report (0.0–1.0)
     */
    public static function build(
        string $reportTo,
        int $maxAge,
        bool $includeSubdomains = false,
        ?float $successFraction = null,
        ?float $failureFraction = null,
    ): string {
        if ('' === trim($reportTo)) {
            throw new InvalidHeader('report_to must not be empty');
        }
        if ($maxAge < 0) {
            throw new InvalidHeader('max_age must not be negative');
        }
        $value = ['report_to' => $reportTo, 'max_age' => $maxAge];
        if ($includeSubdomains) {
            $value['include_subdomains'] = true;
        }
        foreach (['success_fraction' => $successFraction, 'failure_fraction' => $failureFraction] as $name => $fraction) {
            if (null === $fraction) {
                continue;
            }
            if (!is_finite($fraction) || $fraction < 0.0 || $fraction > 1.0) {
                throw new InvalidHeader(\sprintf('%s must be between 0.0 and 1.0', $name));
            }
            $value[$name] = $fraction;
        }

        return json_encode($value, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_PRESERVE_ZERO_FRACTION);
    }
}
