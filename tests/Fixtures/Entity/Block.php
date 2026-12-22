<?php

namespace Hgabka\SearchBundle\Tests\Fixtures\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Like a page part: no attributes of the search.
 */
#[ORM\Entity]
class Block
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(nullable: true)]
    private ?string $title = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $content = null;

    #[ORM\Column(nullable: true)]
    private ?string $linkText = null;

    #[ORM\Column(nullable: true)]
    private ?string $linkUrl = null;

    #[ORM\Column(nullable: true)]
    private ?string $type = 'primary';

    #[ORM\Column(nullable: true)]
    private ?string $reference = null;

    #[ORM\Column(nullable: true)]
    private ?int $level = 2;

    public function __construct(?string $title = null, ?string $content = null, ?string $linkText = null, ?string $linkUrl = null, ?string $reference = null)
    {
        $this->title = $title;
        $this->content = $content;
        $this->linkText = $linkText;
        $this->linkUrl = $linkUrl;
        $this->reference = $reference;
    }

    public function getContent(): ?string
    {
        return $this->content;
    }
}
