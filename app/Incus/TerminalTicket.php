<?php

namespace App\Incus;

use App\Models\Droplet;
use App\Models\User;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Bilhete que autoriza UMA sessão de terminal num droplet. Formato:
 * base64url(json) "." base64url(hmac-sha256(segredo, base64url(json))).
 * O serviço terminal/ confere a assinatura, a validade e que o nonce não foi
 * usado; ele nunca confia em mais nada vindo do navegador.
 */
final class TerminalTicket
{
    public static function issue(Droplet $droplet, User $user): string
    {
        $payload = self::encode(json_encode([
            'instance' => $droplet->name,
            'user' => $droplet->username,
            'issued_to' => $user->getKey(),
            'exp' => now()->addSeconds((int) config('doca.terminal.ticket_ttl'))->getTimestamp(),
            'nonce' => Str::random(32),
        ], JSON_THROW_ON_ERROR));

        return $payload.'.'.self::encode(hash_hmac('sha256', $payload, self::secret(), binary: true));
    }

    /**
     * Confere a assinatura e a validade (o controle de uso único fica no
     * serviço). Usado nos testes para garantir o formato que o serviço espera.
     *
     * @return array{instance: string, user: string, issued_to: int, exp: int, nonce: string}|null
     */
    public static function verify(string $ticket): ?array
    {
        [$payload, $signature] = array_pad(explode('.', $ticket, 2), 2, '');
        $expected = self::encode(hash_hmac('sha256', $payload, self::secret(), binary: true));

        if (! hash_equals($expected, $signature)) {
            return null;
        }

        $data = json_decode((string) base64_decode(strtr($payload, '-_', '+/')), true);

        if (! is_array($data) || ($data['exp'] ?? 0) < now()->getTimestamp()) {
            return null;
        }

        return $data;
    }

    public static function isConfigured(): bool
    {
        return strlen((string) config('doca.terminal.secret')) >= 32;
    }

    private static function secret(): string
    {
        if (! self::isConfigured()) {
            throw new RuntimeException('Defina DOCA_TERMINAL_SECRET (32+ caracteres) para usar o terminal.');
        }

        return (string) config('doca.terminal.secret');
    }

    private static function encode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
