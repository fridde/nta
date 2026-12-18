<?php

namespace App\Repository;

//use App\Entity\User;

use App\Entity\School;
use App\Entity\User;
use Doctrine\Common\Collections\Expr\Comparison;
use Doctrine\ORM\EntityRepository;

class UserRepository extends EntityRepository
{
    use Filterable;

    public function hasSchool(School $school): self
    {
        $ids = $this->createQueryBuilder('u')
            ->select('u.id')
            ->innerJoin('u.Schools', 's')
            ->where('s = :school')
            ->setParameter('school', $school)
            ->getQuery()
            ->getSingleColumnResult();

        return $this->addAndFilter('id', $ids, Comparison::IN);
    }

    public function findOneByMail($mail): ?User
    {
        return $this->findOneBy(['Mail' => $mail]);
    }
    
}