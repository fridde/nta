<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\User;
use App\Enums\Role;
use App\Tests\Support\DatabaseTestCase;
use Symfony\Component\Mime\Email;

final class RegistrationControllerTest extends DatabaseTestCase
{
    public function testUnknownEmailRedirectsToRegistrationAndRemembersEmailInSession(): void
    {
        $this->createSchool('SCH1', 'Test School');
        $this->em->flush();

        $this->client->request('GET', '/login-link-sent?user=unknown@example.com');

        $this->assertResponseRedirects('/register');

        $this->client->followRedirect();
        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('unknown@example.com', (string) $this->client->getResponse()->getContent());

        $this->client->request('POST', '/register', [
            'user_data' => [
                'FirstName' => 'New',
                'LastName' => 'Person',
                'Schools' => ['SCH1'],
            ],
        ]);
        $this->assertResponseIsSuccessful();

        $em = $this->freshEm();
        $user = $em->getRepository(User::class)->findOneBy(['Mail' => 'unknown@example.com']);
        $this->assertNotNull($user);
        $this->assertSame('New', $user->FirstName);
        $this->assertSame('Person', $user->LastName);
    }

    public function testInactiveUserRedirectsToPendingRegistrationPage(): void
    {
        $school = $this->createSchool('SCH1', 'Test School');
        $this->createUser('inactive@example.com', [$school]);
        $this->em->flush();

        $this->client->request('GET', '/login-link-sent?user=inactive@example.com');

        $this->assertResponseRedirects('/register/pending');
        $this->assertEmailCount(0);
    }

    public function testActiveUserReceivesLoginEmailWithUsableLink(): void
    {
        $school = $this->createSchool('SCH1', 'Test School');
        $this->createActiveUser('active@example.com', [$school]);
        $this->em->flush();

        $this->client->request(
            'GET',
            'https://localhost/login-link-sent?user=active@example.com&redirect=/skola/SCH1',
        );

        $this->assertResponseIsSuccessful();
        $this->assertEmailCount(1);

        $email = $this->getMailerMessage();
        $this->assertInstanceOf(Email::class, $email);
        $this->assertEmailAddressContains($email, 'to', 'active@example.com');
        $this->assertEmailAddressContains($email, 'from', 'info@sigtunanaturskola.se');
        $this->assertEmailSubjectContains($email, 'inloggning');
        $this->assertEmailHtmlBodyContains($email, 'key=l-');

        $html = (string) $email->getHtmlBody();
        $this->assertSame(1, preg_match('/href="([^"]+)"/', $html, $matches));
        $loginUrl = html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5);

        $this->client->request('GET', $loginUrl);
        $this->assertResponseRedirects('/login?redirect=%2Fskola%2FSCH1');

        $this->client->followRedirect();
        $this->assertResponseRedirects('/skola/SCH1');

        $this->client->followRedirect();
        $this->assertResponseIsSuccessful();
    }

    public function testRegistrationCreatesUserWithSingleSchoolAndNoExtraRoles(): void
    {
        $this->createSchool('SCH1', 'Test School');
        $this->em->flush();

        $this->client->request('POST', '/register', [
            'user_data' => [
                'Mail' => 'New.User@Example.com',
                'FirstName' => 'Ada',
                'LastName' => 'Lovelace',
                'Schools' => ['SCH1'],
            ],
        ]);

        $this->assertResponseIsSuccessful();
        $payload = json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertTrue($payload['success'] ?? false);
        $this->assertSame('/confirm-registration', $payload['redirect'] ?? null);

        $em = $this->freshEm();
        $user = $em->getRepository(User::class)->findOneBy(['Mail' => 'new.user@example.com']);
        $this->assertNotNull($user);
        $this->assertSame('Ada', $user->FirstName);
        $this->assertSame('Lovelace', $user->LastName);
        $this->assertCount(1, $user->Schools);
        $this->assertSame('SCH1', $user->getFirstSchool()?->id);
        $this->assertSame([Role::USER->value], $user->getRoles());
        $this->assertNotContains(Role::ACTIVE_USER->value, $user->getRoles());
        $this->assertNotContains(Role::ADMIN->value, $user->getRoles());
    }

    public function testRegistrationRejectsDuplicateEmail(): void
    {
        $school = $this->createSchool('SCH1', 'Test School');
        $this->createActiveUser('exists@example.com', [$school]);
        $this->em->flush();

        $this->client->request('POST', '/register', [
            'user_data' => [
                'Mail' => 'exists@example.com',
                'FirstName' => 'Ada',
                'LastName' => 'Lovelace',
                'Schools' => ['SCH1'],
            ],
        ]);

        $this->assertResponseStatusCodeSame(409);
        $payload = json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertArrayHasKey('error', $payload);
        $this->assertStringContainsString('exists@example.com', $payload['error']);

        $em = $this->freshEm();
        $this->assertCount(1, $em->getRepository(User::class)->findAll());
    }

    public function testRegistrationRejectsMissingFieldsAndInvalidSchoolSelection(): void
    {
        $this->createSchool('SCH1', 'Test School');
        $this->createSchool('SCH2', 'Other School');
        $this->em->flush();

        $valid = [
            'Mail' => 'new@example.com',
            'FirstName' => 'Ada',
            'LastName' => 'Lovelace',
            'Schools' => ['SCH1'],
        ];

        $cases = [
            'missing mail' => array_diff_key($valid, ['Mail' => true]),
            'missing first name' => array_diff_key($valid, ['FirstName' => true]),
            'missing last name' => array_diff_key($valid, ['LastName' => true]),
            'missing school' => array_diff_key($valid, ['Schools' => true]),
            'unknown school' => array_merge($valid, ['Schools' => ['UNKNOWN']]),
            'multiple schools' => array_merge($valid, ['Schools' => ['SCH1', 'SCH2']]),
        ];

        foreach ($cases as $label => $userData) {
            $this->client->request('POST', '/register', ['user_data' => $userData]);
            $this->assertResponseStatusCodeSame(400, $label);
        }

        $em = $this->freshEm();
        $this->assertCount(0, $em->getRepository(User::class)->findAll());
    }
}
