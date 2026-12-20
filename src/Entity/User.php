<?php

namespace App\Entity;

use App\Enums\Role;
use App\Utils\Attributes\ConvertToEntityFirst;
use App\Utils\Coll;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Symfony\Component\Security\Core\User\UserInterface;
use Doctrine\ORM\Mapping as ORM;
use App\Repository\UserRepository;

#[ORM\Entity(repositoryClass: UserRepository::class), ORM\Table(name: "users")]
class User implements UserInterface
{

    #[ORM\Id, ORM\Column, ORM\GeneratedValue]
    public int $id;

    #[ORM\Column(nullable: true)]
    public ?string $FirstName;

    #[ORM\Column(nullable: true)]
    public ?string $LastName;

    #[ORM\Column(unique: true)]
    public string $Mail {
        get => $this->Mail;
        set(?string $value) {
            $this->Mail = mb_strtolower(trim($value));
        }
    }

    #[ORM\Column(type: Types::JSON)]
    public array $Roles = [] {
        get {
            $roles = Coll::create($this->Roles);
            $roles->add(Role::USER->value);

            return $roles->unique()->toArray();
        }
        set(array $rolesAsStrings) {
            $roles = Coll::create($rolesAsStrings);
            $roles->removeElement(Role::USER->value);

            $this->Roles = $roles->toArray();
        }
    }

    #[ORM\ManyToMany(targetEntity: School::class, inversedBy: "Users")]
    #[ConvertToEntityFirst]
    public Collection $Schools;

    #[ORM\OneToMany(targetEntity: Booking::class, mappedBy: "BoxOwner")]
    public Collection $Bookings;

    #[ORM\OneToMany(targetEntity: Qualification::class, mappedBy: "User")]
    public Collection $Qualifications;

    public string $FullName {
        get => $this->FirstName . ' ' . $this->LastName;
    }

    public function __construct()
    {
        $this->Schools = new Coll();
        $this->Bookings = new Coll();
        $this->Qualifications = new Coll();
    }

    public function __toString(): string
    {
        $schools = $this->Schools->map(fn(School $s) => (string) $s)->toArray();

        return $this->FullName . ' [' . implode(', ', $schools) . ']';
    }

    public function hasSchool(School $school): bool
    {
        return $this->Schools->exists(fn(int $i, School $s) => $s->equals($school));
    }

    public function addSchool(School $school): void
    {
        if (!$this->hasSchool($school)) {
            $this->Schools->add($school);
        }
    }

    public function removeSchool(School $school): void
    {
        $toRemove = $this->Schools->filter(fn(School $s) => $s->equals($school));
        foreach ($toRemove as $s) {
            $this->Schools->removeElement($s);
        }
    }

    public function sharesSchoolWith(self $other): bool
    {
        foreach ($this->Schools as $school) {
            if ($other->hasSchool($school)) {
                return true;
            }
        }

        return false;
    }

    public function getFirstSchool(): ?School
    {
        $school = $this->Schools->first();

        return $school instanceof School ? $school : null;
    }

    public function getSchoolNames(): string
    {
        return implode(', ', $this->Schools->map(fn(School $s) => $s->Name)->toArray());
    }

    public function getQualificationsAsArray(): array
    {
        $keys = $this->Qualifications
            ->map(fn(Qualification $q) => $q->Topic)
            ->toArray();
        return array_combine($keys, $this->Qualifications->toArray());
    }

    public function hasQualificationForTopic(Topic $topic): bool
    {
        return $this->Qualifications->exists(fn(int $i, Qualification $q) => $q->Topic === $topic);
    }

    public function addQualification(Qualification $Qualification): void
    {
        $this->Qualifications->add($Qualification);
    }

    public function addRole(Role $role): void
    {
        $roles = Coll::create($this->Roles);
        $roles->add($role->value);

        $this->Roles = $roles->unique()->toArray();
    }

    public function addRoles(array $roles): void
    {
        foreach ($roles as $role) {
            $this->addRole(Role::tryFrom($role));
        }
    }

    // methods below required by UserInterface
    public function getRoles(): array
    {
        return $this->Roles;
    }

    public function eraseCredentials(): void
    {
    }

    public function getUserIdentifier(): string
    {
        return $this->Mail;
    }


}