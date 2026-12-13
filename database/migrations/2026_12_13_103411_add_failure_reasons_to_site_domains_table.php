<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Why a domain's DNS check or its SSL certificate failed, so the domains
 * page can say why.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_domains', function (Blueprint $table) {
            $table->text('verification_error')->nullable()->after('verified_at');
            $table->text('ssl_error')->nullable()->after('ssl_expires_at');
        });
    }

    public function down(): void
    {
        Schema::table('site_domains', function (Blueprint $table) {
            $table->dropColumn(['verification_error', 'ssl_error']);
        });
    }
};
