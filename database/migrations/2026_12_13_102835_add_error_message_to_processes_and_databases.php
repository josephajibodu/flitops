<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Why the last change to a worker, cron job, database or database user
 * failed, so the page can say why and not just "Failed".
 */
return new class extends Migration
{
    /** @var list<string> */
    private array $tables = ['workers', 'cron_jobs', 'server_databases', 'database_users'];

    public function up(): void
    {
        foreach ($this->tables as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->text('error_message')->nullable()->after('status');
            });
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropColumn('error_message');
            });
        }
    }
};
