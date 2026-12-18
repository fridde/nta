<?php

namespace App\Repository;

use App\Utils\Attributes\FilterMethod;
use App\Utils\Coll;
use Doctrine\ORM\EntityRepository;

class SchoolRepository extends EntityRepository
{
    use Filterable;

    public function getActiveSchools(): Coll
    {
        $this->isActive();
        return $this->getMatching();
    }

    public function isActive(bool $status = true): self
    {
        if(property_exists($this->getClassName(), 'Status')){
            return $this->addAndFilter('Status', $status);
        }

        return $this;
    }


}