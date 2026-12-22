<?php

namespace Hgabka\SearchBundle\Taxonomy;

use Doctrine\ORM\EntityManagerInterface;
use Hgabka\SearchBundle\Frontend\FacetLabelResolverInterface;
use Hgabka\TaxonomyBundle\Entity\Term;
use Hgabka\TaxonomyBundle\Repository\TermRepository;

use function in_array;

/**
 * The titles of the terms whose slugs are the values (see TermFacetValueResolver).
 */
final readonly class TermFacetLabelResolver implements FacetLabelResolverInterface
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function labels(string $facet, ?string $taxonomy, array $values, string $lang): array
    {
        if (null === $taxonomy || [] === $values) {
            return [];
        }

        /** @var TermRepository $repository */
        $repository = $this->em->getRepository(Term::class);

        $labels = [];
        foreach ($repository->findByTaxonomy($taxonomy, $lang) as $term) {
            $slug = $term->getSlug($lang);
            $title = $term->getTitle($lang);
            if (null !== $slug && null !== $title && in_array($slug, $values, true)) {
                $labels[$slug] = $title;
            }
        }

        return $labels;
    }
}
