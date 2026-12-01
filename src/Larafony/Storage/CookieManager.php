<?php

declare(strict_types=1);

namespace Larafony\Framework\Storage;

use Larafony\Framework\Clock\ClockFactory;
use Larafony\Framework\Encryption\EncryptionService;

final class CookieManager
{
    public function set(string $name, mixed $value, CookieOptions $options = new CookieOptions()): void
    {
        $encrypted = new EncryptionService()->encrypt($value, self::context($name));
        //for testing, in real app available in next request
        $_COOKIE[$name] = $encrypted;
        setcookie($name, $encrypted, $options->toArray());
    }

    public function get(string $name, mixed $default = null): mixed
    {
        $value = $_COOKIE[$name] ?? null;

        if (! is_string($value)) {
            return $default;
        }

        return $this->decrypt(new EncryptionService(), $name, $value) ?? $default;
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        $service = new EncryptionService();
        $cookies = [];

        foreach ($_COOKIE as $name => $value) {
            $decrypted = is_string($value) ? $this->decrypt($service, (string) $name, $value) : null;

            if ($decrypted !== null) {
                $cookies[(string) $name] = $decrypted;
            }
        }

        return $cookies;
    }

    public function remove(string $name): void
    {
        $past = ClockFactory::timestamp() - 3600;
        $_COOKIE[$name] = '';
        setcookie($name, '', new CookieOptions(expires: $past)->toArray());
    }

    /**
     * Cookies not written by this application (analytics, another app on the domain, a tampered value,
     * a cookie moved under another name) are treated as absent instead of failing the request.
     */
    private function decrypt(EncryptionService $service, string $name, string $value): mixed
    {
        try {
            return $service->decrypt($value, self::context($name));
        } catch (\InvalidArgumentException | \SodiumException) {
            return null;
        }
    }

    private static function context(string $name): string
    {
        return "cookie:{$name}";
    }
}
