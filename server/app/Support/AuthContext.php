<?php

namespace App\Support;

/** Identitas pemanggil hasil verifikasi JWT, disimpan di atribut request "auth". */
final class AuthContext
{
    public function __construct(
        public readonly string $type,            // staff | customer
        public readonly ?string $userId = null,
        public readonly ?string $role = null,
        public readonly ?string $sessionId = null,
        public readonly ?array $user = null,
        public ?array $session = null,
    ) {}

    public function isStaff(): bool
    {
        return $this->type === 'staff';
    }

    public function isCustomer(): bool
    {
        return $this->type === 'customer';
    }

    public function hasRole(string ...$roles): bool
    {
        return $this->isStaff() && ($this->role === 'admin' || in_array($this->role, $roles, true));
    }
}
