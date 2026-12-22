<?php

namespace Hgabka\SearchBundle\Tests\Taxonomy;

use Hgabka\SearchBundle\Taxonomy\TermFacetValueResolver;
use Hgabka\TaxonomyBundle\Entity\Term;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;

#[CoversClass(TermFacetValueResolver::class)]
final class TermFacetValueResolverTest extends TestCase
{
    public function testAVisibleTermIsItsSlugInTheLanguage(): void
    {
        $resolver = new TermFacetValueResolver();

        self::assertTrue($resolver->supports(new Term('tags')));
        self::assertFalse($resolver->supports(new stdClass()));
        self::assertSame('kert', $resolver->resolve($this->term(true, true), 'hu'));
        self::assertNull($resolver->resolve($this->term(true, true), 'en'));
    }

    public function testAnOfflineTermOrOneUnderItIsNotThere(): void
    {
        $resolver = new TermFacetValueResolver();

        self::assertNull($resolver->resolve($this->term(false, true), 'hu'));
        self::assertNull($resolver->resolve($this->term(true, false), 'hu'));
    }

    private function term(bool $online, bool $parentOnline): Term
    {
        $root = new Term('tags');
        $parent = $this->createStub(Term::class);
        $parent->method('getParent')->willReturn($root);
        $parent->method('isOnline')->willReturn($parentOnline);

        $term = $this->createStub(Term::class);
        $term->method('getParent')->willReturn($parent);
        $term->method('isOnline')->willReturn($online);
        $term->method('getSlug')->willReturnCallback(static fn (?string $lang): ?string => 'hu' === $lang ? 'kert' : null);

        return $term;
    }
}
