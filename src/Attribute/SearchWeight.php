<?php

namespace Hgabka\SearchBundle\Attribute;

/**
 * The part of the document the text goes to: a hit in the title counts the most.
 */
enum SearchWeight: string
{
    case Title = 'title';

    case Summary = 'summary';

    case Content = 'content';
}
