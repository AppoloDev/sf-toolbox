<?php

declare(strict_types=1);

namespace AppoloDev\SFToolboxBundle\Tests\Fixtures;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
class Item
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid')]
    public Uuid $id;

    public function __construct(
        #[ORM\Column] public string $name,
        #[ORM\ManyToOne] #[ORM\JoinColumn(nullable: false)] public Pack $pack,
        #[ORM\Column] public int $level = 1,
    ) {
        $this->id = Uuid::v7();
    }
}
