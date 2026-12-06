<?php

declare(strict_types=1);

namespace Yilmazmurad\ReportSink\Exception;

/**
 * The Content-Type is not a report media type (maps to HTTP 415).
 */
final class UnsupportedMediaType extends InvalidReport
{
}
