<?php

namespace Hgabka\SearchBundle\Api;

use Hgabka\NodeBundle\Api\OpenApi\OpenApiProviderInterface;

/**
 * The endpoints of the search bundle in the OpenAPI description of the node bundle.
 */
final readonly class SearchApiDescription implements OpenApiProviderInterface
{
    private const array STRING = ['type' => 'string'];

    private const array INTEGER = ['type' => 'integer'];

    private const array BOOLEAN = ['type' => 'boolean'];

    private const array NULLABLE_STRING = ['type' => ['string', 'null']];

    public function getOperations(): array
    {
        return [
            'hgabka_search_api_search' => $this->operation('Search', 'SearchResult', [
                ['name' => 'locale', 'schema' => self::STRING],
                ['name' => 'q', 'schema' => self::STRING],
                ['name' => 'page', 'schema' => ['type' => 'integer', 'minimum' => 1, 'default' => 1]],
                ['name' => 'limit', 'schema' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50]],
            ]),
            'hgabka_search_api_suggest' => $this->operation('Suggestions for what is being typed', 'Suggestions', [['name' => 'locale', 'schema' => self::STRING], ['name' => 'q', 'schema' => self::STRING]]),
        ];
    }

    public function getSchemas(): array
    {
        return [
            'SearchResult' => $this->object([
                'term' => self::STRING,
                'locale' => self::STRING,
                'page' => self::INTEGER,
                'pages' => self::INTEGER,
                'total' => self::INTEGER,
                'suggestion' => self::NULLABLE_STRING,
                'hits' => $this->listOf($this->object(['id' => self::STRING, 'type' => self::STRING, 'title' => self::STRING, 'url' => self::NULLABLE_STRING, 'date' => self::NULLABLE_STRING, 'titleHighlight' => self::NULLABLE_STRING, 'textHighlight' => self::NULLABLE_STRING])),
                'facets' => $this->listOf($this->object(['name' => self::STRING, 'label' => self::STRING, 'options' => $this->listOf($this->object(['value' => self::STRING, 'label' => self::STRING, 'count' => self::INTEGER, 'selected' => self::BOOLEAN]))])),
            ]),
            'Suggestions' => $this->object(['term' => self::STRING, 'suggestions' => $this->listOf($this->object(['title' => self::STRING, 'url' => self::NULLABLE_STRING]))]),
        ];
    }

    /**
     * @param list<array<string, mixed>> $parameters
     *
     * @return array<string, mixed>
     */
    private function operation(string $summary, string $schema, array $parameters = []): array
    {
        return [
            'summary' => $summary,
            'tags' => ['search'],
            'parameters' => $parameters,
            'responses' => ['200' => ['description' => 'OK', 'content' => ['application/json' => ['schema' => $this->ref($schema)]]]],
        ];
    }

    /**
     * @param array<string, mixed> $properties
     * @param list<string>         $optional
     *
     * @return array<string, mixed>
     */
    private function object(array $properties, array $optional = []): array
    {
        return ['type' => 'object', 'required' => array_values(array_diff(array_keys($properties), $optional)), 'properties' => $properties];
    }

    /**
     * @param array<string, mixed> $items
     *
     * @return array<string, mixed>
     */
    private function listOf(array $items): array
    {
        return ['type' => 'array', 'items' => $items];
    }

    /**
     * @return array{'$ref': string}
     */
    private function ref(string $schema): array
    {
        return ['$ref' => '#/components/schemas/' . $schema];
    }
}
