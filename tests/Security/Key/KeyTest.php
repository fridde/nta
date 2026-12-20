<?php

declare(strict_types=1);

namespace App\Tests\Security\Key;

use App\Security\Key\Key;
use PHPUnit\Framework\TestCase;

final class KeyTest extends TestCase
{
    public function testValidTypesAreRecognized(): void
    {
        foreach ([Key::TYPE_ANON, Key::TYPE_COOKIE, Key::TYPE_LOGIN] as $type) {
            $key = new Key($type);
            $this->assertTrue($key->isValidType());
            $this->assertTrue($key->isType($type));
        }
    }

    public function testInvalidTypesAreRejected(): void
    {
        foreach ([null, '', 'x', 'L', 'login'] as $type) {
            $key = new Key($type);
            $this->assertFalse($key->isValidType());
        }
    }

    public function testIsTypeMatchesOnlyTheConfiguredType(): void
    {
        $loginKey = new Key(Key::TYPE_LOGIN);

        $this->assertTrue($loginKey->isType(Key::TYPE_LOGIN));
        $this->assertFalse($loginKey->isType(Key::TYPE_COOKIE));
        $this->assertFalse($loginKey->isType(Key::TYPE_ANON));
    }

    public function testHashLengthForKnownTypes(): void
    {
        $this->assertSame(64, (new Key(Key::TYPE_ANON))->getHashLength());
        $this->assertSame(64, (new Key(Key::TYPE_COOKIE))->getHashLength());
        $this->assertSame(8, (new Key(Key::TYPE_LOGIN))->getHashLength());
    }

    public function testIsPopulatedDependsOnId(): void
    {
        $key = new Key();

        $this->assertFalse($key->isPopulated());
        $this->assertTrue($key->setId('1')->isPopulated());
    }

    public function testSetSaltGeneratesShortSaltWhenNoneProvided(): void
    {
        $key = new Key();

        $key->setSalt();
        $this->assertIsString($key->salt);
        $this->assertSame(5, strlen($key->salt));

        $key->setSalt('fixed');
        $this->assertSame('fixed', $key->salt);
    }
}
