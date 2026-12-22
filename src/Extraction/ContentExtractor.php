<?php

namespace Hgabka\SearchBundle\Extraction;

use BackedEnum;
use DateTimeInterface;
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
        $content = new SearchContent();
        if ($object instanceof IndexableInterface && !$object->isSearchable()) {
            return $content;
        }

        foreach ($this->metadata->getFields($object::class) as $field) {
            $value = $this->read($object, $field);

            if (null !== $field->weight) {
                foreach ($this->texts($value) as $text) {
                    if (!$field->automatic || 1 !== preg_match(self::ADDRESS, trim($text))) {
                        $content->add($field->weight, $this->htmlToText->convert($text));
                    }
                }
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
     * @return iterable<string>
     */
    private function texts(mixed $value): iterable
    {
        if (is_iterable($value)) {
            foreach ($value as $item) {
                yield from $this->texts($item);
            }
        } elseif ($value instanceof BackedEnum) {
            yield (string) $value->value;
        } elseif (is_string($value) || $value instanceof Stringable || (is_scalar($value) && !is_bool($value))) {
            yield (string) $value;
        }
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
