<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * U7-3a (Srini, 18 Dec 2026): what an applicant proved about themselves: the ID photo (read on upload), a certified
 * copy and its stamp date, where the application came from, and checks for the provider (flags).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->string('id_document_path', 200)->nullable(); // encrypted file
            $table->string('certified_copy_path', 200)->nullable(); // encrypted file
            $table->date('certified_on')->nullable();
            $table->jsonb('checks')->nullable(); // {id_read, names_match, certified, existing_learner}
            $table->string('submitted_ip', 45)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('applications', fn (Blueprint $t) => $t->dropColumn(['id_document_path', 'certified_copy_path', 'certified_on', 'checks', 'submitted_ip']));
    }
};
