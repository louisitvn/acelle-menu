<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * acelle_menu_overrides — the administrator's edits to nav nodes that ALREADY EXIST.
 *
 * A row here DECORATES a node declared by core or by another plugin: delete the row
 * and the node returns to exactly what its declaration says. That is the opposite
 * lifecycle from acelle_menu_custom_items, where the row IS the node — which is why
 * these are two tables and not one nullable-heavy table (BUILD-SPEC §1.3).
 *
 * Schema builder only, no raw SQL, so DB_TABLES_PREFIX is applied by the query
 * builder rather than by hand.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('acelle_menu_overrides', function (Blueprint $table): void {
            $table->id();

            // NavSurface->value. Stored as a STRING, never an enum column: a surface a
            // future release removes must leave a READABLE orphan row that the "Needs
            // attention" panel can offer to delete, not a row MySQL refuses to hand back.
            $table->string('surface', 40);

            // The node this row overrides. Core ('audience.lists'), plugin
            // ('acelle/messenger::inbox') or one of this plugin's own custom keys
            // ('acelle/menu::handbook').
            $table->string('key', 191);

            // Groups and items live in one table because every column below applies to
            // both — a group can be hidden, renamed and reordered (NavTree ships a
            // group-capable hide() and reorderGroups()). is_group is NOT derived from
            // the key shape: 'audience' is a group, and 'acelle/menu::tools' could be
            // either. No default: the writer must state which one it means.
            $table->boolean('is_group');

            $table->boolean('hidden')->default(false);

            // locale => literal label. NULL = not renamed. NEVER '{}' — an empty
            // override renames in no locale and is indistinguishable in the UI from one
            // that renames in every locale; NavTree::relabelLiteral() refuses [] for the
            // same reason, so OverrideWriter refuses it too (BUILD-SPEC §4.2).
            $table->json('label_override')->nullable();

            // Partial order with append (design §8.4 point 3). NULL = the administrator
            // never expressed an opinion about this node's position, which is a
            // DIFFERENT state from "position 0" — hence nullable rather than defaulted.
            $table->integer('position')->nullable();

            // The group this ITEM was moved into. NULL = not moved. Always NULL when
            // is_group = true (a group has no parent); enforced by OverrideWriter, which
            // refuses the combination rather than storing a row the applier could not act on.
            $table->string('moved_to_group', 191)->nullable();

            // Presentation overrides. NULL = not overridden. NavTree::set() refuses
            // 'active'/'active_routes' on a core-sourced node, so active_override may only
            // ever be non-null for a plugin or custom node — OverrideWriter enforces that
            // BEFORE storing, so a stored row can never make the applier throw at render.
            $table->string('icon_override', 64)->nullable();
            $table->json('active_override')->nullable();

            // Orphan state. NULL = the key resolved on the last build that ran the
            // applier. Non-null = the last build could not resolve it; the UI lists the
            // row under "Needs attention" and offers Migrate / Delete. Nothing auto-heals
            // and nothing is silently skipped (BUILD-SPEC §3.4).
            $table->timestamp('missing_since')->nullable();
            $table->string('missing_reason', 32)->nullable();   // 'unknown_key' | 'unknown_surface'

            $table->unsignedInteger('updated_by_user_id')->nullable();
            $table->timestamps();

            // THE natural key, stored as a hash for the same reason nav_faults does it.
            // A UNIQUE on (surface, key) is (40 + 191) * 4 = 924 bytes under the utf8mb4
            // charset config/database.php sets on every connection. That fits InnoDB
            // DYNAMIC (3072) and FAILS with error 1071 on COMPACT/REDUNDANT or an older
            // server without innodb_large_prefix. This fleet includes cPanel-only and
            // FTP-only clients who cannot reach a CLI to repair a migration that aborts
            // mid-upgrade, so the identity is one fixed 64-char ASCII column — 256 bytes
            // under any row format — and (surface, key) stay unindexed, for display only.
            $table->char('identity_hash', 64)->unique('acelle_menu_overrides_identity');

            // The applier's read: every override for one surface, split into the group
            // pass and the item pass.
            $table->index(['surface', 'is_group']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('acelle_menu_overrides');
    }
};
