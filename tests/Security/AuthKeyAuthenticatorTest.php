<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Entity\User;
use App\Security\Key\ApiKeyManager;
use App\Security\Key\Key;
use App\Tests\Support\DatabaseTestCase;

final class AuthKeyAuthenticatorTest extends DatabaseTestCase
{
    /**
     * @return array{school: \App\Entity\School, user: User}
     */
    private function createAuthFixtures(): array
    {
        $school = $this->createSchool('SCH1', 'Test School');
        $user = $this->createActiveUser('user@example.com', [$school]);
        $this->em->flush();

        return ['school' => $school, 'user' => $user];
    }

    public function testValidLoginKeyAuthenticatesAndCreatesUsableCookieWithoutKeyInRedirect(): void
    {
        ['school' => $school, 'user' => $user] = $this->createAuthFixtures();
        $key = $this->createKeyStringForUser(Key::TYPE_LOGIN, $user);

        $this->client->request(
            'GET',
            'https://localhost/login?key=' . urlencode($key) . '&redirect=/skola/' . $school->id,
        );

        $this->assertResponseStatusCodeSame(302);
        $this->assertResponseRedirects('/login?redirect=%2Fskola%2FSCH1');

        $keyCookie = null;
        foreach ($this->client->getResponse()->headers->getCookies() as $cookie) {
            if ($cookie->getName() === 'key') {
                $keyCookie = $cookie;
            }
        }
        $this->assertNotNull($keyCookie);
        $this->assertFalse($keyCookie->isCleared());
        $this->assertNotSame('', (string) $keyCookie->getValue());
        $this->assertTrue($keyCookie->isSecure());

        $this->client->followRedirect();
        $this->assertResponseRedirects('/skola/' . $school->id);

        $this->client->followRedirect();
        $this->assertResponseIsSuccessful();
    }

    public function testLoginKeyWithInvalidSignatureIsRejected(): void
    {
        ['user' => $user] = $this->createAuthFixtures();
        $key = $this->createKeyStringForUser(Key::TYPE_LOGIN, $user);
        $invalidKey = substr($key, 0, -1) . (str_ends_with($key, '0') ? '1' : '0');

        $this->client->request(
            'GET',
            'https://localhost/login?key=' . urlencode($invalidKey) . '&redirect=/skola/SCH1',
        );

        $this->assertResponseStatusCodeSame(307);
        $location = (string) $this->client->getResponse()->headers->get('Location');
        $this->assertStringStartsWith('/enter-mail', $location);
        $this->assertStringNotContainsString('key=', $location);
        $this->assertKeyCookieWasNotSet();
    }

    public function testLoginKeyForUnknownUserIsRejected(): void
    {
        $this->createAuthFixtures();
        $manager = static::getContainer()->get(ApiKeyManager::class);
        $key = $manager->createCodeStringForKey($manager->createKeyFromValues(Key::TYPE_LOGIN, '999999'));

        $this->client->request(
            'GET',
            'https://localhost/login?key=' . urlencode($key) . '&redirect=/skola/SCH1',
        );

        $this->assertResponseStatusCodeSame(307);
        $location = (string) $this->client->getResponse()->headers->get('Location');
        $this->assertStringStartsWith('/enter-mail', $location);
        $this->assertStringNotContainsString('key=', $location);
        $this->assertKeyCookieWasNotSet();
    }

    public function testInvalidCookieKeyIsClearedAndRedirectsBack(): void
    {
        ['user' => $user] = $this->createAuthFixtures();
        $invalidCookieKey = Key::TYPE_COOKIE . Key::SEPARATOR . $user->id . Key::SEPARATOR . 'salt' . Key::SEPARATOR . 'invalid';
        $requestUri = '/login?key=' . urlencode($invalidCookieKey);

        $this->client->request('GET', 'https://localhost' . $requestUri);

        $this->assertResponseStatusCodeSame(302);
        $this->assertResponseRedirects($requestUri);

        $keyCookie = null;
        foreach ($this->client->getResponse()->headers->getCookies() as $cookie) {
            if ($cookie->getName() === 'key') {
                $keyCookie = $cookie;
            }
        }
        $this->assertNotNull($keyCookie);
        $this->assertTrue($keyCookie->isCleared());
    }

    private function assertKeyCookieWasNotSet(): void
    {
        foreach ($this->client->getResponse()->headers->getCookies() as $cookie) {
            $this->assertNotSame('key', $cookie->getName());
        }
    }
}
