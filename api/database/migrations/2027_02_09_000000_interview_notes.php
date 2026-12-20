<?php

declare(strict_types=1);

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * OB-5 (Srini, 20 Dec 2026): interviewers' notes and a simple 1-5 score sheet on each interview. A note written by a
 * company contact belongs to that company; an academy note stays inside the academy unless staff share it with the
 * interviewing company.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('interview_notes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('interview_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('company_id')->nullable()->constrained()->nullOnDelete(); // set when a company contact wrote it
            $table->text('body')->nullable();
            $table->jsonb('scores')->nullable(); // {communication, attitude, computer} each 1-5
            $table->boolean('shared_with_company')->default(false);
            $table->timestamps();
            $table->index(['interview_id', 'created_at']);
        });
        Rls::enable('interview_notes');
    }

    public function down(): void
    {
        Rls::disable('interview_notes');
        Schema::dropIfExists('interview_notes');
    }
};
