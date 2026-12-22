<?php

namespace Hgabka\SearchBundle\Tests\Engine;

use Solarium\Exception\OutOfBoundsException;
use Hgabka\SearchBundle\Engine\Solr\SolrClientFactory;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Solarium\Exception\UnexpectedValueException;

#[CoversClass(SolrClientFactory::class)]
final class SolrClientFactoryTest extends TestCase
{
    /**
     * @throws InvalidArgumentException
     * @throws UnexpectedValueException
     * @throws OutOfBoundsException
     */
    #[TestWith(['http://localhost', 'http://localhost:8983/solr/c/'])]
    #[TestWith(['http://solr:1234/solr/', 'http://solr:1234/solr/c/'])]
    #[TestWith(['https://example.com/search', 'https://example.com:443/search/solr/c/'])]
    public function testDsn(string $dsn, string $uri): void
    {
        self::assertSame($uri, SolrClientFactory::create($dsn, 'c')->getEndpoint()->getCoreBaseUri());
    }

    /**
     * @throws InvalidArgumentException
     */
    #[TestWith(['localhost:8983', 'c'])]
    #[TestWith(['http://localhost', '../admin'])]
    public function testInvalid(string $dsn, string $core): void
    {
        $this->expectException(InvalidArgumentException::class);

        SolrClientFactory::create($dsn, $core);
    }
}
