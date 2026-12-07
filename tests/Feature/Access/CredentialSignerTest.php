<?php

namespace Tests\Feature\Access;

use App\Enums\AccreditationCategory;
use App\Enums\CredentialHolder;
use App\Models\Credential;
use App\Services\Access\CredentialSigner;
use Tests\TestCase;

/**
 * The QR signature (blueprint 06 §2): Ed25519 over "<key id>.<payload>",
 * nothing personal inside, the previous key still verifies after rotation.
 */
class CredentialSignerTest extends TestCase
{
    private function credential(): Credential
    {
        $credential = new Credential([
            'uuid' => '9b0e6a3c-3f7c-4d1e-9a51-2c3c7b1e4f00',
            'event_id' => 42,
            'holder_type' => CredentialHolder::Athlete,
            'holder_id' => 7,
            'name' => 'Rutendo Moyo',
            'organisation' => 'Filabusi High',
            'category' => AccreditationCategory::Athlete,
            'zones' => [7, 1, 2],
            'valid_from' => '2027-02-12',
            'valid_to' => '2027-02-13',
        ]);

        return $credential;
    }

    private function useKey(string $seed, string $id, ?string $previousPublic = null, ?string $previousId = null): CredentialSigner
    {
        config([
            'arena.credentials.key' => base64_encode(str_pad($seed, 32, '-')),
            'arena.credentials.key_id' => $id,
            'arena.credentials.previous_public_key' => $previousPublic,
            'arena.credentials.previous_key_id' => $previousId,
        ]);

        return new CredentialSigner;
    }

    public function test_signs_the_blueprint_payload_and_verifies_it(): void
    {
        $signer = $this->useKey('first', 'v1');
        $code = $signer->sign($this->credential());

        $this->assertStringStartsWith('v1.', $code);
        $this->assertCount(3, explode('.', $code));
        $this->assertSame([
            'c' => '9b0e6a3c-3f7c-4d1e-9a51-2c3c7b1e4f00',
            'e' => 42,
            'k' => 'athlete',
            'z' => [1, 2, 7],
            'f' => '2027-02-12',
            't' => '2027-02-13',
        ], $signer->verify($code));

        // Deterministic: the same tag always prints the same code.
        $this->assertSame($code, $signer->sign($this->credential()));
    }

    public function test_the_qr_holds_no_name_or_school(): void
    {
        $code = $this->useKey('first', 'v1')->sign($this->credential());
        $json = (string) CredentialSigner::unb64(explode('.', $code)[1]);

        $this->assertStringNotContainsString('Rutendo', $json);
        $this->assertStringNotContainsString('Filabusi', $json);
    }

    public function test_a_tampered_code_is_refused(): void
    {
        $signer = $this->useKey('first', 'v1');
        [$kid, $body, $sig] = explode('.', $signer->sign($this->credential()));

        $forged = json_encode(['c' => '9b0e6a3c-3f7c-4d1e-9a51-2c3c7b1e4f00', 'e' => 42, 'k' => 'vip', 'z' => [1, 2, 3, 4, 5, 6, 7], 'f' => '2027-02-12', 't' => '2027-02-13']);
        $this->assertNull($signer->verify($kid.'.'.CredentialSigner::b64((string) $forged).'.'.$sig));
        $this->assertNull($signer->verify('v9.'.$body.'.'.$sig));
        $this->assertNull($signer->verify($kid.'.'.$body.'.'.substr($sig, 0, -2).'AA'));
        $this->assertNull($signer->verify('not a code'));
        $this->assertNull($signer->verify($kid.'.'.$body.'.***'));
    }

    public function test_another_key_cannot_make_tags(): void
    {
        $theirs = $this->useKey('someone-else', 'v1')->sign($this->credential());

        $this->assertNull($this->useKey('first', 'v1')->verify($theirs));
    }

    public function test_previous_key_still_verifies_after_rotation(): void
    {
        $old = $this->useKey('first', 'v1');
        $printed = $old->sign($this->credential());
        $oldPublic = $old->publicKeyBase64();

        $new = $this->useKey('second', 'v2', $oldPublic, 'v1');
        $this->assertNotNull($new->verify($printed));
        $this->assertStringStartsWith('v2.', $new->sign($this->credential()));
        $this->assertSame(['v2', 'v1'], array_keys($new->publicKeys()));

        // Once the previous key is dropped, old tags stop verifying.
        $this->assertNull($this->useKey('second', 'v2')->verify($printed));
    }

    public function test_falls_back_to_a_key_from_app_key(): void
    {
        config(['arena.credentials.key' => null]);
        $signer = new CredentialSigner;

        $this->assertTrue($signer->usingFallback());
        $this->assertNotNull($signer->verify($signer->sign($this->credential())));
    }
}
