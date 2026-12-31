<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Varad, 31 Dec 2026:
 * - the tasks a mentor did not confirm are kept, so the learner sees them and can send them again;
 * - a bell message knows what it is about, so tapping it opens that page.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('logbook_entries', fn (Blueprint $table) => $table->json('mentor_removed')->nullable());
        Schema::table('learner_messages', fn (Blueprint $table) => $table->string('kind', 40)->nullable());
        // Messages already sent: the English ones say where they belong.
        foreach ([['%Workplace logbook%', 'workplace_placed'], ['%check-in phone%', 'phone_approved'], ['%Practical work%', 'practical_recorded'], ['%induction%', 'induction_ready']] as [$like, $kind]) {
            DB::table('learner_messages')->whereNull('kind')->where('body', 'like', $like)->update(['kind' => $kind]);
        }
    }

    public function down(): void
    {
        Schema::table('logbook_entries', fn (Blueprint $table) => $table->dropColumn('mentor_removed'));
        Schema::table('learner_messages', fn (Blueprint $table) => $table->dropColumn('kind'));
    }
};
