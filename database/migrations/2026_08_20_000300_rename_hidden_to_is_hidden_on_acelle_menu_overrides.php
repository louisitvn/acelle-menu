<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `hidden` → `is_hidden` on acelle_menu_overrides.
 *
 * `hidden` collides with a REAL DECLARED PROPERTY of Eloquent —
 * HidesAttributes::$hidden, the list of attributes dropped from toArray(). So
 * inside the model class `$this->hidden` resolves to that array and never to the
 * column: `[] === false` is false, which made MenuOverride::isInert() always
 * return false, and "Reset to default" left an all-neutral row behind for ever,
 * quietly breaking the design's "an untouched item stores nothing" guarantee
 * (§8.4 point 4). Reads from outside the class go through __get and were always
 * correct, which is exactly why it showed up in one method and nowhere else.
 *
 * It was worked around with getAttribute('hidden') plus twelve lines of comment.
 * That is a comment, not a mechanism: the next in-class method to write
 * `$this->hidden = true` would set the serialisation list instead of the column
 * and nothing would fail loudly. Renaming the column removes the collision
 * itself.
 *
 * A separate ALTER rather than an edit to the create migration: a migration that
 * has run is immutable, and installations that already ran the first one must be
 * carried forward rather than silently diverge.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('acelle_menu_overrides', function (Blueprint $table): void {
            $table->renameColumn('hidden', 'is_hidden');
        });
    }

    public function down(): void
    {
        Schema::table('acelle_menu_overrides', function (Blueprint $table): void {
            $table->renameColumn('is_hidden', 'hidden');
        });
    }
};
