<?php

declare(strict_types=1);

namespace Yilmazmurad\ReportSink\Exception;

/**
 * The request body is larger than the configured limit (maps to HTTP 413).
 */
final class ReportTooLarge extends InvalidReport
{
}
