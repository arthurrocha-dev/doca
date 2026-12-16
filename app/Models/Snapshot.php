<?php

namespace App\Models;

use App\Enums\SnapshotStatus;
use Database\Factories\SnapshotFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Snapshot do disco de um droplet no Incus (mesmo nome dos dois lados).
 */
#[Fillable(['droplet_id', 'name', 'status'])]
class Snapshot extends Model
{
    /** @use HasFactory<SnapshotFactory> */
    use HasFactory;

    public const string NAME_PATTERN = '/^[a-z0-9][a-z0-9-]{0,62}$/';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SnapshotStatus::class,
        ];
    }

    /**
     * @return BelongsTo<Droplet, $this>
     */
    public function droplet(): BelongsTo
    {
        return $this->belongsTo(Droplet::class);
    }

    public static function defaultName(): string
    {
        return 'snap-'.now()->format('Ymd-His');
    }
}
