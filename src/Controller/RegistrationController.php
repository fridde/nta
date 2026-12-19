<?php

namespace App\Controller;

use App\Entity\User;
use App\Enums\Role;
use App\Security\AuthenticationUtils;
use App\Security\Key\Key;
use App\Utils\RepoContainer;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Bridge\Twig\Attribute\Template;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RouterInterface;
use Twig\Environment;

final class RegistrationController extends AbstractController
{
    public function __construct(
        private readonly RequestStack  $requestStack,
        private readonly RepoContainer $rc,
        private readonly RouterInterface $router,
        private readonly MailerInterface $mailer,
        private readonly Environment $twig,
        private readonly AuthenticationUtils $authenticationUtils,
    )
    {
    }


    #[Route('/register', name: 'register', methods: ['GET'])]
    #[Template('register.html.twig')]
    public function registerForm(): array
    {
        $data['user'] = json_decode($this->requestStack->getSession()->get('user_data'), true);
        $data['schools'] = $this->rc->getSchoolRepo()->getActiveSchools();

        return $data;
    }

    #[Route('/register', name: 'register_submit', methods: ['POST'])]
    public function register(Request $request): JsonResponse
    {
        $session = $this->requestStack->getSession();
        $sessionUser = json_decode($session->get('user_data', '{}'), true) ?: [];
        $userData = $request->getPayload()->all('user_data');

        $mail = trim((string) ($sessionUser['Mail'] ?? $userData['Mail'] ?? ''));
        $firstName = trim((string) ($userData['FirstName'] ?? '')) ?: trim((string) ($sessionUser['FirstName'] ?? ''));
        $lastName = trim((string) ($userData['LastName'] ?? '')) ?: trim((string) ($sessionUser['LastName'] ?? ''));
        $schools = $userData['Schools'] ?? $userData['School'] ?? null;
        $schoolId = is_array($schools) ? reset($schools) : $schools;

        if ($mail === '' || $firstName === '' || $lastName === '') {
            return $this->registrationError('Förnamn, efternamn och mejladress krävs.');
        }

        if (is_array($schools) && count($schools) !== 1) {
            return $this->registrationError('Välj en skola.');
        }

        $school = $schoolId ? $this->rc->getSchoolRepo()->find($schoolId) : null;
        if ($school === null) {
            return $this->registrationError('Välj en giltig skola.');
        }

        if ($this->rc->getUserRepo()->findOneByMail($mail) !== null) {
            return $this->registrationError(sprintf('En användare med mejladress "%s" finns redan i databasen.', $mail), Response::HTTP_CONFLICT);
        }

        $user = new User();
        $user->FirstName = $firstName;
        $user->LastName = $lastName;
        $user->Mail = $mail;
        $user->addSchool($school);

        $em = $this->rc->getEntityManager();
        $em->persist($user);
        try {
            $em->flush();
        } catch (UniqueConstraintViolationException) {
            return $this->registrationError(sprintf('En användare med mejladress "%s" finns redan i databasen.', $mail), Response::HTTP_CONFLICT);
        }

        $session->remove('user_data');

        return new JsonResponse([
            'success' => true,
            'redirect' => $this->router->generate('confirm_registration'),
        ]);
    }

    private function registrationError(string $message, int $status = Response::HTTP_BAD_REQUEST): JsonResponse
    {
        return new JsonResponse(['error' => $message], $status);
    }

    #[Route('/confirm-registration', name: 'confirm_registration')]
    #[Template('confirm-registration.html.twig')]
    public function confirmRegistration(): array
    {
        return [];
    }



    #[Route('/register/pending', name: 'register_pending')]
    #[Template('register_pending.html.twig')]
    public function registerPendingInfo(): array
    {
        $data['user'] = json_decode($this->requestStack->getSession()->get('user_data'), true);
        $data['schools'] = $this->rc->getSchoolRepo()->getActiveSchools();

        return $data;
    }

    #[Route('/enter-mail', name: 'enter_mail')]
    #[Template('enter_your_mail.html.twig')]
    public function enterMail(Request $request): array
    {
        return [
            'login_endpoint' => $this->router->generate('login_link_sent'),
            'redirect' => $request->query->get('redirect'),
        ];
    }

    #[Route('/login-link-sent', name: 'login_link_sent')]
    #[Template('login_link_sent.html.twig')]
    public function sendLoginLink(Request $request): array|RedirectResponse
    {
        $mailAdress = $request->query->get('user');

        $user = $this->rc->getUserRepo()->findOneByMail($mailAdress);
        if($user === null){
            $this->requestStack->getSession()->set('user_data', json_encode(['Mail' => $mailAdress]));
            return $this->redirectToRoute('register');
        }

        if (!in_array(Role::ACTIVE_USER->value, $user->getRoles(), true)) {
            return $this->redirectToRoute('register_pending');
        }

        $params = [
            'redirect' => $request->query->get('redirect'),
            'key' => $this->authenticationUtils->createKeyStringForUser(Key::TYPE_LOGIN, $user)
        ] ;

        $url = $this->router->generate('login', $params, UrlGeneratorInterface::ABSOLUTE_URL);

        $email = new Email()
            ->from('info@sigtunanaturskola.se')
            ->to($user->Mail)
            ->subject('Din inloggning till Naturskolans besöksportal')
            ->html($this->twig->render("mail/login_link.html.twig", ['user' => $user, 'url' => $url]));



        $this->mailer->send($email);

        return ['user' => $user];

    }
}
