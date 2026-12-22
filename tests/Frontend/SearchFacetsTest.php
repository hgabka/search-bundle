<?php

namespace Hgabka\SearchBundle\Tests\Frontend;

use Hgabka\SearchBundle\Frontend\FacetLabelResolverInterface;
use Hgabka\SearchBundle\Frontend\FacetOption;
use Hgabka\SearchBundle\Frontend\SearchFacets;
use Hgabka\SearchBundle\Query\SearchQuery;
use Hgabka\SearchBundle\Query\SearchResult;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SearchFacets::class)]
final class SearchFacetsTest extends TestCase
{
    private const array CONFIG = ['tags' => ['label' => 'Tags', 'taxonomy' => 'tags'], 'year' => ['label' => null, 'taxonomy' => null]];

    public function testTheFiltersOfTheQueryString(): void
    {
        $facets = new SearchFacets(self::CONFIG);

        self::assertSame(['tags' => ['a', 'b']], $facets->filters(['tags' => ['a', 'a', '', ['x'], 'b'], 'year' => '2026', 'other' => ['z']]));
    }

    /**
     * @throws InvalidArgumentException
     */
    public function testTheGroupsHaveTheLabelsAndTheLinks(): void
    {
        $labels = new class implements FacetLabelResolverInterface {
            public function labels(string $facet, ?string $taxonomy, array $values, string $lang): array
            {
                return 'tags' === $taxonomy ? ['a' => 'Alma'] : [];
            }
        };
        $query = new SearchQuery('kert', lang: 'hu', filters: ['tags' => ['gone']], page: 3);
        $result = new SearchResult($query, facets: ['tags' => ['a' => 2], 'year' => [2026 => 1]]);

        $groups = new SearchFacets(self::CONFIG, [$labels])->groups($result);

        self::assertSame(['Tags', 'year'], [$groups[0]->label, $groups[1]->label]);
        self::assertSame(['Alma', 'gone'], array_map(static fn (FacetOption $o): string => $o->label, $groups[0]->options));
        self::assertSame(['q' => 'kert', 'tags' => ['gone', 'a']], $groups[0]->options[0]->params);
        // the chosen one without hits can be switched off
        self::assertTrue($groups[0]->options[1]->selected);
        self::assertSame(['q' => 'kert'], $groups[0]->options[1]->params);
        self::assertSame('2026', $groups[1]->options[0]->value);
    }
}
