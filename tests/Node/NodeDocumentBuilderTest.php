<?php

namespace Hgabka\SearchBundle\Tests\Node;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Exception\ORMException;
use Doctrine\ORM\ORMInvalidArgumentException;
use Exception;
use Hgabka\NodeBundle\Entity\Node;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\Entity\NodeVersion;
use Hgabka\PagePartBundle\Api\PagePartSerializer;
use Hgabka\PagePartBundle\Repository\PagePartRefRepository;
use Hgabka\SearchBundle\Extraction\ContentExtractor;
use Hgabka\SearchBundle\Extraction\HtmlToText;
use Hgabka\SearchBundle\Extraction\SearchMetadataProvider;
use Hgabka\SearchBundle\Node\NodeDocumentBuilder;
use Hgabka\SearchBundle\Node\ReindexNode;
use Hgabka\SearchBundle\Node\ReindexNodeHandler;
use Hgabka\SearchBundle\Tests\Fixtures\CollectingEngine;
use Hgabka\SearchBundle\Tests\Fixtures\Node\PageWithParts;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionException;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\PropertyAccess\Exception\AccessException;
use Symfony\Component\PropertyAccess\Exception\UnexpectedTypeException;
use Symfony\Component\PropertyAccess\PropertyAccess;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;

#[CoversClass(NodeDocumentBuilder::class)]
#[CoversClass(ReindexNodeHandler::class)]
final class NodeDocumentBuilderTest extends TestCase
{
    /**
     * @throws LogicException
     * @throws ReflectionException
     * @throws AccessException
     * @throws UnexpectedTypeException
     * @throws Exception
     */
    public function testAnOnlinePageBecomesADocument(): void
    {
        $document = $this->builder()->build($this->translation());

        self::assertNotNull($document);
        self::assertSame('page:7:hu', $document->id);
        self::assertSame('Rólunk', $document->title);
        self::assertSame('/rolunk', $document->url);
        self::assertThat($document->date, self::equalTo(new DateTimeImmutable('2026-01-02')));
    }

    /**
     * @return iterable<string, array{array<string, bool|string>}>
     */
    public static function hidden(): iterable
    {
        yield 'offline' => [['online' => false]];
        yield 'deleted' => [['deleted' => true]];
        yield 'unknown language' => [['lang' => 'de']];
        yield 'not public' => [['public' => false]];
        yield 'structure node' => [['structure' => true]];
    }

    /**
     * @param array<string, bool|string> $state
     *
     * @throws LogicException
     * @throws ReflectionException
     * @throws AccessException
     * @throws UnexpectedTypeException
     * @throws Exception
     */
    #[DataProvider('hidden')]
    public function testWhatAVisitorCannotSeeIsNotADocument(array $state): void
    {
        self::assertNull($this->builder($state)->build($this->translation($state)));
    }

    /**
     * @throws ORMException
     * @throws ORMInvalidArgumentException
     * @throws LogicException
     * @throws ReflectionException
     * @throws AccessException
     * @throws UnexpectedTypeException
     * @throws Exception
     */
    public function testEveryLanguageOfAChangedPageIsWrittenOrRemoved(): void
    {
        $node = $this->createStub(Node::class);
        $node->method('getId')->willReturn(7);
        $node->method('getNodeTranslation')->willReturnCallback(fn (string $lang): ?NodeTranslation => 'hu' === $lang ? $this->translation() : null);

        $engine = new CollectingEngine();
        $em = $this->em($node);
        new ReindexNodeHandler($em, $this->builder(em: $em), $engine)(new ReindexNode(7));

        self::assertSame(['delete page:7:en', 'index page:7:hu'], $engine->calls->getArrayCopy());
    }

    /**
     * @throws ORMException
     * @throws ORMInvalidArgumentException
     * @throws LogicException
     * @throws ReflectionException
     * @throws AccessException
     * @throws UnexpectedTypeException
     * @throws Exception
     */
    public function testARemovedPageLosesItsDocuments(): void
    {
        $engine = new CollectingEngine();
        new ReindexNodeHandler($this->em(null), $this->builder(), $engine)(new ReindexNode(7));

        self::assertSame(['delete page:7:hu page:7:en'], $engine->calls->getArrayCopy());
    }

    private function em(?Node $node): EntityManagerInterface
    {
        $repository = $this->createStub(PagePartRefRepository::class);
        $repository->method('getPageParts')->willReturn([]);

        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repository);
        $em->method('find')->willReturn($node);

        return $em;
    }

    /**
     * @param array<string, bool|string> $state
     */
    private function builder(array $state = [], ?EntityManagerInterface $em = null): NodeDocumentBuilder
    {
        $utils = $this->createStub(HgabkaUtils::class);
        $utils->method('getAvailableLocales')->willReturn(['hu', 'en']);
        $router = $this->createStub(RouterInterface::class);
        $router->method('generate')->willReturn('/rolunk');
        $access = $this->createStub(AccessDecisionManagerInterface::class);
        $access->method('decide')->willReturn($state['public'] ?? true);
        $pageParts = $this->createStub(PagePartSerializer::class);
        $pageParts->method('getContexts')->willReturn(['main']);

        return new NodeDocumentBuilder(
            $em ?? $this->em(null),
            new ContentExtractor(new SearchMetadataProvider(), new HtmlToText(), PropertyAccess::createPropertyAccessor()),
            $pageParts,
            $utils,
            $router,
            new RequestStack(),
            new RequestContext(),
            $access,
        );
    }

    /**
     * @param array<string, bool|string> $state
     */
    private function translation(array $state = []): NodeTranslation
    {
        $node = $this->createStub(Node::class);
        $node->method('getId')->willReturn(7);
        $node->method('isDeleted')->willReturn((bool) ($state['deleted'] ?? false));

        $page = $this->createStub(PageWithParts::class);
        $page->method('isStructureNode')->willReturn((bool) ($state['structure'] ?? false));

        $translation = $this->createStub(NodeTranslation::class);
        $translation->method('getNode')->willReturn($node);
        $translation->method('getLang')->willReturn((string) ($state['lang'] ?? 'hu'));
        $translation->method('isOnline')->willReturn((bool) ($state['online'] ?? true));
        $translation->method('getPublicNodeVersion')->willReturn($this->createStub(NodeVersion::class));
        $translation->method('getRef')->willReturn($page);
        $translation->method('getTitle')->willReturn('Rólunk');
        $translation->method('getUrl')->willReturn('rolunk');
        $translation->method('getUpdated')->willReturn(new DateTimeImmutable('2026-01-02'));

        return $translation;
    }
}
