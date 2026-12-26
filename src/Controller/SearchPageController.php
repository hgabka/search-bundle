<?php

namespace Hgabka\SearchBundle\Controller;

use Hgabka\SearchBundle\Frontend\SearchFacets;
use Hgabka\SearchBundle\Frontend\SearchServiceInterface;
use Hgabka\SearchBundle\Log\SearchLoggerInterface;
use Hgabka\SearchBundle\Query\SearchResult;
use Hgabka\SearchBundle\Suggest\SuggesterInterface;
use Hgabka\SearchBundle\Suggest\Suggestion;
use InvalidArgumentException;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Throwable;

use function is_string;

/**
 * The action of the search pages (AbstractSearchPage): adds the result of "?q=...&page=..." and of the
 * chosen filters to the render context, the node bundle renders the view of the page. "?suggest=..." is
 * answered with the suggestions as JSON.
 *
 * A project may extend it (and return its own class from getControllerAction() of its search page).
 */
readonly class SearchPageController
{
    public function __construct(
        private SearchServiceInterface $search,
        private int $pageSize = 10,
        private ?LoggerInterface $logger = null,
        private SearchFacets $facets = new SearchFacets(),
        private ?SuggesterInterface $suggester = null,
        private int $suggestionLimit = 6,
        private ?SearchLoggerInterface $searchLogger = null,
    ) {
    }

    /**
     * @throws InvalidArgumentException when the configured page size is out of range
     * @throws BadRequestException
     */
    public function service(Request $request): ?JsonResponse
    {
        // all(): an array in the query string is not an error of the server
        $query = $request->query->all();
        if (isset($query['suggest'])) {
            return $this->suggestions(is_string($query['suggest']) ? $query['suggest'] : '', $request->getLocale());
        }

        $term = is_string($query['q'] ?? null) ? $query['q'] : '';
        $page = is_string($query['page'] ?? null) ? (int) $query['page'] : 1;

        $result = null;
        $groups = [];

        try {
            $result = $this->search->search($term, $request->getLocale(), $page, $this->pageSize, $this->facets->filters($query), $this->facets->names());
            $groups = '' === $result->query->term && [] === $result->query->filters ? [] : $this->facets->groups($result);
            $this->log($result);
        } catch (InvalidArgumentException $e) {
            throw $e;
        } catch (Throwable $e) {
            // e.g. the search server is down: the page still answers
            $this->logger?->error('The search failed.', ['exception' => $e]);
        }

        $context = (array) $request->attributes->get('_renderContext', []);
        $context['search_term'] = $result?->query->term ?? $term;
        $context['search_result'] = $result;
        $context['search_facets'] = $groups;
        $context['search_suggest'] = null !== $this->suggester && $this->suggestionLimit > 0;
        $request->attributes->set('_renderContext', $this->extendContext($context, $request));

        return null;
    }

    /**
     * For a subclass: more variables of the view, or other values of these.
     *
     * @param array<string, mixed> $context
     *
     * @return array<string, mixed>
     */
    protected function extendContext(array $context, Request $request): array
    {
        return $context;
    }

    /**
     * Only a search someone typed: not the further pages and not the choosing of filters.
     */
    protected function log(SearchResult $result): void
    {
        $query = $result->query;
        if ('' !== $query->term && 1 === $query->page && [] === $query->filters) {
            $this->searchLogger?->log($query->term, (string) $query->lang, $result->total);
        }
    }

    protected function suggestions(string $term, string $lang): JsonResponse
    {
        $suggestions = [];

        try {
            if ($this->suggestionLimit > 0) {
                $suggestions = $this->suggester?->suggest($term, $lang, $this->suggestionLimit) ?? [];
            }
        } catch (Throwable $e) {
            $this->logger?->error('The suggestions failed.', ['exception' => $e]);
        }

        return new JsonResponse(
            array_map(static fn (Suggestion $suggestion): array => ['title' => $suggestion->title, 'url' => $suggestion->url], $suggestions),
            headers: ['X-Robots-Tag' => 'noindex'],
        );
    }
}
