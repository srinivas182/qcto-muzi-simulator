<?php

declare(strict_types=1);

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * U7-1b (Srini, 18 Dec 2026): the fields of each template version (found on upload, confirmed by HQ or the
 * provider) and the documents filled from them. A final document is never edited: a correction replaces it and
 * both are kept.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_template_fields', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignUuid('version_id')->constrained('document_template_versions')->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('label', 160);
            $table->string('kind', 10)->default('text'); // text | date | signature
            $table->string('source', 60)->nullable(); // a FieldDictionary key; NULL = typed in when the document is made
            $table->string('suggested', 60)->nullable(); // what the system suggested
            $table->boolean('required')->default(false);
            $table->boolean('locked')->default(false); // HQ made it required: a provider's copy cannot change that
            $table->jsonb('anchor'); // where it is in the file: {"type":"placeholder","token":…} | {"type":"blank",…} | {"type":"pdf","name":…}
            $table->timestamps();
            $table->index(['version_id', 'position']);
        });
        Rls::enableWithSharedRows('document_template_fields');

        Schema::table('document_template_versions', function (Blueprint $table) {
            $table->timestamp('fields_detected_at')->nullable();
            $table->timestamp('fields_confirmed_at')->nullable();
        });

        Schema::create('generated_documents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('version_id')->constrained('document_template_versions')->restrictOnDelete();
            $table->foreignUuid('enrolment_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('number', 20)->unique(); // printed on every page
            $table->string('status', 10); // draft | final | replaced
            $table->string('file_path', 300)->nullable();
            $table->jsonb('values'); // what was filled (keys only for sensitive fields)
            $table->jsonb('missing'); // required fields still empty (a draft may have some; a final has none)
            $table->foreignUuid('replaced_by_id')->nullable();
            $table->foreignUuid('generated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['tenant_id', 'enrolment_id']);
        });
        Rls::enable('generated_documents');
    }

    public function down(): void
    {
        Rls::disable('generated_documents');
        Schema::dropIfExists('generated_documents');
        Schema::table('document_template_versions', fn (Blueprint $t) => $t->dropColumn(['fields_detected_at', 'fields_confirmed_at']));
        Rls::disable('document_template_fields');
        Schema::dropIfExists('document_template_fields');
    }
};
