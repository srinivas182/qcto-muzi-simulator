<?php

declare(strict_types=1);

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PE-2c: an academy's own practical tasks live with the programme's tasks, marked with the academy (tenant_id) and
 * seen by that academy only (row-level security, plus a scope on the model so HQ screens leave them out too).
 * Curriculum and HQ tasks have no tenant.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assessment_tasks', function (Blueprint $table) {
            $table->uuid('tenant_id')->nullable()->index();
            $table->uuid('created_by')->nullable();
        });
        // Row-level security: curriculum and HQ tasks (no tenant) behave as before; an academy's own tasks are read and
        // written by that academy only (and by HQ's platform access). No academy can reach another academy's tasks.
        $own = "tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::uuid OR current_setting('app.platform_access', true) = 'on'";
        DB::statement('ALTER TABLE assessment_tasks ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE assessment_tasks FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON assessment_tasks USING (tenant_id IS NULL OR {$own}) WITH CHECK (tenant_id IS NULL OR {$own})");
    }

    public function down(): void
    {
        Rls::disable('assessment_tasks');
        Schema::table('assessment_tasks', function (Blueprint $table) {
            $table->dropColumn(['tenant_id', 'created_by']);
        });
    }
};
