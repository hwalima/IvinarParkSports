<?php

namespace App\Console\Commands;

use App\Services\Access\CredentialSigner;
use Illuminate\Console\Command;

/**
 * The accreditation signing key (blueprint 06 §2).
 *
 * php artisan arena:credential-key            make one and write it to .env
 * php artisan arena:credential-key --rotate   new key; the old public key keeps verifying
 * php artisan arena:credential-key --show     print the key id and public key for the gates
 *
 * The same key goes on the venue server and the online copy: copy the two
 * ARENA_CREDENTIAL_* lines from one .env to the other.
 */
class CredentialKeyCommand extends Command
{
    protected $signature = 'arena:credential-key
        {--rotate : Replace the key, keeping the current public key as the previous one}
        {--show : Print the key id and public key, change nothing}
        {--force : Replace an existing key without rotating (printed tags stop verifying)}';

    protected $description = 'Make, rotate or show the key that signs accreditation QR codes';

    public function handle(CredentialSigner $signer): int
    {
        if ($this->option('show')) {
            $this->line('Key id:     '.$signer->keyId());
            $this->line('Public key: '.$signer->publicKeyBase64());
            if ($signer->usingFallback()) {
                $this->warn('No ARENA_CREDENTIAL_KEY is set: tags are signed with a key derived from APP_KEY.');
            }

            return self::SUCCESS;
        }

        $path = app()->environmentFilePath();
        if (! is_file($path)) {
            $this->error('No .env file at '.$path.'.');

            return self::FAILURE;
        }

        $current = config('arena.credentials.key');
        $hasKey = is_string($current) && $current !== '';
        $values = [];

        if ($hasKey && $this->option('rotate')) {
            $oldId = $signer->keyId();
            $values['ARENA_CREDENTIAL_PREVIOUS_PUBLIC_KEY'] = $signer->publicKeyBase64();
            $values['ARENA_CREDENTIAL_PREVIOUS_KEY_ID'] = $oldId;
            $values['ARENA_CREDENTIAL_KEY_ID'] = $this->nextId($oldId);
        } elseif ($hasKey && ! $this->option('force')) {
            $this->error('A key is already set. Use --rotate to replace it safely, or --show to see it.');

            return self::FAILURE;
        } else {
            if (! $hasKey) {
                // Tags already printed under the APP_KEY fallback keep working.
                $values['ARENA_CREDENTIAL_PREVIOUS_PUBLIC_KEY'] = $signer->publicKeyBase64();
                $values['ARENA_CREDENTIAL_PREVIOUS_KEY_ID'] = CredentialSigner::FALLBACK_KEY_ID;
            }
            $values['ARENA_CREDENTIAL_KEY_ID'] = 'v1';
        }

        $values['ARENA_CREDENTIAL_KEY'] = base64_encode(random_bytes(SODIUM_CRYPTO_SIGN_SEEDBYTES));

        $env = (string) file_get_contents($path);
        foreach ($values as $name => $value) {
            $line = $name.'='.$value;
            $pattern = '/^'.preg_quote($name, '/').'=.*$/m';
            $env = preg_match($pattern, $env) ? (string) preg_replace($pattern, $line, $env) : rtrim($env, "\n")."\n".$line."\n";
        }
        file_put_contents($path, $env);

        $this->info('Signing key written to .env under key id '.$values['ARENA_CREDENTIAL_KEY_ID'].'.');
        $this->line('Copy the ARENA_CREDENTIAL_* lines to the other server too, then run php artisan config:cache where config is cached.');

        return self::SUCCESS;
    }

    private function nextId(string $id): string
    {
        return preg_match('/^v(\d+)$/', $id, $m) ? 'v'.((int) $m[1] + 1) : 'v2';
    }
}
