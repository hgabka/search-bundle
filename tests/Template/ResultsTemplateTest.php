<?php

namespace Hgabka\SearchBundle\Tests\Template;

use Hgabka\SearchBundle\Frontend\FacetGroup;
use Hgabka\SearchBundle\Frontend\FacetOption;
use Hgabka\SearchBundle\Query\SearchHit;
use Hgabka\SearchBundle\Query\SearchQuery;
use Hgabka\SearchBundle\Query\SearchResult;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Error\LoaderError;
use Twig\Error\RuntimeError;
use Twig\Error\SyntaxError;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;

/**
 * @coversNothing
 */
class ResultsTemplateTest extends TestCase
{
    /**
     * @throws InvalidArgumentException
     * @throws LoaderError
     * @throws RuntimeError
     * @throws SyntaxError
     */
    public function testHitsAndPagerEscapeWhatTheVisitorTyped(): void
    {
        $hit = new SearchHit('page:1:hu', 'page', 'hu', 'A <b>', '/a', titleHighlight: null, textHighlight: 'x <mark>alma</mark>');
        $result = new SearchResult(new SearchQuery('<script>', page: 2, limit: 1), [$hit], 3);

        $html = $this->render(['search_term' => '<script>', 'search_result' => $result]);

        self::assertStringNotContainsString('<script>', $html);
        self::assertStringContainsString('A &lt;b&gt;', $html);
        self::assertStringContainsString('x <mark>alma</mark>', $html);
        self::assertStringContainsString('href="?q=%3Cscript%3E&amp;page=1"', $html);
        self::assertStringContainsString('href="?q=%3Cscript%3E&amp;page=3"', $html);
    }

    /**
     * @throws InvalidArgumentException
     * @throws LoaderError
     * @throws RuntimeError
     * @throws SyntaxError
     */
    public function testMessageWithoutHitsAndAfterAFailure(): void
    {
        $empty = new SearchResult(new SearchQuery('alma'));

        self::assertStringContainsString('search.nothing', $this->render(['search_term' => 'alma', 'search_result' => $empty]));
        self::assertStringContainsString('search.failed', $this->render(['search_term' => 'alma', 'search_result' => null]));
        self::assertSame('', trim($this->render(['search_term' => '', 'search_result' => new SearchResult(new SearchQuery(''))])));
    }

    /**
     * @throws InvalidArgumentException
     * @throws LoaderError
     * @throws RuntimeError
     * @throws SyntaxError
     */
    public function testTheFiltersAreLinksAndThePagerKeepsThem(): void
    {
        $result = new SearchResult(new SearchQuery('', filters: ['tags' => ['a']], limit: 1), [new SearchHit('page:1:hu', 'page', 'hu', 'A', '/a')], 2);
        $groups = [new FacetGroup('tags', 'Tags', [new FacetOption('a', '<Alma>', 2, true, [])])];

        $html = $this->render(['search_term' => '', 'search_result' => $result, 'search_facets' => $groups]);

        self::assertStringContainsString('&lt;Alma&gt;', $html);
        self::assertStringContainsString('hg-search-facets__option--selected', $html);
        self::assertStringContainsString('href="?tags%5B0%5D=a&amp;page=2"', $html);
        self::assertStringContainsString('search.clear', $html);
    }

    /**
     * @param array<string, mixed> $context
     *
     * @throws LoaderError
     * @throws RuntimeError
     * @throws SyntaxError
     */
    private function render(array $context): string
    {
        $loader = new FilesystemLoader(__DIR__ . '/../../templates');
        $loader->addPath(__DIR__ . '/../../templates', 'HgabkaSearch');
        $twig = new Environment($loader, ['strict_variables' => true]);
        $twig->addFilter(new TwigFilter('trans', static fn (string $id): string => $id));

        return $twig->render('search/_results.html.twig', $context);
    }
}
