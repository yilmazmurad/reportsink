<?php

declare(strict_types=1);

namespace Yilmazmurad\ReportSink\Body;

use Yilmazmurad\ReportSink\Internal\Fields;

/**
 * Permissions Policy violation ("permissions-policy-violation" or
 * "potential-permissions-policy-violation").
 */
final readonly class PermissionsPolicyViolation implements ReportBody
{
    public function __construct(
        public ?string $featureId = null,
        public string $disposition = 'enforce',
        public ?string $message = null,
        public ?string $sourceFile = null,
        public ?int $lineNumber = null,
        public ?int $columnNumber = null,
    ) {
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $disposition = strtolower(Fields::string($data, 'disposition') ?? 'enforce');

        return new self(
            featureId: Fields::string($data, 'featureId'),
            disposition: 'report' === $disposition ? 'report' : 'enforce',
            message: Fields::string($data, 'message'),
            sourceFile: Fields::string($data, 'sourceFile'),
            lineNumber: Fields::int($data, 'lineNumber'),
            columnNumber: Fields::int($data, 'columnNumber'),
        );
    }

    public function toArray(): array
    {
        return array_filter([
            'featureId' => $this->featureId,
            'disposition' => $this->disposition,
            'message' => $this->message,
            'sourceFile' => $this->sourceFile,
            'lineNumber' => $this->lineNumber,
            'columnNumber' => $this->columnNumber,
        ], static fn (mixed $v): bool => null !== $v);
    }

    public function fingerprintParts(): array
    {
        return [$this->featureId, $this->disposition, $this->sourceFile, $this->lineNumber];
    }
}
