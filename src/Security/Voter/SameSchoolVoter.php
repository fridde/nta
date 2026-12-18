<?php

namespace App\Security\Voter;

use App\Entity\Booking;
use App\Entity\CourseRegistration;
use App\Entity\School;
use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

class SameSchoolVoter extends Voter
{
    public function __construct(
        private readonly Security $security
    )
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $attribute === self::class;
    }


    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, Vote|null $vote = null): bool
    {
        if($this->security->isGranted('ROLE_ADMIN')) {
            return true;
        }
        $user = $token->getUser();
        // if the user is anonymous, do not grant access
        if (!$user instanceof User) {
            return false;
        }

        return $this->hasRightSchool($user, $subject);
    }

    private function hasRightSchool(
        User $user,
        School|User|Booking|CourseRegistration $subject
    ): bool
    {
        return match(true){
            $subject instanceof School => $user->hasSchool($subject),
            $subject instanceof Booking => $user->sharesSchoolWith($subject->BoxOwner),
            $subject instanceof User => $user->sharesSchoolWith($subject),
            $subject instanceof CourseRegistration => $user->sharesSchoolWith($subject->User),
        };
    }
}