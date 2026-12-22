<?php

namespace Hgabka\SearchBundle\Tests\Fixtures\Entity;

use Doctrine\ORM\Mapping as ORM;
use Hgabka\SearchBundle\Attribute\NotSearchable;
use Hgabka\SearchBundle\Attribute\SearchFacet;

/**
 * Automatic text fields with one left out and a facet.
 */
#[ORM\Entity]
class Page
{
    #[ORM\Id]
    #[ORM\Column]
    public string $code = 'abc';

    #[ORM\Column]
    public string $name = 'Name';

    #[ORM\Column]
    #[NotSearchable]
    public string $hidden = 'hidden';

    #[ORM\Column]
    #[SearchFacet]
    public string $category = 'news';
}
