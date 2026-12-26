<?php

namespace Hgabka\SearchBundle\Suggest;

final readonly class Suggestion
{
    public function __construct(public string $title, public ?string $url = null)
    {
    }
}
