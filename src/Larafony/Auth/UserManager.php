<?php

declare(strict_types=1);

namespace Larafony\Framework\Auth;

use Larafony\Framework\Clock\ClockFactory;
use Larafony\Framework\Database\ORM\Entities\User;
use Larafony\Framework\Storage\CookieManager;
use Larafony\Framework\Storage\CookieOptions;
use Larafony\Framework\Storage\Session\SessionManager;

class UserManager
{
    private const string SESSION_KEY = 'auth_user_id';
    private const string REMEMBER_TOKEN_COOKIE = 'remember_token';
    private const int REMEMBER_COOKIE_EXPIRY = 60; // 60 days

    private ?User $user = null;

    public function __construct(
        private readonly SessionManager $session,
        private readonly CookieManager $cookies
    ) {
    }

    public function attempt(User $user, string $password, bool $remember = false): bool
    {
        if (! password_verify($password, $user->password)) {
            return false;
        }

        if (! $user->is_active) {
            return false;
        }

        // Upgrade hashes made with an outdated algorithm (e.g. bcrypt from a migrated app) while the plain password is known
        $user->rehashPasswordIfRequired($password);

        $this->login($user, $remember);
        return true;
    }

    public function user(): ?User
    {
        if ($this->user !== null) {
            return $this->user;
        }

        $this->user = $this->userFromSession();

        if ($this->user === null) {
            $user = $this->userFromRememberToken();

            if ($user !== null) {
                // Logs the user in and rotates the token
                $this->login($user, true);
            }
        }

        return $this->user;
    }

    public function check(): bool
    {
        return $this->user() !== null;
    }

    public function guest(): bool
    {
        return ! $this->check();
    }

    public function login(User $user, bool $remember = false): void
    {
        // Regenerate session ID to prevent session fixation attacks
        $this->session->regenerateId(deleteOldSession: true);

        $this->user = $user;
        $this->session->set(self::SESSION_KEY, $user->id);

        if ($remember) {
            $token = bin2hex(random_bytes(32));
            // Only a hash is stored: a leaked users table must not hand out working login cookies
            $user->remember_token = self::hashToken($token);
            $user->save();

            $this->cookies->set(
                self::REMEMBER_TOKEN_COOKIE,
                $token,
                new CookieOptions(
                    expires: ClockFactory::now()->modify('+' . self::REMEMBER_COOKIE_EXPIRY . ' days')
                        ->getTimestamp()
                )
            );
        }
    }

    public function logout(): void
    {
        // The user may not have been resolved in this request yet - the stored token has to go either way
        $user = $this->user ?? $this->userFromSession() ?? $this->userFromRememberToken();

        if ($user !== null && $user->remember_token !== null) {
            $user->remember_token = null;
            $user->save();
        }

        $this->user = null;
        $this->session->remove(self::SESSION_KEY);
        $this->session->regenerateId(deleteOldSession: true);
        $this->cookies->remove(self::REMEMBER_TOKEN_COOKIE);
    }

    private function userFromSession(): ?User
    {
        $userId = $this->session->get(self::SESSION_KEY);

        if (! is_int($userId) && ! is_string($userId) || $userId === '') {
            return null;
        }

        /** @var ?User $user */
        $user = User::query()->select()->where('id', '=', $userId)->first();

        if ($user === null || ! $user->is_active) {
            // Deleted or deactivated since the login
            $this->session->remove(self::SESSION_KEY);

            return null;
        }

        return $user;
    }

    private function userFromRememberToken(): ?User
    {
        $token = $this->cookies->get(self::REMEMBER_TOKEN_COOKIE);

        if (! is_string($token) || $token === '') {
            return null;
        }

        /** @var ?User $user */
        $user = User::query()->select()->where('remember_token', '=', self::hashToken($token))->first();

        if ($user === null || ! $user->is_active) {
            $this->cookies->remove(self::REMEMBER_TOKEN_COOKIE);

            return null;
        }

        return $user;
    }

    private static function hashToken(#[\SensitiveParameter] string $token): string
    {
        return hash('sha256', $token);
    }
}
