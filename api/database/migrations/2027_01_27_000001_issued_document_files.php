<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** SF-3b: keep the issued file (private storage) so a letter can be downloaded again exactly as sent. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('issued_documents', fn (Blueprint $t) => $t->string('path', 200)->nullable());
    }

    public function down(): void
    {
        Schema::table('issued_documents', fn (Blueprint $t) => $t->dropColumn('path'));
    }
};
