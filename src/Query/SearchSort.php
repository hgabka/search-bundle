<?php

namespace Hgabka\SearchBundle\Query;

enum SearchSort: string
{
    /** The most relevant first (the boost of the document counts) */
    case Relevance = 'relevance';

    /** The newest first, the documents without a date at the end */
    case Date = 'date';
}
