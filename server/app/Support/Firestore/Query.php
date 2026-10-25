<?php

namespace App\Support\Firestore;

use InvalidArgumentException;

/**
 * Builder untuk structuredQuery Firestore REST.
 */
class Query
{
    private const OPERATORS = [
        '==' => 'EQUAL',
        '!=' => 'NOT_EQUAL',
        '<' => 'LESS_THAN',
        '<=' => 'LESS_THAN_OR_EQUAL',
        '>' => 'GREATER_THAN',
        '>=' => 'GREATER_THAN_OR_EQUAL',
        'array-contains' => 'ARRAY_CONTAINS',
        'in' => 'IN',
        'not-in' => 'NOT_IN',
    ];

    /** @var list<array> */
    private array $filters = [];

    /** @var list<array{field: string, direction: string}> */
    private array $orders = [];

    private ?int $limit = null;

    private ?array $startAfter = null;

    public function __construct(public readonly string $collection) {}

    public static function from(string $collection): self
    {
        return new self($collection);
    }

    public function where(string $field, string $operator, mixed $value): self
    {
        $op = self::OPERATORS[$operator] ?? throw new InvalidArgumentException("Operator tidak didukung: {$operator}");

        if ($value === null && $op === 'EQUAL') {
            $this->filters[] = ['unaryFilter' => ['field' => ['fieldPath' => $field], 'op' => 'IS_NULL']];

            return $this;
        }

        $this->filters[] = ['fieldFilter' => [
            'field' => ['fieldPath' => $field],
            'op' => $op,
            'value' => FirestoreValue::encode($value),
        ]];

        return $this;
    }

    public function orderBy(string $field, string $direction = 'asc'): self
    {
        $this->orders[] = [
            'field' => $field,
            'direction' => strtolower($direction) === 'desc' ? 'DESCENDING' : 'ASCENDING',
        ];

        return $this;
    }

    public function limit(?int $limit): self
    {
        $this->limit = $limit;

        return $this;
    }

    /** @return list<array{field: string, direction: string}> */
    public function orders(): array
    {
        return $this->orders;
    }

    /** @param list<mixed> $values nilai per field orderBy (termasuk __name__ sebagai DocumentRef) */
    public function startAfter(array $values): self
    {
        $this->startAfter = $values;

        return $this;
    }

    public function toArray(): array
    {
        $query = ['from' => [['collectionId' => $this->collection]]];

        if (count($this->filters) === 1) {
            $query['where'] = $this->filters[0];
        } elseif ($this->filters !== []) {
            $query['where'] = ['compositeFilter' => ['op' => 'AND', 'filters' => $this->filters]];
        }

        if ($this->orders !== []) {
            $query['orderBy'] = array_map(fn ($o) => [
                'field' => ['fieldPath' => $o['field']],
                'direction' => $o['direction'],
            ], $this->orders);
        }

        if ($this->startAfter !== null) {
            $query['startAt'] = [
                'values' => array_map(FirestoreValue::encode(...), $this->startAfter),
                'before' => false,
            ];
        }

        if ($this->limit !== null) {
            $query['limit'] = $this->limit;
        }

        return $query;
    }
}
