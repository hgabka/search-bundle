<?php

namespace Hgabka\SearchBundle\Engine\Elastic;

use Elastic\Elasticsearch\Client;
use Elastic\Elasticsearch\Exception\ClientResponseException;
use Elastic\Elasticsearch\Exception\MissingParameterException;
use Elastic\Elasticsearch\Exception\ServerResponseException;
use Elastic\Elasticsearch\Response\Elasticsearch;
use Elastic\Transport\Exception\NoNodeAvailableException;
use Hgabka\SearchBundle\Highlight\Highlighter;
use InvalidArgumentException;
use RuntimeException;

/**
 * Search in Elasticsearch 9 with its official client.
 */
final class ElasticsearchEngine extends AbstractElasticEngine
{
    /**
     * @throws InvalidArgumentException
     */
    public function __construct(private readonly Client $client, Highlighter $highlighter, string $prefix = 'hgabka_search')
    {
        parent::__construct($highlighter, $prefix);
    }

    public static function getName(): string
    {
        return 'elasticsearch';
    }

    /**
     * @throws ClientResponseException
     * @throws MissingParameterException
     * @throws NoNodeAvailableException
     * @throws ServerResponseException
     * @throws RuntimeException
     */
    protected function createIndex(string $index, array $definition): void
    {
        try {
            $this->client->indices()->create(['index' => $index, 'body' => $definition]);
        } catch (ClientResponseException $e) {
            if (!str_contains($e->getMessage(), 'resource_already_exists_exception')) {
                throw $e;
            }
        }
    }

    /**
     * @throws ClientResponseException
     * @throws MissingParameterException
     * @throws NoNodeAvailableException
     * @throws ServerResponseException
     */
    protected function deleteIndex(string $index): void
    {
        $this->client->indices()->delete(['index' => $index, 'ignore_unavailable' => true]);
    }

    /**
     * @throws ClientResponseException
     * @throws MissingParameterException
     * @throws NoNodeAvailableException
     * @throws ServerResponseException
     * @throws RuntimeException
     */
    protected function aliasExists(string $alias): bool
    {
        return $this->response($this->client->indices()->existsAlias(['name' => $alias]))->asBool();
    }

    /**
     * @throws ClientResponseException
     * @throws MissingParameterException
     * @throws NoNodeAvailableException
     * @throws ServerResponseException
     * @throws RuntimeException
     */
    protected function aliasedIndexes(string $alias): array
    {
        if (!$this->aliasExists($alias)) {
            return [];
        }

        return array_map(strval(...), array_keys($this->response($this->client->indices()->getAlias(['name' => $alias]))->asArray()));
    }

    /**
     * @throws ClientResponseException
     * @throws NoNodeAvailableException
     * @throws ServerResponseException
     */
    protected function updateAliases(array $actions): void
    {
        $this->client->indices()->updateAliases(['body' => ['actions' => $actions]]);
    }

    /**
     * @throws ClientResponseException
     * @throws NoNodeAvailableException
     * @throws ServerResponseException
     * @throws RuntimeException
     */
    protected function bulk(array $lines, bool $requireAlias): array
    {
        return $this->response($this->client->bulk(['body' => $lines, 'require_alias' => $requireAlias]))->asArray();
    }

    /**
     * @throws ClientResponseException
     * @throws NoNodeAvailableException
     * @throws ServerResponseException
     */
    protected function refresh(string $index): void
    {
        $this->client->indices()->refresh(['index' => $index, 'ignore_unavailable' => true, 'allow_no_indices' => true]);
    }

    /**
     * @throws ClientResponseException
     * @throws MissingParameterException
     * @throws NoNodeAvailableException
     * @throws ServerResponseException
     */
    protected function deleteByQuery(string $index, array $query): void
    {
        $this->client->deleteByQuery([
            'index' => $index,
            'body' => ['query' => $query],
            'refresh' => true,
            'conflicts' => 'proceed',
            'ignore_unavailable' => true,
            'allow_no_indices' => true,
        ]);
    }

    /**
     * @throws ClientResponseException
     * @throws NoNodeAvailableException
     * @throws ServerResponseException
     * @throws RuntimeException
     */
    protected function request(string $index, array $body): array
    {
        return $this->response($this->client->search(['index' => $index, 'body' => $body, 'ignore_unavailable' => true, 'allow_no_indices' => true]))->asArray();
    }

    /**
     * The client is synchronous here: it answers with a response, not with a promise.
     *
     * @throws RuntimeException
     */
    private function response(mixed $response): Elasticsearch
    {
        return $response instanceof Elasticsearch ? $response : throw new RuntimeException('The Elasticsearch client has to be synchronous.');
    }
}
