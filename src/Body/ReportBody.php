<?php

declare(strict_types=1);

namespace Yilmazmurad\ReportSink\Body;

/**
 * Typed body of a report.
 */
interface ReportBody
{
    /**
     * Normalised (camelCase, null-free) representation, suitable for logging or storage.
     *
     * @return array<array-key, mixed>
     */
    public function toArray(): array;

    /**
     * Stable values that identify "the same problem" for grouping and deduplication.
     *
     * @return list<scalar|null>
     */
    public function fingerprintParts(): array;
}
