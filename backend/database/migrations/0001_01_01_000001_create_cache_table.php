<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * DDL belongs to the platform role: the runtime connection `alinova` holds
     * no CREATE on schema public, so a schema-builder call on it fails by
     * design. Naming the connection explicitly keeps that true even when the
     * migrator is invoked without --database=pgsql_platform.
     */
    public function up(): void
    {
        Schema::connection('pgsql_platform')->create('cache', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->mediumText('value');
            $table->bigInteger('expiration')->index();
        });

        Schema::connection('pgsql_platform')->create('cache_locks', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->string('owner');
            $table->bigInteger('expiration')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('pgsql_platform')->dropIfExists('cache');
        Schema::connection('pgsql_platform')->dropIfExists('cache_locks');
    }
};
