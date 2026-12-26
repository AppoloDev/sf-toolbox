<?php

declare(strict_types=1);

namespace AppoloDev\SFToolboxBundle\Tests\Fixtures;

use AppoloDev\SFToolboxBundle\Domain\Repository\Criteria\BuilderCriteria;
use AppoloDev\SFToolboxBundle\Domain\Repository\Criteria\BuilderCriteriaInterface;
use AppoloDev\SFToolboxBundle\Domain\Repository\Criteria\GroupAndOrderCriteria;
use AppoloDev\SFToolboxBundle\Domain\Repository\Criteria\JoinCriteria;
use AppoloDev\SFToolboxBundle\Domain\Repository\Criteria\WhereCriteria;
use Doctrine\ORM\EntityRepository;

/**
 * @extends EntityRepository<Item>
 */
class ItemRepository extends EntityRepository implements BuilderCriteriaInterface
{
    /** @use BuilderCriteria<Item> */
    use BuilderCriteria;
    use GroupAndOrderCriteria;
    use JoinCriteria;
    use WhereCriteria;

    protected static string $alias = 'item';
}
