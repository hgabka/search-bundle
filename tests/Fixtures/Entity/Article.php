<?php

namespace Hgabka\SearchBundle\Tests\Fixtures\Entity;

use Doctrine\ORM\Mapping as ORM;
use Hgabka\SearchBundle\Attribute\Searchable;
use Hgabka\SearchBundle\Attribute\SearchFacet;
use Hgabka\SearchBundle\Attribute\SearchWeight;
use Hgabka\SearchBundle\Extraction\IndexableInterface;
use Hgabka\SearchBundle\Extraction\SearchContent;
use Hgabka\SearchBundle\Extraction\SearchContentProviderInterface;

#[ORM\Entity]
class Article implements IndexableInterface, SearchContentProviderInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column]
    #[Searchable(SearchWeight::Title)]
    public string $heading = '';

    #[ORM\Column]
    public string $internalNote = 'secret';

    #[Searchable(SearchWeight::Summary)]
    public ?string $lead = null;

    #[SearchFacet]
    public ?Color $mainColor = null;

    /** @var list<object|string> */
    #[SearchFacet('tag')]
    public array $tags = [];

    public bool $visible = true;

    public function isSearchable(): bool
    {
        return $this->visible;
    }

    public function addSearchContent(SearchContent $content, string $lang): void
    {
        $content->add(SearchWeight::Content, 'from the object (' . $lang . ')');
    }

    #[Searchable]
    public function getAuthorName(): string
    {
        return 'Jane Doe';
    }

    #[SearchFacet]
    public function getYear(): int
    {
        return 2026;
    }
}
