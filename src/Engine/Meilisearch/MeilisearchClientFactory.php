<?php

namespace Hgabka\SearchBundle\Engine\Meilisearch;

use InvalidArgumentException;
use Meilisearch\Client;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\Psr18Client;

/**
 * The client from the url and the key (both may come from env variables).
 */
final readonly class MeilisearchClientFactory
{
    /**
     * @throws InvalidArgumentException
     */
    public static function create(string $dsn, ?string $apiKey = null, int $timeout = 5): Client
    {
        if (1 !== preg_match('~^https?://[^/]~', $dsn)) {
            throw new InvalidArgumentException('Invalid Meilisearch dsn, e.g. "http://localhost:7700" is expected.');
        }

        return new Client($dsn, '' === $apiKey ? null : $apiKey, new Psr18Client(HttpClient::create(['timeout' => $timeout])));
    }
}
