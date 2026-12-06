<?php

declare(strict_types=1);

namespace Yilmazmurad\ReportSink;

use Yilmazmurad\ReportSink\Exception\InvalidReport;
use Yilmazmurad\ReportSink\Exception\ReportTooLarge;
use Yilmazmurad\ReportSink\Exception\UnsupportedMediaType;

/**
 * Framework-agnostic report endpoint: answers the CORS preflight browsers send before delivering
 * "application/reports+json", maps failures to the right status codes and filters noise.
 */
final readonly class ReportReceiver
{
    public function __construct(
        private ReportParser $parser = new ReportParser(),
        private ?ReportFilter $filter = null,
        private string $allowOrigin = '*',
    ) {
    }

    public function handle(string $method, ?string $contentType, string $body, ?string $userAgent = null): Receipt
    {
        $method = strtoupper($method);
        $cors = ['Access-Control-Allow-Origin' => $this->allowOrigin];
        if ('OPTIONS' === $method) {
            return new Receipt(204, $cors + [
                'Access-Control-Allow-Methods' => 'POST, OPTIONS',
                'Access-Control-Allow-Headers' => 'Content-Type',
                'Access-Control-Max-Age' => '86400',
            ]);
        }
        if ('POST' !== $method) {
            return new Receipt(405, $cors + ['Allow' => 'POST, OPTIONS'], errors: ['Method not allowed']);
        }

        try {
            $result = $this->parser->parse($body, $contentType, $userAgent);
        } catch (ReportTooLarge $e) {
            return new Receipt(413, $cors, errors: [$e->getMessage()]);
        } catch (UnsupportedMediaType $e) {
            return new Receipt(415, $cors, errors: [$e->getMessage()]);
        } catch (InvalidReport $e) {
            return new Receipt(400, $cors, errors: [$e->getMessage()]);
        }

        $accepted = null === $this->filter ? $result->reports : $this->filter->filter($result->reports);

        return new Receipt(204, $cors, $accepted, \count($result->reports) - \count($accepted), $result->errors);
    }
}
