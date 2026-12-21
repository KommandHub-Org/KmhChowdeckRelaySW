<?php

declare(strict_types=1);

namespace Kommandhub\ChowdeckRelaySW\Client\Http;

use Kommandhub\ChowdeckRelaySW\Exception\ChowdeckApiException;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Transport for the Chowdeck API. Chowdeck only uses GET and POST for the
 * calls this plugin makes.
 */
interface HttpClientInterface
{
    /**
     * Checkout waits on fee calls, so they must give up quickly (spec §13.2).
     */
    public const TIMEOUT = 3;

    /**
     * Chowdeck takes 3 to 20 seconds to create or cancel a delivery (measured
     * 21 Dec 2026). Giving up earlier leaves a paid rider the shop does not
     * know about.
     */
    public const TIMEOUT_RIDER = 30;

    /**
     * Looking a delivery up takes 2 to 3 seconds. Together with TIMEOUT_RIDER
     * this stays under the 60 seconds most web servers allow a request.
     */
    public const TIMEOUT_LOOKUP = 15;

    /**
     * @param array<string, mixed> $queryParams
     *
     * @throws ChowdeckApiException when no API key is configured
     */
    public function get(string $endpoint, array $queryParams = [], ?string $salesChannelId = null, int $timeout = self::TIMEOUT): ResponseInterface;

    /**
     * @param array<string, mixed> $payload
     *
     * @throws ChowdeckApiException when no API key is configured
     */
    public function post(string $endpoint, array $payload = [], ?string $salesChannelId = null, int $timeout = self::TIMEOUT): ResponseInterface;
}
