<?php

namespace Hgabka\SearchBundle\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

/**
 * Written by DatabaseSearchLogger with plain SQL; the entity is for the migrations and the admin list.
 */
#[ORM\Entity]
#[ORM\Table(name: 'hg_search_log')]
#[ORM\UniqueConstraint(name: 'uniq_hg_search_log_term', columns: ['term', 'lang'])]
#[ORM\Index(name: 'idx_hg_search_log_last', columns: ['last_searched_at'])]
class SearchLog
{
    #[ORM\Id]
    #[ORM\Column(type: 'integer')]
    #[ORM\GeneratedValue(strategy: 'AUTO')]
    protected ?int $id = null;

    #[ORM\Column(name: 'term', type: 'string', length: 191)]
    protected string $term = '';

    #[ORM\Column(name: 'lang', type: 'string', length: 16)]
    protected string $lang = '';

    #[ORM\Column(name: 'searches', type: 'integer')]
    protected int $searches = 1;

    /** The number of hits of the last search */
    #[ORM\Column(name: 'results', type: 'integer')]
    protected int $results = 0;

    #[ORM\Column(name: 'first_searched_at', type: 'datetime_immutable')]
    protected ?DateTimeImmutable $firstSearchedAt = null;

    #[ORM\Column(name: 'last_searched_at', type: 'datetime_immutable')]
    protected ?DateTimeImmutable $lastSearchedAt = null;

    public function __toString(): string
    {
        return $this->term;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTerm(): string
    {
        return $this->term;
    }

    public function getLang(): string
    {
        return $this->lang;
    }

    public function getSearches(): int
    {
        return $this->searches;
    }

    public function getResults(): int
    {
        return $this->results;
    }

    public function getFirstSearchedAt(): ?DateTimeImmutable
    {
        return $this->firstSearchedAt;
    }

    public function getLastSearchedAt(): ?DateTimeImmutable
    {
        return $this->lastSearchedAt;
    }
}
