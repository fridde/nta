<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Entity\Inventory;
use App\Entity\Item;
use App\Entity\Topic;
use App\Enums\InventoryType;
use App\Enums\Role;
use App\Tests\Support\DatabaseTestCase;

final class ItemCrudControllerTest extends DatabaseTestCase
{
    public function testIndexShowsTopicIdsForPositiveBoxInventory(): void
    {
        $school = $this->createSchool('SCH1', 'Test School');
        $admin = $this->createUser('admin@example.com', [$school], [Role::ADMIN]);

        $item = new Item();
        $item->id = 'abc';
        $item->DetailedLabel = 'Test item';
        $this->em->persist($item);

        $topic1 = $this->createTopic('tema1');
        $topic2 = $this->createTopic('tema2');
        $emptyBoxTopic = $this->createTopic('tema3');
        $extraMaterialTopic = $this->createTopic('tema4');

        $this->createInventory($item, $topic2, InventoryType::BOX, 2);
        $this->createInventory($item, $topic1, InventoryType::BOX, 1);
        $this->createInventory($item, $topic1, InventoryType::BOX, 5);
        $this->createInventory($item, $emptyBoxTopic, InventoryType::BOX, 0);
        $this->createInventory($item, $extraMaterialTopic, InventoryType::EXTRA_MATERIAL, 4);

        $this->em->flush();
        $this->client->loginUser($admin);

        $this->client->request('GET', '/admin/item');

        $this->assertResponseIsSuccessful();
        $content = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('TEMA1-TEMA2', $content);
        $this->assertStringNotContainsString('TEMA3', $content);
        $this->assertStringNotContainsString('TEMA4', $content);
    }

    public function testRepositoryReturnsDistinctBoxTopicIdsForItem(): void
    {
        $item = new Item();
        $item->id = 'abc';
        $this->em->persist($item);

        $topic1 = $this->createTopic('tema1');
        $topic2 = $this->createTopic('tema2');
        $emptyBoxTopic = $this->createTopic('tema3');
        $extraMaterialTopic = $this->createTopic('tema4');

        $this->createInventory($item, $topic2, InventoryType::BOX, 2);
        $this->createInventory($item, $topic1, InventoryType::BOX, 1);
        $this->createInventory($item, $topic1, InventoryType::BOX, 5);
        $this->createInventory($item, $emptyBoxTopic, InventoryType::BOX, 0);
        $this->createInventory($item, $extraMaterialTopic, InventoryType::EXTRA_MATERIAL, 4);
        $this->em->flush();

        $topicIds = $this->em->getRepository(Inventory::class)->getBoxTopicIdsForItem($item);

        $this->assertSame(['tema1', 'tema2'], $topicIds);
    }

    private function createInventory(
        Item $item,
        Topic $topic,
        InventoryType $type,
        int $quantity,
    ): Inventory {
        $inventory = new Inventory();
        $inventory->Item = $item;
        $inventory->Topic = $topic;
        $inventory->InventoryType = $type;
        $inventory->Quantity = $quantity;
        $this->em->persist($inventory);

        return $inventory;
    }
}
