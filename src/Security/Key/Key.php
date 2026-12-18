<?php

namespace App\Security\Key;

class Key
{
    public const string TYPE_ANON = 'a';
    public const string TYPE_COOKIE = 'c';
    public const string TYPE_LOGIN = 'l';

    private const array VALID_TYPES = [
        self::TYPE_ANON,
        self::TYPE_COOKIE,
        self::TYPE_LOGIN,
    ];

    public const string SEPARATOR = '-';

    public function __construct(
        public ?string $type = null,
        public ?string $id = null,
        public ?string $salt = null,
        public ?string $hash = null
    )
    {
    }

    public static function create(): self
    {
        return new self();
    }


    public function setId(string $id): self
    {
        $this->id = $id;
        return $this;
    }

    public function isType(string $type): bool
    {
        return $this->type === $type;
    }

    public function isValidType(): bool
    {
        return in_array($this->type, self::VALID_TYPES, true);
    }


    public function setSalt(string|null $salt = null): self
    {
        $this->salt = $salt ?? microtime()
            |> md5(...)
            |> (fn($x) => substr($x, 0, 5));

        return $this;
    }

    public static function createSalt(): string
    {
        return microtime()
                |> md5(...)
                |> (fn($x) => substr($x, 0, 5));
    }

    public function getHashLength(): int
    {
        return match ($this->type) {
            self::TYPE_ANON, self::TYPE_COOKIE => 64,
            self::TYPE_LOGIN => 8
        };
    }

    public function isPopulated(): bool
    {
        return $this->id !== null;
    }
}