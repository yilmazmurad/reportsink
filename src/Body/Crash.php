<?php

declare(strict_types=1);

namespace Yilmazmurad\ReportSink\Body;

use Yilmazmurad\ReportSink\Internal\Fields;

/**
 * The page's renderer crashed ("crash"). Browsers may add extra members; they are kept in $extra.
 */
final readonly class Crash implements ReportBody
{
    /**
     * @param array<array-key, mixed> $extra
     */
    public function __construct(
        public ?string $reason = null,
        public array $extra = [],
    ) {
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $extra = $data;
        unset($extra['reason']);

        return new self(Fields::string($data, 'reason'), $extra);
    }

    public function isOutOfMemory(): bool
    {
        return 'oom' === $this->reason;
    }

    public function isUnresponsive(): bool
    {
        return 'unresponsive' === $this->reason;
    }

    public function toArray(): array
    {
        return null === $this->reason ? $this->extra : ['reason' => $this->reason] + $this->extra;
    }

    public function fingerprintParts(): array
    {
        return [$this->reason];
    }
}
