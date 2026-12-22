<?php

namespace Hgabka\SearchBundle\Tests\Query;

use Hgabka\SearchBundle\Query\SearchQuery;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(SearchQuery::class)]
final class SearchQueryWordsTest extends TestCase
{
    /**
     * @param list<list<string>> $groups
     *
     * @throws InvalidArgumentException
     */
    #[TestWith(['Symfony 3', [['symfony'], ['3']]])]
    #[TestWith(['Symfony OR 3', [['symfony', '3']]])]
    #[TestWith(['a b|c VAGY d', [['a'], ['b', 'c', 'd']]])]
    #[TestWith(['or', [['or']]])]
    #[TestWith(['OR alma', [['or'], ['alma']]])]
    #[TestWith(['alma OR', [['alma'], ['or']]])]
    #[TestWith(['alma vagy körte', [['alma'], ['vagy'], ['körte']]])]
    #[TestWith([' | | ', []])]
    public function testGroups(string $term, array $groups): void
    {
        self::assertSame($groups, new SearchQuery($term)->wordGroups());
    }
}
