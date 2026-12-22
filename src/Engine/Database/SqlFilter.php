<?php

namespace Hgabka\SearchBundle\Engine\Database;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;

use function count;

/**
 * The conditions of a WHERE with their positional parameters.
 *
 * @internal
 */
final class SqlFilter
{
    /** @var list<mixed> */
    public private(set) array $params = [];

    /** @var array<int<0, max>, ArrayParameterType|ParameterType> */
    public private(set) array $types = [];

    /** @var list<string> */
    private array $conditions = [];

    public function add(string $condition, string ...$params): void
    {
        $this->conditions[] = $condition;
        foreach ($params as $param) {
            $this->types[count($this->params)] = ParameterType::STRING;
            $this->params[] = $param;
        }
    }

    /**
     * @param list<string> $values
     */
    public function addList(string $condition, array $values): void
    {
        $this->conditions[] = $condition;
        $this->list($values);
    }

    /**
     * Continues the last condition with a list.
     *
     * @param list<string> $values
     */
    public function appendList(string $condition, array $values): void
    {
        $last = array_pop($this->conditions);
        $this->conditions[] = $last . $condition;
        $this->list($values);
    }

    /**
     * The types when other parameters come before these.
     *
     * @param int<0, max> $offset the number of those
     *
     * @return array<int<0, max>, ArrayParameterType|ParameterType>
     */
    public function typesAfter(int $offset): array
    {
        $types = [];
        foreach ($this->types as $position => $type) {
            $types[$position + $offset] = $type;
        }

        return $types;
    }

    public function where(): string
    {
        return [] === $this->conditions ? '' : ' WHERE ' . implode(' AND ', $this->conditions);
    }

    /**
     * @param list<string> $values
     */
    private function list(array $values): void
    {
        $this->types[count($this->params)] = ArrayParameterType::STRING;
        $this->params[] = $values;
    }
}
