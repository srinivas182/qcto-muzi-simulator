<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * CP-0 (Srini, 19 Dec 2026): a clean start before the centre plans. `php artisan providers:clean-start` removes every
 * training provider and every package. Only inside its own transaction does it set app.clean_start, which lets the
 * delete pass the locks on invoices, credit notes and published packages. Nothing else sets it; updates stay locked.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION billing_document_locked() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    IF current_setting('app.demo_reset', true) = 'on' OR current_setting('app.clean_start', true) = 'on' THEN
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

            CREATE OR REPLACE FUNCTION package_locked() RETURNS trigger AS $$
            DECLARE
                pkg_status text;
            BEGIN
                IF TG_OP = 'DELETE' AND current_setting('app.clean_start', true) = 'on' THEN
                    RETURN OLD;
                END IF;
                IF TG_TABLE_NAME = 'packages' THEN
                    IF TG_OP = 'DELETE' AND OLD.status <> 'draft' THEN
                        RAISE EXCEPTION 'package % is frozen (status %)', OLD.code, OLD.status;
                    END IF;
                    IF TG_OP = 'UPDATE' AND OLD.status <> 'draft' THEN
                        IF NOT (OLD.status = 'published' AND NEW.status = 'retired'
                                AND (to_jsonb(NEW) - 'status' - 'retired_at' - 'updated_at') = (to_jsonb(OLD) - 'status' - 'retired_at' - 'updated_at')) THEN
                            RAISE EXCEPTION 'package % is frozen (status %)', OLD.code, OLD.status;
                        END IF;
                    END IF;
                    RETURN COALESCE(NEW, OLD);
                END IF;

                SELECT status INTO pkg_status FROM packages WHERE id = COALESCE(NEW.package_id, OLD.package_id);
                IF pkg_status IS NOT NULL AND pkg_status <> 'draft' THEN
                    RAISE EXCEPTION 'package is frozen (status %): prices cannot change', pkg_status;
                END IF;
                RETURN COALESCE(NEW, OLD);
            END;
            $$ LANGUAGE plpgsql;
            SQL);
    }

    public function down(): void
    {
        // The earlier functions come back with their own migrations; the extra flag is harmless when nothing sets it.
    }
};
