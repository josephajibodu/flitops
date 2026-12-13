<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Why a provider account's or storage provider's credentials were last
 * refused, so the page can say why and not just "Invalid".
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['provider_accounts', 'storage_providers'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->text('validation_error')->nullable()->after('validated_at');
            });
        }
    }

    public function down(): void
    {
        foreach (['provider_accounts', 'storage_providers'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropColumn('validation_error');
            });
        }
    }
};
