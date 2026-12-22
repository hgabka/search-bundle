<?php

namespace Hgabka\SearchBundle\Tests\Engine;

use Hgabka\SearchBundle\Engine\Elastic\AbstractElasticEngine;
use Hgabka\SearchBundle\Engine\Elastic\OpenSearchClientFactory;
use Hgabka\SearchBundle\Engine\Elastic\OpenSearchEngine;
use Hgabka\SearchBundle\Engine\SearchEngineInterface;
use Hgabka\SearchBundle\Highlight\Highlighter;
use Hgabka\SearchBundle\Tests\Contract\ElasticEngineTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use Throwable;

/**
 * Needs an OpenSearch, the indexes "hg_search_test*" are removed:
 * SEARCH_TEST_OPENSEARCH_URL=http://localhost:9200
 */
#[CoversClass(AbstractElasticEngine::class)]
#[CoversClass(OpenSearchEngine::class)]
final class OpenSearchEngineTest extends ElasticEngineTestCase
{
    /**
     * @throws Throwable
     */
    protected function createEngine(): SearchEngineInterface
    {
        $url = getenv('SEARCH_TEST_OPENSEARCH_URL');
        if (false === $url || '' === $url) {
            self::markTestSkipped('SEARCH_TEST_OPENSEARCH_URL is not set.');
        }

        $engine = new OpenSearchEngine(OpenSearchClientFactory::create($url), new Highlighter(), 'hg_search_test');
        // without documents: every index is removed
        $engine->rebuild([]);

        return $engine;
    }
}
