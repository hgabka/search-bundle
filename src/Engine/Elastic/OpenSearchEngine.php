<?php

namespace Hgabka\SearchBundle\Engine\Elastic;

use Hgabka\SearchBundle\Highlight\Highlighter;
use InvalidArgumentException;
use OpenSearch\Client;
use OpenSearch\Exception\BadRequestHttpException;

/**
 * Search in OpenSearch with its official client.
 */
final class OpenSearchEngine extends AbstractElasticEngine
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
        return 'opensearch';
    }

    /**
     * @throws BadRequestHttpException
     */
    protected function createIndex(string $index, array $definition): void
    {
        try {
            $this->client->indices()->create(['index' => $index, 'body' => $definition]);
        } catch (BadRequestHttpException $e) {
            if (!str_contains($e->getMessage(), 'resource_already_exists_exception')) {
                throw $e;
            }
        }
    }

    protected function deleteIndex(string $index): void
    {
        $this->client->indices()->delete(['index' => $index, 'ignore_unavailable' => true]);
    }

    protected function aliasExists(string $alias): bool
    {
        return $this->client->indices()->existsAlias(['name' => $alias]);
    }

    protected function aliasedIndexes(string $alias): array
    {
        return $this->aliasExists($alias) ? array_map(strval(...), array_keys((array) $this->client->indices()->getAlias(['name' => $alias]))) : [];
    }

    protected function updateAliases(array $actions): void
    {
        $this->client->indices()->updateAliases(['body' => ['actions' => $actions]]);
    }

    protected function bulk(array $lines, bool $requireAlias): array
    {
        return (array) $this->client->bulk(['body' => $lines, 'require_alias' => $requireAlias]);
    }

    protected function refresh(string $index): void
    {
        $this->client->indices()->refresh(['index' => $index, 'ignore_unavailable' => true, 'allow_no_indices' => true]);
    }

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

    protected function request(string $index, array $body): array
    {
        return (array) $this->client->search(['index' => $index, 'body' => $body, 'ignore_unavailable' => true, 'allow_no_indices' => true]);
    }
}
