<?php

namespace Hgabka\SearchBundle\Attribute;

use Attribute;

/**
 * The field is left out of the automatic search of the text fields.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final readonly class NotSearchable
{
}
