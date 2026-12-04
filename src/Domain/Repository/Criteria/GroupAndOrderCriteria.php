<?php

namespace AppoloDev\SFToolboxBundle\Domain\Repository\Criteria;

trait GroupAndOrderCriteria
{
    public function random(): self
    {
        $this->qb->orderBy('rand()');

        return $this;
    }

    /**
     * @param \SortDirection|'ASC'|'DESC'|'asc'|'desc'|string $direction
     */
    public function order(string $field, \SortDirection|string $direction = \SortDirection::Ascending, ?string $customAlias = null): self
    {
        if (is_string($direction)) {
            $direction = match (strtolower($direction)) {
                'asc' => \SortDirection::Ascending,
                'desc' => \SortDirection::Descending,
                default => throw new \InvalidArgumentException(sprintf('Invalid sort direction "%s".', $direction)),
            };
        }

        $this->qb->addOrderBy($this->getAliasField($customAlias, $field), $direction);

        return $this;
    }

    public function groupBy(string $field, ?string $customAlias = null): self
    {
        $this->qb->addGroupBy($this->getAliasField($customAlias, $field));

        return $this;
    }

    public function indexBy(string $field, ?string $customAlias = null): self
    {
        $this->qb->indexBy($this->getAlias($customAlias), $this->getAliasField($customAlias, $field));

        return $this;
    }
}
