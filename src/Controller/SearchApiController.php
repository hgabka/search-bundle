<?php

namespace Hgabka\SearchBundle\Controller;

use DateTimeInterface;
use Hgabka\SearchBundle\Frontend\FacetGroup;
use Hgabka\SearchBundle\Frontend\FacetOption;
use Hgabka\SearchBundle\Frontend\SearchFacets;
use Hgabka\SearchBundle\Frontend\SearchServiceInterface;
use Hgabka\SearchBundle\Log\SearchLoggerInterface;
use Hgabka\SearchBundle\Query\SearchHit;
use Hgabka\SearchBundle\Suggest\SuggesterInterface;
use Hgabka\SearchBundle\Suggest\Suggestion;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use InvalidArgumentException;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\EventListener\AbstractSessionListener;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Throwable;

/**
 * Read-only JSON API of the search (for headless frontends), like the search page.
 *
 * Opt-in: import "@HgabkaSearchBundle/config/routing_api.yaml" with the prefix you want (e.g. /api/v1).
 */
#[AsController]
readonly class SearchApiController
{
    private const int CACHE_MAX_AGE = 60;

    private const int MAX_LIMIT = 50;

    public function __construct(
        private SearchServiceInterface $search,
        private ?HgabkaUtils $utils = null,
        private SearchFacets $facets = new SearchFacets(),
        private ?SuggesterInterface $suggester = null,
        private int $pageSize = 10,
        private int $suggestionLimit = 6,
        private ?SearchLoggerInterface $searchLogger = null,
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * {term, locale, page, pages, total, suggestion, hits, facets}. Query: "q", "page", "limit" (1-50), and one array for
     * every facet of the search (e.g. "tag[]=php"). The highlights are HTML with <mark> elements.
     *
     * @throws NotFoundHttpException
     * @throws ServiceUnavailableHttpException
     * @throws InvalidArgumentException
     */
    #[Route('/search/{locale}', name: 'hgabka_search_api_search', options: ['i18n' => false], defaults: ['_format' => 'json'], methods: ['GET'])]
    public function search(Request $request, string $locale): JsonResponse
    {
        $this->assertLocale($request, $locale);

        // all(): an array where a text belongs is not an error of the server
        $query = $request->query->all();
        $term = is_string($query['q'] ?? null) ? $query['q'] : '';
        $page = is_string($query['page'] ?? null) ? (int) $query['page'] : 1;
        $limit = is_string($query['limit'] ?? null) ? max(1, min((int) $query['limit'], self::MAX_LIMIT)) : $this->pageSize;

        try {
            $result = $this->search->search($term, $locale, $page, $limit, $this->facets->filters($query), $this->facets->names());
            $groups = '' === $result->query->term && [] === $result->query->filters ? [] : $this->facets->groups($result);
            if ('' !== $result->query->term && 1 === $result->query->page && [] === $result->query->filters) {
                $this->searchLogger?->log($result->query->term, $locale, $result->total);
            }
        } catch (Throwable $e) {
            // e.g. the search server is down
            $this->logger?->error('The search failed.', ['exception' => $e]);

            throw new ServiceUnavailableHttpException(null, 'The search is not available', $e);
        }

        return $this->respond($request, [
            'term' => $result->query->term,
            'locale' => $locale,
            'page' => $result->query->page,
            'pages' => $result->pageCount(),
            'total' => $result->total,
            'suggestion' => $result->suggestion,
            'hits' => array_map(static fn (SearchHit $hit): array => [
                'id' => $hit->id,
                'type' => $hit->type,
                'title' => $hit->title,
                'url' => $hit->url,
                'date' => $hit->date?->format(DateTimeInterface::ATOM),
                'titleHighlight' => $hit->titleHighlight,
                'textHighlight' => $hit->textHighlight,
            ], $result->hits),
            'facets' => array_map(static fn (FacetGroup $group): array => [
                'name' => $group->name,
                'label' => $group->label,
                'options' => array_map(static fn (FacetOption $option): array => [
                    'value' => $option->value,
                    'label' => $option->label,
                    'count' => $option->count,
                    'selected' => $option->selected,
                ], $group->options),
            ], $groups),
        ]);
    }

    /**
     * The suggestions for what is being typed: {term, suggestions: [{title, url}]}. Query: "q".
     *
     * @throws NotFoundHttpException
     * @throws InvalidArgumentException
     */
    #[Route('/search/{locale}/suggest', name: 'hgabka_search_api_suggest', options: ['i18n' => false], defaults: ['_format' => 'json'], methods: ['GET'])]
    public function suggest(Request $request, string $locale): JsonResponse
    {
        $this->assertLocale($request, $locale);

        $query = $request->query->all();
        $term = is_string($query['q'] ?? null) ? $query['q'] : '';
        $suggestions = [];

        try {
            if ($this->suggestionLimit > 0) {
                $suggestions = $this->suggester?->suggest($term, $locale, $this->suggestionLimit) ?? [];
            }
        } catch (Throwable $e) {
            $this->logger?->error('The suggestions failed.', ['exception' => $e]);
        }

        return $this->respond($request, [
            'term' => $term,
            'suggestions' => array_map(static fn (Suggestion $suggestion): array => ['title' => $suggestion->title, 'url' => $suggestion->url], $suggestions),
        ]);
    }

    /**
     * @throws NotFoundHttpException
     */
    private function assertLocale(Request $request, string $locale): void
    {
        // without the utils bundle there is no list of languages: only the form of the code is checked
        $valid = null === $this->utils ? 1 === preg_match('/^[a-z]{2}(_[A-Z]{2})?$/', $locale) : in_array($locale, $this->utils->getAvailableLocales(), true);
        if (!$valid) {
            throw new NotFoundHttpException('Locale not enabled: ' . $locale);
        }

        $request->setLocale($locale);
    }

    /**
     * Same for everybody and never part of a session: cacheable, validated by the ETag.
     *
     * @param array<string, mixed> $data
     *
     * @throws InvalidArgumentException
     */
    private function respond(Request $request, array $data): JsonResponse
    {
        $response = new JsonResponse($data);
        $response->headers->set(AbstractSessionListener::NO_AUTO_CACHE_CONTROL_HEADER, 'true');
        $response->setPublic();
        $response->setMaxAge(self::CACHE_MAX_AGE);
        $response->setEtag(md5((string) $response->getContent()));
        $response->isNotModified($request);

        return $response;
    }
}
