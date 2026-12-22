<?php

namespace Hgabka\SearchBundle\Tests\Fixtures\Entity;

use Doctrine\ORM\Mapping as ORM;
use Hgabka\SearchBundle\Extraction\IndexableInterface;

#[ORM\Entity]
class Product implements IndexableInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column]
    public string $name = 'Product';

    #[ORM\Column]
    public bool $active = true;

    public function isSearchable(): bool
    {
        return $this->active;
    }
}
