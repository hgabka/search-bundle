<?php

namespace Hgabka\SearchBundle\Engine\Solr;

use InvalidArgumentException;
use Solarium\Client;
use Solarium\Core\Client\Adapter\Curl;
use Symfony\Component\EventDispatcher\EventDispatcher;

use function sprintf;

/**
 * The client of one core from a dsn like "http://user:password@localhost:8983" (it may come from an env variable).
 */
final readonly class SolrClientFactory
{
    /**
     * @throws InvalidArgumentException
     */
    public static function create(string $dsn, string $core, int $timeout = 5): Client
    {
        $parts = parse_url($dsn);
        if (false === $parts || !isset($parts['scheme'], $parts['host'])) {
            // without the dsn: it may have a password
            throw new InvalidArgumentException('Invalid Solr dsn, e.g. "http://localhost:8983" is expected.');
        }
        if (1 !== preg_match('/^[A-Za-z0-9_.-]+$/', $core)) {
            throw new InvalidArgumentException(sprintf('Invalid Solr core "%s".', $core));
        }

        $endpoint = [
            'scheme' => $parts['scheme'],
            'host' => $parts['host'],
            'port' => $parts['port'] ?? ('https' === $parts['scheme'] ? 443 : 8983),
            // the client adds "solr" itself
            'path' => (string) preg_replace('#(/solr)?/*$#', '', $parts['path'] ?? ''),
            'core' => $core,
        ];
        if (isset($parts['user'])) {
            $endpoint['username'] = rawurldecode($parts['user']);
            $endpoint['password'] = rawurldecode($parts['pass'] ?? '');
        }

        return new Client(new Curl()->setTimeout($timeout), new EventDispatcher(), ['endpoint' => ['default' => $endpoint]]);
    }
}
