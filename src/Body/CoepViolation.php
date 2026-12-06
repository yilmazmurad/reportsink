<?php

declare(strict_types=1);

namespace Yilmazmurad\ReportSink\Body;

use Yilmazmurad\ReportSink\Internal\Fields;
use Yilmazmurad\ReportSink\UrlRedactor;

/**
 * Cross-Origin-Embedder-Policy violation ("coep").
 */
final readonly class CoepViolation implements RedactableBody
{
    public function __construct(
        public ?string $type = null,
        public ?string $blockedUrl = null,
        public ?string $destination = null,
        public string $disposition = 'enforce',
    ) {
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $disposition = strtolower(Fields::string($data, 'disposition') ?? 'enforce');

        return new self(
            type: Fields::string($data, 'type'),
            blockedUrl: Fields::string($data, 'blockedURL', 'blockedUrl'),
            destination: Fields::string($data, 'destination'),
            disposition: 'reporting' === $disposition || 'report' === $disposition ? 'report' : 'enforce',
        );
    }

    public function toArray(): array
    {
        return array_filter([
            'type' => $this->type,
            'blockedUrl' => $this->blockedUrl,
            'destination' => $this->destination,
            'disposition' => $this->disposition,
        ], static fn (mixed $v): bool => null !== $v);
    }

    public function fingerprintParts(): array
    {
        return [$this->type, null === $this->blockedUrl ? null : UrlRedactor::redact($this->blockedUrl), $this->destination];
    }

    public function withRedactedUrls(): self
    {
        return new self(
            $this->type,
            null === $this->blockedUrl ? null : UrlRedactor::redact($this->blockedUrl),
            $this->destination,
            $this->disposition,
        );
    }
}
