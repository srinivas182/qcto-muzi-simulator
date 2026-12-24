<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * OB-11 (Varad #13, 24 Dec 2026): an academy admin who signed up at /start proved a mobile number with a code, but
 * the account kept only the email, so "Sign in with phone" never worked. Each such admin gets that number, unless
 * someone in the same academy already uses it. Data only; nothing to undo.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("SELECT set_config('app.platform_access', 'on', true)");
        DB::statement(<<<'SQL'
            UPDATE users u
               SET phone = s.academy->>'phone', phone_verified_at = now()
              FROM signups s
             WHERE s.created_tenant_id = u.tenant_id
               AND lower(s.email) = lower(u.email)
               AND u.phone IS NULL
               AND coalesce(s.academy->>'phone', '') <> ''
               AND NOT EXISTS (SELECT 1 FROM users o WHERE o.tenant_id = u.tenant_id AND o.phone = s.academy->>'phone')
            SQL);
    }

    public function down(): void
    {
        // Data only: the numbers stay on the accounts.
    }
};
