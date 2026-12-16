<?php

namespace App\Models;

use App\Enums\DropletStatus;
use App\Enums\DropletTask;
use App\Incus\CloudInit;
use App\Incus\InstanceSpec;
use App\Incus\InstanceType;
use Database\Factories\DropletFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Uma VPS: container ou VM do Incus com o mesmo nome. O registro é a fonte
 * do que o painel pediu; o estado real (ligado, IP) vem do Incus.
 */
#[Fillable(['name', 'type', 'image_id', 'size_id', 'disk_gb', 'username', 'status', 'pending_action', 'ipv4', 'last_error', 'provisioned_at'])]
class Droplet extends Model
{
    /** @use HasFactory<DropletFactory> */
    use HasFactory;

    public const string NAME_PATTERN = '/^[a-z][a-z0-9-]{0,61}[a-z0-9]$/';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => InstanceType::class,
            'status' => DropletStatus::class,
            'pending_action' => DropletTask::class,
            'provisioned_at' => 'datetime',
            'disk_gb' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // O disco começa do tamanho escolhido; depois só muda num redimensionamento.
        static::creating(function (Droplet $droplet): void {
            $droplet->disk_gb ??= $droplet->size?->disk_gb;
        });
    }

    public function sizeSummary(): string
    {
        return $this->size->summary($this->disk_gb);
    }

    /**
     * Redimensionar desliga e religa o droplet, então precisa dele num estado
     * conhecido (em erro, primeiro recupere com ligar/reiniciar).
     */
    public function canBeResized(): bool
    {
        return ! $this->isBusy() && in_array($this->status, [DropletStatus::Running, DropletStatus::Stopped], true);
    }

    /**
     * @return BelongsTo<Image, $this>
     */
    public function image(): BelongsTo
    {
        return $this->belongsTo(Image::class);
    }

    /**
     * @return BelongsTo<Size, $this>
     */
    public function size(): BelongsTo
    {
        return $this->belongsTo(Size::class);
    }

    /**
     * @return BelongsToMany<SshKey, $this>
     */
    public function sshKeys(): BelongsToMany
    {
        return $this->belongsToMany(SshKey::class);
    }

    /**
     * @return HasMany<Snapshot, $this>
     */
    public function snapshots(): HasMany
    {
        return $this->hasMany(Snapshot::class);
    }

    /**
     * Snapshots só com o droplet parado num estado estável e sem outra operação.
     */
    public function canManageSnapshots(): bool
    {
        return ! $this->isBusy() && in_array($this->status, [DropletStatus::Running, DropletStatus::Stopped], true);
    }

    public function isBusy(): bool
    {
        return $this->pending_action !== null
            || in_array($this->status, [DropletStatus::Provisioning, DropletStatus::Deleting], true);
    }

    /**
     * Em erro o estado real da máquina é incerto (ex.: travou sem memória e
     * não respondeu ao desligamento): todas as ações de energia ficam
     * disponíveis, e o Incus recusa o que não fizer sentido.
     */
    public function canStart(): bool
    {
        return ! $this->isBusy() && in_array($this->status, [DropletStatus::Stopped, DropletStatus::Error], true);
    }

    public function canStopOrRestart(): bool
    {
        return ! $this->isBusy() && in_array($this->status, [DropletStatus::Running, DropletStatus::Error], true);
    }

    public function canOpenTerminal(): bool
    {
        return ! $this->isBusy() && $this->status === DropletStatus::Running;
    }

    public function canBeDeleted(): bool
    {
        return ! $this->isBusy();
    }

    public function sshCommand(): ?string
    {
        if ($this->ipv4 === null) {
            return null;
        }

        $jump = config('doca.ssh_jump_host');

        return 'ssh '.($jump ? "-J {$jump} " : '')."{$this->username}@{$this->ipv4}";
    }

    public function toInstanceSpec(): InstanceSpec
    {
        return new InstanceSpec(
            name: $this->name,
            type: $this->type,
            imageAlias: $this->image->alias,
            vcpus: $this->size->vcpus,
            memoryMb: $this->size->memory_mb,
            diskGb: $this->disk_gb ?? $this->size->disk_gb,
            cloudInitUserData: CloudInit::userData($this->name, $this->username, $this->sshKeys->pluck('public_key')->all()),
        );
    }

    /**
     * Memória e disco já reservados pelos droplets existentes.
     *
     * @return array{memory_mb: int, disk_gb: int}
     */
    public static function allocated(): array
    {
        $totals = static::query()
            ->join('sizes', 'sizes.id', '=', 'droplets.size_id')
            ->selectRaw('coalesce(sum(sizes.memory_mb), 0) as memory_mb, coalesce(sum(coalesce(droplets.disk_gb, sizes.disk_gb)), 0) as disk_gb')
            ->first();

        return ['memory_mb' => (int) $totals->memory_mb, 'disk_gb' => (int) $totals->disk_gb];
    }

    /**
     * Motivo pelo qual um droplet desse tamanho não cabe, ou null se cabe.
     * Num redimensionamento, o que o droplet já ocupa é descontado.
     */
    public static function capacityProblemFor(Size $size, ?Droplet $replacing = null, ?int $diskGb = null): ?string
    {
        $allocated = static::allocated();

        if ($replacing !== null) {
            $allocated['memory_mb'] -= $replacing->size->memory_mb;
            $allocated['disk_gb'] -= $replacing->disk_gb ?? $replacing->size->disk_gb;
        }

        $size = $size->replicate()->fill(['disk_gb' => $diskGb ?? $size->disk_gb]);
        $memoryLimit = (int) config('doca.capacity.memory_mb');
        $diskLimit = (int) config('doca.capacity.disk_gb');

        if ($memoryLimit < $allocated['memory_mb'] + $size->memory_mb) {
            return sprintf('Sem memória: %d MB livres de %d MB para droplets.', max(0, $memoryLimit - $allocated['memory_mb']), $memoryLimit);
        }

        if ($diskLimit < $allocated['disk_gb'] + $size->disk_gb) {
            return sprintf('Sem disco: %d GB livres de %d GB para droplets.', max(0, $diskLimit - $allocated['disk_gb']), $diskLimit);
        }

        return null;
    }
}
