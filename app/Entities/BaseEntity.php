<?php

namespace App\Entities;

use Closure;
use CodeIgniter\Entity\Entity;

/**
 * Entity with lazily loaded, cached relations (the Eloquent relations of the
 * Laravel version). A relation can also be set in advance, for data that is
 * not in the database (template previews) or to avoid a query.
 */
abstract class BaseEntity extends Entity
{
    /**
     * @var array<string, mixed>
     */
    protected array $relations = [];

    public function setRelation(string $name, mixed $value): static
    {
        $this->relations[$name] = $value;

        return $this;
    }

    public function unsetRelation(string $name): static
    {
        unset($this->relations[$name]);

        return $this;
    }

    /**
     * The cached relation, loaded on first use.
     *
     * @param callable(): mixed $loader
     */
    protected function relation(string $name, callable $loader): mixed
    {
        if (! array_key_exists($name, $this->relations)) {
            $this->relations[$name] = $loader();
        }

        return $this->relations[$name];
    }

    /**
     * Load a "belongs to" relation for many entities with a single query.
     *
     * @param array<array-key, BaseEntity> $entities
     * @param class-string                 $modelClass
     */
    public static function preload(array $entities, string $relation, string $modelClass, string $foreignKey): void
    {
        $ids   = array_values(array_unique(array_filter(array_map(static fn ($e) => $e->{$foreignKey}, $entities))));
        $found = [];

        if ($ids !== []) {
            foreach (model($modelClass)->find($ids) as $row) {
                $found[$row->id] = $row;
            }
        }

        foreach ($entities as $entity) {
            $entity->setRelation($relation, $found[$entity->{$foreignKey}] ?? null);
        }
    }

    /**
     * Load a "has many" relation for many entities with a single query.
     *
     * @param array<array-key, BaseEntity> $entities
     * @param class-string                 $modelClass
     */
    public static function preloadMany(array $entities, string $relation, string $modelClass, string $foreignKey, string $orderBy = 'id'): void
    {
        $ids    = array_values(array_unique(array_filter(array_map(static fn ($e) => $e->id, $entities))));
        $groups = [];

        if ($ids !== []) {
            foreach (model($modelClass)->whereIn($foreignKey, $ids)->orderBy($orderBy)->findAll() as $row) {
                $groups[$row->{$foreignKey}][] = $row;
            }
        }

        foreach ($entities as $entity) {
            $entity->setRelation($relation, $groups[$entity->id] ?? []);
        }
    }

    /**
     * Sum a field (or a callback) over a list of entities or arrays.
     *
     * @param iterable<mixed> $items
     */
    protected static function sum(iterable $items, Closure|string $field): float
    {
        $total = 0.0;

        foreach ($items as $item) {
            $total += (float) ($field instanceof Closure ? $field($item) : (is_array($item) ? ($item[$field] ?? 0) : $item->{$field}));
        }

        return $total;
    }

    /**
     * "Acme Corporation" -> "AC".
     */
    protected static function initialsOf(?string $name): string
    {
        $words    = preg_split('/\s+/', trim((string) $name)) ?: [];
        $initials = '';

        foreach (array_slice(array_filter($words), 0, 2) as $word) {
            $initials .= strtoupper(substr($word, 0, 1));
        }

        return $initials;
    }
}
