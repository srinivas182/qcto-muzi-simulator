<?php

declare(strict_types=1);

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * U7-3b (Srini, 18 Dec 2026): invite-only interviews. A shortlisted applicant gets a link that opens only with a
 * one-time code sent to their own phone; they pick a slot (and answer a short screening test if the project has
 * one); the company or centre records the outcome.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('interview_slots', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('project_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignUuid('company_id')->nullable()->constrained()->cascadeOnDelete(); // NULL: the provider interviews
            $table->dateTime('starts_at');
            $table->unsignedSmallInteger('minutes')->default(30);
            $table->string('place', 300); // an address, or how to join online
            $table->unsignedSmallInteger('capacity')->default(1);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['tenant_id', 'starts_at']);
        });
        Rls::enable('interview_slots');

        Schema::create('interviews', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('application_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('project_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('company_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('slot_id')->nullable()->constrained('interview_slots')->nullOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->string('status', 12)->default('invited'); // invited | booked | done | cancelled
            $table->string('outcome', 12)->nullable(); // appointed | reserve | declined | no_show
            $table->string('outcome_note', 500)->nullable();
            $table->jsonb('screening')->nullable(); // {score, of, answers}
            $table->timestamp('expires_at');
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('booked_at')->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->foreignUuid('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('outcome_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Rls::enable('interviews');

        Schema::table('projects', function (Blueprint $table) {
            $table->jsonb('screening')->nullable(); // [{question, options[], answer}] up to 10
        });
    }

    public function down(): void
    {
        Schema::table('projects', fn (Blueprint $t) => $t->dropColumn('screening'));
        Rls::disable('interviews');
        Schema::dropIfExists('interviews');
        Rls::disable('interview_slots');
        Schema::dropIfExists('interview_slots');
    }
};
