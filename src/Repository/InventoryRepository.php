<?php

namespace App\Repository;

use App\Entity\Item;
use App\Entity\Topic;
use App\Enums\InventoryType;
use App\Utils\Coll;
use Doctrine\ORM\EntityRepository;


class InventoryRepository extends EntityRepository
{
    use Filterable;

    public function getInventoryForTopic(Topic $topic): Coll
    {
        $this->addAndFilter('InventoryType', InventoryType::BOX);
        $this->addAndFilter('Topic', $topic);
        $this->addOrder('ListRank');

        return $this->getMatching();
    }

    /**
     * @return string[]
     */
    public function getBoxTopicIdsForItem(Item $item): array
    {
        return $this->createQueryBuilder('i')
            ->select('DISTINCT t.id')
            ->join('i.Topic', 't')
            ->where('i.Item = :item')
            ->andWhere('i.InventoryType = :type')
            ->andWhere('i.Quantity > 0')
            ->setParameter('item', $item)
            ->setParameter('type', InventoryType::BOX)
            ->orderBy('t.id')
            ->getQuery()
            ->getSingleColumnResult();
    }

}
