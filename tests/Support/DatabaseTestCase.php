<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\Box;
use App\Entity\Period;
use App\Entity\Qualification;
use App\Entity\School;
use App\Entity\Topic;
use App\Entity\User;
use App\Enums\Role;
use App\Security\Key\ApiKeyManager;
use Carbon\Carbon;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

abstract class DatabaseTestCase extends WebTestCase
{
    protected KernelBrowser $client;
    protected EntityManagerInterface $em;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);

        $metadata = $this->em->getMetadataFactory()->getAllMetadata();
        $schemaTool = new SchemaTool($this->em);
        $schemaTool->dropSchema($metadata);
        $schemaTool->createSchema($metadata);
    }

    protected function freshEm(): EntityManagerInterface
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em;
    }

    protected function createSchool(string $id, string $name = 'School'): School
    {
        $school = new School();
        $school->id = $id;
        $school->Name = $name;
        $school->RouteOrder = 0;
        $this->em->persist($school);

        return $school;
    }

    /**
     * @param School[] $schools
     * @param Role[] $roles
     */
    protected function createUser(string $mail, array $schools = [], array $roles = []): User
    {
        $user = new User();
        $user->FirstName = 'Test';
        $user->LastName = 'User';
        $user->Mail = $mail;
        foreach ($schools as $school) {
            $user->addSchool($school);
        }
        foreach ($roles as $role) {
            $user->addRole($role);
        }
        $this->em->persist($user);

        return $user;
    }

    protected function createActiveUser(string $mail, array $schools): User
    {
        return $this->createUser($mail, $schools, [Role::ACTIVE_USER]);
    }

    protected function createPeriod(Carbon $date): Period
    {
        $period = new Period($date);
        $period->StartDate = $date->copy();
        $period->EndDate = $date->copy()->addMonths(6);
        $this->em->persist($period);

        return $period;
    }

    protected function createTopic(string $id, bool $needsBoxes = true, string $name = 'Topic'): Topic
    {
        $topic = new Topic();
        $topic->id = $id;
        $topic->Name = $name;
        $topic->NeedsBoxes = $needsBoxes;
        $this->em->persist($topic);

        return $topic;
    }

    protected function createBox(string $id, Topic $topic): Box
    {
        $box = new Box();
        $box->id = $id;
        $box->Topic = $topic;
        $this->em->persist($box);

        return $box;
    }

    protected function createQualification(User $user, Topic $topic): Qualification
    {
        $qualification = new Qualification();
        $qualification->User = $user;
        $qualification->Topic = $topic;
        $qualification->Date = new \DateTime();
        $user->addQualification($qualification);
        $this->em->persist($qualification);

        return $qualification;
    }

    /**
     * @return array{school: School, user: User, currentPeriod: Period, futurePeriod: Period, topic: Topic, boxes: Box[]}
     */
    protected function createBookingFixtures(
        bool $withQualification = true,
        int $boxCount = 1,
        bool $needsBoxes = true,
    ): array {
        $school = $this->createSchool('SCH1', 'Test School');
        $user = $this->createActiveUser('owner@example.com', [$school]);
        $currentPeriod = $this->createPeriod(Carbon::now());
        $futurePeriod = $this->createPeriod(Carbon::now()->addDays(200));
        $topic = $this->createTopic('TEMA1', $needsBoxes);

        if ($withQualification) {
            $this->createQualification($user, $topic);
        }

        $boxes = [];
        if ($needsBoxes) {
            for ($i = 1; $i <= $boxCount; $i++) {
                $boxes[] = $this->createBox('BOX' . $i, $topic);
            }
        }

        $this->em->flush();
        $this->client->loginUser($user);

        return [
            'school' => $school,
            'user' => $user,
            'currentPeriod' => $currentPeriod,
            'futurePeriod' => $futurePeriod,
            'topic' => $topic,
            'boxes' => $boxes,
        ];
    }

    protected function createKeyStringForUser(string $type, User $user): string
    {
        $manager = static::getContainer()->get(ApiKeyManager::class);
        $key = $manager->createKeyFromValues($type, (string) $user->id);

        return $manager->createCodeStringForKey($key);
    }

    protected function submitBookingForm(
        Period $period,
        Topic $topic,
        User $owner,
        int|string $nrBoxes = 1,
        int|string $nrStudents = 30,
        bool $registerForCourse = false,
    ): void {
        $crawler = $this->client->request('GET', '/boka/box');
        $token = $crawler->filter('input[name="box_booking_form[_token]"]')->attr('value');

        $payload = [
            'box_booking_form' => [
                'Period' => $period->id,
                'Topic' => $topic->id,
                'BoxOwner' => (string) $owner->id,
                'NrBoxes' => $nrBoxes,
                'NrStudents' => $nrStudents,
                '_token' => $token,
            ],
        ];

        if ($registerForCourse) {
            $payload['register_for_course'] = '1';
        }

        $this->client->request('POST', '/boka/box', $payload);
    }
}
