<?php

namespace App\Repository;

use App\Entity\Inventory;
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
     * @return Inventory[]
     */
    public function getStockroomInventory(): array
    {
        $inventory = $this->createQueryBuilder('i')
            ->addSelect('item')
            ->join('i.Item', 'item')
            ->where('i.InventoryType = :type')
            ->setParameter('type', InventoryType::STOCKROOM)
            ->getQuery()
            ->getResult();

        usort($inventory, [self::class, 'compareStockroomInventory']);

        return $inventory;
    }

    private static function compareStockroomInventory(Inventory $a, Inventory $b): int
    {
        $aPlacement = (string) ($a->Item->Placement ?? '');
        $bPlacement = (string) ($b->Item->Placement ?? '');
        $aHasNumbers = self::placementContainsNumbers($aPlacement);
        $bHasNumbers = self::placementContainsNumbers($bPlacement);

        if ($aHasNumbers !== $bHasNumbers) {
            return $aHasNumbers ? -1 : 1;
        }

        return strnatcasecmp($aPlacement, $bPlacement)
            ?: strcmp($a->Item->id, $b->Item->id);
    }

    private static function placementContainsNumbers(string $placement): bool
    {
        return preg_match('/\d/', $placement) === 1;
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
