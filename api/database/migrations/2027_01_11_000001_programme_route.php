<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * U7-0 (Srini and Muzi, 18 Dec 2026): which route a programme follows to certification, and who certifies it.
 * "Occupational Certificate" (OC) programmes follow the QCTO route (EISA at an assessment centre); unit-standard
 * qualifications (FETC, NC) follow the legacy SETA route (SETA verification), open for new enrolments until a date
 * (Services SETA: 2028). Who funds a programme is set per project (a SETA contract), not here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('programmes', function (Blueprint $table) {
            $table->string('route', 10)->nullable(); // qcto · legacy (null: not confirmed yet)
            $table->string('quality_body', 80)->nullable(); // QCTO, MICT SETA, Services SETA…
            $table->string('quality_partner', 120)->nullable(); // QCTO route: the Quality Partner or assessment centre for the EISA
            $table->date('last_enrolment')->nullable(); // legacy route: no new classes start after this date
            $table->timestamp('route_confirmed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('programmes', function (Blueprint $table) {
            $table->dropColumn(['route', 'quality_body', 'quality_partner', 'last_enrolment', 'route_confirmed_at']);
        });
    }
};
