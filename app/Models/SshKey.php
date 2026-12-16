<?php

namespace App\Models;

use App\Incus\SshPublicKey;
use Database\Factories\SshKeyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Chave SSH pública entregue aos droplets via cloud-init. Só a parte
 * pública é guardada; a impressão digital é calculada ao salvar.
 */
#[Fillable(['name', 'public_key'])]
class SshKey extends Model
{
    /** @use HasFactory<SshKeyFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::saving(function (SshKey $key): void {
            $parsed = SshPublicKey::parse($key->public_key);
            $key->public_key = $parsed->toLine();
            $key->fingerprint = $parsed->fingerprint();
        });
    }
}
