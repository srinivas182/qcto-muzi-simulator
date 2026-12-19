<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** SF-4b: the workplace mentor signs the Statement of Work Experience (typed name, through their link or account). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workplaces', function (Blueprint $t): void {
            $t->string('mentor_signed_name', 160)->nullable();
            $t->timestampTz('mentor_signed_at')->nullable();
            $t->string('mentor_signed_via', 10)->nullable(); // link · account
            $t->unsignedSmallInteger('mentor_signed_days')->nullable(); // confirmed days the signature covers
        });
    }

    public function down(): void
    {
        Schema::table('workplaces', fn (Blueprint $t) => $t->dropColumn(['mentor_signed_name', 'mentor_signed_at', 'mentor_signed_via', 'mentor_signed_days']));
    }
};
