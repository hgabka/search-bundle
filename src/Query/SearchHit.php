<?php

namespace Hgabka\SearchBundle\Query;

use DateTimeImmutable;

final readonly class SearchHit
{
    /**
     * The title and the url are what the document had; the highlights are safe HTML:
     * the text is escaped and the only tag in it is <mark>.
     */
    public function __construct(
        public string $id,
        public string $type,
        public string $lang,
        public string $title,
        public ?string $url = null,
        public ?DateTimeImmutable $date = null,
        public float $score = 0.0,
        public ?string $titleHighlight = null,
        public ?string $textHighlight = null,
    ) {
    }
}
