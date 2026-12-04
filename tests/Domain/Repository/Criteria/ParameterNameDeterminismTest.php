<?php

declare(strict_types=1);

namespace AppoloDev\SFToolboxBundle\Tests\Domain\Repository\Criteria;

use AppoloDev\SFToolboxBundle\Domain\Repository\Criteria\BuilderCriteria;
use AppoloDev\SFToolboxBundle\Domain\Repository\Criteria\BuilderCriteriaInterface;
use AppoloDev\SFToolboxBundle\Domain\Repository\Criteria\ComplexBuilder;
use AppoloDev\SFToolboxBundle\Domain\Repository\Criteria\WhereCriteria;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query\Expr;
use Doctrine\ORM\QueryBuilder;
use PHPUnit\Framework\TestCase;

/**
 * Le query cache Doctrine est indexé par le texte DQL : des noms de paramètres
 * aléatoires (uniqid) créaient une entrée de cache par appel.
 */
class ParameterNameDeterminismTest extends TestCase
{
    public function testSameQueryBuiltTwiceProducesIdenticalDql(): void
    {
        $build = fn (): string => $this->repo()->getQB()
            ->eq('status', 'active')
            ->complexQuery(fn (ComplexBuilder $cb) => $cb->orX($cb->eq('status', 'x'), $cb->between('date', '2020-01-01', '2021-01-01')))
            ->getBuilder()->getDQL();

        self::assertSame($build(), $build());
    }

    public function testSameFieldUsedTwiceGetsDistinctParameters(): void
    {
        $qb = $this->repo()->getQB()->gte('price', 1)->lte('price', 10)->getBuilder();

        self::assertSame(['valueprice_0' => 1, 'valueprice_1' => 10], $this->params($qb));
        self::assertStringContainsString('e.price >= :valueprice_0 AND e.price <= :valueprice_1', $qb->getDQL());
    }

    public function testBetweenAndSearchGetDistinctParameters(): void
    {
        $qb = $this->repo()->getQB()
            ->complexQuery(fn (ComplexBuilder $cb) => $cb->andX(
                $cb->between('date', 'a', 'b'),
                $cb->searchIntoFields('foo bar', ['name']),
            ))
            ->getBuilder();

        self::assertSame(['fromdate_0', 'todate_1', 'name_2', 'name_3'], array_keys($this->params($qb)));
    }

    public function testSubQueryParametersAreIndexedOnParentQueryBuilder(): void
    {
        $parent = $this->repo()->getQB()->eq('status', 'a');
        $parentQb = $parent->getBuilder();

        $sub = $this->repo()->getSubQb($parentQb, 's')->eq('status', 'b');

        self::assertSame(['valuestatus_0' => 'a', 'valuestatus_1' => 'b'], $this->params($parentQb));
        self::assertStringContainsString(':valuestatus_1', $sub->getBuilder()->getDQL());
    }

    /** @return array<string, mixed> */
    private function params(QueryBuilder $qb): array
    {
        $out = [];
        foreach ($qb->getParameters() as $p) {
            $out[$p->getName()] = $p->getValue();
        }

        return $out;
    }

    private function repo(): object
    {
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getExpressionBuilder')->willReturn(new Expr());

        return new class($em) implements BuilderCriteriaInterface {
            use BuilderCriteria;
            use WhereCriteria;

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
