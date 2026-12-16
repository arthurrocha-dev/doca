<?php

namespace Database\Factories;

use App\Models\SshKey;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SshKey>
 */
class SshKeyFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->words(2, true),
            'public_key' => self::ed25519(),
        ];
    }

    /**
     * Gera uma chave ed25519 pública sintaticamente válida (bytes aleatórios).
     */
    public static function ed25519(string $comment = 'teste@doca'): string
    {
        $type = 'ssh-ed25519';
        $blob = pack('N', strlen($type)).$type.pack('N', 32).random_bytes(32);

        return "{$type} ".base64_encode($blob)." {$comment}";
    }
}
