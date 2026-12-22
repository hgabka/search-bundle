<?php

namespace Hgabka\SearchBundle\Source;

use Hgabka\SearchBundle\Document\SearchDocument;

/**
 * Something that has documents for the index; a full rebuild asks every source. With autoconfiguration it
 * only has to be a service.
 */
interface SearchSourceInterface
{
    public function getName(): string;

    /**
     * The types of its documents: they are cleared before a rebuild.
     *
     * @return list<string>
     */
    public function getTypes(): array;

    /**
     * @param null|string $lang only this language; null: every language
     *
     * @return iterable<SearchDocument>
     */
    public function getDocuments(?string $lang = null): iterable;
}
