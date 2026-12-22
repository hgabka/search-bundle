<?php

namespace Hgabka\SearchBundle\Engine\Elastic;

use InvalidArgumentException;
use OpenSearch\Client;
use OpenSearch\SymfonyClientFactory;

/**
 * The client from a dsn like "https://user:password@localhost:9200" (it may come from an env variable).
 */
final readonly class OpenSearchClientFactory
{
    /**
     * @throws InvalidArgumentException
     */
    public static function create(string $dsn, int $timeout = 5): Client
    {
        $parts = parse_url($dsn);
        if (false === $parts || !isset($parts['scheme'], $parts['host'])) {
            // without the dsn: it may have a password
            throw new InvalidArgumentException('Invalid OpenSearch dsn, e.g. "http://localhost:9200" is expected.');
        }

        $options = [
            'base_uri' => $parts['scheme'] . '://' . $parts['host'] . ':' . ($parts['port'] ?? 9200) . rtrim($parts['path'] ?? '', '/'),
            'timeout' => $timeout,
        ];
        if (isset($parts['user'])) {
            $options['auth_basic'] = [rawurldecode($parts['user']), rawurldecode($parts['pass'] ?? '')];
        }

        return new SymfonyClientFactory()->create($options);
    }
}
