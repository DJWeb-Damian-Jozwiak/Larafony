<?php

declare(strict_types=1);

namespace Larafony\Framework\Storage\Session\Handlers;

use Larafony\Framework\Storage\Directory;
use Larafony\Framework\Storage\File;
use Larafony\Framework\Storage\Session\SessionSecurity;

final readonly class FileSessionHandler implements
    \SessionHandlerInterface,
    \SessionIdInterface,
    \SessionUpdateTimestampHandlerInterface
{
    public function __construct(private string $savePath, private SessionSecurity $security)
    {
        Directory::ensureDirectoryExists($this->savePath);
        Directory::ensureDirectoryIsWritable($this->savePath);
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    /**
     * PHP 8.6 deprecates handlers without create_sid(); PHP 9.0 will require it
     */
    public function create_sid(): string
    {
        return bin2hex(random_bytes(16));
    }

    /**
     * Strict mode: only ids of existing sessions are accepted, anything else gets a fresh id
     */
    public function validateId(string $id): bool
    {
        return self::isWellFormed($id) && is_file($this->getFilePath($id));
    }

    /**
     * Since PHP 8.6 a new session that stayed empty arrives here instead of write() -
     * it has no file yet, and touch() would create one that cannot be decrypted.
     */
    public function updateTimestamp(string $id, string $data): bool
    {
        if (! self::isWellFormed($id)) {
            return false;
        }

        $file = $this->getFilePath($id);

        return is_file($file) ? touch($file) : $this->write($id, $data);
    }

    public function read(string $id): string
    {
        $file = $this->getFilePath($id);
        if (! self::isWellFormed($id) || ! file_exists($file)) {
            return '';
        }
        File::ensureFileIsReadable($file);
        $encrypted = file_get_contents($file);
        if ($encrypted === false || $encrypted === '') {
            return '';
        }
        return $this->security->decrypt($encrypted);
    }

    public function write(string $id, string $data): bool
    {
        if (! self::isWellFormed($id)) {
            return false;
        }

        $file = $this->getFilePath($id);
        $encrypted = $this->security->encrypt($data);

        return file_put_contents($file, $encrypted) !== false;
    }

    public function destroy(string $id): bool
    {
        if (! self::isWellFormed($id)) {
            return true;
        }

        $file = $this->getFilePath($id);
        File::unlink($file);

        return true;
    }

    public function gc(int $max_lifetime): int
    {
        $files = glob($this->savePath . '/sess_*');
        if ($files === false) {
            return 0;
        }
        $files = array_filter($files, static fn (string $file) => filemtime($file) + $max_lifetime < time());
        array_walk($files, static fn (string $file) => unlink($file));
        return count($files);
    }

    /**
     * The id becomes part of a file name - accept only the characters PHP itself uses
     */
    private static function isWellFormed(string $id): bool
    {
        return preg_match('/^[A-Za-z0-9,-]{1,256}$/', $id) === 1;
    }

    private function getFilePath(string $id): string
    {
        return $this->savePath . '/sess_' . $id;
    }
}
