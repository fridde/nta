<?php

namespace App\DataFixtures;

use App\Entity\Booking;
use App\Entity\Box;
use App\Entity\BoxStatusUpdate;
use App\Entity\CourseRegistration;
use App\Entity\Inventory;
use App\Entity\InventoryStatusUpdate;
use App\Entity\Item;
use App\Entity\Period;
use App\Entity\Qualification;
use App\Entity\School;
use App\Entity\Topic;
use App\Entity\User;
use App\Enums\UpdateType;
use DateTime;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\Persistence\ObjectManager;
use PhpOffice\PhpSpreadsheet\IOFactory;
use ReflectionClass;

class AppFixtures extends Fixture
{
    private ObjectManager $om;

    private static array $specialCases = [
        'User' => ['Roles', 'School'],
        'Booking' => ['BoxOwner', 'Booker'],
        'BoxStatusUpdate' => ['Type'],

    ];

    private static array $convertToEntity = [
        Topic::class,
        School::class,
        Box::class,
        User::class,
        Period::class,
        Qualification::class,
        Booking::class,
        Item::class,
        Inventory::class,
    ];

    private static array $manyToMany = [
        'boxes_bookings'
    ];

    private static array $convertToDate = [
        'Date', 'StartDate', 'EndDate'
    ];

    private array $shortToLong = [];


    public function load(ObjectManager $manager): void

    {
        $this->om = $manager;

        $reader = IOFactory::createReader('Ods');
        $reader->setReadDataOnly(true);
        $workbook = $reader->load(__DIR__ . '/test_data_nta.ods');
        $sheets = $workbook->getAllSheets();

        foreach ($sheets as $sheet) {
            $title = $sheet->getTitle();

            if (self::isIgnored($title)) {
                continue;
            }
            $rows = $sheet->toArray();
            $headers = array_shift($rows);
            $rows = array_map(fn($r) => array_combine($headers, $r), $rows);

            foreach ($rows as $row) {
                if (in_array($title, self::$manyToMany, true)) {
                    $this->combineManyToMany($row, $title);
                    continue;
                }

                $createMethod = 'create' . $title;
                $entity = $this->$createMethod($row);

                $specialCases = self::$specialCases[$title] ?? [];
                $this->setStandardValues($entity, $row, $specialCases);

                $this->om->persist($entity);

                $metadata = $this->om->getClassMetaData(get_class($entity));
                $metadata->setIdGeneratorType(ClassMetadata::GENERATOR_TYPE_NONE);
            }
            $this->om->flush();
        }

    }

    private function createTopic(array $row): Topic
    {
        return new Topic();
    }

    private function createBox(array $row): Box
    {
        return new Box();
    }

    private function createSchool(array $row): School
    {
        return new School();
    }

    private function createUser(array $row): User
    {
        $u = new User();
        $roles = $row['Roles'];
        if (!empty($roles)) {
            $u->addRoles(explode(',', $roles));
        }
        if (!empty($row['School'])) {
            $school = $this->om->getRepository(School::class)->find($row['School']);
            if ($school !== null) {
                $u->addSchool($school);
            }
        }

        return $u;
    }

    private function createPeriod(array $row): Period
    {
        return new Period();
    }

    private function createQualification(array $row): Qualification
    {
        return new Qualification();
    }

    private function createBooking(array $row): Booking
    {
        $b = new Booking();
        $b->BoxOwner = $this->om->getRepository(User::class)->find($row['BoxOwner']);
        if (!empty($row['Booker'])) {
            $b->Booker = $this->om->getRepository(User::class)->find($row['Booker']);
        }

        return $b;
    }

    private function createItem(array $row): Item
    {
        return new Item();
    }

    private function createInventory(array $row): Inventory
    {
        return new Inventory();
    }

    private function createBoxStatusUpdate(array $row): BoxStatusUpdate
    {
        $b = new BoxStatusUpdate();

        $b->Type = UpdateType::from($row['Type']);

        return $b;
    }

    private function createCourseRegistration(array $row): CourseRegistration
    {
        return new CourseRegistration();
    }

    private function createInventoryStatusUpdate(array $row): InventoryStatusUpdate
    {
        return new InventoryStatusUpdate();
    }


    private function combineManyToMany(array $row, string $table): void
    {
        switch ($table) {
            case 'boxes_bookings':
//                /** @var VisitRepository $visitRepo */
//                $visitRepo = $this->om->getRepository(Visit::class);
//                /** @var UserRepository $userRepo */
//                $userRepo = $this->om->getRepository(User::class);
//                $v = $visitRepo->find($row['Visit']);
//                $u = $userRepo->find($row['User']);
//                if ($u !== null) {
//                    $v->addColleague($u);
//                }
                break;
        }
    }

    private function setStandardValues($object, $row, $exceptions = []): void
    {
        $this->setShortToLongArray();
        $shortNames = array_keys($this->shortToLong);

        foreach ($row as $header => $value) {
//            echo $header;
            if ((string)$header === '' || self::isIgnored($header) || in_array($header, $exceptions, true)) {
                continue;
            }
            if (in_array($header, $shortNames, true)) {
                $repo = $this->om->getRepository($this->shortToLong[$header]);
                if ($value !== null) {
                    $value = $repo->find($value);
                }
            }
            if (in_array($header, self::$convertToDate, true)) {
                $value = empty($value) ? null : new DateTime($value);
            }
            $object->$header = $value;
        }
    }

    private static function isIgnored(string $fieldOrTitle): bool
    {
        return str_contains($fieldOrTitle, '_ignore');
    }

    private function setShortToLongArray(): void
    {
        if (!empty($this->shortToLong)) {
            return;
        }
        foreach (self::$convertToEntity as $val) {
            $key = new ReflectionClass($val)->getShortName();
            $this->shortToLong[$key] = $val;
        }
    }

}
