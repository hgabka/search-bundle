<?php

namespace Hgabka\SearchBundle\Engine\Elastic;

use Elastic\Elasticsearch\Client;
use Elastic\Elasticsearch\ClientBuilder;
use Elastic\Elasticsearch\Exception\AuthenticationException;
use Elastic\Elasticsearch\Exception\ConfigException;
use InvalidArgumentException;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\Psr18Client;

/**
 * The client from a dsn like "https://user:password@localhost:9200" (it may come from an env variable),
 * or from a dsn and an API key.
 */
final readonly class ElasticsearchClientFactory
{
    /**
     * @throws AuthenticationException
     * @throws ConfigException
     * @throws InvalidArgumentException
     */
    public static function create(string $dsn, ?string $apiKey = null, int $timeout = 5): Client
    {
        $parts = parse_url($dsn);
        if (false === $parts || !isset($parts['scheme'], $parts['host'])) {
            // without the dsn: it may have a password
            throw new InvalidArgumentException('Invalid Elasticsearch dsn, e.g. "http://localhost:9200" is expected.');
        }

        $host = $parts['scheme'] . '://' . $parts['host'] . ':' . ($parts['port'] ?? 9200) . rtrim($parts['path'] ?? '', '/');
        $builder = ClientBuilder::create()
            ->setHosts([$host])
            ->setHttpClient(new Psr18Client(HttpClient::create(['timeout' => $timeout])))
        ;
        if (null !== $apiKey && '' !== $apiKey) {
            $builder->setApiKey($apiKey);
        } elseif (isset($parts['user'])) {
            $builder->setBasicAuthentication(rawurldecode($parts['user']), rawurldecode($parts['pass'] ?? ''));
        }

        return $builder->build();
    }
}
