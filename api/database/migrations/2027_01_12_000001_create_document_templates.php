<?php

declare(strict_types=1);

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * U7-1a (Srini, 18 Dec 2026): the template library. Official SETA and QCTO forms belong to HQ (tenant_id NULL)
 * and every provider can read them; a provider's own documents (and its copies of official forms) belong to it.
 * Each upload is a new version, so we always know which version a learner signed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_templates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->nullable()->constrained()->cascadeOnDelete(); // NULL = official (HQ)
            $table->string('kind', 40);
            $table->string('title', 160);
            $table->string('body', 80)->nullable(); // QCTO, MICT SETA, Services SETA… (who issues the form)
            $table->string('route', 10)->nullable(); // qcto | legacy | NULL (both)
            $table->string('status', 12)->default('draft'); // draft | published | retired
            $table->uuid('based_on_id')->nullable(); // a provider's copy of an official form (foreign key added below)
            $table->string('suggestion_status', 12)->nullable(); // pending | accepted | declined (a provider suggests its form to HQ)
            $table->string('suggestion_note', 500)->nullable();
            $table->timestamp('suggested_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'kind']);
        });
        Schema::table('document_templates', function (Blueprint $table) {
            $table->foreign('based_on_id')->references('id')->on('document_templates')->nullOnDelete();
        });
        Rls::enableWithSharedRows('document_templates');

        Schema::create('document_template_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->nullable()->constrained()->cascadeOnDelete(); // same owner as the template
            $table->foreignUuid('template_id')->constrained('document_templates')->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->string('file_path', 300);
            $table->string('file_name', 200);
            $table->string('file_type', 5); // docx | pdf
            $table->string('sha256', 64);
            $table->unsignedInteger('size');
            $table->string('note', 500)->nullable(); // what changed
            $table->date('starts_on')->nullable(); // used for new documents from this date
            $table->boolean('required_change')->default(false); // classes already running must move to it
            $table->boolean('is_starter')->default(false); // built by us until the official form is uploaded
            $table->timestamp('published_at')->nullable();
            $table->foreignUuid('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['template_id', 'number']);
        });
        Rls::enableWithSharedRows('document_template_versions');
    }

    public function down(): void
    {
        Rls::disable('document_template_versions');
        Schema::dropIfExists('document_template_versions');
        Rls::disable('document_templates');
        Schema::dropIfExists('document_templates');
    }
};
