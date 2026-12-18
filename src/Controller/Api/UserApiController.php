<?php

namespace App\Controller\Api;

use App\Entity\User;
use App\Enums\Role;
use App\Security\Voter\SameSchoolVoter;
use App\Utils\Attributes\ConvertToEntityFirst;
use App\Utils\Coll;
use App\Utils\RepoContainer;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ManyToMany;
use ReflectionNamedType;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

class UserApiController extends AbstractController
{
    private ?Request $request;
    private EntityManagerInterface $em;

    public function __construct(
        RequestStack $requestStack,
        RepoContainer $rc,
        private readonly Security $security
    )
    {
        $this->em = $rc->getEntityManager();
        $this->request = $requestStack->getCurrentRequest();
    }

    #[Route(
        '/api/user/{user}',
        methods: ['POST']
    )]
    #[IsGranted(SameSchoolVoter::class)]
    public function updateUser(User $user): JsonResponse
    {
        $data = $this->request->getPayload()->all('user_data');
        if (!$this->security->isGranted(Role::ADMIN->value)) {
            unset($data['School'], $data['Schools']);
        }

        $this->updateEntityData($user, $data);

        return $this->asJson(['success' => true]);
    }

    #[Route(
        '/api/create/user',
        methods: ['GET', 'POST']
    )]
    #[IsGranted(Role::ACTIVE_USER->value)]
    public function createUser(): JsonResponse|Response
    {
        /** @var User $requestingUser  */
        $requestingUser = $this->security->getUser();

        $data = $this->request->getPayload()->all('user_data');

        $tempId = $data['id'];
        unset($data['id']);
        $user = new User();
        $this->updateSingleEntity($user, $data);

        $isAdmin = $this->security->isGranted(Role::ADMIN->value);

        if (!$isAdmin) {
            $schools = $user->Schools->toArray();
            if (count($schools) !== 1 || !$requestingUser->hasSchool($schools[0])) {
                throw $this->createAccessDeniedException();
            }
        }
        $user->addRole(Role ::ACTIVE_USER);
        try {
            $this->em->flush();
        } catch(UniqueConstraintViolationException $ue){
            $msg = 'En användare med mejladress "%s" finns redan i databasen och tillhör %s. ';
            $msg .= 'Kontakta oss ifall detta bör ändras!';

            return $this->asJson([
                'error' => sprintf($msg, $user->Mail, $user->getSchoolNames())
            ], Response::HTTP_BAD_REQUEST);
        }

//        if($isAdmin){
//            return new Response('<h1>Användare har lagts till</h1>');
//        }

        return $this->asJson(['temp_id' => $tempId, 'user_id' => $user->id]);
    }

    private function asJson($data, int $status = Response::HTTP_OK): JsonResponse
    {
        return new JsonResponse((array) $data, $status);
    }

    public function updateSingleEntity($e, array $data = []): void
    {
        $reflector = new \ReflectionClass($e);
        foreach ($data as $attribute => $newValue) {
            if ($attribute === 'School' && !$reflector->hasProperty('School') && $reflector->hasProperty('Schools')) {
                $attribute = 'Schools';
            }
            $property = $reflector->getProperty($attribute);
            if ($this->getManyToManyTargetClass($property) !== null) {
                $this->setCollectionProperty($e, $property, $newValue);
                continue;
            }
//            $setMethod = 'set' . ucfirst($attribute);
            $newValue = $this->convertToEntityIfNecessary($e, $attribute, $newValue);
            $e->$attribute = $newValue;
        }
        $this->em->persist($e);
    }

    private function getManyToManyTargetClass(\ReflectionProperty $property): ?string
    {
        $attributes = $property->getAttributes(ManyToMany::class);
        if (empty($attributes)) {
            return null;
        }

        return $attributes[0]->newInstance()->targetEntity;
    }

    private function setCollectionProperty($e, \ReflectionProperty $property, mixed $value): void
    {
        $targetClass = $this->getManyToManyTargetClass($property);
        if ($targetClass === null) {
            $e->{$property->getName()} = $value;
            return;
        }

        $values = $value instanceof Collection
            ? $value->toArray()
            : (is_array($value) ? $value : ($value === null || $value === '' ? [] : [$value]));

        $entities = [];
        foreach ($values as $item) {
            if ($item === null || $item === '') {
                continue;
            }
            if ($item instanceof $targetClass) {
                $entities[] = $item;
                continue;
            }
            $entity = $this->em->find($targetClass, $item);
            if (empty($entity)) {
                throw new \RuntimeException('An entity of the type ' . $targetClass . ' and id ' . $item . ' does not exist');
            }
            $entities[] = $entity;
        }

        $name = $property->getName();
        $current = $e->$name ?? null;
        if ($current instanceof Collection) {
            $current->clear();
            foreach ($entities as $entity) {
                $current->add($entity);
            }
        } else {
            $e->$name = new Coll($entities);
        }
    }

    private function updateEntityData($e, ?array $data = null): void
    {
        $x = $this->request->getPayload();
        $data ??= $this->request->getPayload()->all('user_data');
        $this->updateSingleEntity($e, $data);
        $this->em->flush();
    }


    private function convertToEntityIfNecessary($e, string $attribute, $value): mixed
    {
        $reflector = new \ReflectionClass($e);
        $property = $reflector->getProperty($attribute);
        $attributes = $property->getAttributes(ConvertToEntityFirst::class);
        if (empty($attributes)) {
            return $value;
        }
        $expectedEntityClass = $property->getType()->getName();

        if (is_object($value) && \str_ends_with(get_class($value), $expectedEntityClass)) {  // this covers both the FQCN and the short version
            return $value;
        }

        $entity = $this->em->find($expectedEntityClass, $value);
        if (empty($entity)) {
            throw new \RuntimeException('An entity of the type ' . $expectedEntityClass . ' and id ' . $value . ' does not exist');
        }

        return $entity;
    }

}