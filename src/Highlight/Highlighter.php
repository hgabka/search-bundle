<?php

namespace Hgabka\SearchBundle\Highlight;

use Normalizer;

use function array_slice;
use function count;

use const ENT_QUOTES;
use const ENT_SUBSTITUTE;
use const PREG_SPLIT_DELIM_CAPTURE;

/**
 * Marks the found words in a plain text, for the engines that cannot do it themselves.
 * What it returns is safe HTML: the text is escaped and the only tag in it is <mark>.
 */
final readonly class Highlighter
{
    private const string WORD_SPLIT = '/([\p{L}\p{M}\p{N}_]+)/u';

    /**
     * The whole text with the words marked that start with one of the searched words.
     *
     * @param list<string> $words
     */
    public function highlight(string $text, array $words): string
    {
        return $this->render($this->split($text), $this->foldAll($words));
    }

    /**
     * A part of a long text around the first found word; the beginning of the text when none is found.
     * Null for an empty text.
     *
     * @param list<string> $words
     */
    public function excerpt(string $text, array $words, int $length = 200): ?string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        if ('' === $text) {
            return null;
        }

        $parts = $this->split($text);
        $folded = $this->foldAll($words);

        // the position of the first found word in characters
        $position = 0;
        $found = 0;
        foreach ($parts as $index => $part) {
            if (1 === $index % 2 && $this->matches($part, $folded)) {
                $found = $position;

                break;
            }
            $position += mb_strlen($part);
        }

        // some context before the found word, the parts are never cut in the middle
        $from = max(0, $found - intdiv($length, 4));
        $to = $from + $length;
        $position = 0;
        $selected = [];
        $first = null;
        $last = 0;
        foreach ($parts as $index => $part) {
            $end = $position + mb_strlen($part);
            if (1 === $index % 2 && $position >= $from && ($end <= $to || null === $first)) {
                $first ??= $index;
                $last = $index;
            }
            $position = $end;
        }

        if (null === $first) {
            return $this->escape(mb_substr($text, 0, $length));
        }

        $selected = array_slice($parts, $first - 1, $last - $first + 3);
        // the separators at the two ends: kept only where the text ends there too
        if ($first > 1) {
            $selected[0] = '';
        }
        $atEnd = $last + 2 >= count($parts);
        if (!$atEnd) {
            $selected[count($selected) - 1] = '';
        }

        return ($first > 1 ? '…' : '') . $this->render(array_values($selected), $folded) . ($atEnd ? '' : '…');
    }

    /**
     * @return list<string> the separators at the even, the words at the odd positions
     */
    private function split(string $text): array
    {
        $normalized = Normalizer::normalize($text, Normalizer::FORM_C);

        return preg_split(self::WORD_SPLIT, false === $normalized ? $text : $normalized, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [''];
    }

    /**
     * @param list<string> $words
     *
     * @return list<string>
     */
    private function foldAll(array $words): array
    {
        return array_values(array_filter(array_map(TextFolder::fold(...), $words), static fn (string $word): bool => '' !== $word));
    }

    /**
     * @param list<string> $folded
     */
    private function matches(string $word, array $folded): bool
    {
        $word = TextFolder::fold($word);

        return array_any($folded, static fn (string $searched): bool => str_starts_with($word, $searched));
    }

    /**
     * @param list<string> $parts
     * @param list<string> $folded
     */
    private function render(array $parts, array $folded): string
    {
        $html = '';
        foreach ($parts as $index => $part) {
            $escaped = $this->escape($part);
            $html .= 1 === $index % 2 && $this->matches($part, $folded) ? '<mark>' . $escaped . '</mark>' : $escaped;
        }

        return $html;
    }

    private function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
