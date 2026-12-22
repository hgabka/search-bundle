<?php

namespace Hgabka\SearchBundle\Tests\Template;

use InvalidArgumentException;
use Twig\Error\SyntaxError;
use Twig\Error\RuntimeError;
use Twig\Error\LoaderError;
use Hgabka\SearchBundle\Query\SearchHit;
use Hgabka\SearchBundle\Query\SearchQuery;
use Hgabka\SearchBundle\Query\SearchResult;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;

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
     * @param array<string, mixed> $context
     *
     * @throws LoaderError
     * @throws RuntimeError
     * @throws SyntaxError
     */
    private function render(array $context): string
    {
        $twig = new Environment(new FilesystemLoader(__DIR__ . '/../../templates'), ['strict_variables' => true]);
        $twig->addFilter(new TwigFilter('trans', static fn (string $id): string => $id));

        return $twig->render('search/_results.html.twig', $context);
    }
}
