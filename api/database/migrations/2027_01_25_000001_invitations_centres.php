<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** CS-1: a staff invitation names the centres the person works in (null: every centre). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invitations', function (Blueprint $t): void {
            $t->jsonb('centre_ids')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('invitations', fn (Blueprint $t) => $t->dropColumn('centre_ids'));
    }
};
