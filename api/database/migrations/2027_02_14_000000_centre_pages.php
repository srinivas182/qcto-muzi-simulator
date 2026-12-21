<?php

declare(strict_types=1);

use App\Authorization\RoleRegistry;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * WT-4 (Srini, 21 Dec 2026): each centre has its own page on the academy's website (/centres/<name>), written by the
 * centre's own staff: a short story, opening hours, a WhatsApp number and a photo. The centres table already has
 * row-level security.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('centres', function (Blueprint $table) {
            $table->jsonb('page')->nullable();
        });
        RoleRegistry::syncSystemRoles(); // centre managers may edit their centre's page
    }

    public function down(): void
    {
        Schema::table('centres', function (Blueprint $table) {
            $table->dropColumn('page');
        });
    }
};
