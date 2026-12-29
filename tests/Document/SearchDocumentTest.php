<?php

namespace Hgabka\SearchBundle\Tests\Document;

use Hgabka\SearchBundle\Document\SearchDocument;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use const INF;

#[CoversClass(SearchDocument::class)]
final class SearchDocumentTest extends TestCase
{
    /**
     * @throws InvalidArgumentException
     */
    public function testEmptyAndRepeatedFacetValuesAreDropped(): void
    {
        $document = new SearchDocument('page:1:hu', 'page', 'hu', 'Title', facets: ['tag' => ['a', '', 'a', 'b'], 'empty' => ['']]);

        self::assertSame(['tag' => ['a', 'b']], $document->facets);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalidArguments(): iterable
    {
        yield 'empty id' => [['id' => '']];
        yield 'long id' => [['id' => str_repeat('a', 192)]];
        yield 'type' => [['type' => 'App\\Entity\\Page']];
        yield 'language' => [['lang' => '']];
        yield 'zero boost' => [['boost' => 0.0]];
        yield 'infinite boost' => [['boost' => INF]];
        yield 'facet name' => [['facets' => ['Bad name' => ['a']]]];
    }

    /**
     * @param array<string, mixed> $override
     *
     * @throws InvalidArgumentException
     */
    #[DataProvider('invalidArguments')]
    public function testInvalidValuesAreRefused(array $override): void
    {
        $this->expectException(InvalidArgumentException::class);

        new SearchDocument(...array_merge(['id' => 'page:1:hu', 'type' => 'page', 'lang' => 'hu', 'title' => 'Title'], $override));
    }
}
