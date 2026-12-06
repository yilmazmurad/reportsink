<?php

declare(strict_types=1);

namespace Yilmazmurad\ReportSink\Exception;

/**
 * The request body is not a report payload this library understands (malformed JSON, wrong shape).
 */
class InvalidReport extends \RuntimeException implements ReportSinkException
{
}
