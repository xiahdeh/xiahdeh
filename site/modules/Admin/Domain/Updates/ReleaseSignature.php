<?php

namespace Modules\Admin\Domain\Updates;

/**
 * Proves that a release package comes from the owner of the signing key. The private key stays on the developer's
 * computer (bin/release-keys.php makes it, bin/release.ps1 signs with it); the application only holds the PUBLIC key
 * (config/release-public-key.pem) and refuses anything that does not verify. A hostile download address, a tampered
 * file or a replayed old release therefore cannot make the server run foreign code.
 *
 * The signature file (`xiahdeh-<id>.zip.sig`) is JSON: {"id", "type", "sha256", "signature"}. What is signed is
 * "xiahdeh-release\n<id>\n<type>\n<sha256 of the zip>": the id and the type (patch|minor|major) are bound to the exact
 * bytes of the package, so neither can be changed without the key.
 *
 * Pure PHP (OpenSSL, RSA-4096 + SHA-256: available on every host since Laravel needs it too), no framework class,
 * so the signing scripts can load this file on their own.
 */
final class ReleaseSignature
{
    public const TYPES = ['patch', 'minor', 'major'];

    public function __construct(private readonly ?string $publicKeyPem) {}

    public static function fromFile(string $path): self
    {
        $pem = is_file($path) ? @file_get_contents($path) : false;

        return new self(is_string($pem) && str_contains($pem, 'BEGIN PUBLIC KEY') ? $pem : null);
    }

    public function hasKey(): bool
    {
        return $this->publicKeyPem !== null;
    }

    public static function message(string $id, string $type, string $sha256): string
    {
        return "xiahdeh-release\n{$id}\n{$type}\n{$sha256}";
    }

    /** @return array{0: string, 1: string} [private key PEM, public key PEM] */
    public static function generateKeyPair(int $bits = 4096): array
    {
        $key = openssl_pkey_new(['private_key_bits' => $bits, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        if ($key === false || ! openssl_pkey_export($key, $private)) {
            throw new \RuntimeException('OpenSSL could not make a key: '.(openssl_error_string() ?: 'check OPENSSL_CONF').'.');
        }

        return [$private, (string) openssl_pkey_get_details($key)['key']];
    }

    /** Makes the content of the `.sig` file for a package (done on the developer's computer). */
    public static function sign(string $zipPath, string $id, string $type, string $privatePem): string
    {
        if (! preg_match('/^\d{4}\.\d{2}\.\d{2}(\.\d{1,6})?$/', $id) || ! in_array($type, self::TYPES, true)) {
            throw new \InvalidArgumentException('Invalid release id or type.');
        }
        $sha256 = (string) hash_file('sha256', $zipPath);
        $key = openssl_pkey_get_private($privatePem);
        if ($key === false || ! openssl_sign(self::message($id, $type, $sha256), $signature, $key, OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('The package could not be signed.');
        }

        return (string) json_encode(['id' => $id, 'type' => $type, 'sha256' => $sha256, 'signature' => base64_encode($signature)], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Checks a package against its signature file.
     *
     * @return ?array{id: string, type: string, sha256: string} what the signature vouches for, or null when it does not verify
     */
    public function verify(string $zipPath, string $signatureJson): ?array
    {
        if ($this->publicKeyPem === null || ! is_file($zipPath)) {
            return null;
        }
        $data = json_decode($signatureJson, true);
        if (! is_array($data)) {
            return null;
        }
        $id = $data['id'] ?? null;
        $type = $data['type'] ?? null;
        $sha256 = $data['sha256'] ?? null;
        $signature = is_string($data['signature'] ?? null) ? base64_decode($data['signature'], true) : false;
        if (! is_string($id) || ! preg_match('/^\d{4}\.\d{2}\.\d{2}(\.\d{1,6})?$/', $id) || ! in_array($type, self::TYPES, true)
            || ! is_string($sha256) || ! preg_match('/^[0-9a-f]{64}$/', $sha256) || $signature === false || $signature === '') {
            return null;
        }
        // The file must be the one that was signed (compared in constant time).
        if (! hash_equals($sha256, (string) hash_file('sha256', $zipPath))) {
            return null;
        }
        $key = openssl_pkey_get_public($this->publicKeyPem);
        if ($key === false || openssl_verify(self::message($id, $type, $sha256), $signature, $key, OPENSSL_ALGO_SHA256) !== 1) {
            return null;
        }

        return ['id' => $id, 'type' => $type, 'sha256' => $sha256];
    }
}
