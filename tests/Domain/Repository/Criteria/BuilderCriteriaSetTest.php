<?php

declare(strict_types=1);

namespace AppoloDev\SFToolboxBundle\Tests\Domain\Repository\Criteria;

use AppoloDev\SFToolboxBundle\Domain\Repository\Criteria\BuilderCriteria;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

class BuilderCriteriaSetTest extends TestCase
{
    public function testSetBindsAStringValueInsteadOfWritingItInTheDql(): void
    {
        $subject = $this->subject();
        $subject->set('name', "x' OR 1=1 --");

        self::assertStringNotContainsString('OR 1=1', $subject->getBuilder()->getDQL());
        self::assertSame("x' OR 1=1 --", $subject->getBuilder()->getParameters()->first()->getValue());
    }

    public function testSetBindsADateTimeValue(): void
    {
        $now = new \DateTimeImmutable('2026-12-24 14:27:30');
        $subject = $this->subject();
        $subject->set('lastUsedAt', $now);

        self::assertStringNotContainsString('2026-12-24', $subject->getBuilder()->getDQL());
        self::assertSame($now, $subject->getBuilder()->getParameters()->first()->getValue());
    }

    public function testSetConvertsAUuidToBinaryWithTheUuidType(): void
    {
        $uuid = Uuid::v7();
        $subject = $this->subject();
        $subject->set('owner', $uuid);

        $parameter = $subject->getBuilder()->getParameters()->first();
        self::assertSame($uuid->toBinary(), $parameter->getValue());
        self::assertSame('uuid', $parameter->getType());
    }

    public function testSetKeepsOneParameterPerField(): void
    {
        $subject = $this->subject();
        $subject->set('name', 'a')->set('label', 'b');

        self::assertCount(2, $subject->getBuilder()->getParameters());
        self::assertMatchesRegularExpression('/SET e\.name = :\w+, e\.label = :\w+/', $subject->getBuilder()->getDQL());
    }

    private function subject(): object
    {
        $qb = (new QueryBuilder($this->createStub(EntityManagerInterface::class)))->update('App\Entity\Thing', 'e');

        return new class($qb) {
            use BuilderCriteria;

            protected static string $alias = 'e';

            public function __construct(QueryBuilder $qb)
            {
                $this->qb = $qb;
            }
        };
    }
}
