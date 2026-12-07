<?php

namespace App\Services\Access;

use App\Models\Credential;
use RuntimeException;

/**
 * Signs and checks accreditation QR codes (blueprint 06 §2).
 *
 *     <key id>.<base64url(json)>.<base64url(Ed25519 signature)>
 *
 * The json holds the credential uuid, event, category, zones and dates and
 * nothing personal. The signature covers "<key id>.<base64url(json)>", so
 * the key id cannot be swapped either. A gate needs only the public keys,
 * so a stolen scanner cannot make tags.
 *
 * With no key configured, a seed is derived from APP_KEY under key id
 * "v0". That keeps a fresh install working, but the venue server and the
 * online copy then sign differently: set ARENA_CREDENTIAL_KEY on both.
 */
class CredentialSigner
{
    public const FALLBACK_KEY_ID = 'v0';

    /** @var non-empty-string|null */
    private ?string $secret = null;

    /** @var non-empty-string|null */
    private ?string $public = null;

    private ?string $keyId = null;

    /**
     * What goes into the QR, in a fixed order so the bytes are stable.
     *
     * @return array{c: string, e: int, k: string, z: list<int>, f: string, t: string}
     */
    public function payload(Credential $credential): array
    {
        $zones = array_map('intval', $credential->zones);
        sort($zones);

        return [
            'c' => $credential->uuid,
            'e' => $credential->event_id,
            'k' => $credential->category->value,
            'z' => $zones,
            'f' => $credential->valid_from->format('Y-m-d'),
            't' => $credential->valid_to->format('Y-m-d'),
        ];
    }

    /**
     * The full string printed as the QR code.
     */
    public function sign(Credential $credential): string
    {
        $this->load();
        $body = self::b64(json_encode($this->payload($credential), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $head = $this->keyId.'.'.$body;

        return $head.'.'.self::b64(sodium_crypto_sign_detached($head, $this->secretKey()));
    }

    /**
     * The payload if the code is genuine and signed by a known key, else
     * null. Dates and revocation are the gate's business, not this one.
     *
     * @return array<string, mixed>|null
     */
    public function verify(string $code): ?array
    {
        $parts = explode('.', trim($code));
        if (count($parts) !== 3) {
            return null;
        }
        [$kid, $body, $sig] = $parts;

        $public = $this->publicKeys()[$kid] ?? '';
        $signature = self::unb64($sig);
        $json = self::unb64($body);
        if ($public === '' || $signature === null || $json === null || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES) {
            return null;
        }

        try {
            if (! sodium_crypto_sign_verify_detached($signature, $kid.'.'.$body, $public)) {
                return null;
            }
        } catch (\SodiumException) {
            return null;
        }

        $data = json_decode($json, true);

        return is_array($data) && isset($data['c'], $data['e']) ? $data : null;
    }

    /**
     * Key id => raw public key, current first. Gates get this list.
     *
     * @return array<string, string>
     */
    public function publicKeys(): array
    {
        $this->load();
        $keys = [(string) $this->keyId => (string) $this->public];

        $previous = config('arena.credentials.previous_public_key');
        $previousId = config('arena.credentials.previous_key_id');
        if (is_string($previous) && $previous !== '' && is_string($previousId) && $previousId !== '' && ! isset($keys[$previousId])) {
            $raw = base64_decode($previous, true);
            if ($raw !== false && strlen($raw) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
                $keys[$previousId] = $raw;
            }
        }

        return $keys;
    }

    public function keyId(): string
    {
        $this->load();

        return (string) $this->keyId;
    }

    /** Base64 of the current public key, for `arena:credential-key --show`. */
    public function publicKeyBase64(): string
    {
        $this->load();

        return base64_encode((string) $this->public);
    }

    /** True when signing with the APP_KEY fallback instead of a set key. */
    public function usingFallback(): bool
    {
        return $this->keyId() === self::FALLBACK_KEY_ID;
    }

    /**
     * @return non-empty-string
     */
    private function secretKey(): string
    {
        $this->load();

        return $this->secret ?? throw new RuntimeException('The credential signing key could not be loaded.');
    }

    private function load(): void
    {
        if ($this->secret !== null) {
            return;
        }

        $configured = config('arena.credentials.key');
        if (is_string($configured) && $configured !== '') {
            $seed = base64_decode($configured, true);
            if ($seed === false || strlen($seed) !== SODIUM_CRYPTO_SIGN_SEEDBYTES) {
                throw new RuntimeException('ARENA_CREDENTIAL_KEY must be a base64 32-byte seed. Run php artisan arena:credential-key.');
            }
            $keyId = (string) config('arena.credentials.key_id', 'v1');
        } else {
            $seed = hash('sha256', 'arena-credentials|'.config('app.key'), true);
            $keyId = self::FALLBACK_KEY_ID;
        }

        $pair = sodium_crypto_sign_seed_keypair($seed);
        $this->secret = sodium_crypto_sign_secretkey($pair);
        $this->public = sodium_crypto_sign_publickey($pair);
        $this->keyId = $keyId;
    }

    public static function b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    public static function unb64(string $text): ?string
    {
        if ($text === '' || preg_match('/[^A-Za-z0-9_-]/', $text)) {
            return null;
        }
        $raw = base64_decode(strtr($text, '-_', '+/'), true);

        return $raw === false ? null : $raw;
    }
}
