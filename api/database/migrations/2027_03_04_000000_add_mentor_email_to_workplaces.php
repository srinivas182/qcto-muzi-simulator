<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** MENTOR-1 (Srini, 29 Dec 2026): the mentor's link and code also go to their email. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workplaces', function (Blueprint $table) {
            $table->string('mentor_email', 160)->nullable();
            $table->boolean('mentor_no_email')->default(false); // the provider confirmed this mentor has no email: cell only
        });
    }

    public function down(): void
    {
        Schema::table('workplaces', fn (Blueprint $table) => $table->dropColumn(['mentor_email', 'mentor_no_email']));
    }
};
