<?php

declare(strict_types=1);

namespace AppoloDev\SFToolboxBundle\Tests\Domain\Repository\Criteria;

use AppoloDev\SFToolboxBundle\Domain\Repository\Criteria\BuilderCriteria;
use AppoloDev\SFToolboxBundle\Domain\Repository\Criteria\BuilderCriteriaInterface;
use AppoloDev\SFToolboxBundle\Domain\Repository\Criteria\GroupAndOrderCriteria;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query\Expr;
use Doctrine\ORM\QueryBuilder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class GroupAndOrderCriteriaTest extends TestCase
{
    /** @return iterable<string, array{\SortDirection|string, string}> */
    public static function directions(): iterable
    {
        yield 'default' => [\SortDirection::Ascending, 'ASC'];
        yield 'enum desc' => [\SortDirection::Descending, 'DESC'];
        yield 'string DESC' => ['DESC', 'DESC'];
        yield 'string asc lowercase' => ['asc', 'ASC'];
    }

    #[DataProvider('directions')]
    public function testOrderAcceptsEnumAndLegacyStrings(\SortDirection|string $direction, string $expected): void
    {
        $dql = $this->repo()->getQB()->order('createdAt', $direction)->getBuilder()->getDQL();

        self::assertStringEndsWith('ORDER BY e.createdAt '.$expected, $dql);
    }

    public function testOrderDefaultsToAscending(): void
    {
        self::assertStringEndsWith('ORDER BY e.createdAt ASC', $this->repo()->getQB()->order('createdAt')->getBuilder()->getDQL());
    }

    public function testOrderRejectsInvalidDirection(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->repo()->getQB()->order('createdAt', 'sideways');
    }

    private function repo(): object
    {
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getExpressionBuilder')->willReturn(new Expr());

        return new class($em) implements BuilderCriteriaInterface {
            use BuilderCriteria;
            use GroupAndOrderCriteria;

            protected static string $alias = 'e';

            public function __construct(private readonly EntityManagerInterface $em)
            {
            }

            public function createQueryBuilder(string $alias): QueryBuilder
            {
                return (new QueryBuilder($this->em))->select($alias)->from('Entity', $alias);
            }
        };
    }
}
