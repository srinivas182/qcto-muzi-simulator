<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 5.6: indexes for the 200-learner pilot (cohort readiness, moderation by learner, marking queue). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('moderations', fn (Blueprint $t) => $t->index(['tenant_id', 'enrolment_id', 'status']));
        Schema::table('test_sittings', fn (Blueprint $t) => $t->index(['tenant_id', 'enrolment_id', 'status']));
        Schema::table('logbook_entries', fn (Blueprint $t) => $t->index(['tenant_id', 'enrolment_id', 'status']));
    }

    public function down(): void
    {
        Schema::table('logbook_entries', fn (Blueprint $t) => $t->dropIndex(['tenant_id', 'enrolment_id', 'status']));
        Schema::table('test_sittings', fn (Blueprint $t) => $t->dropIndex(['tenant_id', 'enrolment_id', 'status']));
        Schema::table('moderations', fn (Blueprint $t) => $t->dropIndex(['tenant_id', 'enrolment_id', 'status']));
    }
};
