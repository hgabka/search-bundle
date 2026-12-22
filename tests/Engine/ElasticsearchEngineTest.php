<?php

namespace Hgabka\SearchBundle\Tests\Engine;

use Hgabka\SearchBundle\Engine\Elastic\AbstractElasticEngine;
use Hgabka\SearchBundle\Engine\Elastic\ElasticsearchClientFactory;
use Hgabka\SearchBundle\Engine\Elastic\ElasticsearchEngine;
use Hgabka\SearchBundle\Engine\SearchEngineInterface;
use Hgabka\SearchBundle\Highlight\Highlighter;
use Hgabka\SearchBundle\Tests\Contract\ElasticEngineTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use Throwable;

/**
 * Needs an Elasticsearch 9, the indexes "hg_search_test*" are removed:
 * SEARCH_TEST_ELASTICSEARCH_URL=http://localhost:9200
 */
#[CoversClass(AbstractElasticEngine::class)]
#[CoversClass(ElasticsearchEngine::class)]
final class ElasticsearchEngineTest extends ElasticEngineTestCase
{
    /**
     * @throws Throwable
     */
    protected function createEngine(): SearchEngineInterface
    {
        $url = getenv('SEARCH_TEST_ELASTICSEARCH_URL');
        if (false === $url || '' === $url) {
            self::markTestSkipped('SEARCH_TEST_ELASTICSEARCH_URL is not set.');
        }

        $engine = new ElasticsearchEngine(ElasticsearchClientFactory::create($url), new Highlighter(), 'hg_search_test');
        // without documents: every index is removed
        $engine->rebuild([]);

        return $engine;
    }
}
