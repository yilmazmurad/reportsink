<?php

declare(strict_types=1);

namespace Yilmazmurad\ReportSink\Body;

use Yilmazmurad\ReportSink\Internal\Fields;

/**
 * Use of a deprecated web platform feature ("deprecation").
 */
final readonly class Deprecation implements ReportBody
{
    public function __construct(
        public ?string $id = null,
        public ?string $message = null,
        public ?string $sourceFile = null,
        public ?int $lineNumber = null,
        public ?int $columnNumber = null,
        public ?\DateTimeImmutable $anticipatedRemoval = null,
    ) {
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: Fields::string($data, 'id'),
            message: Fields::string($data, 'message'),
            sourceFile: Fields::string($data, 'sourceFile'),
            lineNumber: Fields::int($data, 'lineNumber'),
            columnNumber: Fields::int($data, 'columnNumber'),
            anticipatedRemoval: Fields::date($data['anticipatedRemoval'] ?? null),
        );
    }

    public function toArray(): array
    {
        return array_filter([
            'id' => $this->id,
            'message' => $this->message,
            'sourceFile' => $this->sourceFile,
            'lineNumber' => $this->lineNumber,
            'columnNumber' => $this->columnNumber,
            'anticipatedRemoval' => $this->anticipatedRemoval?->format(\DATE_ATOM),
        ], static fn (mixed $v): bool => null !== $v);
    }

    public function fingerprintParts(): array
    {
        return [$this->id, $this->sourceFile, $this->lineNumber];
    }
}
