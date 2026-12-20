<?php

declare(strict_types=1);

namespace App\Tests\Security\Key;

use App\Security\Key\ApiKeyManager;
use App\Security\Key\Key;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

final class ApiKeyManagerTest extends TestCase
{
    private function createManager(string $secret = 'test-secret'): ApiKeyManager
    {
        return new ApiKeyManager(new RequestStack(), $secret);
    }

    public function testValidKeysRoundTripForAllKeyTypes(): void
    {
        $manager = $this->createManager();

        foreach ([Key::TYPE_LOGIN, Key::TYPE_COOKIE, Key::TYPE_ANON] as $type) {
            $key = $manager->createKeyFromValues($type, '42');
            $code = $manager->createCodeStringForKey($key);

            $parts = explode(Key::SEPARATOR, $code);
            $this->assertCount(4, $parts);
            $this->assertSame($type, $parts[0]);
            $this->assertSame('42', $parts[1]);
            $this->assertNotSame('', $parts[2]);
            $this->assertSame($key->hash, $parts[3]);

            $parsed = $manager->createKeyFromGivenString($code);
            $this->assertTrue($parsed->isValidType());
            $this->assertTrue($parsed->isType($type));
            $this->assertSame($type, $parsed->type);
            $this->assertSame('42', $parsed->id);
            $this->assertSame($parts[2], $parsed->salt);
            $this->assertSame($parts[3], $parsed->hash);
            $this->assertTrue($manager->isValidKey($parsed));
        }
    }

    public function testKeyWithWrongHashIsRejected(): void
    {
        $manager = $this->createManager();
        $key = $manager->createKeyFromValues(Key::TYPE_LOGIN, '42');
        $code = $manager->createCodeStringForKey($key);

        $tamperedCode = substr($code, 0, -1) . (str_ends_with($code, '0') ? '1' : '0');
        $parsed = $manager->createKeyFromGivenString($tamperedCode);

        $this->assertFalse($manager->isValidKey($parsed));
    }

    public function testKeyWithWrongAppSecretIsRejected(): void
    {
        $manager = $this->createManager('the-secret');
        $otherManager = $this->createManager('another-secret');

        $key = $manager->createKeyFromValues(Key::TYPE_COOKIE, '7');
        $code = $manager->createCodeStringForKey($key);
        $parsed = $otherManager->createKeyFromGivenString($code);

        $this->assertFalse($otherManager->isValidKey($parsed));
    }

    public function testMalformedAndIncompleteKeysAreRejected(): void
    {
        $manager = $this->createManager();

        $empty = $manager->createKeyFromGivenString('');
        $this->assertFalse($empty->isValidType());
        $this->assertFalse($manager->isValidKey($empty));

        $null = $manager->createKeyFromGivenString(null);
        $this->assertFalse($null->isValidType());
        $this->assertFalse($manager->isValidKey($null));

        $missingSegments = $manager->createKeyFromGivenString(Key::TYPE_LOGIN . Key::SEPARATOR . '42');
        $this->assertTrue($missingSegments->isValidType());
        $this->assertNull($missingSegments->hash);
        $this->assertFalse($manager->isValidKey($missingSegments));

        $invalidType = $manager->createKeyFromGivenString('x-42-salt-hash');
        $this->assertFalse($invalidType->isValidType());
        $this->assertFalse($manager->isValidKey($invalidType));
    }

    public function testGetKeyCodeFromRequestPrefersQueryThenPostThenCookie(): void
    {
        $stack = new RequestStack();
        $manager = new ApiKeyManager($stack, 'test-secret');

        $this->assertNull($manager->getKeyCodeFromRequest());

        $request = Request::create('/login', 'POST', ['key' => 'post-key']);
        $request->cookies->set('key', 'cookie-key');
        $stack->push($request);
        $this->assertSame('post-key', $manager->getKeyCodeFromRequest());

        $request = Request::create('/login?key=query-key', 'GET');
        $request->cookies->set('key', 'cookie-key');
        $stack->push($request);
        $this->assertSame('query-key', $manager->getKeyCodeFromRequest());
        $stack->pop();

        $request = Request::create('/login', 'GET');
        $request->cookies->set('key', 'cookie-key');
        $stack->push($request);
        $this->assertSame('cookie-key', $manager->getKeyCodeFromRequest());
        $stack->pop();
    }
}
