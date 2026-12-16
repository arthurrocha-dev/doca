<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Registro de cada terminal aberto no painel: quem, em qual droplet, quando
 * e de onde. Fica mesmo depois que o droplet é excluído (pelo nome).
 */
#[Fillable(['user_id', 'droplet_id', 'droplet_name', 'ip_address'])]
class TerminalSession extends Model
{
    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Droplet, $this>
     */
    public function droplet(): BelongsTo
    {
        return $this->belongsTo(Droplet::class);
    }
}
