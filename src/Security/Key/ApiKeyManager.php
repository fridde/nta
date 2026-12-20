<?php

namespace App\Security\Key;

use Symfony\Component\HttpFoundation\RequestStack;

readonly class ApiKeyManager
{

    public function __construct(
        private RequestStack $requestStack,
        private string       $appSecret
    )
    {
    }

    public function isValidKey(Key $key): bool
    {
        return $this->calculateHashForKey($key) === $key->hash;
    }

    public function createKeyFromGivenString(?string $givenString = ""): Key
    {
        //$key = new Key();

        return new Key(...explode(Key::SEPARATOR, $givenString ?? ''));

//        if (!empty($givenString)) {
//            $parts = explode(Key::SEPARATOR, $givenString);
//            $key->type = $parts[0];
//            $key->id = $parts[1];
//            $key->salt = $parts[2];
//            $key->hash = $parts[3];
//        }

//        return $key;
    }

    public function createKeyFromValues(string $type, string $id = ''): Key
    {
        $key = new Key();
        $key->type = $type;
        $key->id = $id;
        $key->salt = Key::createSalt();

        return $key;
    }

    public function createCodeStringForKey(Key $key): string
    {
        $key->hash = $this->calculateHashForKey($key);

        return implode(Key::SEPARATOR, [$key->type, $key->id, $key->salt, $key->hash]);
    }

    public function calculateHashForKey(Key $key): string
    {
        $hashables = [$key->type, $key->id, $key->salt, $this->appSecret];

        return self::createHashFromString(implode(Key::SEPARATOR, $hashables));
    }

    public static function createHashFromString(string $string): string
    {
        return substr(hash('sha256', $string), 0, 64);
    }

    public function getKeyCodeFromRequest(): ?string
    {
        $request = $this->requestStack->getCurrentRequest();
        $keyCode = $request?->query->get('key');
        $keyCode ??= $request?->request->get('key');
        $keyCode ??= $request?->cookies->get('key');

        return $keyCode;
    }

}