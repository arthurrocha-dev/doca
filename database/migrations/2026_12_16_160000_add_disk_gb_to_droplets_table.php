<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * O disco passa a ser do droplet, não só do tamanho: ao reduzir CPU/RAM o
 * disco continua do mesmo tamanho (ele nunca diminui).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('droplets', function (Blueprint $table) {
            $table->unsignedInteger('disk_gb')->nullable()->after('size_id');
        });

        DB::table('droplets')->update([
            'disk_gb' => DB::raw('(select sizes.disk_gb from sizes where sizes.id = droplets.size_id)'),
        ]);
    }

    public function down(): void
    {
        Schema::table('droplets', function (Blueprint $table) {
            $table->dropColumn('disk_gb');
        });
    }
};
