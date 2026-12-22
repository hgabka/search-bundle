<?php

namespace Hgabka\SearchBundle\Extraction;

use const ENT_HTML5;
use const ENT_QUOTES;

/**
 * The text of an HTML fragment as a reader sees it. A plain text comes back with its spaces collapsed.
 */
final readonly class HtmlToText
{
    private const string BLOCK_TAGS = 'address|article|aside|blockquote|br|caption|dd|div|dl|dt|figcaption|figure|footer|h[1-6]|header|hr|img|li|main|nav|ol|p|pre|section|table|tbody|td|tfoot|th|thead|tr|ul';

    public function convert(string $html): string
    {
        if (!mb_check_encoding($html, 'UTF-8')) {
            $html = mb_convert_encoding($html, 'UTF-8', 'UTF-8');
        }

        $text = (string) preg_replace('~<(script|style)\b[^>]*>.*?</\1\s*>~isu', ' ', $html);
        // a block ends a word, an inline tag does not
        $text = (string) preg_replace('~</?(?:' . self::BLOCK_TAGS . ')\b[^>]*>~iu', ' ', $text);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        // \s does not have the non breaking space
        return trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', $text));
    }
}
