<?php

namespace Hgabka\SearchBundle\Suggest;

use Hgabka\SearchBundle\Event\SuggestEvent;
use Hgabka\SearchBundle\Frontend\SearchServiceInterface;
use InvalidArgumentException;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * The titles of the first hits of the search itself, so it works with every engine and with the listeners of the search.
 */
readonly class TitleSuggester implements SuggesterInterface
{
    private const int MIN_LENGTH = 2;

    public function __construct(private SearchServiceInterface $search, private ?EventDispatcherInterface $dispatcher = null)
    {
    }

    /**
     * @throws InvalidArgumentException when the limit is out of range
     */
    public function suggest(string $term, string $lang, int $limit): array
    {
        $term = trim($term);
        if (mb_strlen($term) < self::MIN_LENGTH) {
            return [];
        }

        $suggestions = [];
        foreach ($this->search->search($term, $lang, 1, $limit)->hits as $hit) {
            $suggestions[] = new Suggestion($hit->title, $hit->url);
        }

        $event = new SuggestEvent($term, $lang, $suggestions);
        $this->dispatcher?->dispatch($event);

        return array_values($event->suggestions);
    }
}
