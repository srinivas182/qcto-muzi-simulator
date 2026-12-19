<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * CP-1: seats belong to a training centre. Each existing pool moves to its provider's first centre (the oldest); a
 * provider with no centre keeps it unassigned until it adds one (unassigned seats serve any centre).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('licence_pools', function (Blueprint $t): void {
            $t->foreignUuid('centre_id')->nullable()->after('programme_id')->constrained('centres')->nullOnDelete();
            $t->index(['centre_id', 'programme_id', 'status']);
        });
        // Every provider's pools to its first centre (platform access, so RLS lets the update through).
        DB::statement("SELECT set_config('app.platform_access', 'on', true)");
        DB::statement('UPDATE licence_pools p SET centre_id = (SELECT c.id FROM centres c WHERE c.tenant_id = p.tenant_id ORDER BY c.created_at, c.id LIMIT 1) WHERE p.centre_id IS NULL');
    }

    public function down(): void
    {
        Schema::table('licence_pools', fn (Blueprint $t) => $t->dropConstrainedForeignId('centre_id'));
    }
};
