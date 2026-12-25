<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Entity\Inventory;
use App\Entity\InventoryStatusUpdate;
use App\Entity\Item;
use App\Enums\InventoryType;
use App\Enums\Role;
use App\Tests\Support\DatabaseTestCase;
use Symfony\Component\HttpFoundation\Response;

final class StockroomInventoryTest extends DatabaseTestCase
{
    public function testAdminPageShowsStockroomInventoryWithStatusOptions(): void
    {
        $school = $this->createSchool('SCH1', 'Test School');
        $admin = $this->createUser('admin@example.com', [$school], [Role::ADMIN]);

        $stockroomItem = $this->createItem('abc', 'Stockroom label', 'A1');
        $this->createInventory($stockroomItem, InventoryType::STOCKROOM, 7);

        $boxItem = $this->createItem('xyz', 'Box label', 'B2');
        $this->createInventory($boxItem, InventoryType::BOX, 3);
        $this->em->flush();

        $this->client->loginUser($admin);
        $this->client->request('GET', '/admin/stockroom-inventory');

        $this->assertResponseIsSuccessful();
        $content = (string) $this->client->getResponse()->getContent();

        $this->assertStringContainsString('Inventera lagret', $content);
        $this->assertStringContainsString('/admin/stockroom-inventory', $content);
        $this->assertStringContainsString('Spara inventeringen', $content);
        $this->assertStringContainsString('A1', $content);
        $this->assertStringContainsString('ABC', $content);
        $this->assertStringContainsString('Stockroom label', $content);
        $this->assertStringContainsString('<strong class="stockroom-quantity">7</strong>', $content);
        $this->assertStringContainsString('value="?"', $content);
        $this->assertStringContainsString('value="OK"', $content);
        $this->assertStringContainsString('value="X"', $content);
        $this->assertStringContainsString('bg-success', $content);
        $this->assertStringContainsString('bg-danger', $content);

        $this->assertStringNotContainsString('Box label', $content);
        $this->assertStringNotContainsString('data-placement="B2"', $content);
    }

    public function testStockroomInventoryIsSortedAndSeparatedByPlacement(): void
    {
        $school = $this->createSchool('SCH1', 'Test School');
        $admin = $this->createUser('admin@example.com', [$school], [Role::ADMIN]);

        $inventory = [
            'a2_later' => $this->createInventory($this->createItem('ddd', 'A2 later', 'A2'), InventoryType::STOCKROOM, 1),
            'a2_first' => $this->createInventory($this->createItem('bbb', 'A2 first', 'A2'), InventoryType::STOCKROOM, 2),
            'a10' => $this->createInventory($this->createItem('ccc', 'A10 item', 'A10'), InventoryType::STOCKROOM, 3),
            'b2' => $this->createInventory($this->createItem('aaa', 'B2 item', 'B2'), InventoryType::STOCKROOM, 4),
            'kallare' => $this->createInventory($this->createItem('fff', 'Källare item', 'Källare 3'), InventoryType::STOCKROOM, 5),
            'hylla' => $this->createInventory($this->createItem('eee', 'Hylla item', 'Hylla'), InventoryType::STOCKROOM, 6),
            'zon' => $this->createInventory($this->createItem('ggg', 'Zon item', 'Zon'), InventoryType::STOCKROOM, 7),
        ];
        $this->em->flush();

        $this->client->loginUser($admin);
        $crawler = $this->client->request('GET', '/admin/stockroom-inventory');

        $this->assertResponseIsSuccessful();
        $rows = $crawler->filter('.stockroom-inventory-item');

        $expectedOrder = [
            $inventory['a2_first'],
            $inventory['a2_later'],
            $inventory['a10'],
            $inventory['b2'],
            $inventory['kallare'],
            $inventory['hylla'],
            $inventory['zon'],
        ];
        $expectedIds = array_map(
            static fn(Inventory $entry): string => (string) $entry->id,
            $expectedOrder,
        );

        $actualIds = [];
        $previousPlacement = null;
        foreach ($rows as $index => $node) {
            $actualIds[] = $node->getAttribute('data-inventory-id');
            $placement = $node->getAttribute('data-placement');

            $hasSeparator = str_contains($node->getAttribute('class'), 'stockroom-placement-separator');
            $shouldHaveSeparator = $index > 0 && $placement !== $previousPlacement;
            $this->assertSame(
                $shouldHaveSeparator,
                $hasSeparator,
                sprintf('Unexpected placement separator for row %d.', $index),
            );

            $previousPlacement = $placement;
        }

        $this->assertSame($expectedIds, $actualIds);
    }

    public function testSaveStockroomInventoryCreatesStatusUpdatesForDecidedItems(): void
    {
        $school = $this->createSchool('SCH1', 'Test School');
        $admin = $this->createUser('admin@example.com', [$school], [Role::ADMIN]);

        $okItem = $this->createItem('aaa', 'OK item', 'A1');
        $xItem = $this->createItem('bbb', 'X item', 'A2');
        $undecidedItem = $this->createItem('ccc', 'Undecided item', 'B1');
        $okInventory = $this->createInventory($okItem, InventoryType::STOCKROOM, 1);
        $xInventory = $this->createInventory($xItem, InventoryType::STOCKROOM, 2);
        $undecidedInventory = $this->createInventory($undecidedItem, InventoryType::STOCKROOM, 3);
        $this->em->flush();

        $before = new \DateTime();
        $this->client->loginUser($admin);
        $this->postInventoryUpdates([
            ['inventoryId' => $okInventory->id, 'status' => 'OK'],
            ['inventoryId' => $xInventory->id, 'status' => 'X'],
            ['inventoryId' => $undecidedInventory->id, 'status' => '?'],
        ]);
        $after = new \DateTime();

        $this->assertResponseIsSuccessful();
        $data = json_decode((string) $this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertTrue($data['success']);
        $this->assertSame([$undecidedInventory->id], $data['remainingInventoryIds']);

        $em = $this->freshEm();
        $updates = $em->getRepository(InventoryStatusUpdate::class)->findAll();
        $this->assertCount(2, $updates);

        $updatesByItemId = [];
        foreach ($updates as $update) {
            $updatesByItemId[$update->Item->id] = $update;
            $this->assertGreaterThanOrEqual($before->getTimestamp() - 1, $update->Date->getTimestamp());
            $this->assertLessThanOrEqual($after->getTimestamp() + 1, $update->Date->getTimestamp());
        }

        $this->assertArrayHasKey('aaa', $updatesByItemId);
        $this->assertTrue($updatesByItemId['aaa']->Sufficient);
        $this->assertArrayHasKey('bbb', $updatesByItemId);
        $this->assertFalse($updatesByItemId['bbb']->Sufficient);
        $this->assertArrayNotHasKey('ccc', $updatesByItemId);
    }

    public function testSaveStockroomInventoryRejectsInvalidUpdates(): void
    {
        $school = $this->createSchool('SCH1', 'Test School');
        $admin = $this->createUser('admin@example.com', [$school], [Role::ADMIN]);

        $item = $this->createItem('abc', 'Stockroom label', 'A1');
        $stockroomInventory = $this->createInventory($item, InventoryType::STOCKROOM, 1);
        $boxInventory = $this->createInventory($item, InventoryType::BOX, 2);
        $this->em->flush();

        $this->client->loginUser($admin);
        $invalidPayloads = [
            [],
            ['updates' => 'not-an-array'],
            ['updates' => [['inventoryId' => $boxInventory->id, 'status' => 'OK']]],
            ['updates' => [['inventoryId' => 999999, 'status' => 'OK']]],
            ['updates' => [['inventoryId' => 'abc', 'status' => 'OK']]],
            ['updates' => [['inventoryId' => $stockroomInventory->id, 'status' => 'MAYBE']]],
            ['updates' => [
                ['inventoryId' => $stockroomInventory->id, 'status' => 'OK'],
                ['inventoryId' => $stockroomInventory->id, 'status' => 'X'],
            ]],
        ];

        foreach ($invalidPayloads as $payload) {
            $this->client->request(
                'POST',
                '/admin/save-stockroom-inventory',
                [],
                [],
                ['CONTENT_TYPE' => 'application/json'],
                json_encode($payload, JSON_THROW_ON_ERROR),
            );

            $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
            $data = json_decode((string) $this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
            $this->assertArrayHasKey('error', $data);
        }

        $em = $this->freshEm();
        $this->assertCount(0, $em->getRepository(InventoryStatusUpdate::class)->findAll());
    }

    public function testNonAdminCannotAccessStockroomInventory(): void
    {
        $school = $this->createSchool('SCH1', 'Test School');
        $activeUser = $this->createActiveUser('user@example.com', [$school]);
        $item = $this->createItem('abc', 'Stockroom label', 'A1');
        $this->createInventory($item, InventoryType::STOCKROOM, 1);
        $this->em->flush();

        $this->client->loginUser($activeUser);
        $this->client->request('GET', '/admin/stockroom-inventory');

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function testNonAdminCannotSaveStockroomInventory(): void
    {
        $school = $this->createSchool('SCH1', 'Test School');
        $activeUser = $this->createActiveUser('user@example.com', [$school]);
        $item = $this->createItem('abc', 'Stockroom label', 'A1');
        $inventory = $this->createInventory($item, InventoryType::STOCKROOM, 1);
        $this->em->flush();

        $this->client->loginUser($activeUser);
        $this->postInventoryUpdates([
            ['inventoryId' => $inventory->id, 'status' => 'OK'],
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $em = $this->freshEm();
        $this->assertCount(0, $em->getRepository(InventoryStatusUpdate::class)->findAll());
    }

    private function postInventoryUpdates(array $updates): void
    {
        $this->client->request(
            'POST',
            '/admin/save-stockroom-inventory',
            [],
            [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode(['updates' => $updates], JSON_THROW_ON_ERROR),
        );
    }

    private function createItem(string $id, string $label, ?string $placement): Item
    {
        $item = new Item();
        $item->id = $id;
        $item->DetailedLabel = $label;
        $item->Placement = $placement;
        $this->em->persist($item);

        return $item;
    }

    private function createInventory(Item $item, InventoryType $type, int $quantity): Inventory
    {
        $inventory = new Inventory();
        $inventory->Item = $item;
        $inventory->InventoryType = $type;
        $inventory->Quantity = $quantity;
        $this->em->persist($inventory);

        return $inventory;
    }
}
