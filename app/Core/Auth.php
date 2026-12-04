<?php

declare(strict_types=1);

namespace App\Core;

use App\Services\UserAccessService;

class Auth
{
    private ?array $cachedUser = null;
    private ?int $cachedUserId = null;

    public function __construct(private readonly Database $db)
    {
    }

    public function attempt(string $email, string $password): bool
    {
        return $this->attemptDetailed($email, $password)['ok'];
    }

    public function attemptDetailed(string $email, string $password): array
    {
        $access = $this->access();
        if (mb_strtolower(trim($email)) === $access->superAdminEmail()) {
            $access->syncSuperAdminRole();
        }

        $user = $this->db->fetch(
            'SELECT * FROM users WHERE email = :email LIMIT 1',
            ['email' => $email]
        );

        if ($user === null || !password_verify($password, $user['password_hash'])) {
            return [
                'ok' => false,
                'reason' => 'invalid',
                'user' => null,
            ];
        }

        if ((string) ($user['status'] ?? 'inactive') !== 'active') {
            return [
                'ok' => false,
                'reason' => 'inactive',
                'user' => $user,
            ];
        }

        Session::regenerate();
        $userId = (int) $user['id'];
        Session::put('auth_user_id', $userId);
        $this->cachedUserId = $userId;
        $this->cachedUser = $user;

        return [
            'ok' => true,
            'reason' => null,
            'user' => $user,
        ];
    }

    public function check(): bool
    {
        return $this->id() !== null;
    }

    public function id(): ?int
    {
        $id = Session::get('auth_user_id');
        return $id === null ? null : (int) $id;
    }

    public function user(): ?array
    {
        $id = $this->id();

        if ($id === null) {
            $this->cachedUserId = null;
            $this->cachedUser = null;
            return null;
        }

        if ($this->cachedUserId === $id) {
            return $this->cachedUser;
        }

        $user = $this->db->fetch('SELECT * FROM users WHERE id = :id LIMIT 1', ['id' => $id]);
        $this->cachedUserId = $id;
        $this->cachedUser = $user;

        return $user;
    }

    public function access(): UserAccessService
    {
        return new UserAccessService($this->db);
    }

    public function logout(): void
    {
        $this->cachedUserId = null;
        $this->cachedUser = null;
        Session::forget('auth_user_id');
        Session::destroy();
    }
}
