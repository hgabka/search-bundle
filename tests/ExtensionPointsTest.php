<?php

namespace Hgabka\SearchBundle\Tests;

use Doctrine\DBAL\Connection;
use Hgabka\SearchBundle\Controller\SearchPageController;
use Hgabka\SearchBundle\Engine\SearchEngineInterface;
use Hgabka\SearchBundle\Event\SearchEvent;
use Hgabka\SearchBundle\Event\SearchLogEvent;
use Hgabka\SearchBundle\Event\SuggestEvent;
use Hgabka\SearchBundle\Frontend\SearchService;
use Hgabka\SearchBundle\Log\DatabaseSearchLogger;
use Hgabka\SearchBundle\Log\SearchLoggerInterface;
use Hgabka\SearchBundle\Query\SearchHit;
use Hgabka\SearchBundle\Query\SearchQuery;
use Hgabka\SearchBundle\Query\SearchResult;
use Hgabka\SearchBundle\Suggest\Suggestion;
use Hgabka\SearchBundle\Suggest\TitleSuggester;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\Request;

#[CoversClass(SearchService::class)]
#[CoversClass(TitleSuggester::class)]
#[CoversClass(SearchPageController::class)]
#[CoversClass(DatabaseSearchLogger::class)]
final class ExtensionPointsTest extends TestCase
{
    /**
     * @throws InvalidArgumentException
     */
    public function testAListenerChangesWhatIsSearchedButNotWhatTheResultShows(): void
    {
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(SearchEvent::class, static function (SearchEvent $event): void {
            $event->query = $event->query->withTerm($event->query->term . ' OR körte')->withFilter('tags', ['a']);
        });
        $engine = $this->createStub(SearchEngineInterface::class);
        $engine->method('search')->willReturnCallback(static function (SearchQuery $query): SearchResult {
            self::assertSame('alma OR körte', $query->term);
            self::assertSame(['tags' => ['a']], $query->filters);

            return new SearchResult($query, total: 3);
        });

        $result = new SearchService($engine, $dispatcher)->search('alma', 'hu');

        self::assertSame('alma', $result->query->term);
        self::assertSame([], $result->query->filters);
        self::assertSame(3, $result->total);
    }

    /**
     * @throws InvalidArgumentException
     */
    public function testSuggestionsAreTheTitlesOfTheHitsAndCanBeChanged(): void
    {
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(SuggestEvent::class, static function (SuggestEvent $event): void {
            $event->suggestions[] = new Suggestion('Extra');
        });
        $suggester = new TitleSuggester(new SearchService($this->engine()), $dispatcher);

        self::assertThat($suggester->suggest(' al ', 'hu', 5), self::equalTo([new Suggestion('Alma', '/alma'), new Suggestion('Extra')]));
        self::assertSame([], $suggester->suggest('a', 'hu', 5));
    }

    /**
     * @throws InvalidArgumentException
     * @throws BadRequestException
     */
    public function testTheSearchPageAnswersSuggestionsAsJson(): void
    {
        $search = new SearchService($this->engine());
        $controller = new SearchPageController($search, suggester: new TitleSuggester($search));

        $response = $controller->service(new Request(['suggest' => 'al']));

        self::assertNotNull($response);
        self::assertSame([['title' => 'Alma', 'url' => '/alma']], json_decode((string) $response->getContent(), true));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, int}>
     */
    public static function logged(): iterable
    {
        yield 'a search' => [['q' => 'alma'], 1];
        yield 'a further page' => [['q' => 'alma', 'page' => '2'], 0];
        yield 'no term' => [[], 0];
    }

    /**
     * @param array<string, mixed> $query
     *
     * @throws InvalidArgumentException
     * @throws BadRequestException
     */
    #[DataProvider('logged')]
    public function testOnlyATypedSearchIsLogged(array $query, int $times): void
    {
        $logger = $this->createMock(SearchLoggerInterface::class);
        $logger->expects(self::exactly($times))->method('log');

        new SearchPageController(new SearchService($this->engine()), searchLogger: $logger)->service(new Request($query));
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function terms(): iterable
    {
        yield 'a word' => ['Alma', 1];
        yield 'a year' => ['naptár 2026', 1];
        yield 'an e-mail address' => ['valaki@example.com', 0];
        yield 'a phone number' => ['+36 30 123 4567', 0];
    }

    #[DataProvider('terms')]
    public function testPersonalDataIsNotKept(string $term, int $writes): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::exactly($writes))->method('executeStatement');

        new DatabaseSearchLogger($connection)->log($term, 'hu', 1);
    }

    public function testAListenerMayLeaveATermOut(): void
    {
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(SearchLogEvent::class, static function (SearchLogEvent $event): void {
            $event->term = null;
        });
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::never())->method('executeStatement');

        new DatabaseSearchLogger($connection, $dispatcher)->log('alma', 'hu', 1);
    }

    private function engine(): SearchEngineInterface
    {
        $engine = $this->createStub(SearchEngineInterface::class);
        $engine->method('search')->willReturnCallback(static fn (SearchQuery $query): SearchResult => new SearchResult($query, [new SearchHit('page:1:hu', 'page', 'hu', 'Alma', '/alma')], 1));

        return $engine;
    }
}
