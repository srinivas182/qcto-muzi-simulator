<?php

declare(strict_types=1);

use App\Models\Programme;
use App\Programmes\WebsitePreview;
use Illuminate\Database\Migrations\Migration;

/**
 * 14 Dec 2026 (Srini: "unlock a couple of 3D simulators for visitors"): in pilot programmes, whose website levels
 * Launch chose, each skill family with a 3D job offers that one to everyone (WebsitePreview::prefer3d).
 */
return new class extends Migration
{
    public function up(): void
    {
        Programme::query()->where('pilot_live', true)->get()->each(fn (Programme $p) => app(WebsitePreview::class)->prefer3d($p));
    }

    public function down(): void
    {
        // Levels stay as they are; HQ can change any of them on the simulator's page.
    }
};
