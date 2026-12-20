<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Booking;
use App\Entity\Box;
use App\Entity\CourseRegistration;
use App\Entity\Period;
use App\Entity\Topic;
use App\Entity\User;
use App\Form\BoxBookingFormType;
use App\Utils\Coll;
use App\Utils\RepoContainer;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Twig\Attribute\Template;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

class BookingFormController extends AbstractController
{
    public function __construct(
        private readonly RepoContainer $rc,
        private readonly EntityManagerInterface $em,
    )
    {
    }

    #[Route('/boka/box', name: 'booking_form')]
    #[Template('booking_form.html.twig')]
    public function bookBox(Request $request): array|RedirectResponse
    {
        /** @var User $user */
        $user = $this->getUser();
//        $user = $this->rc->getUserRepo()->find(3); // debugging: lars wikström, GALA
        $school = $user->getFirstSchool();
        $users = $this->rc->getUserRepo()->hasSchool($school)->getMatching()->toArray();
        $futurePeriods = $this->rc->getPeriodRepo()->getFuturePeriods();

        $boxesLeft = $this->getBoxesLeft($futurePeriods);
        $nrBoxesLeft = $this->calculateNrOfBoxesLeft($boxesLeft);
        $qualifications = $this->getQualificationsByUser($users);

        $booking = new Booking();
        $booking->Period = $this->rc->getPeriodRepo()->getCurrentPeriod();

        $form = $this->createForm(BoxBookingFormType::class, $booking, [
            'users' => $users,
            'periods' => $futurePeriods->toArray(),
            'boxes_left' => $nrBoxesLeft,
        ]);

        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var Booking $thisBooking */
            $thisBooking = $form->getData();
            if (!$thisBooking->BoxOwner->hasQualificationForTopic($thisBooking->Topic)) {
                if (!$request->request->getBoolean('register_for_course')) {
                    return [
                        'form' => $form,
                        'boxes_left' => $nrBoxesLeft,
                        'qualifications' => $qualifications,
                        'show_qualification_modal' => true,
                    ];
                }
                $this->registerUserForCourse($thisBooking->BoxOwner, $thisBooking->Topic);
            }
            $nrBoxes = $nrBoxesLeft[$thisBooking->Period->id][$thisBooking->Topic->id];
            if($thisBooking->NrBoxes > $nrBoxes){
                throw new \Exception('Det finns inte så många lådor som du vill ha!');
            }
            $boxesForTopic = $boxesLeft[$thisBooking->Period->id][$thisBooking->Topic->id];
            foreach (array_slice($boxesForTopic, 0, $thisBooking->NrBoxes) as $box) {
                $thisBooking->addBox($box);
            }
            $this->em->persist($thisBooking);
            $this->em->flush();

            return $this->redirectToRoute('school_page', ['school' => $school]);
        }

        return [
            'form' => $form,
            'boxes_left' => $nrBoxesLeft,
            'qualifications' => $qualifications,
        ];
    }


    private function registerUserForCourse(User $user, Topic $topic): void
    {
        $repo = $this->rc->getCourseRegistrationRepo();
        if ($repo->findOneBy(['User' => $user, 'Topic' => $topic]) !== null) {
            return;
        }
        $registration = new CourseRegistration();
        $registration->User = $user;
        $registration->Topic = $topic;
        $this->em->persist($registration);
    }

    /**
     * @param User[] $users
     * @return array<int, string[]>
     */
    private function getQualificationsByUser(array $users): array
    {
        $topics = $this->rc->getTopicRepo()->findAll();
        $qualifications = [];

        foreach ($users as $user) {
            $qualifications[$user->id] = array_values(array_map(
                fn(Topic $topic) => $topic->id,
                array_filter($topics, fn(Topic $topic) => $user->hasQualificationForTopic($topic))
            ));
        }

        return $qualifications;
    }

    private function getBoxesLeft(Coll $periods): array
    {
       $topicIds = Coll::create($this->rc->getTopicRepo()->findAll())
           //->filter(fn(Topic $t) => $t->needsBoxes())
           ->map(fn(Topic $t) => $t->id)
           ->toArray();
       $topicTemplate = array_fill_keys($topicIds, []);
       $periodIds = $periods->map(fn(Period $p) => $p->id)->toArray();
       $return = array_fill_keys($periodIds, $topicTemplate);
       $boxes = $this->rc->getBoxRepo()->findAll();

        foreach ($periods as $period) {
            /** @var Period $period */
            $periodId = $period->id;
            foreach($boxes as $box) {
                /** @var Box $box */
                if(!$box->hasBooking($period)) {
                    $return[$periodId][$box->Topic->id][] = $box;
                }
            }
        }
        return $return;
    }

    private function calculateNrOfBoxesLeft(array $boxesLeft): array
    {
        $topicRepo = $this->rc->getTopicRepo();

        foreach ($boxesLeft as $period => $topics) {
            foreach ($topics as $topicId => $boxes) {
                $topic = $topicRepo->find($topicId);
                /** @var Topic $topic */
                $boxesLeft[$period][$topicId] = $topic->NeedsBoxes ? count($boxes) : 999;  // some arbitrary high number
            }
        }

        return $boxesLeft;
    }
}
