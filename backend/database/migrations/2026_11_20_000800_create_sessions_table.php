<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The framework session store, for `SESSION_DRIVER=database`.
 *
 * Why this table has to exist: Sanctum's double-submit CSRF token is bound to
 * the framework session, and the `array` driver keeps a session for exactly one
 * request — so the token minted by /sanctum/csrf-cookie is gone by the time the
 * login POST arrives and every sign-in is a 419. `file` and `redis` also work;
 * `database` is the deployment default (`config/session.php` falls back to it),
 * and until now there was no table for it to fall back to.
 *
 * Created and hardened by the platform role, following the same pattern as the
 * other framework tables: FORCE RLS with a permissive runtime policy, because
 * these rows carry no tenant and the application must read and write them
 * outside any tenant context. It is infrastructure, not tenant data — but the
 * project-wide invariant (every public table has FORCE RLS) still holds, so the
 * Phase 2 sweep needs no exception list.
 */
return new class extends Migration
{
    public function up(): void
    {
        $connection = (string) config('alinova.connections.platform');

        if (Schema::connection($connection)->hasTable('sessions')) {
            return;
        }

        Schema::connection($connection)->create('sessions', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });

        DB::connection($connection)->unprepared(<<<'SQL'
            ALTER TABLE sessions ENABLE ROW LEVEL SECURITY;
            ALTER TABLE sessions FORCE ROW LEVEL SECURITY;

            DROP POLICY IF EXISTS sessions_runtime_all ON sessions;
            CREATE POLICY sessions_runtime_all ON sessions
                FOR ALL TO alinova USING (true) WITH CHECK (true);

            DROP POLICY IF EXISTS sessions_platform_all ON sessions;
            CREATE POLICY sessions_platform_all ON sessions
                FOR ALL TO alinova_platform USING (true) WITH CHECK (true);

            GRANT SELECT, INSERT, UPDATE, DELETE ON sessions TO alinova;
            SQL);
    }

    public function down(): void
    {
        Schema::connection((string) config('alinova.connections.platform'))
            ->dropIfExists('sessions');
    }
};
