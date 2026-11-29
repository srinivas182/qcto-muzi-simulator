<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Sprint 7.4: invoices and credit notes stay undeletable, with one narrow exception: `php artisan demo:reset`
 * (never in production) removes the demo provider, and only inside its own transaction does it set
 * app.demo_reset, which lets that cascade through the demo provider's documents. Nothing else sets it.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION billing_document_locked() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    IF current_setting('app.demo_reset', true) = 'on' THEN
                        RETURN OLD;
                    END IF;
                    RAISE EXCEPTION '% cannot be deleted', TG_TABLE_NAME;
                END IF;
                IF TG_TABLE_NAME = 'credit_notes' OR (to_jsonb(NEW) - 'status' - 'paid_cents' - 'paid_at' - 'reminder_level' - 'updated_at')
                        <> (to_jsonb(OLD) - 'status' - 'paid_cents' - 'paid_at' - 'reminder_level' - 'updated_at') THEN
                    RAISE EXCEPTION '% % cannot be changed; issue a credit note instead', TG_TABLE_NAME, OLD.number;
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION billing_document_locked() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION '% cannot be deleted', TG_TABLE_NAME;
                END IF;
                IF TG_TABLE_NAME = 'credit_notes' OR (to_jsonb(NEW) - 'status' - 'paid_cents' - 'paid_at' - 'reminder_level' - 'updated_at')
                        <> (to_jsonb(OLD) - 'status' - 'paid_cents' - 'paid_at' - 'reminder_level' - 'updated_at') THEN
                    RAISE EXCEPTION '% % cannot be changed; issue a credit note instead', TG_TABLE_NAME, OLD.number;
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            SQL);
    }
};
