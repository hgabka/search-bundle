<?php

namespace Hgabka\SearchBundle\Tests\Extraction;

use Symfony\Component\PropertyAccess\Exception\UnexpectedTypeException;
use Symfony\Component\PropertyAccess\Exception\AccessException;
use InvalidArgumentException;
use ReflectionException;
use LogicException;
use ArrayObject;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Mapping\Entity;
use Doctrine\ORM\ORMSetup;
use Doctrine\Persistence\ManagerRegistry;
use Hgabka\SearchBundle\Attribute\Searchable;
use Hgabka\SearchBundle\Attribute\SearchWeight;
use Hgabka\SearchBundle\Extraction\ContentExtractor;
use Hgabka\SearchBundle\Extraction\FacetValueResolverInterface;
use Hgabka\SearchBundle\Extraction\HtmlToText;
use Hgabka\SearchBundle\Extraction\SearchContent;
use Hgabka\SearchBundle\Extraction\SearchMetadataProvider;
use Hgabka\SearchBundle\Tests\Fixtures\Entity\Article;
use Hgabka\SearchBundle\Tests\Fixtures\Entity\Block;
use Hgabka\SearchBundle\Tests\Fixtures\Entity\Color;
use Hgabka\SearchBundle\Tests\Fixtures\Entity\Page;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Symfony\Component\PropertyAccess\PropertyAccess;

#[CoversClass(ContentExtractor::class)]
#[CoversClass(SearchMetadataProvider::class)]
#[CoversClass(SearchContent::class)]
#[CoversClass(HtmlToText::class)]
final class ContentExtractorTest extends TestCase
{
    public function testHtmlBecomesTheTextAReaderSees(): void
    {
        self::assertSame(
            'Első sor Al ma & körte < 5 Vége',
            new HtmlToText()->convert("<h2>Első sor</h2><p>Al&nbsp;<strong>m</strong>a &amp; körte &lt; 5</p>\n<script>var x = '<p>';</script><!-- megjegyzés --><style>p{}</style>Vége")
        );
    }

    /**
     * @throws LogicException
     * @throws ReflectionException
     * @throws AccessException
     * @throws UnexpectedTypeException
     */
    public function testWithoutAttributesTheTextFieldsAreReadButNotTheTechnicalOnes(): void
    {
        $content = $this->extractor()->extract(new Block('Fejléc', '<p>Szöveg <a href="/x">link</a></p>', 'Tovább', '/hu/oldal', 'https://example.com/a'), 'hu');

        self::assertSame('Fejléc', $content->text(SearchWeight::Title));
        self::assertSame('Szöveg link Tovább', $content->text(SearchWeight::Content));
    }

    /**
     * @throws LogicException
     * @throws ReflectionException
     * @throws AccessException
     * @throws UnexpectedTypeException
     */
    public function testNotSearchableFieldsAndIdentifiersAreLeftOut(): void
    {
        $content = $this->extractor()->extract(new Page(), 'hu');

        self::assertSame('Name', $content->text(SearchWeight::Title));
        self::assertSame('news', $content->text(SearchWeight::Content));
        self::assertSame(['category' => ['news']], $content->facets());
    }

    /**
     * @throws LogicException
     * @throws ReflectionException
     * @throws AccessException
     * @throws UnexpectedTypeException
     */
    public function testWithAttributesOnlyTheMarkedMembersAreRead(): void
    {
        $article = new Article();
        $article->heading = 'Heading';
        $article->lead = '<p>Lead</p>';
        $article->mainColor = Color::Red;
        $article->tags = ['a', 'b', 'a', new ArrayObject(['c'])];

        $content = $this->extractor()->extract($article, 'hu');

        self::assertSame('Heading', $content->text(SearchWeight::Title));
        self::assertSame('Lead', $content->text(SearchWeight::Summary));
        self::assertSame('Jane Doe from the object (hu)', $content->text(SearchWeight::Content));
        self::assertEquals(['main_color' => ['red'], 'tag' => ['a', 'b', 'c'], 'year' => ['2026']], $content->facets());
    }

    /**
     * @throws LogicException
     * @throws ReflectionException
     * @throws AccessException
     * @throws UnexpectedTypeException
     */
    public function testRelatedObjectsWithSearchedFieldsAreParts(): void
    {
        $timeline = new class {
            /** @var list<object> */
            #[Searchable]
            public array $entries = [];

            #[Searchable]
            public ?object $self = null;
        };
        $timeline->entries = [new Block('Egy', '<p>első</p>'), new Block(content: 'második')];
        // a circle stops at the depth limit
        $timeline->self = $timeline;

        $content = $this->extractor()->extract($timeline, 'hu');

        self::assertSame('Egy', $content->text(SearchWeight::Summary));
        self::assertSame('első második', $content->text(SearchWeight::Content));
    }

    /**
     * @throws LogicException
     * @throws ReflectionException
     * @throws AccessException
     * @throws UnexpectedTypeException
     */
    public function testAResolverTellsTheFacetValueOfAnObject(): void
    {
        $resolver = new class implements FacetValueResolverInterface {
            public function supports(object $value): bool
            {
                return $value instanceof Page;
            }

            public function resolve(object $value, string $lang): ?string
            {
                return 'page-' . $lang;
            }
        };
        $article = new Article();
        $article->tags = [new Page()];

        self::assertSame(['page-en'], $this->extractor([$resolver])->extract($article, 'en')->facets()['tag']);
    }

    /**
     * @throws LogicException
     * @throws ReflectionException
     * @throws AccessException
     * @throws UnexpectedTypeException
     */
    public function testAnObjectCanRefuseToBeSearched(): void
    {
        $article = new Article();
        $article->heading = 'Heading';
        $article->visible = false;

        self::assertSame('', $this->extractor()->extract($article, 'hu')->text(SearchWeight::Title));
    }

    /**
     * @throws InvalidArgumentException
     * @throws LogicException
     * @throws ReflectionException
     * @throws AccessException
     * @throws UnexpectedTypeException
     */
    public function testThePartsOfAnItemBecomeOneDocument(): void
    {
        $extractor = $this->extractor();
        $page = new SearchContent();
        $page->add(SearchWeight::Title, 'Browser title');
        $page->addPart($extractor->extract(new Block('Fejléc', 'Első'), 'hu'));
        $page->addPart($extractor->extract(new Block(content: 'Második'), 'hu'));

        $document = $page->toDocument('page:1:hu', 'page', 'hu', 'Oldal');

        self::assertSame('Oldal', $document->title);
        self::assertSame('Browser title Fejléc', $document->summary);
        self::assertSame('Első Második', $document->content);
    }

    /**
     * @param list<FacetValueResolverInterface> $resolvers
     */
    private function extractor(array $resolvers = []): ContentExtractor
    {
        $config = ORMSetup::createAttributeMetadataConfig([__DIR__ . '/../Fixtures/Entity'], true);
        $config->enableNativeLazyObjects(true);
        $manager = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), $config);
        $registry = self::createStub(ManagerRegistry::class);
        // as the real one: only the entities have a manager
        $registry->method('getManagerForClass')->willReturnCallback(static fn (string $class): ?EntityManager => [] === new ReflectionClass($class)->getAttributes(Entity::class) ? null : $manager);

        return new ContentExtractor(new SearchMetadataProvider($registry), new HtmlToText(), PropertyAccess::createPropertyAccessor(), $resolvers);
    }
}
