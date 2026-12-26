<?php

declare(strict_types=1);

namespace AppoloDev\SFToolboxBundle\Tests\Domain\Repository\Criteria;

use AppoloDev\SFToolboxBundle\Tests\Fixtures\Item;
use AppoloDev\SFToolboxBundle\Tests\Fixtures\ItemRepository;
use AppoloDev\SFToolboxBundle\Tests\Fixtures\Pack;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Types\Type;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Doctrine\Types\UuidType;

class BuilderCriteriaQueriesTest extends TestCase
{
    private EntityManager $em;
    private ItemRepository $repository;
    private Pack $base;
    private Pack $promo;

    protected function setUp(): void
    {
        if (!Type::hasType('uuid')) {
            Type::addType('uuid', UuidType::class);
        }
        $config = ORMSetup::createAttributeMetadataConfig([__DIR__.'/../../../Fixtures'], true);
        $config->enableNativeLazyObjects(true);
        $this->em = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $config), $config);
        (new SchemaTool($this->em))->createSchema($this->em->getMetadataFactory()->getAllMetadata());

        $this->base = new Pack('base');
        $this->promo = new Pack('promo');
        foreach ([$this->base, $this->promo] as $pack) {
            $this->em->persist($pack);
        }
        foreach ([['a', $this->base, 1], ['b', $this->base, 2], ['c', $this->base, 2], ['d', $this->promo, 3]] as [$name, $pack, $level]) {
            $this->em->persist(new Item($name, $pack, $level));
        }
        $this->em->flush();
        $this->repository = new ItemRepository($this->em, $this->em->getClassMetadata(Item::class));
    }

    public function testCountByGroupsByAnAssociationWithTheUuidAsAString(): void
    {
        $counts = $this->repository->getQB()->countBy('pack');

        self::assertSame([$this->base->id->toRfc4122() => 3, $this->promo->id->toRfc4122() => 1], $counts);
    }

    public function testCountByGroupsByAScalarField(): void
    {
        self::assertSame([1 => 1, 2 => 2, 3 => 1], $this->repository->getQB()->countByInts('level'));
    }

    public function testCountByCanCountDistinctValues(): void
    {
        self::assertSame([$this->base->id->toRfc4122() => 2, $this->promo->id->toRfc4122() => 1], $this->repository->getQB()->countBy('pack', 'level', true));
    }

    public function testCountByUsesTheConditionsAlreadyAdded(): void
    {
        self::assertSame([$this->base->id->toRfc4122() => 2], $this->repository->getQB()->eq('level', 2)->countBy('pack'));
    }

    public function testCountByFindsTheEntityOfAJoinedAlias(): void
    {
        $counts = $this->repository->getQB()->with('pack', 'pack')->countBy('id', 'id', false, 'pack');

        self::assertSame([$this->base->id->toRfc4122() => 3, $this->promo->id->toRfc4122() => 1], $counts);
    }

    public function testPluckReturnsUuidsAsStringsInQueryOrder(): void
    {
        $ids = $this->repository->getQB()->eq('name', 'a')->pluck('id');

        self::assertCount(1, $ids);
        self::assertIsString($ids[0]);
        self::assertSame(36, strlen($ids[0]));
    }

    public function testPluckOfAnAssociationReturnsTheRelatedId(): void
    {
        self::assertSame([$this->promo->id->toRfc4122()], $this->repository->getQB()->eq('name', 'd')->pluck('pack'));
    }

    public function testPluckOfAScalarField(): void
    {
        self::assertSame([1, 2, 2, 3], $this->repository->getQB()->whereRaw('item.level > 0')->pluck('level'));
    }

    public function testPluckStringsAndPluckIntsReturnTypedLists(): void
    {
        self::assertSame([$this->base->id->toRfc4122(), $this->base->id->toRfc4122(), $this->base->id->toRfc4122(), $this->promo->id->toRfc4122()], $this->repository->getQB()->order('level')->pluckStrings('pack'));
        self::assertSame([1, 2, 2, 3], $this->repository->getQB()->order('level')->pluckInts('level'));
    }

    public function testHasResults(): void
    {
        self::assertTrue($this->repository->getQB()->eq('name', 'a')->hasResults());
        self::assertFalse($this->repository->getQB()->eq('name', 'zzz')->hasResults());
    }

    public function testWhereRawAndSelectRawChainWithSetParameter(): void
    {
        $rows = $this->repository->getQB()->whereRaw('item.level = :level')->setParameter('level', 2)->selectRaw('item.name AS name')->getArrayResults();

        self::assertEqualsCanonicalizing([['name' => 'b'], ['name' => 'c']], $rows);
    }

    public function testIterateYieldsArrayRows(): void
    {
        $rows = iterator_to_array($this->repository->getQB()->selectRaw('item.name AS name')->whereRaw('item.level = 3')->iterate(), false);

        self::assertSame([['name' => 'd']], $rows);
    }

    public function testExecuteReturnsTheNumberOfDeletedRows(): void
    {
        self::assertSame(2, $this->repository->getQB()->delete()->eq('level', 2)->execute());
        self::assertSame(2, $this->repository->count([]));
    }

    public function testGetResultsReturnsTheEntities(): void
    {
        $items = $this->repository->getQB()->eq('level', 3)->getResults();

        self::assertCount(1, $items);
        self::assertSame('d', $items[0]->name);
        self::assertSame('d', $this->repository->getQB()->eq('level', 3)->getSingleResult()?->name);
    }
}
