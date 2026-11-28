<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 5.5: the Statement of Results number and who issued it (the date already exists: sor_issued_on). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enrolments', function (Blueprint $table) {
            $table->string('sor_number', 30)->nullable();
            $table->foreignUuid('sor_issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unique(['tenant_id', 'sor_number']);
        });
    }

    public function down(): void
    {
        Schema::table('enrolments', function (Blueprint $table) {
            $table->dropUnique(['tenant_id', 'sor_number']);
            $table->dropConstrainedForeignId('sor_issued_by');
            $table->dropColumn('sor_number');
        });
    }
};
