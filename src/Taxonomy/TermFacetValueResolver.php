<?php

namespace Hgabka\SearchBundle\Taxonomy;

use Hgabka\SearchBundle\Extraction\FacetValueResolverInterface;
use Hgabka\TaxonomyBundle\Entity\Term;

/**
 * A term is its slug in the language of the document. An offline one (or under an offline one) is not
 * there, as everywhere in the taxonomy bundle.
 */
final readonly class TermFacetValueResolver implements FacetValueResolverInterface
{
    public function supports(object $value): bool
    {
        return $value instanceof Term;
    }

    public function resolve(object $value, string $lang): ?string
    {
        if (!$value instanceof Term) {
            return null;
        }

        // the hidden root of the taxonomy does not count
        for ($term = $value; null !== $term->getParent(); $term = $term->getParent()) {
            if (!$term->isOnline()) {
                return null;
            }
        }

        return $value->getSlug($lang);
    }
}
