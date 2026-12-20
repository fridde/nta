<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Entity\Booking;
use App\Entity\CourseRegistration;
use App\Entity\School;
use App\Entity\User;
use App\Enums\Role;
use App\Security\Voter\SameSchoolVoter;
use App\Tests\Support\DatabaseTestCase;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

final class SameSchoolVoterTest extends DatabaseTestCase
{
    /** @var array{s1: School, s2: School, viewer: User, sameSchool: User, otherSchool: User, multiSchool: User, admin: User} */
    private array $fixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $s1 = $this->createSchool('S1', 'School One');
        $s2 = $this->createSchool('S2', 'School Two');
        $viewer = $this->createActiveUser('viewer@example.com', [$s1]);
        $sameSchool = $this->createActiveUser('same@example.com', [$s1]);
        $otherSchool = $this->createActiveUser('other@example.com', [$s2]);
        $multiSchool = $this->createActiveUser('multi@example.com', [$s1, $s2]);
        $admin = $this->createUser('admin@example.com', [$s2], [Role::ADMIN]);
        $this->em->flush();

        $this->fixtures = [
            's1' => $s1,
            's2' => $s2,
            'viewer' => $viewer,
            'sameSchool' => $sameSchool,
            'otherSchool' => $otherSchool,
            'multiSchool' => $multiSchool,
            'admin' => $admin,
        ];
    }

    public function testAllowsUserAccessingOwnSchoolAndDeniesOtherSchool(): void
    {
        $this->assertTrue($this->isGrantedSameSchool($this->fixtures['viewer'], $this->fixtures['s1']));
        $this->assertFalse($this->isGrantedSameSchool($this->fixtures['viewer'], $this->fixtures['s2']));
    }

    public function testMultiSchoolMembershipAllowsAccessToEachSchool(): void
    {
        $this->assertTrue($this->isGrantedSameSchool($this->fixtures['multiSchool'], $this->fixtures['s1']));
        $this->assertTrue($this->isGrantedSameSchool($this->fixtures['multiSchool'], $this->fixtures['s2']));
    }

    public function testSharedSchoolAllowsUserSubject(): void
    {
        $this->assertTrue($this->isGrantedSameSchool($this->fixtures['viewer'], $this->fixtures['sameSchool']));
        $this->assertTrue($this->isGrantedSameSchool($this->fixtures['viewer'], $this->fixtures['multiSchool']));
    }

    public function testDifferentSchoolDeniesUserSubject(): void
    {
        $this->assertFalse($this->isGrantedSameSchool($this->fixtures['viewer'], $this->fixtures['otherSchool']));
        $this->assertFalse($this->isGrantedSameSchool($this->fixtures['otherSchool'], $this->fixtures['viewer']));
    }

    public function testBookingSubjectIsAllowedOnlyForSharedSchoolOwner(): void
    {
        $sameBooking = new Booking();
        $sameBooking->BoxOwner = $this->fixtures['sameSchool'];
        $otherBooking = new Booking();
        $otherBooking->BoxOwner = $this->fixtures['otherSchool'];

        $this->assertTrue($this->isGrantedSameSchool($this->fixtures['viewer'], $sameBooking));
        $this->assertFalse($this->isGrantedSameSchool($this->fixtures['viewer'], $otherBooking));
    }

    public function testCourseRegistrationSubjectIsAllowedOnlyForSharedSchoolUser(): void
    {
        $sameRegistration = new CourseRegistration();
        $sameRegistration->User = $this->fixtures['sameSchool'];
        $otherRegistration = new CourseRegistration();
        $otherRegistration->User = $this->fixtures['otherSchool'];

        $this->assertTrue($this->isGrantedSameSchool($this->fixtures['viewer'], $sameRegistration));
        $this->assertFalse($this->isGrantedSameSchool($this->fixtures['viewer'], $otherRegistration));
    }

    public function testAdminIsAllowedRegardlessOfSchool(): void
    {
        $this->assertTrue($this->isGrantedSameSchool($this->fixtures['admin'], $this->fixtures['s1']));
        $this->assertTrue($this->isGrantedSameSchool($this->fixtures['admin'], $this->fixtures['viewer']));
    }

    public function testAnonymousUserIsDenied(): void
    {
        $container = static::getContainer();
        $container->get('security.token_storage')->setToken(null);

        try {
            $this->assertFalse(
                $container->get('security.authorization_checker')->isGranted(
                    SameSchoolVoter::class,
                    $this->fixtures['s1'],
                ),
            );
        } finally {
            $container->get('security.token_storage')->setToken(null);
        }
    }

    private function isGrantedSameSchool(User $viewer, mixed $subject): bool
    {
        $container = static::getContainer();
        $token = new UsernamePasswordToken($viewer, 'main', $viewer->getRoles());
        $container->get('security.token_storage')->setToken($token);

        try {
            return $container->get('security.authorization_checker')->isGranted(SameSchoolVoter::class, $subject);
        } finally {
            $container->get('security.token_storage')->setToken(null);
        }
    }
}
