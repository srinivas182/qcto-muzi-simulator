<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * U7-5a: documents generated for a project (monitoring reports, claim covers), not for one learner. `subject` says
 * which: the SLA item (report_1) or the tranche (tranche:<id>). Tranches remember when a claim pack was downloaded.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('generated_documents', function (Blueprint $t): void {
            $t->foreignUuid('project_id')->nullable()->after('enrolment_id')->constrained('projects')->cascadeOnDelete();
            $t->string('subject', 60)->nullable()->after('project_id');
            $t->index(['project_id', 'subject']);
        });
        Schema::table('project_tranches', function (Blueprint $t): void {
            $t->timestamp('pack_downloaded_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('project_tranches', fn (Blueprint $t) => $t->dropColumn('pack_downloaded_at'));
        Schema::table('generated_documents', function (Blueprint $t): void {
            $t->dropConstrainedForeignId('project_id');
            $t->dropColumn('subject');
        });
    }
};
