<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint C6a: which simulators of a programme an academy's website may show before enrolment, keyed by simulator
 * code ({"TS-S02": "open", "TS-S13": "free"}), so the choice survives new programme versions. Catalogue data, no
 * tenant.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('programmes', function (Blueprint $table) {
            $table->jsonb('preview')->default('{}');
        });
    }

    public function down(): void
    {
        Schema::table('programmes', fn (Blueprint $table) => $table->dropColumn('preview'));
    }
};
