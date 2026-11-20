<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * A consultancy needs a stable, shareable identifier for its URL segment
 * (D-22: `/pt-BR/c/{tenantSlug}/painel`). The name is not usable directly —
 * it carries spaces, accents and no uniqueness — so the slug is persisted
 * rather than derived on every request, and made unique in the database.
 *
 * Running this as the platform role keeps the runtime role DDL-free.
 */
return new class extends Migration
{
    public function up(): void
    {
        $connection = (string) config('alinova.connections.platform');

        Schema::connection($connection)->table('tenants', function (Blueprint $table): void {
            $table->string('slug', 80)->nullable()->after('name');
        });

        // Backfill with a collision-safe slug. `Str::slug` transliterates, so
        // "Ação Consultoria" becomes "acao-consultoria" rather than losing the
        // accented letters entirely.
        $seen = [];

        DB::connection($connection)
            ->table('tenants')
            ->orderBy('id')
            ->select(['id', 'name'])
            ->each(function (object $tenant) use (&$seen, $connection): void {
                $base = Str::slug((string) $tenant->name) ?: 'consultoria';
                $slug = $base;
                $suffix = 2;

                while (in_array($slug, $seen, true)) {
                    $slug = $base.'-'.$suffix;
                    $suffix++;
                }

                $seen[] = $slug;

                DB::connection($connection)
                    ->table('tenants')
                    ->where('id', $tenant->id)
                    ->update(['slug' => $slug]);
            });

        Schema::connection($connection)->table('tenants', function (Blueprint $table): void {
            $table->string('slug', 80)->nullable(false)->change();
            $table->unique('slug', 'tenants_slug_unique');
        });
    }

    public function down(): void
    {
        $connection = (string) config('alinova.connections.platform');

        Schema::connection($connection)->table('tenants', function (Blueprint $table): void {
            $table->dropUnique('tenants_slug_unique');
            $table->dropColumn('slug');
        });
    }
};
