<?php

declare(strict_types=1);

namespace Yilmazmurad\ReportSink\Body;

/**
 * Body of a report type this library has no dedicated class for. The decoded data is kept as is.
 */
final readonly class GenericBody implements ReportBody
{
    /**
     * @param array<array-key, mixed> $data
     */
    public function __construct(public array $data = [])
    {
    }

    public function toArray(): array
    {
        return $this->data;
    }

    public function fingerprintParts(): array
    {
        $json = json_encode($this->data, \JSON_UNESCAPED_SLASHES | \JSON_PARTIAL_OUTPUT_ON_ERROR | \JSON_INVALID_UTF8_SUBSTITUTE);

        return [false === $json ? null : $json];
    }
}
