<?php

use App\Support\LegacyUpdateSchema;
use Illuminate\Database\Migrations\Migration;

/**
 * v3.2.0: adds what the old /updates/vX-Y-Z pages add on top of /install,
 * so a fresh install is complete without them. Changes nothing on sites
 * that already ran those pages. See App\Support\LegacyUpdateSchema.
 */
return new class extends Migration
{
    public function up(): void
    {
        LegacyUpdateSchema::ensure();
    }

    public function down(): void
    {
        // Rollbacks restore a database backup instead (see CLAUDE.md).
    }
};
