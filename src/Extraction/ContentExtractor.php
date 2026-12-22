<?php

namespace Hgabka\SearchBundle\Extraction;

use BackedEnum;
use DateTimeInterface;
use Hgabka\SearchBundle\Attribute\SearchWeight;
use LogicException;
use ReflectionException;
use ReflectionMethod;
use ReflectionProperty;
use Stringable;
use Symfony\Component\PropertyAccess\Exception\AccessException;
use Symfony\Component\PropertyAccess\Exception\InvalidArgumentException;
use Symfony\Component\PropertyAccess\Exception\UnexpectedTypeException;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;

use function is_bool;
use function is_object;
use function is_scalar;
use function is_string;

/**
 * Reads the searched texts and facet values of an object.
 */
final readonly class ContentExtractor
{
    /** A whole value that is only an address: a URL, a path, an anchor or an internal link */
    private const string ADDRESS = '~^(?:(?:https?|ftp)://|mailto:|tel:|/|#|\[(?:NT|M)\d+\])\S*$~i';

    /** How deep the related objects are followed */
    private const int MAX_DEPTH = 3;

    /**
     * @param iterable<FacetValueResolverInterface> $facetValueResolvers
     */
    public function __construct(
        private SearchMetadataProvider $metadata,
        private HtmlToText $htmlToText,
        private PropertyAccessorInterface $propertyAccessor,
        private iterable $facetValueResolvers = [],
    ) {
    }

    /**
     * @throws LogicException
     * @throws ReflectionException
     * @throws AccessException
     * @throws UnexpectedTypeException
     */
    public function extract(object $object, string $lang): SearchContent
    {
        return $this->collect($object, $lang, 1);
    }

    /**
     * @throws LogicException
     * @throws ReflectionException
     * @throws AccessException
     * @throws InvalidArgumentException
     * @throws UnexpectedTypeException
     */
    private function collect(object $object, string $lang, int $depth): SearchContent
    {
        $content = new SearchContent();
        if ($object instanceof IndexableInterface && !$object->isSearchable()) {
            return $content;
        }

        foreach ($this->metadata->getFields($object::class) as $field) {
            $value = $this->read($object, $field);

            if (null !== $field->weight) {
                $this->addValue($content, $field, $value, $lang, $depth);
            }
            if (null !== $field->facet) {
                foreach ($this->facetValues($value, $lang) as $facetValue) {
                    $content->addFacet($field->facet, $facetValue);
                }
            }
        }

        if ($object instanceof SearchContentProviderInterface) {
            $object->addSearchContent($content, $lang);
        }

        return $content;
    }

    /**
     * Through the getter when there is one.
     *
     * @throws ReflectionException
     * @throws AccessException
     * @throws InvalidArgumentException
     * @throws UnexpectedTypeException
     */
    private function read(object $object, SearchField $field): mixed
    {
        if ($field->isMethod) {
            return new ReflectionMethod($object, $field->member)->invoke($object);
        }

        if ($this->propertyAccessor->isReadable($object, $field->member)) {
            return $this->propertyAccessor->getValue($object, $field->member);
        }

        $property = new ReflectionProperty($field->class, $field->member);

        return $property->isInitialized($object) ? $property->getValue($object) : null;
    }

    /**
     * A related object with searched fields of its own (an entry of a list, say) is a part of the item,
     * any other object is its string form.
     *
     * @throws LogicException
     * @throws ReflectionException
     * @throws AccessException
     * @throws UnexpectedTypeException
     */
    private function addValue(SearchContent $content, SearchField $field, mixed $value, string $lang, int $depth): void
    {
        if (is_iterable($value)) {
            foreach ($value as $item) {
                $this->addValue($content, $field, $item, $lang, $depth);
            }

            return;
        }

        if (is_object($value) && !$value instanceof BackedEnum && $depth < self::MAX_DEPTH && $this->hasTexts($value)) {
            $content->addPart($this->collect($value, $lang, $depth + 1));

            return;
        }

        $text = match (true) {
            $value instanceof BackedEnum => (string) $value->value,
            is_string($value), $value instanceof Stringable, is_scalar($value) && !is_bool($value) => (string) $value,
            default => '',
        };
        if (!$field->automatic || 1 !== preg_match(self::ADDRESS, trim($text))) {
            $content->add($field->weight ?? SearchWeight::Content, $this->htmlToText->convert($text));
        }
    }

    /**
     * @throws LogicException
     * @throws ReflectionException
     */
    private function hasTexts(object $object): bool
    {
        return $object instanceof SearchContentProviderInterface
            || array_any($this->metadata->getFields($object::class), static fn (SearchField $field): bool => null !== $field->weight);
    }

    /**
     * @return iterable<string>
     */
    private function facetValues(mixed $value, string $lang): iterable
    {
        if (is_iterable($value)) {
            foreach ($value as $item) {
                yield from $this->facetValues($item, $lang);
            }

            return;
        }

        if (null === $value) {
            return;
        }

        if (is_object($value)) {
            foreach ($this->facetValueResolvers as $resolver) {
                if ($resolver->supports($value)) {
                    $resolved = $resolver->resolve($value, $lang);
                    if (null !== $resolved) {
                        yield $resolved;
                    }

                    return;
                }
            }
        }

        if ($value instanceof BackedEnum) {
            yield (string) $value->value;
        } elseif (is_bool($value)) {
            yield $value ? '1' : '0';
        } elseif ($value instanceof DateTimeInterface) {
            yield $value->format('Y-m-d');
        } elseif (is_scalar($value) || $value instanceof Stringable) {
            yield (string) $value;
        } elseif (is_object($value) && method_exists($value, 'getId')) {
            yield (string) $value->getId();
        }
    }
}
