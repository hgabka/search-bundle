<?php

namespace Hgabka\SearchBundle\Extraction;

use ArrayObject;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\Persistence\ManagerRegistry;
use Hgabka\SearchBundle\Attribute\NotSearchable;
use Hgabka\SearchBundle\Attribute\Searchable;
use Hgabka\SearchBundle\Attribute\SearchFacet;
use Hgabka\SearchBundle\Attribute\SearchWeight;
use Hgabka\SearchBundle\Document\SearchDocument;
use LogicException;
use ReflectionClass;
use ReflectionException;
use ReflectionMethod;
use ReflectionProperty;

use function in_array;
use function sprintf;

/**
 * Which members of a class are read for the search: those the attributes mark, or without a #[Searchable]
 * the string and text fields of the entity.
 */
final readonly class SearchMetadataProvider
{
    /** Names of fields that hold settings and addresses, not texts (compared in lower case without underscores) */
    private const string TECHNICAL_NAMES = '/^(type|size|position|align|alignment|layout|style|color|colour|icon|template|view|class|cssclass|target|locale|lang|slug|link|email|phone|password|salt|hash)$|(url|uri|path|type|class|token|secret|password)$/';

    /** @var ArrayObject<class-string, list<SearchField>> */
    private ArrayObject $cache;

    public function __construct(private ?ManagerRegistry $registry = null)
    {
        $this->cache = self::emptyCache();
    }

    /**
     * @param class-string $class
     *
     * @throws LogicException
     * @throws ReflectionException
     *
     * @return list<SearchField>
     */
    public function getFields(string $class): array
    {
        return $this->cache[$class] ??= $this->read($class);
    }

    /**
     * @return ArrayObject<class-string, list<SearchField>>
     */
    private static function emptyCache(): ArrayObject
    {
        return new ArrayObject();
    }

    /**
     * @param class-string $class
     *
     * @throws LogicException
     * @throws ReflectionException
     *
     * @return list<SearchField>
     */
    private function read(string $class): array
    {
        $manager = $this->registry?->getManagerForClass($class);
        $metadata = $manager?->getClassMetadata($class);
        // a proxy is read as its entity
        $reflection = new ReflectionClass($metadata?->getName() ?? $class);

        $properties = $this->properties($reflection);
        $fields = [];
        $hasSearchable = false;

        foreach ($properties as $property) {
            $weight = ($property->getAttributes(Searchable::class)[0] ?? null)?->newInstance()->weight;
            $facet = ($property->getAttributes(SearchFacet::class)[0] ?? null)?->newInstance();
            $hasSearchable = $hasSearchable || null !== $weight;
            if (null !== $weight || null !== $facet) {
                $fields[$property->getName()] = new SearchField($property->class, $property->getName(), false, $weight, $this->facetName($facet, $property->getName()));
            }
        }

        foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            $weight = ($method->getAttributes(Searchable::class)[0] ?? null)?->newInstance()->weight;
            $facet = ($method->getAttributes(SearchFacet::class)[0] ?? null)?->newInstance();
            if (null === $weight && null === $facet) {
                continue;
            }
            if ($method->getNumberOfRequiredParameters() > 0) {
                throw new LogicException(sprintf('%s::%s() is marked for the search, it cannot have required parameters.', $reflection->getName(), $method->getName()));
            }
            $hasSearchable = $hasSearchable || null !== $weight;
            $member = lcfirst((string) preg_replace('/^(get|is|has)(?=[A-Z])/', '', $method->getName()));
            $fields[$method->getName() . '()'] = new SearchField($method->class, $method->getName(), true, $weight, $this->facetName($facet, $member));
        }

        if (!$hasSearchable && $metadata instanceof ClassMetadata) {
            foreach ($this->textFields($metadata) as $name) {
                $property = $properties[$name] ?? null;
                if (null === $property || [] !== $property->getAttributes(NotSearchable::class)) {
                    continue;
                }
                $weight = in_array($name, ['title', 'name'], true) ? SearchWeight::Title : SearchWeight::Content;
                $fields[$name] = new SearchField($property->class, $name, false, $weight, isset($fields[$name]) ? $fields[$name]->facet : null, true);
            }
        }

        return array_values($fields);
    }

    /**
     * Also the private ones of the parents.
     *
     * @param ReflectionClass<object> $class
     *
     * @return array<string, ReflectionProperty>
     */
    private function properties(ReflectionClass $class): array
    {
        $properties = [];
        do {
            foreach ($class->getProperties() as $property) {
                if (!$property->isStatic()) {
                    $properties[$property->getName()] ??= $property;
                }
            }
        } while ($class = $class->getParentClass());

        return $properties;
    }

    /**
     * @param ClassMetadata<object> $metadata
     *
     * @return list<string>
     */
    private function textFields(ClassMetadata $metadata): array
    {
        $names = [];
        foreach ($metadata->fieldMappings as $name => $mapping) {
            if (in_array($mapping->type, ['string', 'text'], true)
                && !$metadata->isIdentifier($name)
                && 1 !== preg_match(self::TECHNICAL_NAMES, str_replace('_', '', strtolower($name)))
            ) {
                $names[] = $name;
            }
        }

        return $names;
    }

    /**
     * @throws LogicException
     */
    private function facetName(?SearchFacet $facet, string $member): ?string
    {
        if (null === $facet) {
            return null;
        }

        $name = $facet->name ?? strtolower((string) preg_replace('/(?<=[a-z0-9])(?=[A-Z])/', '_', $member));
        if (1 !== preg_match(SearchDocument::NAME_PATTERN, $name)) {
            throw new LogicException(sprintf('Invalid facet name "%s": lower case letters, digits and underscores.', $name));
        }

        return $name;
    }
}
