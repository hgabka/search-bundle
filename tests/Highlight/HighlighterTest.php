<?php

namespace Hgabka\SearchBundle\Tests\Highlight;

use Hgabka\SearchBundle\Highlight\Highlighter;
use Hgabka\SearchBundle\Highlight\TextFolder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Highlighter::class)]
#[CoversClass(TextFolder::class)]
final class HighlighterTest extends TestCase
{
    public function testWordBeginningsAreMarkedWithoutCaseAndAccents(): void
    {
        self::assertSame(
            '<mark>Álmok</mark> és az <mark>alma</mark>, nem a halma',
            new Highlighter()->highlight('Álmok és az alma, nem a halma', ['alm'])
        );
    }

    public function testTheTextIsEscaped(): void
    {
        self::assertSame(
            '&lt;script&gt;<mark>alma</mark>&lt;/script&gt; &amp; &quot;x&quot;',
            new Highlighter()->highlight('<script>alma</script> & "x"', ['alma'])
        );
    }

    public function testTheExcerptIsAroundTheFirstFoundWord(): void
    {
        $text = str_repeat('eleje ', 100) . 'keresett ' . str_repeat('vége ', 100);
        $excerpt = new Highlighter()->excerpt($text, ['keres'], 60);

        self::assertNotNull($excerpt);
        self::assertStringStartsWith('…eleje', $excerpt);
        self::assertStringEndsWith('vége…', $excerpt);
        self::assertStringContainsString('<mark>keresett</mark>', $excerpt);
        self::assertLessThan(100, mb_strlen($excerpt));
    }

    public function testAShortTextIsKeptWhole(): void
    {
        self::assertSame('Egy <mark>alma</mark>.', new Highlighter()->excerpt(" Egy\n alma. ", ['alma']));
        self::assertNull(new Highlighter()->excerpt('  ', ['alma']));
    }
}
