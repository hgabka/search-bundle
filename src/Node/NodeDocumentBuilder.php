<?php

namespace Hgabka\SearchBundle\Node;

use Doctrine\ORM\EntityManagerInterface;
use Exception;
use Hgabka\NodeBundle\Entity\Node;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\Entity\Pages\LinkPage;
use Hgabka\PagePartBundle\Api\PagePartSerializer;
use Hgabka\PagePartBundle\Entity\PagePartRef;
use Hgabka\PagePartBundle\Helper\HasPagePartsInterface;
use Hgabka\PagePartBundle\Repository\PagePartRefRepository;
use Hgabka\SearchBundle\Document\SearchDocument;
use Hgabka\SearchBundle\Event\DocumentEvent;
use Hgabka\SearchBundle\Extraction\ContentExtractor;
use Hgabka\SearchBundle\Extraction\IndexableInterface;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use InvalidArgumentException;
use LogicException;
use Psr\EventDispatcher\EventDispatcherInterface;
use ReflectionException;
use Symfony\Component\DependencyInjection\Exception\ParameterNotFoundException;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\PropertyAccess\Exception\AccessException;
use Symfony\Component\PropertyAccess\Exception\UnexpectedTypeException;
use Symfony\Component\Routing\Exception\InvalidParameterException;
use Symfony\Component\Routing\Exception\MissingMandatoryParametersException;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;

use function in_array;

/**
 * The document of a page in one language, with its page parts: only of what a visitor who is not
 * logged in can see.
 */
final readonly class NodeDocumentBuilder
{
    /**
     * @param list<class-string> $excludedPages page classes that are not searched
     */
    public function __construct(
        private EntityManagerInterface $em,
        private ContentExtractor $extractor,
        private PagePartSerializer $pageParts,
        private HgabkaUtils $utils,
        private RouterInterface $router,
        private RequestStack $requestStack,
        private RequestContext $requestContext,
        private ?AccessDecisionManagerInterface $accessDecisionManager = null,
        private string $type = 'page',
        private array $excludedPages = [],
        private ?EventDispatcherInterface $dispatcher = null,
    ) {
    }

    public static function id(string $type, int $nodeId, string $lang): string
    {
        return $type . ':' . $nodeId . ':' . $lang;
    }

    public function getType(): string
    {
        return $this->type;
    }

    /**
     * @throws ParameterNotFoundException
     *
     * @return list<string>
     */
    public function getLocales(): array
    {
        return $this->utils->getAvailableLocales();
    }

    /**
     * Null: the page is not to be found in this language.
     *
     * @throws InvalidArgumentException
     * @throws LogicException
     * @throws ReflectionException
     * @throws AccessException
     * @throws UnexpectedTypeException
     * @throws Exception
     */
    public function build(NodeTranslation $translation): ?SearchDocument
    {
        $node = $translation->getNode();
        $lang = (string) $translation->getLang();

        if (null === $node || $node->isDeleted() || !$translation->isOnline()
            || null === $translation->getPublicNodeVersion()
            || !in_array($lang, $this->getLocales(), true)
            || !$this->isPublic($node)
        ) {
            return null;
        }

        $page = $translation->getRef($this->em);
        if (null === $page || $page->isStructureNode() || $page instanceof LinkPage
            || ($page instanceof IndexableInterface && !$page->isSearchable())
            || array_any($this->excludedPages, static fn (string $class): bool => $page instanceof $class)
        ) {
            return null;
        }

        $content = $this->extractor->extract($page, $lang);

        if ($page instanceof HasPagePartsInterface) {
            /** @var PagePartRefRepository $repository */
            $repository = $this->em->getRepository(PagePartRef::class);
            foreach ($this->pageParts->getContexts($page) as $context) {
                foreach ($repository->getPageParts($page, $context, true) as $pagePart) {
                    $content->addPart($this->extractor->extract($pagePart, $lang));
                }
            }
        }

        $event = new DocumentEvent($content->toDocument(
            self::id($this->type, (int) $node->getId(), $lang),
            $this->type,
            $lang,
            (string) $translation->getTitle(),
            $this->url($translation),
            $translation->getUpdated(),
        ), $page);
        $this->dispatcher?->dispatch($event);

        return $event->document;
    }

    private function isPublic(Node $node): bool
    {
        // the same question the page asks of a visitor (SlugSecurityListener)
        return null === $this->accessDecisionManager || $this->accessDecisionManager->decide(new NullToken(), ['VIEW'], $node);
    }

    /**
     * @throws InvalidParameterException
     * @throws MissingMandatoryParametersException
     * @throws RouteNotFoundException
     */
    private function url(NodeTranslation $translation): string
    {
        // without a request (command, worker) the router of the pages has no context of its own
        if (null === $this->requestStack->getMainRequest()) {
            $this->router->setContext($this->requestContext);
        }

        return $this->router->generate('_slug', ['url' => (string) $translation->getUrl(), '_locale' => $translation->getLang()]);
    }
}
