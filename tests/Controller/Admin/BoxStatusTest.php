<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Entity\BoxStatusUpdate;
use App\Enums\Role;
use App\Enums\UpdateType;
use App\Tests\Support\DatabaseTestCase;

final class BoxStatusTest extends DatabaseTestCase
{
    public function testDatePickerIsShownWithSelectedDateAndStatus(): void
    {
        $school = $this->createSchool('SCH1', 'Test School');
        $admin = $this->createUser('admin@example.com', [$school], [Role::ADMIN]);
        $topic = $this->createTopic('tema1');
        $box = $this->createBox('box1', $topic);

        $statusUpdate = new BoxStatusUpdate();
        $statusUpdate->Box = $box;
        $statusUpdate->Type = UpdateType::BOX_IN_STORAGE_READY;
        $statusUpdate->Date = new \DateTime('2026-06-15 12:00:00');
        $this->em->persist($statusUpdate);
        $box->StatusUpdates->add($statusUpdate);
        $this->em->flush();

        $this->client->loginUser($admin);
        $this->client->request('GET', '/admin/box-status?date=2026-06-20');

        $this->assertResponseIsSuccessful();
        $content = (string) $this->client->getResponse()->getContent();

        $this->assertStringContainsString('type="date"', $content);
        $this->assertStringContainsString('name="date"', $content);
        $this->assertStringContainsString('value="2026-06-20"', $content);
        $this->assertStringContainsString('data-controller="boxstatus"', $content);
        $this->assertStringContainsString(UpdateType::BOX_IN_STORAGE_READY->value, $content);
    }

    public function testStatusIsCalculatedRelativeToSelectedDate(): void
    {
        $school = $this->createSchool('SCH1', 'Test School');
        $admin = $this->createUser('admin@example.com', [$school], [Role::ADMIN]);
        $topic = $this->createTopic('tema1');
        $box = $this->createBox('box1', $topic);

        $statusUpdate = new BoxStatusUpdate();
        $statusUpdate->Box = $box;
        $statusUpdate->Type = UpdateType::BOX_IN_STORAGE_READY;
        $statusUpdate->Date = new \DateTime('2026-06-15 12:00:00');
        $this->em->persist($statusUpdate);
        $box->StatusUpdates->add($statusUpdate);
        $this->em->flush();

        $this->client->loginUser($admin);

        $this->client->request('GET', '/admin/box-status?date=2026-06-20');
        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString(UpdateType::BOX_IN_STORAGE_READY->value, (string) $this->client->getResponse()->getContent());

        $this->client->request('GET', '/admin/box-status?date=2026-06-10');
        $this->assertResponseIsSuccessful();
        $this->assertStringNotContainsString(UpdateType::BOX_IN_STORAGE_READY->value, (string) $this->client->getResponse()->getContent());
    }
}
