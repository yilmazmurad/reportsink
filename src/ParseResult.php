<?php

declare(strict_types=1);

namespace Yilmazmurad\ReportSink;

/**
 * Reports decoded from one request body, plus per-entry problems that did not abort parsing.
 *
 * @implements \IteratorAggregate<int, Report>
 */
final readonly class ParseResult implements \Countable, \IteratorAggregate
{
    /**
     * @param list<Report> $reports
     * @param list<string> $errors
     */
    public function __construct(
        public array $reports = [],
        public array $errors = [],
    ) {
    }

    /**
     * @return list<Report>
     */
    public function ofType(string $type): array
    {
        return array_values(array_filter($this->reports, static fn (Report $r): bool => $r->type === $type));
    }

    public function count(): int
    {
        return \count($this->reports);
    }

    /**
     * @return \ArrayIterator<int, Report>
     */
    public function getIterator(): \ArrayIterator
    {
        return new \ArrayIterator($this->reports);
    }
}
