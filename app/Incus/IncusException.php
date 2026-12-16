<?php

namespace App\Incus;

use RuntimeException;

/**
 * Falha ao falar com o Incus ou operação recusada por ele.
 */
class IncusException extends RuntimeException
{
    public static function notFound(string $what): self
    {
        return new self("Não encontrado no Incus: {$what}.", 404);
    }
}
