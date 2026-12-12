<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint V1: an expert's review of each published simulator. HQ content belongs to no provider, so like
 * content_comments this table has no tenant; only HQ content staff reach it. A review notes the content version it
 * validated, so a later change to the simulator asks for a fresh look.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('simulator_reviews', function (Blueprint $table) {
            $table->foreignUuid('activity_id')->primary()->constrained('activities')->cascadeOnDelete();
            $table->string('status', 12);                   // in_review · changes · validated
            $table->unsignedInteger('content_version')->default(1);
            $table->foreignUuid('by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('by_name', 120)->nullable();      // who validated or asked for changes
            $table->timestampTz('decided_at')->nullable();
            $table->text('note')->nullable();
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE simulator_reviews ADD CONSTRAINT simulator_reviews_status CHECK (status IN ('in_review', 'changes', 'validated'))");
        Schema::table('content_comments', function (Blueprint $table) {
            $table->string('shot', 80)->nullable();          // V1: a picture of the reviewer's view (private storage path)
        });
    }

    public function down(): void
    {
        Schema::table('content_comments', fn (Blueprint $table) => $table->dropColumn('shot'));
        Schema::dropIfExists('simulator_reviews');
    }
};
