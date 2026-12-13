<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Why the last copy of a site's .env, or of an SSH key, to the server
 * failed, so the page can say why.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->text('env_sync_error')->nullable()->after('push_waiting_at');
        });

        Schema::table('server_ssh_key', function (Blueprint $table) {
            $table->text('error_message')->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->dropColumn('env_sync_error');
        });

        Schema::table('server_ssh_key', function (Blueprint $table) {
            $table->dropColumn('error_message');
        });
    }
};
