<?php

declare(strict_types=1);

namespace App\CMS;

/**
 * Encrypts single values, such as a bank account, before they go into the database.
 *
 * The key is ENCRYPTION_KEY from the environment, or else Storage/encryption.key, which is
 * made on first use. Without that key the values are lost, so it belongs in the backup plan.
 * AES-256-GCM: a value that was changed, or encrypted for another purpose, does not open.
 */
final class Vault
{
    private const CIPHER = 'aes-256-gcm';
    private const PREFIX = 'v1:';

    /** @param string $purpose What the value is, e.g. "employee.bank_account"; needed again to open it */
    public static function seal(string $value, string $purpose): string
    {
        $iv     = random_bytes(12);
        $sealed = openssl_encrypt($value, self::CIPHER, self::key(true), OPENSSL_RAW_DATA, $iv, $tag, $purpose);
        if ($sealed === false) {
            throw new \RuntimeException('The value could not be encrypted.');
        }

        return self::PREFIX . base64_encode($iv . $tag . $sealed);
    }

    /** @return ?string The value, or null when it cannot be read: another key, another purpose, or changed data */
    public static function open(string $sealed, string $purpose): ?string
    {
        $raw = str_starts_with($sealed, self::PREFIX) ? base64_decode(substr($sealed, strlen(self::PREFIX)), true) : false;
        $key = self::key(false);
        if ($raw === false || strlen($raw) < 28 || $key === null) {
            return null;
        }
        $value = openssl_decrypt(substr($raw, 28), self::CIPHER, $key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), $purpose);

        return $value === false ? null : $value;
    }

    public static function keyFile(): string
    {
        return ROOT . 'Storage' . DIRECTORY_SEPARATOR . 'encryption.key';
    }

    private static function key(bool $create): ?string
    {
        $secret = (string) getenv('ENCRYPTION_KEY');
        if ($secret === '') {
            $secret = is_file(self::keyFile()) ? trim((string) file_get_contents(self::keyFile())) : '';
        }
        if ($secret === '' && $create) {
            $secret = self::createKey();
        }
        if ($secret === '') {
            return null;
        }
        if (strlen($secret) < 32) {
            throw new \RuntimeException('The encryption key is too short: ENCRYPTION_KEY needs at least 32 characters.');
        }

        return hash('sha256', $secret, true);
    }

    /** Locked, so two requests at the same moment end up with one key. */
    private static function createKey(): string
    {
        $file = @fopen(self::keyFile(), 'c+');
        if ($file === false || !flock($file, LOCK_EX)) {
            throw new \RuntimeException('Storage/encryption.key could not be created. Make Storage writable, or set ENCRYPTION_KEY.');
        }
        $secret = trim((string) stream_get_contents($file));
        if ($secret === '') {
            $secret = bin2hex(random_bytes(32));
            @chmod(self::keyFile(), 0600);
            if (fwrite($file, $secret . "\n") === false || !fflush($file)) {
                throw new \RuntimeException('Storage/encryption.key could not be written.');
            }
        }
        flock($file, LOCK_UN);
        fclose($file);

        return $secret;
    }
}
