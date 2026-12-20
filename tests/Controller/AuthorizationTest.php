<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Tests\Support\DatabaseTestCase;

final class AuthorizationTest extends DatabaseTestCase
{
    public function testAnonymousUserIsRedirectedToEnterMailWithRedirectParameter(): void
    {
        $this->createSchool('SCH1', 'Test School');
        $this->em->flush();

        $this->client->request('GET', '/skola/SCH1');

        $this->assertResponseStatusCodeSame(307);
        $location = (string) $this->client->getResponse()->headers->get('Location');
        $this->assertStringStartsWith('/enter-mail?', $location);

        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame('http://localhost/skola/SCH1', $query['redirect'] ?? null);
    }

    public function testInactiveUserCannotAccessActiveUserProtectedSchoolPage(): void
    {
        $school = $this->createSchool('SCH1', 'Test School');
        $inactive = $this->createUser('inactive@example.com', [$school]);
        $this->em->flush();
        $this->client->loginUser($inactive);

        $this->client->request('GET', '/skola/SCH1');

        $this->assertResponseStatusCodeSame(403);
    }

    public function testInactiveUserCannotAccessActiveUserProtectedApi(): void
    {
        $school = $this->createSchool('SCH1', 'Test School');
        $inactive = $this->createUser('inactive@example.com', [$school]);
        $this->em->flush();
        $this->client->loginUser($inactive);

        $this->client->request('POST', '/api/create/user', []);

        $this->assertResponseStatusCodeSame(403);
    }

    public function testActiveUserFromOtherSchoolIsDeniedBySameSchoolVoter(): void
    {
        $this->createSchool('SCH1', 'Test School');
        $otherSchool = $this->createSchool('SCH2', 'Other School');
        $user = $this->createActiveUser('other@example.com', [$otherSchool]);
        $this->em->flush();
        $this->client->loginUser($user);

        $this->client->request('GET', '/skola/SCH1');

        $this->assertResponseStatusCodeSame(403);
    }

    public function testActiveUserFromSameSchoolCanAccessSchoolPage(): void
    {
        $school = $this->createSchool('SCH1', 'Test School');
        $user = $this->createActiveUser('same@example.com', [$school]);
        $this->em->flush();
        $this->client->loginUser($user);

        $this->client->request('GET', '/skola/SCH1');

        $this->assertResponseIsSuccessful();
    }
}
