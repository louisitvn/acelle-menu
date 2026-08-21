<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `is_hidden` becomes a TRI-STATE, because un-hiding is now a real instruction.
 *
 * Until W1.1 core's NavTree::hide() DELETED the node, so "a node another
 * contributor hid" was unreachable from this plugin and the only hide the admin
 * could reverse was their own — reversal meaning "stop storing true". Two states
 * were enough for that. W1.1 makes hide() a TOMBSTONE and adds NavTree::unhide(),
 * and the Menu Manager runs at NavPriority::ADMIN_OVERRIDE — last — so the admin
 * can now overrule a plugin's hide. That instruction has to be STORED, and it is
 * not "false is the default": a plugin hides the node on every render, so
 * "no opinion" would let it stay hidden for ever.
 *
 *   NULL  — the admin expressed no opinion about visibility. The contributor
 *           that owns the node decides, whoever that is.
 *   true  — the admin hides it. NavTree::hide().
 *   false — the admin un-hides it, overruling every contributor that hid it.
 *           NavTree::unhide().
 *
 * THE DATA STEP IS NOT COSMETIC. Before this migration `false` was the column
 * default and meant "no opinion"; after it, `false` is an active instruction to
 * un-hide. Leaving the old rows alone would silently convert every stored
 * "I did not hide this" into "I insist this is visible", which would overrule
 * plugin hides the admin never saw. MenuOverride::isInert() deletes a row that
 * carries nothing else, so a surviving `false` today is exactly "no opinion
 * about hiding, alongside some other edit" and NULL is its faithful spelling.
 *
 * The migration that created the column is NOT edited; this is an ALTER, per the
 * project rule that a migration which has already run is immutable.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('acelle_menu_overrides', function (Blueprint $table): void {
            $table->boolean('is_hidden')->nullable()->default(null)->change();
        });

        // Every pre-existing row said "no opinion" with a `false`; that spelling
        // now means "un-hide". Rewritten in one statement, before any applier can
        // read it. Query builder, not raw SQL, so DB_TABLES_PREFIX is applied.
        DB::table('acelle_menu_overrides')->where('is_hidden', false)->update(['is_hidden' => null]);
    }

    public function down(): void
    {
        // NULL is not representable in the two-state column, and the honest
        // collapse is to `false`: NULL meant "no opinion", which is what `false`
        // meant before this migration. A stored un-hide (false) collapses to the
        // same value and simply stops being an instruction — which is exactly
        // what the old code did with it.
        DB::table('acelle_menu_overrides')->whereNull('is_hidden')->update(['is_hidden' => false]);

        Schema::table('acelle_menu_overrides', function (Blueprint $table): void {
            $table->boolean('is_hidden')->default(false)->change();
        });
    }
};
