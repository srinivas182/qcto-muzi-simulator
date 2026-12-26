<?php

declare(strict_types=1);

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** SEC-4: what the attack watch saw (failed sign-ins, scans, blocks, unusual countries). Kept 90 days. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('security_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->nullable()->index();
            $table->string('kind', 30)->index();
            $table->string('ip', 45)->nullable()->index();
            $table->char('country', 2)->nullable();
            $table->uuid('user_id')->nullable();
            $table->jsonb('detail')->nullable();
            $table->timestampTz('created_at')->index();
        });
        Rls::enable('security_events'); // an academy sees its own; HQ sees all

        Schema::create('ip_blocks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('ip', 45)->index();
            $table->string('reason', 30);
            $table->timestampTz('until');
            $table->timestampTz('lifted_at')->nullable();
            $table->uuid('lifted_by')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Rls::disable('security_events');
        Schema::dropIfExists('security_events');
        Schema::dropIfExists('ip_blocks');
    }
};
