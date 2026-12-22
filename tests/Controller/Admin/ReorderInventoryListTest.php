<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Entity\Inventory;
use App\Entity\Item;
use App\Entity\Topic;
use App\Enums\InventoryType;
use App\Enums\Role;
use App\Tests\Support\DatabaseTestCase;

final class ReorderInventoryListTest extends DatabaseTestCase
{
    public function testAdminPageShowsTopicSelectorSaveButtonAndListContainer(): void
    {
        $school = $this->createSchool('SCH1', 'Test School');
        $admin = $this->createUser('admin@example.com', [$school], [Role::ADMIN]);
        $this->createTopic('tema1', name: 'Tema ett');
        $this->createTopic('tema2', name: 'Tema två');
        $this->em->flush();

        $this->client->loginUser($admin);
        $this->client->request('GET', '/admin/reorder-inventory-list');

        $this->assertResponseIsSuccessful();
        $content = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('inventory-sort-topic', $content);
        $this->assertStringContainsString('Spara', $content);
        $this->assertStringContainsString('data-inventorysort', $content);
        $this->assertStringContainsString('Tema ett', $content);
        $this->assertStringContainsString('Tema två', $content);
    }

    public function testGetInventoryListReturnsIdAndLabelOrderedByListRank(): void
    {
        $school = $this->createSchool('SCH1', 'Test School');
        $admin = $this->createUser('admin@example.com', [$school], [Role::ADMIN]);
        $topic = $this->createTopic('tema1');

        $itemA = $this->createItem('item-a', 'Item A');
        $itemB = $this->createItem('item-b', 'Item B');
        $itemC = $this->createItem('item-c', 'Item C');

        $inventoryA = $this->createInventory($itemA, $topic, InventoryType::BOX, 1, 2);
        $inventoryB = $this->createInventory($itemB, $topic, InventoryType::BOX, 2, 0);
        $inventoryC = $this->createInventory($itemC, $topic, InventoryType::BOX, 3, 1);
        $this->em->flush();

        $this->client->loginUser($admin);
        $this->client->request('GET', '/api/get-inventory-list/tema1');

        $this->assertResponseIsSuccessful();
        $data = json_decode((string) $this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame([
            [
                'id' => $inventoryB->id,
                'label' => 'Item B',
                'desc' => 'Item B',
                'amount' => 2,
                'comment' => '',
                'counted' => false,
            ],
            [
                'id' => $inventoryC->id,
                'label' => 'Item C',
                'desc' => 'Item C',
                'amount' => 3,
                'comment' => '',
                'counted' => false,
            ],
            [
                'id' => $inventoryA->id,
                'label' => 'Item A',
                'desc' => 'Item A',
                'amount' => 1,
                'comment' => '',
                'counted' => false,
            ],
        ], $data['rows']);
    }

    public function testSaveOrderUpdatesListRankForTopicOnly(): void
    {
        $school = $this->createSchool('SCH1', 'Test School');
        $admin = $this->createUser('admin@example.com', [$school], [Role::ADMIN]);
        $topic = $this->createTopic('tema1');
        $otherTopic = $this->createTopic('tema2');

        $itemA = $this->createItem('item-a', 'Item A');
        $itemB = $this->createItem('item-b', 'Item B');
        $itemC = $this->createItem('item-c', 'Item C');

        $inventoryA = $this->createInventory($itemA, $topic, InventoryType::BOX, 1, 0);
        $inventoryB = $this->createInventory($itemB, $topic, InventoryType::BOX, 2, 1);
        $inventoryC = $this->createInventory($itemC, $topic, InventoryType::BOX, 3, 2);
        $otherTopicInventory = $this->createInventory($itemA, $otherTopic, InventoryType::BOX, 4, 5);
        $extraMaterialInventory = $this->createInventory($itemB, $topic, InventoryType::EXTRA_MATERIAL, 5, 7);
        $this->em->flush();

        $this->client->loginUser($admin);
        $this->postOrder([
            'topic' => 'tema1',
            'inventoryIds' => [$inventoryC->id, $inventoryA->id, $inventoryB->id],
        ]);

        $this->assertResponseIsSuccessful();
        $data = json_decode((string) $this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertTrue($data['success']);

        $em = $this->freshEm();
        $inventoryRepository = $em->getRepository(Inventory::class);

        $this->assertSame(0, $inventoryRepository->find($inventoryC->id)->ListRank);
        $this->assertSame(1, $inventoryRepository->find($inventoryA->id)->ListRank);
        $this->assertSame(2, $inventoryRepository->find($inventoryB->id)->ListRank);
        $this->assertSame(5, $inventoryRepository->find($otherTopicInventory->id)->ListRank);
        $this->assertSame(7, $inventoryRepository->find($extraMaterialInventory->id)->ListRank);
    }

    public function testSaveRejectsInvalidOrders(): void
    {
        $school = $this->createSchool('SCH1', 'Test School');
        $admin = $this->createUser('admin@example.com', [$school], [Role::ADMIN]);
        $topic = $this->createTopic('tema1');
        $otherTopic = $this->createTopic('tema2');

        $itemA = $this->createItem('item-a', 'Item A');
        $itemB = $this->createItem('item-b', 'Item B');

        $inventoryA = $this->createInventory($itemA, $topic, InventoryType::BOX, 1, 0);
        $inventoryB = $this->createInventory($itemB, $topic, InventoryType::BOX, 2, 1);
        $otherTopicInventory = $this->createInventory($itemA, $otherTopic, InventoryType::BOX, 3, 0);
        $this->em->flush();

        $this->client->loginUser($admin);

        $invalidPayloads = [
            ['topic' => 'unknown', 'inventoryIds' => [$inventoryA->id, $inventoryB->id]],
            ['topic' => 'tema1', 'inventoryIds' => [$inventoryA->id, $otherTopicInventory->id]],
            ['topic' => 'tema1', 'inventoryIds' => [$inventoryA->id]],
            ['topic' => 'tema1', 'inventoryIds' => [$inventoryA->id, $inventoryA->id]],
            ['topic' => 'tema1', 'inventoryIds' => ['foo', $inventoryB->id]],
        ];

        foreach ($invalidPayloads as $payload) {
            $this->postOrder($payload);

            $this->assertResponseStatusCodeSame(400);
            $data = json_decode((string) $this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
            $this->assertArrayHasKey('error', $data);
        }

        $em = $this->freshEm();
        $inventoryRepository = $em->getRepository(Inventory::class);
        $this->assertSame(0, $inventoryRepository->find($inventoryA->id)->ListRank);
        $this->assertSame(1, $inventoryRepository->find($inventoryB->id)->ListRank);
    }

    public function testNonAdminCannotAccessPageOrSaveOrder(): void
    {
        $school = $this->createSchool('SCH1', 'Test School');
        $activeUser = $this->createActiveUser('user@example.com', [$school]);
        $topic = $this->createTopic('tema1');
        $item = $this->createItem('item-a', 'Item A');
        $inventory = $this->createInventory($item, $topic, InventoryType::BOX, 1, 0);
        $this->em->flush();

        $this->client->loginUser($activeUser);

        $this->client->request('GET', '/admin/reorder-inventory-list');
        $this->assertResponseStatusCodeSame(403);

        $this->postOrder([
            'topic' => 'tema1',
            'inventoryIds' => [$inventory->id],
        ]);
        $this->assertResponseStatusCodeSame(403);

        $em = $this->freshEm();
        $this->assertSame(0, $em->getRepository(Inventory::class)->find($inventory->id)->ListRank);
    }

    private function postOrder(array $payload): void
    {
        $this->client->request(
            'POST',
            '/admin/save-inventory-list-order',
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode($payload, JSON_THROW_ON_ERROR),
        );
    }

    private function createItem(string $id, string $label): Item
    {
        $item = new Item();
        $item->id = $id;
        $item->DetailedLabel = $label;
        $item->UserInfo = '';
        $this->em->persist($item);

        return $item;
    }

    private function createInventory(
        Item $item,
        Topic $topic,
        InventoryType $type,
        int $quantity,
        int $listRank,
    ): Inventory {
        $inventory = new Inventory();
        $inventory->Item = $item;
        $inventory->Topic = $topic;
        $inventory->InventoryType = $type;
        $inventory->Quantity = $quantity;
        $inventory->ListRank = $listRank;
        $this->em->persist($inventory);

        return $inventory;
    }
}
