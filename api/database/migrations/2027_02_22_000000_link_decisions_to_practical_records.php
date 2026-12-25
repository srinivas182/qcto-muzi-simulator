<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** PE-1b: an assessor's decision on an observation can rest on the real work recorded in class. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assessment_decisions', function (Blueprint $table) {
            $table->foreignUuid('practical_record_id')->nullable()->constrained('practical_records')->nullOnDelete();
            $table->index('practical_record_id');
        });
    }

    public function down(): void
    {
        Schema::table('assessment_decisions', fn (Blueprint $table) => $table->dropConstrainedForeignId('practical_record_id'));
    }
};
