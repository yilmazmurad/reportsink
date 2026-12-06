<?php

declare(strict_types=1);

namespace Yilmazmurad\ReportSink;

/**
 * Outcome of handling a report delivery request: the HTTP response to send and the accepted reports.
 */
final readonly class Receipt
{
    /**
     * @param array<string, string> $headers  response headers to send
     * @param list<Report>          $reports  reports that passed parsing and filtering
     * @param int                   $rejected number of parsed reports dropped by the filter
     * @param list<string>          $errors   parse problems (request-level or per entry)
     */
    public function __construct(
        public int $status,
        public array $headers = [],
        public array $reports = [],
        public int $rejected = 0,
        public array $errors = [],
    ) {
    }

    public function isSuccessful(): bool
    {
        return $this->status >= 200 && $this->status < 300;
    }

    /**
     * Sends the status code and headers using PHP's SAPI functions (no body is needed).
     */
    public function emit(): void
    {
        http_response_code($this->status);
        foreach ($this->headers as $name => $value) {
            header($name.': '.$value);
        }
    }
}
