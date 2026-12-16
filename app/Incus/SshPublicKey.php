<?php

namespace App\Incus;

use InvalidArgumentException;

/**
 * Chave SSH pública validada (formato OpenSSH, uma linha). Chaves privadas
 * são recusadas: o painel nunca deve guardá-las.
 */
final readonly class SshPublicKey
{
    public const array TYPES = [
        'ssh-ed25519',
        'ssh-rsa',
        'ecdsa-sha2-nistp256',
        'ecdsa-sha2-nistp384',
        'ecdsa-sha2-nistp521',
        'sk-ssh-ed25519@openssh.com',
        'sk-ecdsa-sha2-nistp256@openssh.com',
    ];

    private function __construct(
        public string $type,
        private string $blob,
        public string $comment,
    ) {}

    public static function parse(string $line): self
    {
        $line = trim($line);

        if (str_contains($line, 'PRIVATE KEY')) {
            throw new InvalidArgumentException('Isto é uma chave PRIVADA. Cole só a pública (o arquivo .pub) e não compartilhe a privada.');
        }

        if ($line === '' || preg_match('/[\r\n]/', $line)) {
            throw new InvalidArgumentException('Cole uma única chave pública, em uma linha.');
        }

        $parts = preg_split('/\s+/', $line, 3);

        if (count($parts) < 2 || ! in_array($parts[0], self::TYPES, true)) {
            throw new InvalidArgumentException('Formato não reconhecido. Use uma chave como "ssh-ed25519 AAAA… comentário".');
        }

        $blob = base64_decode($parts[1], strict: true);

        if ($blob === false || strlen($blob) < 4) {
            throw new InvalidArgumentException('O conteúdo da chave não é base64 válido.');
        }

        $length = unpack('N', substr($blob, 0, 4))[1];

        if (substr($blob, 4, $length) !== $parts[0]) {
            throw new InvalidArgumentException('O conteúdo da chave não corresponde ao tipo informado.');
        }

        return new self($parts[0], $blob, trim($parts[2] ?? ''));
    }

    public static function isValid(string $line): bool
    {
        try {
            self::parse($line);

            return true;
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    public function fingerprint(): string
    {
        return 'SHA256:'.rtrim(base64_encode(hash('sha256', $this->blob, binary: true)), '=');
    }

    /**
     * Linha normalizada, pronta para o authorized_keys.
     */
    public function toLine(): string
    {
        return trim($this->type.' '.base64_encode($this->blob).' '.$this->comment);
    }
}
