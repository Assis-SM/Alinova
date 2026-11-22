<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The second factor's storage.
 *
 * `mfa_backup_codes` holds a hash per code and nothing else: the plaintext is
 * shown once at generation and never persisted (D-14). `used_at` is what makes
 * a code single-use.
 *
 * Two columns on `auth_sessions` carry the properties the plan requires but the
 * schema did not have:
 *
 *  - `mfa_last_step` — the TOTP step that last succeeded on this session. A
 *    code is valid for its step and that step alone, so replaying the same six
 *    digits is refused even though the window would still accept them.
 *  - `mfa_failed_attempts` / `mfa_locked_until` — five wrong codes lock the
 *    session, so a six-digit space cannot be brute-forced at 30 seconds a guess.
 *
 * `mfa_last_step` lives on the SESSION, not the user: two devices are two
 * independent challenge ceremonies, and one device's use of a code must not
 * invalidate the other's.
 */
return new class extends Migration
{
    public function up(): void
    {
        $connection = (string) config('alinova.connections.platform');

        Schema::connection($connection)->create('mfa_backup_codes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('code_hash');
            $table->timestampTz('used_at')->nullable();
            $table->timestampTz('created_at')->nullable();
            $table->timestampTz('updated_at')->nullable();
        });

        Schema::connection($connection)->table('auth_sessions', function (Blueprint $table): void {
            $table->bigInteger('mfa_last_step')->nullable();
            $table->unsignedSmallInteger('mfa_failed_attempts')->default(0);
            $table->timestampTz('mfa_locked_until')->nullable();
        });

        DB::connection($connection)->unprepared(<<<'SQL'
            ALTER TABLE mfa_backup_codes ENABLE ROW LEVEL SECURITY;
            ALTER TABLE mfa_backup_codes FORCE ROW LEVEL SECURITY;

            -- A user sees and burns only their own codes. There is no tenant
            -- axis here: a recovery code belongs to a person, not a consultancy.
            DROP POLICY IF EXISTS mfa_backup_codes_own ON mfa_backup_codes;
            CREATE POLICY mfa_backup_codes_own ON mfa_backup_codes
                FOR ALL TO alinova
                USING (user_id = app.current_user_id())
                WITH CHECK (user_id = app.current_user_id());

            DROP POLICY IF EXISTS mfa_backup_codes_platform_all ON mfa_backup_codes;
            CREATE POLICY mfa_backup_codes_platform_all ON mfa_backup_codes
                FOR ALL TO alinova_platform USING (true) WITH CHECK (true);

            GRANT SELECT, INSERT, UPDATE, DELETE ON mfa_backup_codes TO alinova;
            SQL);
    }

    public function down(): void
    {
        $connection = (string) config('alinova.connections.platform');

        Schema::connection($connection)->table('auth_sessions', function (Blueprint $table): void {
            $table->dropColumn(['mfa_last_step', 'mfa_failed_attempts', 'mfa_locked_until']);
        });

        Schema::connection($connection)->dropIfExists('mfa_backup_codes');
    }
};
