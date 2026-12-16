<?php

namespace Tests\Unit;

use App\Incus\SshPublicKey;
use Database\Factories\SshKeyFactory;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SshPublicKeyTest extends TestCase
{
    public function test_parses_a_valid_key_and_computes_the_openssh_fingerprint(): void
    {
        // Chave e impressão digital geradas com ssh-keygen.
        $line = 'ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIJRvhL5cfP6tneknhITdTFts8yEBPQtF9/kNSXS2RCgD teste@doca';

        $key = SshPublicKey::parse("  {$line}\n");

        $this->assertSame('ssh-ed25519', $key->type);
        $this->assertSame('teste@doca', $key->comment);
        $this->assertSame($line, $key->toLine());
        $this->assertSame('SHA256:B2VpfqvhnETcsLQle9xHycfmht4ntVukBUAjw2TUTaA', $key->fingerprint());
    }

    public function test_generated_factory_keys_are_valid(): void
    {
        $this->assertTrue(SshPublicKey::isValid(SshKeyFactory::ed25519()));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidKeys(): array
    {
        return [
            'vazia' => [''],
            'chave privada' => ["-----BEGIN OPENSSH PRIVATE KEY-----\nb3BlbnNzaC1rZXktdjEAAAAA\n-----END OPENSSH PRIVATE KEY-----"],
            'tipo desconhecido' => ['ssh-dss AAAAB3NzaC1kc3MAAACBAP comentario'],
            'base64 inválido' => ['ssh-ed25519 não-é-base64'],
            'tipo trocado' => ['ssh-rsa AAAAC3NzaC1lZDI1NTE5AAAAIJRvhL5cfP6tneknhITdTFts8yEBPQtF9/kNSXS2RCgD'],
            'duas chaves' => ["ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIJRvhL5cfP6tneknhITdTFts8yEBPQtF9/kNSXS2RCgD a\nssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIJRvhL5cfP6tneknhITdTFts8yEBPQtF9/kNSXS2RCgD b"],
            'opções de authorized_keys' => ['command="rm -rf /" ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIJRvhL5cfP6tneknhITdTFts8yEBPQtF9/kNSXS2RCgD'],
        ];
    }

    #[DataProvider('invalidKeys')]
    public function test_rejects_invalid_input(string $line): void
    {
        $this->expectException(InvalidArgumentException::class);

        SshPublicKey::parse($line);
    }
}
