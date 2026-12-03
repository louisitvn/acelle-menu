# acelle/menu — BUILD SPEC (increment 1)

Binding contract for parallel builders. Anything not pinned here is **not** in increment 1.
Contract this implements: `/home/nghi/mailixa/docs/menu-manager/COMPREHENSIVE-DESIGN.md` §9, §11, §12.

- Repo: `/home/nghi/acelle-menu` → symlinked to `storage/app/plugins/acelle/menu`
- Namespace: `Acelle\Menu\` (PSR-4 from `src/`)
- Plugin slug: `acelle/menu` — this is also the **nav key namespace**, so every key this plugin
  writes is `acelle/menu::…` (`NavKey::PLUGIN_PATTERN`; suffix must match `[a-z][a-z0-9_.]*`).
- **Never edit anything under `/home/nghi/mailixa/`.** Gaps go in §CORE API GAPS, not in core.
  *(That rule governed increment 1. W1.1 then closed those gaps IN CORE and this plugin was
  migrated onto the new API — §CORE API GAPS is now a closed record, not a wish list. The body
  below still describes increment 1 as built; where it and that section disagree, that section
  is current.)*

---

## DELTA — the shared label (`'*'`), superseding every "per-locale label" rule below

**Current. Where the body of this spec disagrees with this section, this section is what is
built.** Recorded here rather than by rewriting §1, §5, §7 and §8 in place, because those
sections are the increment-1 contract as built and the reason this one replaced them is the
useful part.

**What increment 1 built, and why it was wrong.** Both forms rendered ONE LABEL INPUT PER
INSTALLED LANGUAGE — `labels[cs]`, `labels[en]`, `labels[fr]`, nineteen of them on a fully
translated install — and nothing that meant "all of them". Which language an admin renamed was
therefore an accident of which box their cursor reached. It produced a real defect: an automated
test filled the alphabetically first box (Czech), believed it had renamed the menu, and the
English sidebar was of course unchanged.

**What is built now.** One box on show, meaning EVERY language, with the per-language boxes
behind an "Other languages" disclosure.

- **Storage.** `label_override` (and `acelle_menu_custom_items.label`) gain the reserved key
  `'*'` — `NavShapes::LABEL_ALL_LOCALES`, aliased as `Support\LabelMap::EVERY_LANGUAGE` —
  meaning "this label, in every language". Every other key is still a locale code.
- **Resolution.** `label_override[$locale]` → `label_override['*']` → `trans(label_key)`, in
  `NavShapes::labelOverride()`, which is what BOTH `NavRenderer::label()` (the customer's
  sidebar) and `NavCatalog::preview()` (this Manager's rows) call. **This plugin holds no copy
  of that order**, on the render path or in the reader.
- **Why `'*'` and not "promote the default locale".** Both would let one field rename an entry
  everywhere. Only `'*'` keeps "the admin means this word in every language" DISTINGUISHABLE IN
  STORAGE from "the admin means this word in English" — which they can still say through the
  disclosure. Promoting `en` implicitly collapses the two, and no later screen could tell them
  apart again. `'*'` cannot collide with a locale code, and both requests assert that anyway
  (`LabelMap::assertReservedKeyIsNotALanguage()`) rather than trust the argument.

**What this supersedes, spot by spot:**

| Below | Superseded by |
|---|---|
| §1.1 `label_override` — "locale => literal label" | keys are locale codes **plus** `'*'`. Still never `{}`. |
| §1.2 `label` — "at least the default locale present" | at least `'*'` present. A node the admin invents has no built-in wording behind it, so the SHARED name is what every language they did not name falls back to — not one nominated language's. `CustomItemWriter` refuses a draft without it (`InvalidEdit::missingSharedLabel`). |
| §5.1 `labels` — "keys must be active language codes" | `'*'` is accepted and is **not** checked against the enabled languages; every other key still is. `labels.*` rules and messages come from `LabelMap::boxRules()` / `boxMessages()` — Laravel's own "The labels.\* field …" names a field that is on no screen and reads as a wildcard. |
| §5.2 `labels` — "must contain the default locale" | must contain `'*'`, asked in `checkLabels()` so the sentence can name the box (`error.shared_label_required`) instead of the storage key. |
| §7 `ManagerRow::$effectiveLabel` — "override for `$locale`, else `declaredLabel`" | taken VERBATIM from `CatalogRow.label_preview`. Re-deriving it here could not see a custom node's own wording and showed a good entry from a map the applier refused whole — the Manager displaying a label the customer never saw. `$renamed` stays "renamed in SOME language or in all of them" (it drives the badge, which must find the row); `rewordedHere()` is the new question the "Originally: …" line asks. |
| §8 view table — "one `mc-form-input` per active locale" | one shared box, plus the per-language boxes inside a native `<details class="mc-explainer">` (components.css C23). A real `<details>`, not `mc-collapsible-card`, so the boxes open and submit with JavaScript off; `open` is server-rendered when any per-language override exists or a label was refused. |
| §9 lang block | `form.label`, `form.locale_default`, `form.label_help`, `form.custom_label_help` and `error.default_label_required` are RETIRED. See `docs/VIEW-LANG-KEYS.php` delta 5 for the replacements. |
| §3.2 `itemLiteral()` `label_key` | `menu::messages.custom_item_fallback` is now UNREACHABLE for a well-formed row, since `'*'` answers in every language. Kept, and kept honest, for a row written before the requirement or hand-edited since. |

`LocaleChoice::defaultCode()` is **deleted**, not deprecated: it answered "which single language
must a custom node carry a label for", and the shared box answers that better — including for
languages enabled after the node was created. Keeping it would leave a second, weaker idea of
"the language that matters" for a future screen to pick up by mistake.

---

## 0. Scaffold deletions (do these first, as an explicit diff)

| Path | Action |
|---|---|
| `src/Models/Setting.php` | **delete** — replaced by `MenuOverride` + `MenuCustomItem` |
| `database/migrations/2000_01_01_000000_create_acelle_menu_settings_table.php` | **delete** |
| `resources/views/index.blade.php` | **delete** — replaced by `manager/index.blade.php` (the scaffold page is a standalone Bootstrap doc; this plugin extends `refactor.layouts.admin`) |
| `src/Controllers/DashboardController.php` | **rewrite** (keep the file, replace the body) |
| `composer.json` `title` / `description` | rewrite: `"Menu Manager"` / `"Reorder, rename, hide and extend the application menus without writing code."` |
| `routes.php` | rewrite per §6 |
| `resources/lang/en/messages.php` | rewrite per §9 |
| `build.sh`, `icon.svg`, `src/ServiceProvider.php` | keep (SP is extended, not replaced) |

---

## 1. TABLES

Two tables. Both created by Schema builder only — **no raw SQL**, so `DB_TABLES_PREFIX` is handled
by the query builder. Names carry the plugin prefix `acelle_menu_` so they cannot collide with host
tables.

### 1.1 `acelle_menu_overrides` — the admin's edits to nodes that already exist

`database/migrations/2026_08_20_000100_create_acelle_menu_overrides_table.php`

```php
Schema::create('acelle_menu_overrides', function (Blueprint $table): void {
    $table->id();

    // NavSurface->value. Stored as a STRING, never an enum column: a surface a
    // future release removes must leave a readable orphan row, not an unreadable one.
    $table->string('surface', 40);

    // The node this row overrides. Core ('audience.lists'), plugin
    // ('acelle/messenger::inbox') or one of this plugin's own custom keys.
    $table->string('key', 191);

    // Groups and items live in one table because every column below applies to
    // both (a group can be hidden, renamed and reordered — §9.1 ships a
    // group-capable hide() and reorderGroups()). is_group is NOT derived from the
    // key shape: 'audience' is a group and 'acelle/menu::tools' could be either.
    $table->boolean('is_group');

    $table->boolean('hidden')->default(false);

    // locale => literal label. NULL = not renamed. NEVER '{}' — an empty override
    // renames in no locale and is indistinguishable in the UI from one that
    // renames in every locale; NavTree::relabelLiteral() refuses [] for the same
    // reason, so the writer refuses it too (§4.2).
    //
    // SUPERSEDED in part — see DELTA at the top: the map also carries the
    // reserved key '*', "this label, in every language". The column itself is
    // unchanged, so there is no migration.
    $table->json('label_override')->nullable();

    // Partial order with append (§8.4 point 3). NULL = the admin never expressed
    // an opinion about this node's position, which is a different state from
    // "position 0" and is why the column is nullable rather than defaulted.
    $table->integer('position')->nullable();

    // The group this ITEM was moved into. NULL = not moved. Always NULL when
    // is_group = true (a group has no parent) — enforced by the writer, §4.2.
    $table->string('moved_to_group', 191)->nullable();

    // Presentation overrides. NULL = not overridden. NavTree::set() refuses
    // 'active'/'active_routes' on a core-sourced node, so active_override may
    // only ever be non-null for a plugin or custom node — the writer enforces
    // that BEFORE storing, so a stored row can never make the applier throw.
    $table->string('icon_override', 64)->nullable();
    $table->json('active_override')->nullable();

    // Orphan state. NULL = the key resolved on the last build that ran the
    // applier. Non-null = the last build could not resolve it; the UI shows the
    // row in "Needs attention" and offers Migrate / Delete (§4.1, §7).
    $table->timestamp('missing_since')->nullable();
    $table->string('missing_reason', 32)->nullable();   // 'unknown_key' | 'unknown_surface'

    $table->unsignedInteger('updated_by_user_id')->nullable();
    $table->timestamps();

    // THE natural key, stored as a hash for the same reason nav_faults does it
    // (§10.3): a UNIQUE on (surface, key) is (40+191)*4 = 924 bytes under
    // utf8mb4, which fits InnoDB DYNAMIC (3072) and FAILS with error 1071 on
    // COMPACT/REDUNDANT. This fleet has cPanel-only and FTP-only clients on old
    // MySQL who cannot reach a CLI to repair a migration that aborts mid-upgrade.
    // One fixed 64-char ASCII column is 256 bytes under any row format.
    $table->char('identity_hash', 64)->unique('acelle_menu_overrides_identity');
    $table->index(['surface', 'is_group']);
});
```

`identity_hash` = `hash('sha256', $surface.'|'.$key)`, written by the model's `saving` hook (§2.1).
It is the natural key; `(surface, key)` is the human-readable spelling of the same thing.

### 1.2 `acelle_menu_custom_items` — nodes the admin created

`database/migrations/2026_08_20_000200_create_acelle_menu_custom_items_table.php`

```php
Schema::create('acelle_menu_custom_items', function (Blueprint $table): void {
    $table->id();
    $table->string('surface', 40);

    // Always 'acelle/menu::' . slug. Generated, never admin-typed (§5.3).
    $table->string('key', 191)->unique('acelle_menu_custom_key');

    $table->boolean('is_group');

    // Total set; the applier match()es on it with no default arm.
    //   after   — NavTree::insertAfter / insertGroupAfter   (anchor = sibling)
    //   before  — NavTree::insertBefore / insertGroupBefore (anchor = sibling)
    //   append  — NavTree::appendToGroup  (anchor = group) | appendGroup (anchor = '')
    //   prepend — NavTree::prependToGroup (anchor = group). NOT valid for a group:
    //             W1.1: core grew prependGroup(), so this IS valid for a group;
    //             its anchor is '' like append's. See CORE API GAPS #5.
    $table->string('placement', 16);

    // '' rather than NULL for "end of surface" — same rationale as
    // nav_faults.anchor_key: NULL would make two identical anchors differ by how
    // the caller spelled "no anchor".
    $table->string('anchor_key', 191)->default('');

    // locale => literal label. NOT NULL, at least the default locale present.
    // Rendered through NavTree::relabelLiteral()'s `label_override` slot, so a
    // locale the admin did not fill falls back to `label_key` (§3.2).
    //
    // SUPERSEDED — see DELTA at the top: what must be present is the reserved
    // key '*', not the default locale. A node the admin invents has no built-in
    // wording behind it, so the SHARED name is what an unnamed language falls
    // back to. The column itself is unchanged, so there is no migration.
    $table->json('label');

    // NULL only when is_group = true (a group declares no icon; NavShapes::GROUP_KEYS).
    $table->string('icon', 64)->nullable();

    // 'internal' | 'external'. NULL only when is_group = true.
    // 'route' is DEFERRED on scope — the core seam it needed (NavItemUnavailable)
    // shipped in W1.1. See §11 and CORE API GAPS #4.
    $table->string('url_kind', 16)->nullable();
    $table->text('url_value')->nullable();

    // 'self' | 'blank'. 'blank' renders attrs target=_blank rel=noopener.
    $table->string('target', 8)->nullable();

    // list<string> of request()->is() globs. NULL only when is_group = true.
    // May be the EMPTY list for an item: assertWellFormed accepts `active: []`
    // only when active_routes is non-empty, which this plugin never sets, so the
    // writer requires at least one pattern (§5.3).
    $table->json('active_patterns')->nullable();

    $table->boolean('enabled')->default(true);

    // The anchor vanished on the last build. Same contract as overrides.missing_since.
    $table->timestamp('anchor_missing_since')->nullable();

    $table->unsignedInteger('created_by_user_id')->nullable();
    $table->timestamps();

    $table->index(['surface', 'is_group']);
});
```

### 1.3 Decisions, stated

**Two tables, not one.** They have different lifecycles and different natural keys. A row in
`acelle_menu_overrides` *decorates* a node that exists independently — deleting the row restores
the declared node. A row in `acelle_menu_custom_items` **is** the node — deleting the row deletes
the item. Folding them together would make ~9 columns null-for-half-the-rows and would collapse two
different failure modes ("the node I decorate is gone" vs "the anchor I attach to is gone") into one
ambiguous flag. A custom node that the admin then hides or reorders gets a row in **both** tables,
and that is correct: the applier inserts it in phase 1 and then treats it exactly like any other
node from phase 3 onward.

**Ordering is a nullable `position` per row, not a dense list.** `NavTree::reorder()` /
`reorderGroups()` are partial-order-with-append (§8.4 point 3): listed keys first in the given
order, unlisted keys after in declared order. So the applier only needs *the keys the admin moved*,
sorted. A core upgrade that adds an item appends it — no override migration, which is exactly the
stability guarantee. Positions are rewritten densely (0..n-1) over the keys the admin explicitly
ordered on every save; gaps are not preserved.

**A row whose target key no longer exists is never quietly skipped.** See §3.4.

**No migration writes to any host table.** The plugin never touches `nav_faults` schema; it writes
faults through `NavFaults::record()` and reads them through `NavFault::unresolvedOperatorActionable()`
(the kinds an admin can act on — `NavFaultKind::isOperatorActionable()`; the legacy-layout fault is
developer work, recorded and logged by core but not listed here, 2026-12-03).

---

## 2. MODELS

### 2.1 `Acelle\Menu\Models\MenuOverride`

```php
final class MenuOverride extends Model
{
    protected $table = 'acelle_menu_overrides';

    protected $fillable = [
        'surface', 'key', 'is_group', 'hidden', 'label_override', 'position',
        'moved_to_group', 'icon_override', 'active_override',
        'missing_since', 'missing_reason', 'updated_by_user_id',
    ];

    protected $casts = [
        'is_group'        => 'boolean',
        'hidden'          => 'boolean',
        'label_override'  => 'array',
        'active_override' => 'array',
        'position'        => 'integer',
        'missing_since'   => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saving(static function (self $row): void {
            $row->identity_hash = self::identityHash((string) $row->surface, (string) $row->key);
        });
    }

    public static function identityHash(string $surface, string $key): string;

    /** @param  \Illuminate\Database\Eloquent\Builder<self> $q */
    public function scopeForSurface($q, NavSurface $surface);      // where surface = $surface->value
    public function scopeMissing($q);                              // whereNotNull('missing_since')
    public function scopeOrdered($q);                              // orderBy('position') — NULLs excluded by caller

    /** True when this row stores nothing an applier would act on — the writer deletes such rows. */
    public function isInert(): bool;
}
```

`isInert()` — `hidden === false && label_override === null && position === null &&
moved_to_group === null && icon_override === null && active_override === null`. The writer deletes
inert rows so "an untouched core item stores nothing" (§8.4 point 4) survives a reset.

### 2.2 `Acelle\Menu\Models\MenuCustomItem`

```php
final class MenuCustomItem extends Model
{
    protected $table = 'acelle_menu_custom_items';

    protected $fillable = [
        'surface', 'key', 'is_group', 'placement', 'anchor_key', 'label', 'icon',
        'url_kind', 'url_value', 'target', 'active_patterns', 'enabled',
        'anchor_missing_since', 'created_by_user_id',
    ];

    protected $casts = [
        'is_group'             => 'boolean',
        'enabled'              => 'boolean',
        'label'                => 'array',
        'active_patterns'      => 'array',
        'anchor_missing_since' => 'datetime',
    ];

    public function scopeForSurface($q, NavSurface $surface);
    public function scopeEnabled($q);
    public function scopeGroupsFirst($q);   // orderBy('is_group','desc')->orderBy('id')

    /** The `acelle/menu::…` key for a slug. Single source of the prefix. */
    public static function keyForSlug(string $slug): string;   // 'acelle/menu::' . $slug

    /** The override row decorating this custom node, if the admin also edited it. */
    public function override(): HasOne;   // MenuOverride, on [surface, key]
}
```

No relationship between the two tables in the applier's hot path — the applier loads both tables
with two `->get()` calls and joins in PHP on `key`.

---

## 3. THE APPLIER

`Acelle\Menu\Nav\OverrideApplier` — one class, registered once.

### 3.1 Registration (in `ServiceProvider::boot()`)

```php
Hook::modify(
    NavSurface::CustomerSidebar->hook(),
    fn (array $groups): array => app(OverrideApplier::class)->apply($groups, NavSurface::CustomerSidebar),
    NavPriority::ADMIN_OVERRIDE,
);
```

Registered for **every** `NavSurface::cases()` in a loop — one `Hook::modify` per case — so a
surface added by a future core release is covered with no plugin edit. Registration happens
unconditionally; the inactive-plugin guard lives inside `apply()` (§3.5), because an inactive
plugin's provider is still booted (`docs/plugin/SOURCE_OF_TRUTH.md` §"Why inactive plugins can
still affect the app").

### 3.2 Signatures

```php
final class OverrideApplier
{
    /** Set while MenuCatalogReader is reading the un-overridden baseline (§4.1). */
    private static bool $suspended = false;

    /** @param  list<NavGroup> $groups @return list<NavGroup> */
    public function apply(array $groups, NavSurface $surface): array;

    /**
     * Run $callback with this applier neutralised, then restore. try/finally, not a
     * trailing reset: NavBuilder::build() can throw, and a leaked flag would silently
     * strip every admin override from the customer sidebar for the rest of the request.
     * Mirrors NavTree::asContributor().
     *
     * @template T @param \Closure(): T $callback @return T
     */
    public static function suspended(\Closure $callback): mixed;

    /** @param list<NavGroup> $g @param list<MenuCustomItem> $rows @return list<NavGroup> */
    private function insertCustomGroups(array $g, NavSurface $s, array $rows): array;
    private function insertCustomItems(array $g, NavSurface $s, array $rows): array;

    /** @param list<MenuOverride> $rows */
    private function applyMoves(array $g, NavSurface $s, array $rows): array;
    private function applyHides(array $g, NavSurface $s, array $rows): array;
    private function applyRelabels(array $g, NavSurface $s, array $rows): array;
    private function applyFieldSets(array $g, NavSurface $s, array $rows): array;
    private function applyItemOrders(array $g, NavSurface $s, array $rows): array;
    private function applyGroupOrder(array $g, NavSurface $s, array $rows): array;

    /** @return NavItem  built from a custom row; url is a closure over a stored string. */
    private function itemLiteral(MenuCustomItem $row): array;
    /** @return NavGroup */
    private function groupLiteral(MenuCustomItem $row): array;

    /** Durable mark + core fault + log, exactly once per row. §3.4 */
    private function markMissing(Model $row, NavSurface $s, string $key, string $op, string $why): void;
}
```

### 3.3 Order of operations — fixed, and this order is load-bearing

| # | Phase | Why here |
|---|---|---|
| 1 | Insert custom **groups** | An item anchored to a custom group must find it. |
| 2 | Insert custom **items** | Everything downstream (hide, relabel, reorder) may name a custom key. |
| 3 | `move()` | Must run before hides: moving into a group the admin also hid must remove the item with its new group, which is what the admin asked for. Must run before reorders because reorder is per-group and a moved item belongs to a different group's order list. |
| 4 | `hide()` | Before reorders, so the pre-filter in phase 7 sees the final membership. |
| 5 | `relabelLiteral()` | Order-independent; placed after hides so it never renames a node about to vanish (one fewer wasted op, no semantic difference). |
| 6 | `set()` for `icon` / `active` | Order-independent. |
| 7 | `reorder()` per group | After every insert/move/hide, so the key set is final. |
| 8 | `reorderGroups()` | Last: it consumes the final group list, which phases 1 and 4 changed. |

**Inserts before reorders, deliberately.** A custom item is placed by *anchor* (phase 1–2) and then
positioned by the admin's stored order (phase 7). If the reorder ran first, the anchor insert would
land the item after the ordering had been decided and it would appear in the wrong slot on the very
first render after creation.

### 3.4 A stored row whose key is gone — exactly what happens

Each individual operation is wrapped:

```php
try {
    $g = NavTree::hide($g, $row->key);
} catch (UnknownNavKey $e) {
    // ONLY UnknownNavKey. A DuplicateNavKey or MalformedNavNode out of our own
    // applier is OUR bug and must reach NavBuilder, which attributes the fault to
    // 'acelle/menu', rolls this contribution back and keeps the rest of the menu.
    // Catching NavContributionException here would disguise our bug as the
    // admin's stale data.
    $this->markMissing($row, $surface, $row->key, 'hide', 'unknown_key');
    continue;
}
```

`markMissing()` does four things, and skipping any one of them is a spec violation:

1. `Log::warning('[menu] stored override targets a key the menu no longer declares', [...])` with
   surface, key, operation, row id.
2. `NavFaults::record($surface, NavFaultKind::MISSING_TARGET, $key, 'acelle/menu', $message)` — the
   durable, deduped, per-request-once core fault row. It surfaces in `nav:verify` (non-zero exit)
   and on this plugin's own faults panel.
3. `$row->missing_since = now(); $row->missing_reason = $why; $row->save();` — **only when
   `missing_since` is currently NULL**, so the hot render path performs at most one UPDATE per row,
   ever, and the timestamp answers "since when".
4. Continue with the remaining operations on the tree as it stands. The failed op contributed
   nothing; no other op is abandoned.

The admin sees it in the Menu Manager's **Needs attention** panel (§7.3), which is driven by
`MenuOverride::missing()` ∪ `MenuCustomItem::whereNotNull('anchor_missing_since')` ∪
`NavFault::unresolvedOperatorActionable()`. Two actions per row: **Migrate to…** (a select of live keys; writes the
new key and clears `missing_since`) and **Delete**. Nothing auto-heals.

**Aliases are not orphans.** `NavTree` resolves `former_keys` itself inside every operation, so a
renamed core key keeps working and core records `DEPRECATED_ANCHOR` against `acelle/menu`. The
reader detects this case by comparing `NavTree::canonicalKey($groups, $row->key) !== $row->key` and
offers a one-click **Rewrite to the current key** (`OverrideWriter::migrateKey`). Amber, not red.

**Phase 7/8 pre-filter.** `NavTree::reorder()` throws on a listed key that is not in the group, and
a throw here would roll back *the entire* Menu Manager contribution. So before calling it the
applier resolves every stored key with `NavTree::canonicalKey($g, $key)` against the **in-flight**
tree and partitions:

- resolves → goes into `$orderedKeys`;
- does not resolve **and** the applier hid it in phase 4 → dropped silently. Expected, not a fault.
- does not resolve for any other reason → dropped **and** `markMissing(..., 'reorder', 'unknown_key')`.

### 3.5 Guards inside `apply()`

```php
public function apply(array $groups, NavSurface $surface): array
{
    if (self::$suspended) {
        return $groups;   // the Manager UI is reading the un-overridden baseline (§4.1)
    }

    $plugin = Plugin::getByName('acelle/menu');

    // null = the plugin row was deleted while the code is still autoloaded — a real
    // state, not corruption (SOURCE_OF_TRUTH §"Why inactive plugins can still
    // affect the app"). An inactive plugin contributing nothing is the designed
    // way to opt out (§9), so this is not a fault.
    if ($plugin === null || !$plugin->isActive()) {
        return $groups;
    }
    ...
}
```

No `try/catch` around the DB reads. If `acelle_menu_overrides` does not exist the migration did not
run, and a `QueryException` naming the table is the honest answer — NavBuilder deliberately lets
non-`NavContributionException` throwables through for exactly this reason.

Rows are memoised per request in a `private array $memo` keyed by `$surface->value`, because
`NavBuilder::build()` is called at least twice per admin page (renderer + catalog) and there is no
core-side memo. **No `Cache::` facade in increment 1** — two indexed SELECTs per request, stated and
accepted; see §11 deferred.

---

## 4. SERVICES

### 4.1 Read side — `Acelle\Menu\Services\MenuCatalogReader`

```php
final class MenuCatalogReader
{
    public function view(NavSurface $surface, string $locale): ManagerView;

    /**
     * Core + plugin contributions WITHOUT this plugin's overrides.
     *
     * NavCatalog::forManager() runs the whole hook chain, including this plugin,
     * so its rows have already had the admin's hides removed — the Manager UI
     * would be unable to list, let alone un-hide, anything the admin hid. Reading
     * the baseline with the applier suspended is the only way to get the row set
     * the UI must render. Items a *plugin* hid are still unrecoverable — CORE API
     * GAPS #1.
     *
     * @return array{rows: list<CatalogRow>, faults: list<array<string,mixed>>}
     */
    private function baseline(NavSurface $surface, string $locale): array;
    //   => OverrideApplier::suspended(fn () => NavCatalog::forManager($surface, $locale))

    /** @return list<string> live keys, for the Migrate-to select and for orphan detection. */
    public function liveKeys(NavSurface $surface): array;
}
```

`ManagerView` (DTO, `Acelle\Menu\Dto\ManagerView`) carries:

```php
final class ManagerView
{
    public function __construct(
        public readonly NavSurface $surface,
        public readonly string $locale,
        /** @var list<ManagerRow> in render order, groups followed by their items */
        public readonly array $rows,
        /** @var list<AttentionRow> */
        public readonly array $attention,
        /** @var list<NavFault> */
        public readonly array $faults,
        public readonly int $openFaultCount,          // NavFaults::openOperatorActionableCount()
    ) {}
}
```

`ManagerRow` (`Acelle\Menu\Dto\ManagerRow`) — one per node, built by merging one `CatalogRow` with
its `MenuOverride` (may be absent) and, for custom nodes, its `MenuCustomItem`:

```php
public readonly bool    $isGroup;
public readonly string  $key;
public readonly ?string $parentKey;
public readonly ?string $labelKey;      // from CatalogRow
public readonly ?string $declaredLabel; // trans(labelKey) — what it says with no override
public readonly ?string $effectiveLabel;// SUPERSEDED (see DELTA): CatalogRow['label_preview']
                                        // verbatim — the platform's own answer, so a shared
                                        // '*' rename shows here in EVERY language
public readonly ?string $icon;
public readonly ?string $gateSentence;  // CatalogRow['gate'] — already translated by core
public readonly array   $active;        // list<string>
public readonly string  $source;        // 'core' | plugin slug | 'acelle/menu'
public readonly bool    $editableActive;// CatalogRow['editable_active']
public readonly bool    $hidden;        // from the override row
public readonly bool    $renamed;
public readonly bool    $moved;
public readonly bool    $isCustom;      // source === 'acelle/menu'
public readonly bool    $deprecatedKey; // canonicalKey($groups,$key) !== $key
```

`gateSentence` is rendered verbatim. The plugin never re-derives a gate; §12 assigns gate
explanation strings to core.

### 4.2 Write side — `Acelle\Menu\Services\OverrideWriter`

```php
final class OverrideWriter
{
    public function __construct(private readonly MenuCatalogReader $reader) {}

    /** Upsert one node's override; deletes the row when the edit leaves it inert. */
    public function apply(OverrideEdit $edit, int $actorUserId): ?MenuOverride;

    /** Rewrite positions densely over $edit->orderedKeys; clears positions no longer listed. */
    public function reorder(OrderEdit $edit, int $actorUserId): int;

    /** Delete the override row — the node returns to exactly what the catalog declares. */
    public function reset(NavSurface $surface, string $key): void;

    /** Orphan repair: move the row onto a new key, clearing missing_since. */
    public function migrateKey(NavSurface $surface, string $from, string $to, int $actorUserId): MenuOverride;
}
```

Invariants `apply()` enforces before writing (each throws `Acelle\Menu\Exceptions\InvalidEdit`, a
`RuntimeException`, which the controller converts to a validation error — these are last-line
guards behind the FormRequest, not the primary validation):

- `label_override === []` → refuse (mirrors `NavTree::relabelLiteral`).
- `is_group === true && moved_to_group !== null` → refuse.
- `active_override !== null && $row->source === 'core'` → refuse, naming §11.2 ruling D5. This is
  the reason a stored row can never make `NavTree::set()` throw at render.
- `icon_override !== null` → `NavIcons::assertRenderable($icon, $key)` (core policy, called here).
- `hidden === true` on a node whose source is not `core` is allowed and normal.

`reorder()` writes `position` only for keys in `orderedKeys`; every other row for that scope has
`position` set to NULL. Scope = `groupKey` for item order, `null` for group order (rows with
`is_group = true`).

### 4.3 Write side — `Acelle\Menu\Services\CustomItemWriter`

```php
final class CustomItemWriter
{
    public function create(CustomItemDraft $draft, int $actorUserId): MenuCustomItem;
    public function update(MenuCustomItem $row, CustomItemDraft $draft, int $actorUserId): MenuCustomItem;
    public function delete(MenuCustomItem $row): void;   // also deletes its MenuOverride row
}
```

`create()` calls, in order: `NavKey::assertOwned($key, 'acelle/menu', $draft->isGroup)` →
`NavIcons::assertRenderable()` (items only) → `NavUrl::assertSafe($url, $key)` (items only,
`url_kind = internal|external`) → uniqueness of `key` → `NavCatalog::has($surface, $anchorKey)` for
a non-empty anchor. Every one of these is a core API call; none is reimplemented.

---

## 5. FORM REQUESTS AND DTOs

All in `src/Requests/` and `src/Dto/`. Controller order is FormRequest → DTO → Service.

### 5.1 `Acelle\Menu\Requests\UpdateNodeRequest` → `Acelle\Menu\Dto\OverrideEdit`

| field | rule |
|---|---|
| `surface` | `required`, `Rule::in(array_column(NavSurface::cases(), 'value'))` |
| `key` | `required`, `string`, `max:191`, `new NavNodeExists($surface)` |
| `hidden` | `boolean` |
| `labels` | `nullable`, `array` — SUPERSEDED (see DELTA): keys are active language codes **or** the reserved `'*'`, which is not checked against them |
| `labels.*` | SUPERSEDED (see DELTA): `LabelMap::boxRules()` — `nullable`, `string`, `max:191`. `nullable`, not `required_with`: a blank box is "stop renaming this node here", and the request strips blanks so an all-blank form becomes `null`, never `[]` |
| `moved_to_group` | `nullable`, `string`, `new NavGroupExists($surface)` |
| `icon` | `nullable`, `string`, `new RenderableNavIcon` |
| `active` | `nullable`, `array`, `new ActivePatternsEditable($surface, $key)` |
| `active.*` | `string`, `max:191`, `regex:/^[^\s]+$/` |

`OverrideEdit` is a readonly DTO with the same fields plus `bool $isGroup` resolved by the request
from the catalog.

### 5.2 Rules (`src/Rules/`)

```php
final class NavNodeExists implements ValidationRule   // NavCatalog::has($surface, $value)
final class NavGroupExists implements ValidationRule  // has() AND the row's is_group is true
final class RenderableNavIcon implements ValidationRule
// calls NavIcons::assertRenderable($value, 'validation'); catches UnknownNavIcon
// SPECIFICALLY and turns it into $fail(...). A rejected user input is a normal
// domain state, not a fault — nothing is logged and nothing is recorded.
final class SafeNavUrl implements ValidationRule
// calls NavUrl::assertSafe($value, 'validation'); catches UnsafeNavUrl SPECIFICALLY.
final class ActivePatternsEditable implements ValidationRule
// $fail when the target row's CatalogRow['editable_active'] is false — i.e. core.
```

`NavCatalog::has()` runs `NavBuilder::build()`. Safe here (an admin request, outside the hook
chain); **never** call it from inside `OverrideApplier` — see CORE API GAPS #2. Since W1.1 core
REFUSES the re-entry with a `LogicException` instead of recursing until the stack ends, but a
refusal on the render path is still a 500, so the rule is unchanged.

### 5.3 `Acelle\Menu\Requests\StoreCustomItemRequest` → `Acelle\Menu\Dto\CustomItemDraft`

| field | rule |
|---|---|
| `surface` | as above |
| `is_group` | `required`, `boolean` |
| `slug` | `required`, `regex:/^[a-z][a-z0-9_]{1,48}$/`, `unique:acelle_menu_custom_items,key` after mapping through `MenuCustomItem::keyForSlug()` |
| `placement` | `required`, `Rule::in(['after','before','append','prepend'])`. W1.1: `prepend` is ACCEPTED for a group and its `anchor_key` must be `''`, exactly like `append`'s — `NavTree::prependGroup()` takes no sibling (CORE API GAPS #5) |
| `anchor_key` | `required_unless:placement,append` + `new NavNodeExists`; for `append`/`prepend` on an item it must be a **group** (`NavGroupExists`); for a group with `placement=append` it must be `''` |
| `labels` | `required`, `array` — SUPERSEDED (see DELTA): must contain the reserved `'*'`, not the default locale. Asked in `checkLabels()` rather than by `required_array_keys:*`, so the sentence names the box the admin is looking at (`error.shared_label_required`) instead of a storage key that appears on no screen |
| `labels.*` | SUPERSEDED (see DELTA): `LabelMap::boxRules()` — `nullable`, `string`, `max:191` |
| `icon` | `required_if:is_group,false`, `new RenderableNavIcon` |
| `url_kind` | `required_if:is_group,false`, `Rule::in(['internal','external'])` |
| `url_value` | `required_if:is_group,false`, `string`, `max:2000`, `new SafeNavUrl`; additionally `starts_with:/` when `url_kind=internal` and `starts_with:http://,https://` when `external` |
| `target` | `nullable`, `Rule::in(['self','blank'])` |
| `active` | `required_if:is_group,false`, `array`, `min:1` |
| `active.*` | `string`, `max:191`, `regex:/^[^\s]+$/` |
| `enabled` | `boolean` |

`CustomItemDraft` has two named constructors — `CustomItemDraft::item(...)` and
`CustomItemDraft::group(...)` — so the null-column contract of §1.2 is expressed in types rather
than in a comment.

### 5.4 The item literal the applier builds

```php
// itemLiteral()
[
    'key'       => $row->key,
    'label_key' => 'menu::messages.custom_item_fallback',   // never rendered: label_override
                                                            // covers every locale the admin filled,
                                                            // and this is the honest fallback for
                                                            // one they did not.
                                                            // SUPERSEDED (see DELTA): now
                                                            // UNREACHABLE for a well-formed row —
                                                            // '*' is required and answers in every
                                                            // language. Kept for a row written
                                                            // before that or hand-edited since.
    'label_override' => $row->label,
    'icon'      => $row->icon,
    'url'       => static fn (NavContext $c): string => (string) $row->url_value,
    'active'    => $row->active_patterns,
    'attrs'     => $row->target === 'blank' ? ['target' => '_blank', 'rel' => 'noopener'] : [],
    ...NavGate::always(),
]
```

`NavGate::always()` — increment 1 ships no admin-set visibility condition, and the gate sentence the
Manager UI prints for a custom item is therefore "Always visible." That is accurate and is the
doctrinal position: **hiding is presentation, not authorisation** (§7.1 copy requirement).

---

## 6. ROUTES

`routes.php`, replacing the scaffold. Names follow `plugin.acelle.menu.*`; URI space is
`plugins/acelle/menu` (the plugin's own, as `acelle/console` does).

```php
// Icon — NOT gated, so it renders on /rui/admin/plugins even when inactive.
Route::get('plugins/acelle/menu/icon.svg', …)->name('plugin.acelle.menu.icon');

// Self-served JS asset, same pattern — no publish into public/.
Route::get('plugins/acelle/menu/assets/menu-manager.js', …)
    ->name('plugin.acelle.menu.asset.js');

Route::middleware(['web', 'not_installed', 'auth', 'backend', '2fa', 'demo_guard', 'plugin.active:acelle/menu'])
    ->prefix('plugins/acelle/menu')
    ->namespace('\Acelle\Menu\Controllers')
    ->group(function (): void {
        Route::get('/',                    'DashboardController@index')  ->name('plugin.acelle.menu.dashboard');
        Route::get('surface/{surface}',    'ManagerController@show')     ->name('plugin.acelle.menu.surface');

        Route::get('node/{surface}/edit',  'NodeController@edit')        ->name('plugin.acelle.menu.node.edit');
        Route::post('node/{surface}',      'NodeController@update')      ->name('plugin.acelle.menu.node.update');
        Route::post('node/{surface}/reset','NodeController@reset')       ->name('plugin.acelle.menu.node.reset');
        Route::post('node/{surface}/migrate','NodeController@migrate')   ->name('plugin.acelle.menu.node.migrate');

        Route::post('order/{surface}',     'OrderController@store')      ->name('plugin.acelle.menu.order.store');

        Route::get('custom/{surface}/create','CustomItemController@create')->name('plugin.acelle.menu.custom.create');
        Route::post('custom/{surface}',    'CustomItemController@store')  ->name('plugin.acelle.menu.custom.store');
        Route::get('custom/{item}/edit',   'CustomItemController@edit')   ->name('plugin.acelle.menu.custom.edit');
        Route::post('custom/{item}',       'CustomItemController@update') ->name('plugin.acelle.menu.custom.update');
        Route::post('custom/{item}/delete','CustomItemController@destroy')->name('plugin.acelle.menu.custom.destroy');

        Route::post('faults/recheck',      'FaultController@recheck')     ->name('plugin.acelle.menu.faults.recheck');
        Route::post('faults/{hash}/resolve','FaultController@resolve')    ->name('plugin.acelle.menu.faults.resolve');
    });
```

`{surface}` is bound by a route pattern to `NavSurface::cases()` values and resolved with
`NavSurface::from()` in a middleware-free explicit resolver on the controller — `from()`, not
`tryFrom()`, because the route pattern already constrains it and a value that slips past is a bug
worth a `ValueError`.

**Inactive ⇒ refused by the host.** The gate is the host's `plugin.active:acelle/menu`
(`App\Http\Middleware\PluginActive`, docs/plugin/SOURCE_OF_TRUTH.md). It replaced this plugin's own
`MenuPluginActive` / `menu.active`, which answered a bare 404 that an admin read as a broken link: an
admin is now told that the Menu Manager is off and offered the switch that turns it on. Both rules
the old copy held are the host's now — a missing row counts as inactive, and a failing lookup (a
broken `plugins` table) is not caught, so it surfaces instead of silently 404-ing.

`DashboardController@index` redirects to `plugin.acelle.menu.surface` for
`NavSurface::CustomerSidebar` (the only case in W1), because `composer.json`'s
`extra.setting-route` points the admin Plugins page at `DashboardController@index` and that entry
point must keep working.

---

## 7. VIEWS

All under `resources/views/`, namespace `menu::`. Every page `@extends('refactor.layouts.admin')`.
Components come from `docs/ui-refactor/UI.md`; nothing new is invented.

| File | Renders | Components |
|---|---|---|
| `manager/index.blade.php` | Page shell: `mc-page-header` (title + "New item" / "New group" `mc-btn mc-btn-primary`), surface `mc-tabs` (one tab per `NavSurface::cases()`), the doctrine banner, the tree, the attention panel. Owns `@section('scripts')`. | `mc-page-header`, `mc-tabs`, `mc-alert mc-alert-info`, `mc-card` |
| `manager/_tree.blade.php` | **Pure HTML, no `<script>`.** One `mc-card` per group; a group header row and one row per item. Per row: drag handle (`mc-icon` `drag_handle`), ↑/↓ buttons, icon, effective label + declared label as `mc-list-item-sub` when renamed, `mc-badge` for source (`core` grey / plugin purple / `custom` teal), `mc-badge-outline` "Hidden", amber `mc-chip` "hidden by `<slug>` — you have overridden this" (§8.4 point 6), the gate sentence as `mc-section-description`, `highlights on: <patterns>` as monospace text, and an Edit `mc-btn mc-btn-sm` opening the side panel. | `mc-card`, `mc-table-open`, `mc-badge`, `mc-chip`, `mc-icon`, `mc-btn` |
| `manager/_attention.blade.php` | Orphan overrides + orphan anchors + `NavFault::unresolvedOperatorActionable()`, ERROR red / WARNING amber, with hit count, first-seen, contributing source; per row **Migrate to…** (`mc-form-select` + `mc-btn`), **Delete**, **Mark resolved**. Plus a "Re-check menu integrity" `mc-btn mc-btn-default` posting to `faults.recheck`. | `mc-card`, `mc-alert`, `mc-badge`, `mc-form-select` |
| `manager/_node_form.blade.php` | The edit form for an existing node: Hidden `mc-toggle`, one `mc-form-input` per active locale for the label *(SUPERSEDED — see DELTA: ONE shared box, `labels[*]`, plus the per-language boxes inside `<details class="mc-explainer mc-explainer-sm">` rendered `open` when any per-language override exists or a label was refused)*, icon `mc-form-select`, move-to-group `mc-form-select`, active patterns `mc-tag-input` **disabled with the read-only rendering "highlights on: …" when `editableActive` is false**, Reset button. | `mc-side-panel` body, `mc-toggle`, `mc-form-input`, `mc-form-select`, `mc-explainer`, `mc-tag-input`, `mc-form-actions` |
| `manager/custom/_form.blade.php` | Create/edit a custom item or group: `mc-radio-cards` for item-vs-group, slug, per-locale labels *(SUPERSEDED — see DELTA: same shared box + `mc-explainer` disclosure as the node form, except the shared box is **required** — a node the admin invents has no built-in wording behind it)*, icon select, placement `mc-form-select` + anchor `mc-form-select`, URL kind `mc-radio-cards` + value, target `mc-toggle`, active patterns `mc-tag-input`, enabled `mc-toggle`. | as above + `mc-radio-card` |
| `partials/admin_sidebar_group.blade.php` | The `admin.sidebar.groups` HTML fragment: one `mc-nav-group` "Menus" with items Menus (`menu` icon) and Menu faults (`warning` icon) carrying an `mc-badge mc-badge-red` with `NavFaults::openOperatorActionableCount()` when non-zero. Copy the structure of `acelle/messenger`'s partial exactly. | `mc-nav-group`, `mc-nav-item`, `mc-badge` |

**~~Mandatory copy above the tree~~ — REMOVED 2026-12-03 at the owner's request.** The banner
(`doctrine.title` + `doctrine.presentation_not_auth`, on the tree page and the full-page edit form)
is gone, keys included. The fact it carried now sits where the decision is made, as the help line
under the edit form's visibility choice (`form.hidden_scope_help` — a NEW key, not `form.hidden_help`
reworded: a plugin upgrade merges translation clones and never rewrites a key that already
exists, so a reworded key would keep saying "see the note above" on every upgraded install):

> Hiding changes the menu only. The page stays reachable by its address, and permissions are unchanged.

Rule compliance: `_tree.blade.php` and `_attention.blade.php` contain **no `<script>` tag**; all JS
is in `index.blade.php`'s `@section('scripts')` using event delegation from a single root
(`[data-menu-manager]`). Every button/link that hits the server carries `class="mc-btn"` and nothing
else — the global handler in `public/refactor/js/app.js` supplies the spinner; do **not** add
`data-mc-spinner`.

Admin↔customer isolation: this UI links to no customer route, and the customer sidebar links to
nothing here.

---

## 8. JS

One file: `resources/js/menu-manager.js`, served by the route in §6, loaded with a single
`<script src="{{ route('plugin.acelle.menu.asset.js') }}?v={{ $assetVersion }}"></script>` in
`manager/index.blade.php`'s `@section('scripts')` (`$assetVersion` = the plugin version string from
`composer.json`, so the browser re-fetches after an upgrade).

**Keyboard-first, per project rule L53 — never drag-only.**

- Every row carries `data-menu-key`, `data-menu-group`, `data-menu-is-group`.
- Each row has real `<button type="submit" name="move" value="up|down">` controls inside the order
  form. **With JS disabled these submit the form and the server performs the single-step move** —
  that is the degradation path, and it is a real one, not a fallback that quietly does nothing.
- With JS: the buttons are intercepted (`preventDefault`), the row moves in the DOM, focus stays on
  the moved row, and the hidden `<input name="ordered_keys[]">` list is rewritten. HTML5 drag is
  layered on top of the same rewrite for mouse users (`draggable="true"` on the handle only).
- Nothing posts on drop. The order form has one `mc-btn mc-btn-primary` **Save order** that POSTs
  `ordered_keys[]` (+ `group_key`, empty for group order) to `plugin.acelle.menu.order.store`. One
  explicit save, one spinner, one flash — no per-drag AJAX and therefore no half-applied ordering.
- Emits nothing global; exposes `window.McMenuManager = { mount(root) }` and is idempotent
  (re-mount is a no-op), matching `ChannelPriorityLadder.js`.

---

## 9. TRANSLATIONS

Plugin translations are **indirect** (`docs/plugin/SOURCE_OF_TRUTH.md` §"Translation flow is
indirect"):

- **Master, edited by us:** `resources/lang/en/messages.php` — the file
  `add_translation_file` points `master_translation_file` at.
- **Runtime, generated:** `storage/app/data/plugins/acelle/menu/lang/{locale}/messages.php`, written
  by `Language::dump()` on install and refreshed by `php artisan translation:upgrade`.
- Callsites use `trans('menu::messages.…')`. The `add_translation_file` hook is already correct in
  the scaffold's `register()` — **do not** add `loadTranslationsFrom()` in `boot()`.

**FLAT dotted keys only. No nested arrays. No occurrence of the word "Acelle" in any value.**

```php
return array (
  'page.title'                        => 'Menu Manager',
  'page.subtitle'                     => 'Reorder, rename, hide and extend the menus.',
  'surface.tab'                       => 'Menu',
  'tree.empty'                        => 'This menu declares nothing yet.',
  'tree.group'                        => 'Group',
  'tree.hidden'                       => 'Hidden',
  'tree.renamed'                      => 'Renamed',
  'tree.moved'                        => 'Moved',
  'tree.source_core'                  => 'Built in',
  'tree.source_plugin'                => 'From :slug',
  'tree.source_custom'                => 'Added by you',
  'tree.hidden_by_plugin'             => 'Hidden by :slug — you have overridden this.',
  'tree.highlights_on'                => 'Highlights on: :patterns',
  'tree.active_readonly'              => 'Built-in items highlight on paths the application controls.',
  'tree.declared_label'               => 'Originally: :label',
  'action.edit'                       => 'Edit',
  'action.reset'                      => 'Reset to default',
  'action.save_order'                 => 'Save order',
  'action.move_up'                    => 'Move up',
  'action.move_down'                  => 'Move down',
  'action.new_item'                   => 'New item',
  'action.new_group'                  => 'New group',
  'action.delete'                     => 'Delete',
  'action.migrate'                    => 'Migrate to…',
  'action.recheck'                    => 'Re-check menu integrity',
  'action.mark_resolved'              => 'Mark resolved',
  'form.hidden'                       => 'Hidden from the menu',
  'form.hidden_scope_help'                  => 'Hiding changes the menu only. The page stays reachable by its address, and permissions are unchanged.',
  'form.label'                        => 'Label (:locale)',            // RETIRED — see DELTA at the top
  'form.label_help'                   => 'Leave blank to keep the built-in wording for that language.',   // RETIRED — see DELTA
  'form.icon'                         => 'Icon',
  'form.move_to_group'                => 'Move to group',
  'form.active_patterns'              => 'Highlight on these paths',
  'form.active_patterns_help'         => 'One path pattern per entry, for example rui/sending/blacklist*',
  'form.slug'                         => 'Identifier',
  'form.slug_help'                    => 'Lowercase letters, digits and underscores. It never changes and nothing else may use it.',
  'form.placement'                    => 'Where it goes',
  'form.placement_after'              => 'After',
  'form.placement_before'             => 'Before',
  'form.placement_append'             => 'At the end of',
  'form.placement_prepend'            => 'At the start of',
  'form.anchor'                       => 'Relative to',
  'form.url_kind'                     => 'Link type',
  'form.url_internal'                 => 'A page in this application',
  'form.url_external'                 => 'Another website',
  'form.url_value'                    => 'Address',
  'form.target_blank'                 => 'Open in a new tab',
  'form.enabled'                      => 'Enabled',
  'form.is_group'                     => 'Add a whole new section',
  'attention.title'                   => 'Needs attention',
  'attention.none'                    => 'Nothing needs attention.',
  'attention.orphan_override'         => 'You customised ":key", which the menu no longer declares. Migrate it to the item that replaced it, or delete the customisation.',
  'attention.orphan_anchor'           => '":key" is attached to ":anchor", which the menu no longer declares. Choose a new position, or delete the item.',
  'attention.deprecated_key'          => '":key" was renamed to ":current". Your customisation still works; rewrite it before the next major release.',
  'attention.since'                   => 'Since :date',
  'attention.hits'                    => 'Seen :count times',
  'attention.source'                  => 'Reported by :source',
  'fault.severity_error'              => 'Error',
  'fault.severity_warning'            => 'Warning',
  'flash.saved'                       => 'Saved.',
  'flash.order_saved'                 => 'New order saved.',
  'flash.reset'                       => 'Restored to the built-in setting.',
  'flash.deleted'                     => 'Deleted.',
  'flash.migrated'                    => 'Customisation moved to :key.',
  'flash.recheck_clean'               => 'Menu integrity check passed.',
  'flash.recheck_failed'              => 'Menu integrity check found problems — see the list below.',
  'sidebar.group'                     => 'Menus',
  'sidebar.manager'                   => 'Menu Manager',
  'sidebar.faults'                     => 'Menu faults',
  'error.core_active_readonly'        => 'Built-in items highlight on paths the application controls; that cannot be changed here.',
  'error.group_cannot_move'           => 'A section has no parent, so it cannot be moved into one.',
  'error.empty_label_override'        => 'Enter a label for at least one language, or leave the item unrenamed.',
  'error.prepend_group_unsupported'   => 'A new section can only be placed after, before, or at the end.',
);
```

Pre-merge gates: `grep -rni "acelle" resources/lang/` returns nothing, and no value in the array is
itself an array.

---

## 10. TESTS

`tests/`, added to `/home/nghi/mailixa/phpunit.xml` as
`<directory>storage/app/plugins/acelle/menu/tests</directory>` (the one host-file edit this build
makes; it is test configuration, not application code — get it approved before touching it, and if
that is refused, run with `--configuration` pointed at a plugin-local `phpunit.xml`).

**Time-box: the whole plugin suite must finish under 30s. A single test over 10s is killed and
diagnosed, never re-run as-is. Report real seconds in every run.**

### `tests/Unit/OverrideApplierTest.php` — the load-bearing file

Every case builds a small synthetic `list<NavGroup>` and calls `apply()` directly. No HTTP.

1. `hidden` row removes the item; the group survives while any sibling remains.
2. `hidden` row on a group removes the group and its items.
3. `label_override` per locale reaches `NavCatalog::forManager()` as `label_preview`; a locale with
   no override falls back to `trans(label_key)`, **never** to another locale's override.
   *(SUPERSEDED — see DELTA at the top: it falls back to the reserved `'*'` entry FIRST, and only
   then to `trans(label_key)`. "Never to another locale's override" still holds: `'*'` is not a
   locale, it is the entry that names none of them. `MenuCatalogReaderTest` covers both directions
   — a shared rename showing in a language it does not name, and a language of its own outranking
   it.)*
4. `position` produces partial-order-with-append: listed keys first in order, unlisted after in
   declared order.
5. **A stored order that names a key nothing declares**: the remaining order still applies, the row
   gets `missing_since`, one `nav_faults` row of kind `missing_target` and source `acelle/menu`
   exists, and `apply()` did **not** throw. Asserts all four.
6. **A stored order that names a key the admin hid in the same apply**: dropped silently, **no**
   fault row, `missing_since` stays NULL.
7. `markMissing()` writes `missing_since` once — a second `apply()` in the same test performs no
   second UPDATE (assert `updated_at` unchanged).
8. A custom item lands at its anchor; a custom group lands at its anchor; an item anchored to a
   custom group resolves (proves the phase-1-before-phase-2 ordering).
9. A custom item whose anchor vanished sets `anchor_missing_since`, records `missing_anchor`, and
   the rest of the tree is intact.
10. `apply()` returns `$groups` unchanged when the plugin row is missing, when it is inactive, and
    when `self::$suspended`.
11. `suspended()` restores the flag when the callback throws.
12. **The applier never lets a non-`UnknownNavKey` `NavContributionException` escape as data**: a
    duplicate custom key propagates out of `apply()` so `NavBuilder` records it against
    `acelle/menu` and rolls the contribution back. Asserts the exception type.

### `tests/Unit/OverrideWriterTest.php`
Inert rows are deleted; `active_override` on a core node is refused; `label_override = []` is
refused; `moved_to_group` on a group is refused; `reorder()` clears positions no longer listed;
`migrateKey()` clears `missing_since`.

### `tests/Unit/CustomItemWriterTest.php`
Key generation and uniqueness; `NavKey::assertOwned` passes for every generated key; an unsafe URL
(`javascript:`, `//evil.com`, `/\evil.com`) is refused; an unrenderable icon is refused.

### `tests/Feature/ManagerRoutesTest.php`
Inactive plugin ⇒ 404 on every route in §6 except the icon and the JS asset; active + non-admin ⇒
403/redirect via the existing `backend` middleware; active + admin ⇒ 200 and the doctrine sentence
is present in the HTML.

### `tests/Feature/ManagerReadTest.php`
An item the admin hid **is still listed** in the Manager UI (this is the `suspended()` baseline
working, and it is the single most regression-prone behaviour in the plugin).

### PHPStan
`vendor/bin/phpstan analyse storage/app/plugins/acelle/menu/src --level=3`. Run against the
**real** path `/home/nghi/acelle-menu/src`, not the symlink — analysing a plugin through its symlink
produces phantom errors (`project_phpstan_symlink_plugin_path_artifact`).

---

## 11. THE FIRST SHIPPABLE INCREMENT

**In scope**

- Both tables, both models, the applier with all eight phases and the orphan contract.
- Read service + write services + form requests + rules + DTOs as specified.
- Routes (gated by the host's `plugin.active:acelle/menu`), the admin sidebar entry.
- Views: tree, node edit panel, custom item/group form, attention panel.
- Keyboard-first reordering with a working no-JS path.
- Translations (en master only; other locales come from `translation:upgrade`).
- Tests + PHPStan level 3.

**Explicitly deferred, with the reason**

| Deferred | Reason |
|---|---|
| `url_kind = 'route'` | **UNBLOCKED by W1.1, still not built.** Core now ships the seam this needed: `App\Services\Nav\Exceptions\NavItemUnavailable::forItem($key, $reason)`, a documented `NavContributionException` subclass carrying `NavFaultKind::MISSING_TARGET` that `NavRenderer`'s existing catch already drops one item for. What remains is plugin work and not a core gap: a third `url_kind`, a route-name field and rule, the closure's `try { route(…) } catch (RouteNotFoundException)`, and a test proving only that item drops. Deferred on scope, no longer on capability. |
| Admin-set visibility conditions | Would need a new gate sentence the plugin owns; §12 says gate strings are core's. Also invites confusion with the doctrine line. |
| `pin: 'bottom'` editing | Open question Q-C; no customer group uses it. |
| Caching the two applier SELECTs | Two indexed reads per request, memoised per request. Measure before caching; a cache here has an invalidation surface bigger than the saving. |
| Multi-surface UI | `NavSurface` has one case in W1. The tabs render `NavSurface::cases()` and therefore need no change when W3 adds three. |
| Export / import of a menu configuration | Not needed to prove the design. |
| ~~Un-hiding an item a **plugin** hid~~ | **SHIPPED in W1.1.** `NavTree::hide()` tombstones, `NavTree::unhide()` lifts every tombstone, and this plugin runs last at `NavPriority::ADMIN_OVERRIDE` — so the control the UI must not have offered now exists and works. `acelle_menu_overrides.is_hidden` is a tri-state (NULL = no opinion · true = hide · false = always show). |

---

## CORE API GAPS — CLOSED RECORD (W1.1)

Every entry here was something the host API could not express cleanly when this plugin was built
under the rule "never edit anything under `/home/nghi/mailixa/`". That rule did its job: the gaps
were reported instead of patched, and **W1.1 closed them in core**. This section is now the record
of what shipped, what was declined and why, and which workaround each deletion removed from this
plugin.

**Read the outcome, not the wish.** The "Wanted" snippets below have been replaced by the API that
actually shipped, which is not always the one this plugin asked for.

Host design: `/home/nghi/mailixa/docs/menu-manager/COMPREHENSIVE-DESIGN.md`.
Host change spec: `/home/nghi/mailixa/docs/menu-manager/W1.1-CHANGE-SPEC.md`.

| # | Outcome | What core shipped | What this plugin deleted |
|---|---|---|---|
| 1 | **CLOSED** | `hide()` tombstones (`hidden_by: list<string>`) · `unhide()` · `NavRenderer` is the sole filter · `CatalogRow.hidden_by` | `OverrideApplier::suspended()` + `$suspended` · `$removedThisRun` and its four phase guards · the `keySet()` diff around `hide()` · `MenuCatalogReader`'s second catalog read, `baselineMemo`, `weave()` and the double `order()` pass · `SurfaceNodes`' baseline tree, its union vocabulary and its copy of `editable_active` |
| 2 | **CLOSED (guard)** | `NavBuilder::build()` throws `LogicException` on re-entry, naming the contributor | Nothing to delete — the applier's "never call NavCatalog" rule was already correct and stays. The *memo* half was declined; see below. |
| 3 | **CLOSED** | `NavTree::reorderPartial()` / `reorderGroupsPartial()`, returning `dropped` | The `catch (UnknownNavKey)`-and-abandon-the-group arms. One stale stored key now costs that key's position, not the whole contribution. |
| 4 | **CLOSED** | `App\Services\Nav\Exceptions\NavItemUnavailable::forItem()` | Nothing yet — `url_kind = 'route'` is still deferred, now on scope rather than on capability (§11). |
| 5 | **CLOSED** | `NavTree::prependGroup()` | `InvalidEdit::prependGroupUnsupported()` · `CustomItemWriter::placementOf()` · `CustomItemFormRequest::checkPlacementIsExpressible()` · the `Placement::Prepend => throw new LogicException` arm in the applier · the disabled `<option>` and its help line · `error.prepend_group_unsupported` |
| 6a | **CLOSED** | `CatalogRow.former_keys` | Nothing — this plugin resolves stored keys through `NavTree::canonicalKey()` on the one tree it now has, which is cheaper than a projection lookup. The field is available to a future "was: audience.lists" line. |
| 6b | **DECLINED** | — | `NavCatalog::canonicalKey()` was not added. It is unnecessary now that the Manager holds ONE tree: `SurfaceNodes::canonical()` answers from it with no second build. **The workaround is gone because the cause is gone, not because it was worked around better.** |
| 7 | **CLOSED (display-only)** | `CatalogRow.pin` and `.danger` | Nothing. Both are readable; neither is rendered yet, and neither is editable — `pin` is not in `NavTree::SETTABLE_FIELDS` and no override can write either. Recorded so nobody reads "closed" as "the Manager can now edit pin". |
| 8 | **DECLINED** | — | **The workaround stays, and it is the right shape.** `CatalogRow.source` already answers "who wrote this node", and a per-contributor API's body would be one `array_filter` over rows the Manager already holds. This plugin keeps reading `source`. |
| 9 | **CLOSED (clean cut)** | `NavFaults::resolveIdentity()` (exactly one row, refuses a prefix) + `resolveKind()`. `resolveByOperator()` **deleted**, not deprecated. | `FaultController::resolve()`'s prefix-matching call. The route's `[0-9a-f]{64}` constraint **stays** as belt and braces — a malformed hash now 404s at the router instead of reaching an `InvalidArgumentException`. |
| 10 | **CLOSED** | `NavFaults::record(..., ?int $throttleSeconds)` + `NavFaults::RENDER_THROTTLE_SECONDS` + `seenThisRequest()` | Nothing to delete; four `record()` calls gained the argument. A persistent fault no longer costs one UPDATE per identity per page view for ever. |
| 11 | **CLOSED** | `NavTree::itemKeyFitsGroup()` — the rule in ONE place — and `move()` now refuses rather than building a tree `assertWellFormed()` rejects | `OverrideWriter::assertKeyShapeSurvivesMove()` **deleted outright**, regex and `substr` included. Its three callers (writer, applier, attention panel) ask core directly. This plugin no longer holds a copy of a core invariant. |
| 12 | **CLOSED (union preserved)** | `NavSource::installedSlugs()` keeps the documented union; the `plugins`-table leg is lazy and off the healthy render path | Nothing. **`Support\PluginState` STAYS** — verified, not deleted. Its rationale is different from #12's: it answers "is THIS plugin switched on" during `boot()`, before the database is necessarily reachable, and it is what keeps an inactive plugin from costing a query per build. |
| 13 | **N/A** | Host test assertion fixed in `d79a84179a` | Nothing. It was always a host test; this plugin never touched it. |

### The two structural deletions, in one line each

**#1 — the tombstone.** `hide()` used to DELETE. Everything this plugin did to see a hidden node
existed because of that one fact: a second catalog build with the applier neutralised, a
reconstruction that guessed each missing node's neighbourhood from the baseline, a third "known
anywhere" vocabulary to paper the two halves together, and a set of removed keys so later phases
would not report the admin's own hide as a fault. The node stays in the tree now and carries
`hidden_by`, so all of it is gone and the Manager page runs **one build instead of two** (measured;
see below).

**#11 — the copied invariant.** The rule "a core-shaped item key must be prefixed by its group's
key" lived here in a private copy, called from three places, because `NavTree::move()` would build
the illegal tree and let `NavBuilder` refuse it a layer later — rolling back every unrelated
override with it. `NavTree::itemKeyFitsGroup()` is that rule, public and pure, and `move()` refuses
by itself. The copy is deleted. This was the gap most likely to drift, and it is the one whose
deletion is easiest to check: `grep -r 'CORE_ITEM_PATTERN' src/` returns nothing.

### What W1.1 cost this plugin

One schema change, and it is not cosmetic. `acelle_menu_overrides.is_hidden` became a **tri-state**:

```
NULL   the admin stated no opinion — whoever declared the node decides
true   the admin hides it                    → NavTree::hide()
false  the admin overrules every contributor → NavTree::unhide()
```

Two states stopped being enough the moment un-hiding became a real, storable instruction: a plugin
hides its node on **every** render, so "no opinion" would leave it hidden for ever, and `false`
cannot be the column default without silently converting every old "I did not hide this" into "I
insist this is visible". The ALTER migration
(`2026_08_21_000400_make_is_hidden_tristate_on_acelle_menu_overrides.php`) rewrites the old `false`
rows to NULL for exactly that reason. The migration that created the column is untouched.

The edit form follows: one three-way `visibility` select (`inherit` / `hidden` / `shown`), not a
switch. A switch carries two values, and deriving the third from the tree would silently DROP a
stored "always shown" the moment the plugin that hid the node was disabled.

### Measured after the migration

| | Before W1.1 | After |
|---|---|---|
| Menu Manager page, `NavBuilder::build()` calls | 2 | **1** |
| Menu Manager page, queries | — | 6, none of them the `plugins` table |
| Plugin Pest suite | 46 | **56 passed**, 7.8 s |
| `nav:verify` | PASS | PASS — `built 8 group(s) (0 hidden), 24 item(s) (0 hidden), 0 fault(s)` |
| `nav:parity` | PASS | PASS |
| PHPStan level 3 on `src/` | clean | clean |

### One defect this migration introduced and this suite now pins

Deleting the `prepend`-for-a-section refusal (#5) let that placement reach
`CustomItemWriter::assertAnchorStorable()` for the first time. It fell through to the
`$anchor === ''` guard and **500ed the store route** — the form correctly submits no anchor for it,
because `prependGroup()` takes none, exactly like `appendGroup()`. Found in a browser, not in a
test: the suite was green and `FormRequestTest`'s "refuses a SECTION at the very top" was still
passing *for the wrong reason* (the old fixture named an anchor, which the new `size:0` rule
rejects). Both are fixed, and the mirror pair `append` / `prepend` is now asserted next to each
other in `OverrideApplierTest` so a change to either is visible against the other.

### A trap worth knowing before you add a test here

`NavFaults::record()`'s throttle window lives in `Cache::add`, and the test suite's cache store is
`file` — so **a window outlives the process**. A test that asserts a durable fault row passes on the
first run of the hour and fails on every other one. `OverrideApplierTest`'s `beforeEach` clears the
windows through the host's own `Tests\Unit\Nav\NavFixture::forgetThrottles()` rather than
re-spelling the key here, because a copy of the key in this file is exactly the duplicated-core-rule
drift #11 was raised about. **Run the suite twice** — a single green run cannot tell "correct" from
"first run of the hour".
