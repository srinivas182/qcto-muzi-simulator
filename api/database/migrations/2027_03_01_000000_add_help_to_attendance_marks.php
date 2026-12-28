<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** HELP-1: a learner's "I need help" in class (open request, note, how often), kept with the attendance mark. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_marks', function (Blueprint $table) {
            $table->timestampTz('help_at')->nullable();
            $table->string('help_note', 160)->nullable();
            $table->unsignedSmallInteger('help_count')->default(0);
            $table->timestampTz('helped_at')->nullable();
            $table->uuid('helped_by')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('attendance_marks', fn (Blueprint $table) => $table->dropColumn(['help_at', 'help_note', 'help_count', 'helped_at', 'helped_by']));
    }
};
