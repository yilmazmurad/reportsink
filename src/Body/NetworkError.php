<?php

declare(strict_types=1);

namespace Yilmazmurad\ReportSink\Body;

use Yilmazmurad\ReportSink\Internal\Fields;
use Yilmazmurad\ReportSink\UrlRedactor;

/**
 * Network Error Logging report ("network-error", W3C NEL). Keys arrive in snake_case.
 */
final readonly class NetworkError implements RedactableBody
{
    public function __construct(
        public string $type,
        public ?string $phase = null,
        public ?int $elapsedTime = null,
        public ?string $method = null,
        public ?string $protocol = null,
        public ?int $statusCode = null,
        public ?string $serverIp = null,
        public ?float $samplingFraction = null,
        public ?string $referrer = null,
    ) {
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            type: Fields::string($data, 'type') ?? 'unknown',
            phase: Fields::string($data, 'phase'),
            elapsedTime: Fields::int($data, 'elapsed_time'),
            method: Fields::string($data, 'method'),
            protocol: Fields::string($data, 'protocol'),
            statusCode: Fields::int($data, 'status_code'),
            serverIp: Fields::string($data, 'server_ip'),
            samplingFraction: Fields::float($data, 'sampling_fraction'),
            referrer: Fields::string($data, 'referrer'),
        );
    }

    /**
     * True for a successful request report (NEL "ok", sent only with success_fraction).
     */
    public function isSuccess(): bool
    {
        return 'ok' === $this->type;
    }

    /**
     * First segment of the error type: "dns", "tcp", "tls", "http", "abandoned", "unknown", "ok"….
     */
    public function category(): string
    {
        return explode('.', $this->type, 2)[0];
    }

    public function toArray(): array
    {
        return array_filter([
            'type' => $this->type,
            'phase' => $this->phase,
            'elapsedTime' => $this->elapsedTime,
            'method' => $this->method,
            'protocol' => $this->protocol,
            'statusCode' => $this->statusCode,
            'serverIp' => $this->serverIp,
            'samplingFraction' => $this->samplingFraction,
            'referrer' => $this->referrer,
        ], static fn (mixed $v): bool => null !== $v);
    }

    public function fingerprintParts(): array
    {
        return [$this->type, $this->phase, $this->method, $this->serverIp];
    }

    public function withRedactedUrls(): self
    {
        return new self(
            type: $this->type,
            phase: $this->phase,
            elapsedTime: $this->elapsedTime,
            method: $this->method,
            protocol: $this->protocol,
            statusCode: $this->statusCode,
            serverIp: $this->serverIp,
            samplingFraction: $this->samplingFraction,
            referrer: null === $this->referrer ? null : UrlRedactor::redact($this->referrer),
        );
    }
}
