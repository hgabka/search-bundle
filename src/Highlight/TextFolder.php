<?php

namespace Hgabka\SearchBundle\Highlight;

use Normalizer;

use const PREG_SPLIT_NO_EMPTY;

/**
 * Compares words the way the accent and case insensitive collations do.
 */
final readonly class TextFolder
{
    /**
     * The words of a text: letters, digits and underscores.
     *
     * @return list<string>
     */
    public static function words(string $text): array
    {
        return preg_split('/[^\p{L}\p{M}\p{N}_]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    public static function fold(string $text): string
    {
        $decomposed = Normalizer::normalize($text, Normalizer::FORM_D);

        return mb_strtolower((string) preg_replace('/\p{Mn}+/u', '', false === $decomposed ? $text : $decomposed));
    }
}
