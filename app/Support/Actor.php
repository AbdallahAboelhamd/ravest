<?php

namespace App\Support;

use App\Enums\ActorRole;

final readonly class Actor
{
    public function __construct(
        public ActorRole $role,
        public ?int $userId = null,
    ) {}

    public static function system(): self
    {
        return new self(ActorRole::System);
    }

    public static function customer(int $userId): self
    {
        return new self(ActorRole::Customer, $userId);
    }

    public static function driver(int $userId): self
    {
        return new self(ActorRole::Driver, $userId);
    }

    public static function laundryStaff(int $userId): self
    {
        return new self(ActorRole::LaundryStaff, $userId);
    }

    public static function admin(int $userId): self
    {
        return new self(ActorRole::Admin, $userId);
    }

    public static function adminStaff(int $userId): self
    {
        return new self(ActorRole::AdminStaff, $userId);
    }
}
