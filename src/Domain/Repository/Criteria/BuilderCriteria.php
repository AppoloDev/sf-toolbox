<?php

namespace AppoloDev\SFToolboxBundle\Domain\Repository\Criteria;

use AppoloDev\SFToolboxBundle\Domain\Entity\Concern\Identifiable\IdentifiableInterface;
use AppoloDev\SFToolboxBundle\Utils\UuidUtils;
use Doctrine\ORM\AbstractQuery;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\Uid\AbstractUid;
use Symfony\Component\Uid\Uuid;

/**
 * @template TEntity of object
 */
trait BuilderCriteria
{
    protected QueryBuilder $qb;
    protected ?QueryBuilder $parentQb = null;

    public function getQB(?string $customAlias = null): self
    {
        $this->qb = $this->createQueryBuilder($this->getAlias($customAlias));

        return $this;
    }

    public function getSubQb(QueryBuilder $parentQb, string $alias): self
    {
        $this->qb = $this->createQueryBuilder($alias);
        $this::$alias = $alias;
        $this->parentQb = $parentQb;

        return $this;
    }

    public function getBuilder(): QueryBuilder
    {
        return $this->qb;
    }

    /**
     * @deprecated
     *
     * @return BuilderCriteria
     */
    public function useQBMethod(string $methodName, array $params = []): self
    {
        $this->qb->$methodName(...$params);

        return $this;
    }

    public function set(string $field, int|float|bool|string|\DateTimeInterface|AbstractUid|null $value, ?string $customAlias = null): self
    {
        $isUuid = $value instanceof AbstractUid || (is_string($value) && Uuid::isValid($value));
        $param = $this->bindParameter('set'.$field, $this->getValue($value), $isUuid ? 'uuid' : null);

        $this->qb->set($this->getAliasField($customAlias, $field), ':'.$param);

        return $this;
    }

    public function update(): self
    {
        $this->qb->update();

        return $this;
    }

    public function delete(): self
    {
        $this->qb->delete();

        return $this;
    }

    public function limit(int $limit): self
    {
        $this->qb->setMaxResults($limit);

        return $this;
    }

    /**
     * @return TEntity|null
     */
    public function getSingleResult(): ?object
    {
        $this->qb->setMaxResults(1);
        $results = $this->getResults();

        return $results[0] ?? null;
    }

    public function getSingleScalarResult(): ?int
    {
        return (int) $this->qb->getQuery()->getSingleScalarResult();
    }

    /**
     * @return list<TEntity>
     */
    public function getResults(): array
    {
        /** @var list<TEntity> $results */
        $results = $this->qb->getQuery()->getResult();

        return $results;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getArrayResults(): array
    {
        return $this->qb->getQuery()->getArrayResult();
    }

    /**
     * @return array<string, TEntity>
     */
    public function getResultsIndexedBy(string $field): array
    {
        $results = array_reduce($this->getQB()->getResults(), function (?array $acc, mixed $item) use ($field) {
            $id = $item->{'get'.ucfirst($field)}();
            if ($id instanceof Uuid) {
                $id = (string) $id;
            }
            $acc[$id] = $item;

            return $acc;
        });

        return is_null($results) ? [] : $results;
    }

    /**
     * @return array<string, TEntity>
     */
    public function getResultsIndexedById(): array
    {
        $results = array_reduce($this->getQB()->getResults(), function (?array $acc, IdentifiableInterface $item) {
            $acc[$item->getId()->__toString()] = $item;

            return $acc;
        });

        return is_null($results) ? [] : $results;
    }

    /**
     * Runs an update or a delete query and returns the number of affected rows.
     */
    public function execute(): int
    {
        return (int) $this->qb->getQuery()->execute();
    }

    /**
     * Reads the rows one by one as arrays, without loading them all in memory.
     *
     * @return iterable<array<string, mixed>>
     */
    public function iterate(): iterable
    {
        /** @var iterable<array<string, mixed>> $rows */
        $rows = $this->qb->getQuery()->toIterable([], AbstractQuery::HYDRATE_ARRAY);

        return $rows;
    }

    public function hasResults(): bool
    {
        $this->qb->select('1 AS present')->setMaxResults(1);

        return [] !== $this->qb->getQuery()->getArrayResult();
    }

    /**
     * Replaces the select part with raw DQL expressions, for example `IDENTITY(card.set) AS set_id`.
     */
    public function selectRaw(string ...$expressions): self
    {
        $this->qb->select(...$expressions);

        return $this;
    }

    /**
     * Adds a raw DQL condition. Bind its parameters with setParameter().
     */
    public function whereRaw(string $dql): self
    {
        $this->qb->andWhere($dql);

        return $this;
    }

    /**
     * Returns the values of one column. An association gives the id of the related entity and a Uuid gives its RFC 4122 string.
     *
     * @return list<bool|float|int|string|\DateTimeInterface|null>
     */
    public function pluck(string $field, ?string $customAlias = null): array
    {
        [$expression, $uuidAssociation] = $this->columnExpression($field, $customAlias);
        $this->qb->select($expression.' AS value');

        return array_values(array_map(
            fn (array $row) => $this->normalizeKey($row['value'], $uuidAssociation),
            $this->qb->getQuery()->getArrayResult(),
        ));
    }

    /**
     * Same as pluck() for a column of strings or uuids. Null values are left out.
     *
     * @return list<string>
     */
    public function pluckStrings(string $field, ?string $customAlias = null): array
    {
        return array_map(
            static fn (bool|float|int|string $value): string => (string) $value,
            array_values(array_filter($this->pluck($field, $customAlias), 'is_scalar')),
        );
    }

    /**
     * Same as pluck() for a column of integers. Null values are left out.
     *
     * @return list<int>
     */
    public function pluckInts(string $field, ?string $customAlias = null): array
    {
        return array_map(
            static fn (bool|float|int|string $value): int => (int) $value,
            array_values(array_filter($this->pluck($field, $customAlias), 'is_scalar')),
        );
    }

    /**
     * Counts the rows by value of a column and returns `value => count`. An association is grouped by the id of the related entity.
     *
     * @return array<string, int>
     */
    public function countBy(string $groupField, string $countField = 'id', bool $distinct = false, ?string $groupAlias = null, ?string $countAlias = null): array
    {
        $counts = [];
        foreach ($this->countGroups($groupField, $countField, $distinct, $groupAlias, $countAlias) as $value => $total) {
            $counts[(string) $value] = $total;
        }

        return $counts;
    }

    /**
     * Same as countBy() for a column of integers, such as the id of an entity with an integer id.
     *
     * @return array<int, int>
     */
    public function countByInts(string $groupField, string $countField = 'id', bool $distinct = false, ?string $groupAlias = null, ?string $countAlias = null): array
    {
        $counts = [];
        foreach ($this->countGroups($groupField, $countField, $distinct, $groupAlias, $countAlias) as $value => $total) {
            $counts[(int) $value] = $total;
        }

        return $counts;
    }

    public function complexQuery(callable $callable): self
    {
        $complexBuilder = new ComplexBuilder($this);
        $conditions = $callable($complexBuilder);

        if (!is_null($conditions)) {
            $this->qb->andWhere($conditions);
        }

        return $this;
    }

    public function getAlias(?string $customAlias): string
    {
        return null !== $customAlias ? $customAlias : self::$alias;
    }

    public function getAliasField(?string $customAlias, string $field): string
    {
        return $this->getAlias($customAlias).'.'.$field;
    }

    public function setParameter(string $paramName, mixed $value, ?string $type = null): self
    {
        $qb = $this->parentQb ?? $this->qb;

        $qb->setParameter($paramName, $value, $type);

        return $this;
    }

    public function bindParameter(string $base, mixed $value, ?string $type = null): string
    {
        $qb = $this->parentQb ?? $this->qb;
        $paramName = $base.'_'.count($qb->getParameters());
        $qb->setParameter($paramName, $value, $type);

        return $paramName;
    }

    public function getValue(mixed $value): mixed
    {
        if ($value instanceof AbstractUid) {
            return $value->toBinary();
        }

        if (!is_string($value) || !UuidUtils::isUuid($value)) {
            return $value;
        }

        return Uuid::fromString($value)->toBinary();
    }

    public function getQueryBuilder(): QueryBuilder
    {
        return $this->qb;
    }

    /**
     * @return array<array-key, int>
     */
    private function countGroups(string $groupField, string $countField, bool $distinct, ?string $groupAlias, ?string $countAlias): array
    {
        [$expression, $uuidAssociation] = $this->columnExpression($groupField, $groupAlias);
        $counted = $this->getAliasField($countAlias, $countField);
        $this->qb
            ->select($expression.' AS group_value', ($distinct ? 'COUNT(DISTINCT '.$counted.')' : 'COUNT('.$counted.')').' AS total')
            ->groupBy('group_value');

        $counts = [];
        foreach ($this->qb->getQuery()->getArrayResult() as $row) {
            $value = $this->normalizeKey($row['group_value'], $uuidAssociation);
            $counts[is_int($value) ? $value : (string) $value] = (int) $row['total'];
        }

        return $counts;
    }

    /**
     * @return array{string, bool} the DQL expression and whether it gives the binary id of a related entity with a uuid id
     */
    private function columnExpression(string $field, ?string $customAlias): array
    {
        $alias = $this->getAlias($customAlias);
        $metadata = $this->metadataOfAlias($alias);
        if (null === $metadata || !$metadata->hasAssociation($field)) {
            return [$alias.'.'.$field, false];
        }

        $target = $this->getEntityManager()->getClassMetadata($metadata->getAssociationTargetClass($field));
        $idType = $target->getTypeOfField($target->getSingleIdentifierFieldName());

        return ['IDENTITY('.$alias.'.'.$field.')', 'uuid' === $idType];
    }

    private function normalizeKey(mixed $value, bool $uuidAssociation): bool|float|int|string|\DateTimeInterface|null
    {
        if ($value instanceof AbstractUid) {
            return $value->toRfc4122();
        }
        if ($uuidAssociation && is_string($value)) {
            return Uuid::fromBinary($value)->toRfc4122();
        }

        return is_scalar($value) || $value instanceof \DateTimeInterface ? $value : null;
    }

    /**
     * @return ClassMetadata<object>|null
     */
    private function metadataOfAlias(string $alias): ?ClassMetadata
    {
        $roots = $this->qb->getRootAliases();
        $index = array_search($alias, $roots, true);
        if (false !== $index) {
            return $this->getEntityManager()->getClassMetadata($this->qb->getRootEntities()[$index]);
        }

        foreach ($this->qb->getDQLPart('join') as $joins) {
            foreach ($joins as $join) {
                if ($join->getAlias() !== $alias) {
                    continue;
                }
                $path = $join->getJoin();
                if (!str_contains($path, '.')) {
                    return $this->getEntityManager()->getClassMetadata($path);
                }
                [$parentAlias, $association] = explode('.', $path, 2);
                $parent = $this->metadataOfAlias($parentAlias);

                return null === $parent ? null : $this->getEntityManager()->getClassMetadata($parent->getAssociationTargetClass($association));
            }
        }

        return null;
    }
}
