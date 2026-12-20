<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Booking;
use App\Entity\Box;
use App\Entity\CourseRegistration;
use App\Entity\Period;
use App\Tests\Support\DatabaseTestCase;

final class BookingFormControllerTest extends DatabaseTestCase
{
    public function testQualifiedOwnerBooksBoxWithoutCreatingCourseRegistration(): void
    {
        $fixtures = $this->createBookingFixtures(withQualification: true);
        $box = $fixtures['boxes'][0];

        $this->submitBookingForm(
            $fixtures['futurePeriod'],
            $fixtures['topic'],
            $fixtures['user'],
        );

        $this->assertResponseRedirects('/skola/' . $fixtures['school']->id);

        $em = $this->freshEm();
        $bookings = $em->getRepository(Booking::class)->findAll();
        $this->assertCount(1, $bookings);
        $this->assertSame($fixtures['user']->id, $bookings[0]->BoxOwner->id);
        $this->assertSame($fixtures['topic']->id, $bookings[0]->Topic->id);
        $this->assertSame($fixtures['futurePeriod']->id, $bookings[0]->Period->id);

        /** @var Box $storedBox */
        $storedBox = $em->find(Box::class, $box->id);
        $this->assertCount(1, $storedBox->Bookings);
        $this->assertTrue($storedBox->hasBooking($bookings[0]->Period));

        $this->assertCount(0, $em->getRepository(CourseRegistration::class)->findAll());
    }

    public function testUnqualifiedOwnerWithoutFlagDoesNotPersistAndShowsModal(): void
    {
        $fixtures = $this->createBookingFixtures(withQualification: false);

        $this->submitBookingForm(
            $fixtures['futurePeriod'],
            $fixtures['topic'],
            $fixtures['user'],
        );

        $this->assertResponseStatusCodeSame(200);
        $this->assertSelectorTextContains('dialog h2', 'Behörighet saknas');
        $this->assertSame(
            'true',
            $this->client->getCrawler()
                ->filter('div[data-bookingform-show-qualification-modal-value]')
                ->attr('data-bookingform-show-qualification-modal-value'),
        );

        $em = $this->freshEm();
        $this->assertCount(0, $em->getRepository(Booking::class)->findAll());
        $this->assertCount(0, $em->getRepository(CourseRegistration::class)->findAll());
    }

    public function testUnqualifiedOwnerWithFlagPersistsBothRegistrationAndBooking(): void
    {
        $fixtures = $this->createBookingFixtures(withQualification: false);

        $this->submitBookingForm(
            $fixtures['futurePeriod'],
            $fixtures['topic'],
            $fixtures['user'],
            registerForCourse: true,
        );

        $this->assertResponseRedirects('/skola/' . $fixtures['school']->id);

        $em = $this->freshEm();
        $bookings = $em->getRepository(Booking::class)->findAll();
        $registrations = $em->getRepository(CourseRegistration::class)->findAll();

        $this->assertCount(1, $bookings);
        $this->assertSame($fixtures['futurePeriod']->id, $bookings[0]->Period->id);

        $this->assertCount(1, $registrations);
        $this->assertSame($fixtures['user']->id, $registrations[0]->User->id);
        $this->assertSame($fixtures['topic']->id, $registrations[0]->Topic->id);

        /** @var Box $storedBox */
        $storedBox = $em->find(Box::class, $fixtures['boxes'][0]->id);
        $this->assertTrue($storedBox->hasBooking($bookings[0]->Period));
    }

    public function testRepeatedRegistrationRequestDoesNotCreateDuplicateCourseRegistration(): void
    {
        $fixtures = $this->createBookingFixtures(withQualification: false, boxCount: 2);

        $this->submitBookingForm(
            $fixtures['futurePeriod'],
            $fixtures['topic'],
            $fixtures['user'],
            registerForCourse: true,
        );
        $this->assertResponseRedirects('/skola/' . $fixtures['school']->id);

        $this->submitBookingForm(
            $fixtures['futurePeriod'],
            $fixtures['topic'],
            $fixtures['user'],
            registerForCourse: true,
        );
        $this->assertResponseRedirects('/skola/' . $fixtures['school']->id);

        $em = $this->freshEm();
        $this->assertCount(2, $em->getRepository(Booking::class)->findAll());
        $this->assertCount(1, $em->getRepository(CourseRegistration::class)->findAll());
    }

    public function testBookingIsRejectedWhenRequestedBoxesExceedBoxesLeft(): void
    {
        $fixtures = $this->createBookingFixtures(withQualification: true, boxCount: 1);

        $this->client->catchExceptions(false);

        try {
            $this->submitBookingForm(
                $fixtures['futurePeriod'],
                $fixtures['topic'],
                $fixtures['user'],
                nrBoxes: 2,
            );
            $this->fail('Booking more boxes than available should throw an exception.');
        } catch (\Throwable $exception) {
            $this->assertStringContainsString(
                'Det finns inte så många lådor som du vill ha!',
                $exception->getMessage(),
            );
        } finally {
            $this->client->catchExceptions(true);
        }

        $em = $this->freshEm();
        $this->assertCount(0, $em->getRepository(Booking::class)->findAll());
    }

    public function testTopicWithoutBoxesCanStillBeBooked(): void
    {
        $fixtures = $this->createBookingFixtures(
            withQualification: true,
            boxCount: 0,
            needsBoxes: false,
        );

        $this->submitBookingForm(
            $fixtures['futurePeriod'],
            $fixtures['topic'],
            $fixtures['user'],
            nrBoxes: 1,
        );

        $this->assertResponseRedirects('/skola/' . $fixtures['school']->id);

        $em = $this->freshEm();
        $bookings = $em->getRepository(Booking::class)->findAll();
        $this->assertCount(1, $bookings);
        $this->assertSame($fixtures['topic']->id, $bookings[0]->Topic->id);
        $this->assertCount(0, $em->getRepository(Box::class)->findAll());
    }

    public function testBoxIsUnavailableOnlyForThePeriodItIsBookedIn(): void
    {
        $fixtures = $this->createBookingFixtures(withQualification: true, boxCount: 1);

        $booking = new Booking();
        $booking->BoxOwner = $fixtures['user'];
        $booking->Period = $fixtures['futurePeriod'];
        $booking->Topic = $fixtures['topic'];
        $booking->addBox($fixtures['boxes'][0]);
        $this->em->persist($booking);
        $this->em->flush();

        $em = $this->freshEm();
        /** @var Box $box */
        $box = $em->find(Box::class, $fixtures['boxes'][0]->id);
        /** @var Period $bookedPeriod */
        $bookedPeriod = $em->find(Period::class, $fixtures['futurePeriod']->id);
        /** @var Period $otherPeriod */
        $otherPeriod = $em->find(Period::class, $fixtures['currentPeriod']->id);

        $this->assertTrue($box->hasBooking($bookedPeriod));
        $this->assertFalse($box->hasBooking($otherPeriod));
    }

    public function testBookedBoxIsExcludedFromBoxesLeft(): void
    {
        $fixtures = $this->createBookingFixtures(withQualification: true, boxCount: 2);

        $this->submitBookingForm(
            $fixtures['futurePeriod'],
            $fixtures['topic'],
            $fixtures['user'],
            nrBoxes: 1,
        );
        $this->assertResponseRedirects('/skola/' . $fixtures['school']->id);

        $crawler = $this->client->request('GET', '/boka/box');
        $boxesLeft = json_decode(
            $crawler->filter('#boxes-left')->attr('data-boxes-left'),
            true,
            flags: JSON_THROW_ON_ERROR,
        );

        $this->assertSame(
            1,
            $boxesLeft[$fixtures['futurePeriod']->id][$fixtures['topic']->id],
        );
    }

    public function testBoxOwnerFromAnotherSchoolIsRejectedByFormValidation(): void
    {
        $fixtures = $this->createBookingFixtures(withQualification: true);

        $otherSchool = $this->createSchool('SCH2', 'Other School');
        $otherUser = $this->createActiveUser('other@example.com', [$otherSchool]);
        $this->em->flush();

        $this->submitBookingForm(
            $fixtures['futurePeriod'],
            $fixtures['topic'],
            $otherUser,
        );

        $this->assertResponseStatusCodeSame(422);

        $em = $this->freshEm();
        $this->assertCount(0, $em->getRepository(Booking::class)->findAll());
        $this->assertCount(0, $em->getRepository(CourseRegistration::class)->findAll());
    }

    public function testRequiredFieldsAreEnforcedByFormValidation(): void
    {
        $fixtures = $this->createBookingFixtures(withQualification: true);

        $crawler = $this->client->request('GET', '/boka/box');
        $token = $crawler->filter('input[name="box_booking_form[_token]"]')->attr('value');

        $this->client->request('POST', '/boka/box', [
            'box_booking_form' => [
                'Period' => $fixtures['futurePeriod']->id,
                'Topic' => '',
                'BoxOwner' => '',
                'NrBoxes' => '',
                'NrStudents' => '',
                '_token' => $token,
            ],
        ]);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorExists('#box_booking_form_NrBoxes');

        $em = $this->freshEm();
        $this->assertCount(0, $em->getRepository(Booking::class)->findAll());
        $this->assertCount(0, $em->getRepository(CourseRegistration::class)->findAll());
    }
}
