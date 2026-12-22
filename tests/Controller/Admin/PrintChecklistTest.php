<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Entity\Inventory;
use App\Entity\Item;
use App\Entity\Topic;
use App\Enums\InventoryType;
use App\Enums\ListType;
use App\Enums\Role;
use App\Tests\Support\DatabaseTestCase;
use Symfony\Component\HttpFoundation\Response;

final class PrintChecklistTest extends DatabaseTestCase
{
    public function testAdminPageShowsRenamedMenuListTypesAndCreatePdfButton(): void
    {
        $school = $this->createSchool('SCH1', 'Test School');
        $admin = $this->createUser('admin@example.com', [$school], [Role::ADMIN]);
        $this->createTopic('tema1', name: 'Tema ett');
        $this->em->flush();

        $this->client->loginUser($admin);
        $this->client->request('GET', '/admin/create-box-inventory');

        $this->assertResponseIsSuccessful();
        $content = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('Skriv ut checklista', $content);
        $this->assertStringNotContainsString('Skapa inventeringslista', $content);
        $this->assertStringContainsString('topic-selector', $content);
        $this->assertStringContainsString('list-type-selector', $content);
        $this->assertStringContainsString('Create PDF', $content);
        $this->assertStringContainsString('data-inventorylist-print-url-value', $content);

        foreach (ListType::cases() as $listType) {
            $this->assertStringContainsString('value="' . $listType->name . '"', $content);
        }
    }

    public function testTopicSelectorOnlyShowsTopicsThatNeedBoxes(): void
    {
        $school = $this->createSchool('SCH1', 'Test School');
        $admin = $this->createUser('admin@example.com', [$school], [Role::ADMIN]);
        $this->createTopic('tema1', needsBoxes: true, name: 'Behöver lådor');
        $this->createTopic('tema2', needsBoxes: false, name: 'Behöver inte lådor');
        $this->em->flush();

        $this->client->loginUser($admin);
        $this->client->request('GET', '/admin/create-box-inventory');

        $this->assertResponseIsSuccessful();
        $content = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('<option value="tema1">Behöver lådor</option>', $content);
        $this->assertStringNotContainsString('tema2', $content);
        $this->assertStringNotContainsString('Behöver inte lådor', $content);
    }

    public function testArialIsUsedForSpecifiedColumns(): void
    {
        $school = $this->createSchool('SCH1', 'Test School');
        $admin = $this->createUser('admin@example.com', [$school], [Role::ADMIN]);
        $topic = $this->createTopic('tema1');
        $item = $this->createItem('abc', 'Label A', 'Simple A', placement: 'Placement A', staffInfo: ['Anna'], userInfo: 'Info');
        $this->createInventory($item, $topic, InventoryType::BOX, 2, 0);
        $this->em->flush();

        $this->client->loginUser($admin);

        foreach (ListType::cases() as $listType) {
            $this->client->request('GET', '/admin/print-checklist?topic=tema1&listType=' . $listType->name);

            $this->assertResponseIsSuccessful();
            $pdf = (string) $this->client->getResponse()->getContent();
            $this->assertStringContainsString('/BaseFont /Helvetica', $pdf);
            $this->assertStringContainsString('/BaseFont /Courier', $pdf);
        }
    }

    public function testLongChecklistCentersAreWrappedWithoutTruncation(): void
    {
        $school = $this->createSchool('SCH1', 'Test School');
        $admin = $this->createUser('admin@example.com', [$school], [Role::ADMIN]);
        $topic = $this->createTopic('tema1');

        $words = ['alfa', 'beta', 'gamma', 'delta', 'epsilon', 'zeta', 'eta', 'theta', 'iota', 'kappa'];
        $longLabel = implode(' ', $words);
        $item = $this->createItem('abc', $longLabel, placement: 'Placement A', userInfo: 'Räknas');
        $this->createInventory($item, $topic, InventoryType::BOX, 2, 0);
        $this->em->flush();

        $this->client->loginUser($admin);
        $this->client->request('GET', '/admin/print-checklist?topic=tema1&listType=PACK');

        $this->assertResponseIsSuccessful();
        $pdf = (string) $this->client->getResponse()->getContent();
        $this->assertSame(1, preg_match_all('/\/Type\s*\/Page[^s]/', $pdf));
        $text = $this->pdfText($pdf);
        $this->assertStringNotContainsString('...', $text);
        $this->assertAppearsInOrder($text, $words);
    }

    public function testPrintChecklistReturnsOneA4PageForEveryListType(): void
    {
        $school = $this->createSchool('SCH1', 'Test School');
        $admin = $this->createUser('admin@example.com', [$school], [Role::ADMIN]);
        $topic = $this->createTopic('tema1');
        $item = $this->createItem('abc', 'Label A');
        $this->createInventory($item, $topic, InventoryType::BOX, 2, 0);
        $this->em->flush();

        $this->client->loginUser($admin);

        foreach (ListType::cases() as $listType) {
            $this->client->request('GET', '/admin/print-checklist?topic=tema1&listType=' . $listType->name);

            $this->assertResponseIsSuccessful();
            $response = $this->client->getResponse();
            $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
            $this->assertSame(
                sprintf('attachment; filename="checklista-tema1-%s.pdf"', strtolower($listType->name)),
                $response->headers->get('Content-Disposition'),
            );

            $pdf = (string) $response->getContent();
            $this->assertStringStartsWith('%PDF', $pdf);
            $this->assertSame(1, preg_match_all('/\/Type\s*\/Page[^s]/', $pdf));
            $this->assertMatchesRegularExpression('/\/MediaBox\s*\[\s*0\s+0\s+595\.28\s+841\.89\s*\]/', $pdf);
        }
    }

    public function testInventoryListIsRankedByListRankAndShowsCountedBackground(): void
    {
        $school = $this->createSchool('SCH1', 'Test School');
        $admin = $this->createUser('admin@example.com', [$school], [Role::ADMIN]);
        $topic = $this->createTopic('tema1');

        $itemB = $this->createItem('bbb', 'Detailed B', 'Simple B', userInfo: 'Övrig info');
        $itemA = $this->createItem('aaa', 'Detailed A', 'Simple A', userInfo: 'Räknas');
        $itemC = $this->createItem('ccc', 'Detailed C', 'Simple C', userInfo: 'Ej räknad');

        $this->createInventory($itemB, $topic, InventoryType::BOX, 12, 0);
        $this->createInventory($itemA, $topic, InventoryType::BOX, 7, 1);
        $this->createInventory($itemC, $topic, InventoryType::BOX, 3, 2);
        $this->em->flush();

        $this->client->loginUser($admin);
        $this->client->request('GET', '/admin/print-checklist?topic=tema1&listType=INVENTERING');

        $this->assertResponseIsSuccessful();
        $text = $this->pdfText((string) $this->client->getResponse()->getContent());
        $this->assertAppearsInOrder($text, ['Simple B', '12', 'Övrig info', 'Simple A', '7', 'Räknas', 'Simple C', '3', 'Ej räknad']);
        $this->assertStringNotContainsString('Detailed A', $text);
        $this->assertMatchesRegularExpression('/0\.000 g\n[^\n]* re B/', $text);
        $this->assertMatchesRegularExpression('/1\.000 1\.000 1\.000 rg\n[^\n]* re B/', $text);
    }

    public function testPlockListIsRankedByPlacementAndShowsOtherTopics(): void
    {
        $school = $this->createSchool('SCH1', 'Test School');
        $admin = $this->createUser('admin@example.com', [$school], [Role::ADMIN]);
        $topic = $this->createTopic('tema1');
        $otherTopic = $this->createTopic('tema2');

        $itemB = $this->createItem('bb1', 'Label B', placement: 'Placement B');
        $itemA = $this->createItem('aa1', 'Label A', placement: 'Placement A');
        $this->createInventory($itemB, $topic, InventoryType::BOX, 1, 0);
        $this->createInventory($itemA, $topic, InventoryType::BOX, 1, 1);
        $this->createInventory($itemA, $otherTopic, InventoryType::BOX, 1, 0);
        $this->em->flush();

        $this->client->loginUser($admin);
        $this->client->request('GET', '/admin/print-checklist?topic=tema1&listType=PLOCK');

        $this->assertResponseIsSuccessful();
        $text = $this->pdfText((string) $this->client->getResponse()->getContent());
        $this->assertAppearsInOrder($text, ['Placement A', 'AA1', 'Label A', 'TEMA2', 'Placement B', 'BB1', 'Label B']);
    }

    public function testPackListIsRankedByListRankWithUppercaseIdsAndStaffInfo(): void
    {
        $school = $this->createSchool('SCH1', 'Test School');
        $admin = $this->createUser('admin@example.com', [$school], [Role::ADMIN]);
        $topic = $this->createTopic('tema1');

        $itemB = $this->createItem('bb1', 'Label B', staffInfo: ['Anna', 'Bertil']);
        $itemA = $this->createItem('aa1', 'Label A', staffInfo: ['Cesar']);
        $this->createInventory($itemB, $topic, InventoryType::BOX, 4, 0);
        $this->createInventory($itemA, $topic, InventoryType::BOX, 9, 1);
        $this->em->flush();

        $this->client->loginUser($admin);
        $this->client->request('GET', '/admin/print-checklist?topic=tema1&listType=PACK');

        $this->assertResponseIsSuccessful();
        $text = $this->pdfText((string) $this->client->getResponse()->getContent());
        $this->assertAppearsInOrder($text, ['BB1', 'Label B', '4', 'Anna; Bertil', 'AA1', 'Label A', '9', 'Cesar']);
    }

    public function testReturnListIsRankedByItemIdWithUppercaseIds(): void
    {
        $school = $this->createSchool('SCH1', 'Test School');
        $admin = $this->createUser('admin@example.com', [$school], [Role::ADMIN]);
        $topic = $this->createTopic('tema1');

        $itemB = $this->createItem('bb1', 'Label B', placement: 'Placement B');
        $itemA = $this->createItem('aa1', 'Label A', placement: 'Placement A');
        $this->createInventory($itemB, $topic, InventoryType::BOX, 1, 0);
        $this->createInventory($itemA, $topic, InventoryType::BOX, 1, 1);
        $this->em->flush();

        $this->client->loginUser($admin);
        $this->client->request('GET', '/admin/print-checklist?topic=tema1&listType=RETUR');

        $this->assertResponseIsSuccessful();
        $text = $this->pdfText((string) $this->client->getResponse()->getContent());
        $this->assertAppearsInOrder($text, ['AA1', 'Placement A', 'Label A', 'BB1', 'Placement B', 'Label B']);
    }

    public function testPrintChecklistValidatesInput(): void
    {
        $school = $this->createSchool('SCH1', 'Test School');
        $admin = $this->createUser('admin@example.com', [$school], [Role::ADMIN]);
        $this->createTopic('tema1');
        $this->em->flush();

        $this->client->loginUser($admin);

        $this->client->request('GET', '/admin/print-checklist?topic=missing&listType=PLOCK');
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);

        $this->client->request('GET', '/admin/print-checklist?topic=tema1');
        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);

        $this->client->request('GET', '/admin/print-checklist?topic=tema1&listType=UNKNOWN');
        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
    }

    public function testNonAdminCannotAccessPageOrPrintChecklist(): void
    {
        $school = $this->createSchool('SCH1', 'Test School');
        $activeUser = $this->createActiveUser('user@example.com', [$school]);
        $topic = $this->createTopic('tema1');
        $item = $this->createItem('abc', 'Label A');
        $this->createInventory($item, $topic, InventoryType::BOX, 1, 0);
        $this->em->flush();

        $this->client->loginUser($activeUser);

        $this->client->request('GET', '/admin/create-box-inventory');
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $this->client->request('GET', '/admin/print-checklist?topic=tema1&listType=PACK');
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    private function pdfText(string $pdf): string
    {
        $text = '';
        if (preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $matches) !== false) {
            foreach ($matches[1] as $chunk) {
                $decoded = @gzuncompress($chunk);
                if ($decoded === false) {
                    $text .= $chunk . "\n";
                    continue;
                }
                $text .= mb_convert_encoding($decoded, 'UTF-8', 'Windows-1252') . "\n";
            }
        }

        return $text;
    }

    /**
     * @param string[] $needles
     */
    private function assertAppearsInOrder(string $haystack, array $needles): void
    {
        $offset = 0;
        foreach ($needles as $needle) {
            $position = strpos($haystack, $needle, $offset);
            $this->assertNotFalse($position, sprintf('Expected "%s" to appear in the PDF content.', $needle));
            $offset = $position + strlen($needle);
        }
    }

    private function createItem(
        string $id,
        string $label,
        ?string $simpleLabel = null,
        ?string $placement = null,
        ?array $staffInfo = null,
        string $userInfo = '',
    ): Item {
        $item = new Item();
        $item->id = $id;
        $item->DetailedLabel = $label;
        $item->SimpleLabel = $simpleLabel;
        $item->Placement = $placement;
        $item->StaffInfo = $staffInfo;
        $item->UserInfo = $userInfo;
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
