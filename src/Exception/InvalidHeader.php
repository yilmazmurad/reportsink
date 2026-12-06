<?php

declare(strict_types=1);

namespace Yilmazmurad\ReportSink\Exception;

/**
 * A header value could not be built or parsed.
 */
final class InvalidHeader extends \InvalidArgumentException implements ReportSinkException
{
}
