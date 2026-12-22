<?php

namespace Hgabka\SearchBundle\Controller;

use Hgabka\SearchBundle\Frontend\SearchService;
use InvalidArgumentException;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\Request;
use Throwable;

use function is_string;

/**
 * The action of the search pages (AbstractSearchPage): adds the result of "?q=...&page=..."
 * to the render context, the node bundle renders the view of the page.
 */
final readonly class SearchPageController
{
    public function __construct(
        private SearchService $search,
        private int $pageSize = 10,
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * @throws InvalidArgumentException when the configured page size is out of range
     * @throws BadRequestException
     */
    public function service(Request $request): void
    {
        // all(): an array in the query string is not an error of the server
        $query = $request->query->all();
        $term = is_string($query['q'] ?? null) ? $query['q'] : '';
        $page = is_string($query['page'] ?? null) ? (int) $query['page'] : 1;

        $result = null;

        try {
            $result = $this->search->search($term, $request->getLocale(), $page, $this->pageSize);
        } catch (InvalidArgumentException $e) {
            throw $e;
        } catch (Throwable $e) {
            // e.g. the search server is down: the page still answers
            $this->logger?->error('The search failed.', ['exception' => $e]);
        }

        $context = (array) $request->attributes->get('_renderContext', []);
        $context['search_term'] = $result?->query->term ?? $term;
        $context['search_result'] = $result;
        $request->attributes->set('_renderContext', $context);
    }
}
