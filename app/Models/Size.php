<?php

namespace App\Models;

use Database\Factories\SizeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Tamanho de droplet: quanto de CPU, RAM e disco ele recebe.
 */
#[Fillable(['name', 'vcpus', 'memory_mb', 'disk_gb', 'is_active'])]
class Size extends Model
{
    /** @use HasFactory<SizeFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'vcpus' => 'integer',
            'memory_mb' => 'integer',
            'disk_gb' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @param  Builder<Size>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function summary(): string
    {
        $memory = $this->memory_mb >= 1024
            ? rtrim(rtrim(number_format($this->memory_mb / 1024, 1, ',', ''), '0'), ',').' GB'
            : "{$this->memory_mb} MB";

        return "{$this->vcpus} vCPU · {$memory} RAM · {$this->disk_gb} GB disco";
    }
}
