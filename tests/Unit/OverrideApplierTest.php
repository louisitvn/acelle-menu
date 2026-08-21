<?php

declare(strict_types=1);

/**
 * The load-bearing file (BUILD-SPEC §10).
 *
 * Every case builds a small synthetic `list<NavGroup>` and calls apply()
 * directly. No HTTP, no catalog, no renderer — the applier's contract is
 * tree-in / tree-out plus a durable record of what it refused, and that is what
 * is asserted here.
 */

use Acelle\Menu\Models\MenuCustomItem;
use Acelle\Menu\Models\MenuOverride;
use Acelle\Menu\Nav\OverrideApplier;
use Acelle\Menu\Support\PluginState;
use App\Model\NavFault;
use App\Services\Nav\NavContext;
use App\Services\Nav\NavGate;
use App\Services\Nav\NavSurface;
use App\Services\Nav\NavTree;

uses(Tests\TestCase::class);

const SURFACE_VALUE = 'sidebar.customer';

/** @return list<array<string, mixed>> a two-group tree with three items */
function tree(): array
{
    $item = static fn (string $key, string $label): array => [
        'key'       => $key,
        'label_key' => 'refactor/nav.' . $key,
        'icon'      => 'menu',
        'url'       => static fn (NavContext $c): string => '/' . $key,
        'active'    => [$key . '*'],
        ...NavGate::always(),
    ];

    return [
        [
            'key'       => 'audience',
            'label_key' => 'refactor/nav.audience',
            'items'     => [
                $item('audience.lists', 'Lists'),
                $item('audience.segments', 'Segments'),
            ],
        ],
        [
            'key'       => 'sending',
            'label_key' => 'refactor/nav.sending',
            'items'     => [$item('sending.blacklist', 'Blacklist')],
        ],
    ];
}

/** @param list<array<string, mixed>> $groups @return list<string> */
function itemKeys(array $groups, string $groupKey): array
{
    foreach ($groups as $group) {
        if ($group['key'] === $groupKey) {
            return array_map(static fn (array $i): string => $i['key'], $group['items']);
        }
    }

    return [];
}

/** @param list<array<string, mixed>> $groups @return list<string> */
function groupKeys(array $groups): array
{
    return array_map(static fn (array $g): string => $g['key'], $groups);
}

/**
 * Who has tombstoned $key in this tree.
 *
 * THREE outcomes, kept apart on purpose: [] = the node is there and nobody hid
 * it · a non-empty list = the node is there and these hid it · null = the node
 * is NOT in the tree at all. Collapsing the last two would let "the applier
 * deleted a node" pass as "the applier hid it", which is the exact confusion
 * the tombstone exists to remove.
 *
 * @param  list<array<string, mixed>> $groups
 * @return list<string>|null
 */
function hiddenBy(array $groups, string $key): ?array
{
    foreach ($groups as $group) {
        if ($group['key'] === $key) {
            return $group['hidden_by'] ?? [];
        }

        foreach ($group['items'] as $item) {
            if ($item['key'] === $key) {
                return $item['hidden_by'] ?? [];
            }
        }
    }

    return null;
}

function applier(): OverrideApplier
{
    $applier = new OverrideApplier();
    $applier->flush();

    return $applier;
}

/**
 * apply() AS NAVBUILDER CALLS IT — inside asContributor('acelle/menu').
 *
 * NavBuilder::run() wraps every contributor's callback in
 * NavTree::asContributor($source, …) (NavBuilder.php:97), which is what makes
 * NavTree::hide() stamp `hidden_by` with this plugin's slug rather than with
 * UNSTAMPED. Calling apply() bare — as this file did before tombstones existed,
 * when nothing depended on the ambient contributor — reproduces the wrong
 * conditions and would attribute every hide to nobody.
 *
 * @param  list<array<string, mixed>> $groups
 * @return list<array<string, mixed>>
 */
function applied(array $groups): array
{
    return NavTree::asContributor(
        OverrideApplier::SLUG,
        static fn (): array => applier()->apply($groups, surface()),
    );
}

function surface(): NavSurface
{
    return NavSurface::from(SURFACE_VALUE);
}

beforeEach(function (): void {
    MenuOverride::query()->delete();
    MenuCustomItem::query()->delete();
    NavFault::query()->delete();

    // THE THROTTLE WINDOW OUTLIVES THE PROCESS. Every NavFaults::record() on
    // the render path now passes RENDER_THROTTLE_SECONDS, and the window lives
    // in Cache::add — which under the test suite's `file` store survives the
    // run. Without this, a fault this suite asserts is written once and then
    // silently skipped for an hour, so the cases below pass on the first run of
    // the hour and fail on every other one. Cleared through the host's own
    // fixture rather than by re-spelling the key here: the key belongs to
    // NavFaults, and a copy of it in this file is exactly the duplicated-core-
    // rule drift W1.1 spent gap #11 removing.
    Tests\Unit\Nav\NavFixture::forgetThrottles(
        [
            'audience', 'audience.lists', 'audience.segments', 'audience.deleted_in_v5',
            'sending', 'sending.blacklist', 'sending.gone', '',
            MenuCustomItem::keyForSlug('help'),
            MenuCustomItem::keyForSlug('extra'),
            MenuCustomItem::keyForSlug('extra_one'),
            MenuCustomItem::keyForSlug('broken'),
            MenuCustomItem::keyForSlug('orphan'),
            MenuCustomItem::keyForSlug('top'),
            MenuCustomItem::keyForSlug('tail'),
        ],
        [OverrideApplier::SLUG],
    );

    PluginState::flush();

    // The applier is a no-op unless the plugin is switched on, so a run with it
    // switched off would report every assertion below as a failure with no clue
    // why. Say it plainly instead.
    expect(PluginState::isActive())
        ->toBeTrue('acelle/menu must be ACTIVE to run its own suite — `php artisan tinker --execute="\\App\\Model\\Plugin::getByName(\'acelle/menu\')->activate();"`');
});

// This suite writes to the REAL tables, and the host's own nav tests read the
// same database: a row left behind here changes the menu they count. Cleaned
// after each test as well as before, so the contamination cannot outlive the
// run that caused it.
afterEach(function (): void {
    MenuOverride::query()->delete();
    MenuCustomItem::query()->delete();
});

// ─────────────────────────────────────────────────────────────────────────────
// The guards
// ─────────────────────────────────────────────────────────────────────────────

it('returns the tree untouched when nothing is stored', function (): void {
    $in  = tree();
    $out = applied($in);

    expect($out)->toBe($in);
});

it('states no opinion about visibility when the stored row says NULL', function (): void {
    // The tri-state's middle value, and the state of nearly every stored row:
    // the admin positioned this node but never spoke about whether it shows.
    MenuOverride::create([
        'surface' => SURFACE_VALUE, 'key' => 'audience.lists', 'is_group' => false,
        'is_hidden' => null, 'position' => 0,
    ]);

    expect(hiddenBy(applied(tree()), 'audience.lists'))->toBe([]);
});

// ─────────────────────────────────────────────────────────────────────────────
// Hide / relabel / order
// ─────────────────────────────────────────────────────────────────────────────

it('TOMBSTONES a hidden item rather than deleting it, and names itself as the hider', function (): void {
    MenuOverride::create([
        'surface' => SURFACE_VALUE, 'key' => 'audience.lists', 'is_group' => false, 'is_hidden' => true,
    ]);

    $out = applied(tree());

    // STILL IN THE TREE, in its own position. That is the whole change: the
    // Manager can now list it, attribute it and reverse it, and NavRenderer is
    // the one place that drops it from the customer's menu.
    expect(itemKeys($out, 'audience'))->toBe(['audience.lists', 'audience.segments'])
        ->and(hiddenBy($out, 'audience.lists'))->toBe([OverrideApplier::SLUG])
        ->and(hiddenBy($out, 'audience.segments'))->toBe([])
        ->and(groupKeys($out))->toBe(['audience', 'sending']);
});

it('tombstones a hidden GROUP without stamping its items', function (): void {
    MenuOverride::create([
        'surface' => SURFACE_VALUE, 'key' => 'audience', 'is_group' => true, 'is_hidden' => true,
    ]);

    $out = applied(tree());

    // The GROUP's own tombstone is what removes its items from the render.
    // Stamping the children would make un-hiding the group leave them behind.
    expect(groupKeys($out))->toBe(['audience', 'sending'])
        ->and(hiddenBy($out, 'audience'))->toBe([OverrideApplier::SLUG])
        ->and(hiddenBy($out, 'audience.lists'))->toBe([])
        ->and(itemKeys($out, 'audience'))->toBe(['audience.lists', 'audience.segments']);
});

it('UN-HIDES a node another contributor hid, because it runs last', function (): void {
    // The operation design §8.4 point 6 promises the admin, and the one that was
    // unimplementable while hide() deleted: the node was gone before this plugin
    // ran, so there was nothing to aim unhide() at.
    $in = tree();
    $in = NavTree::asContributor(
        'acelle/messenger',
        static fn (): array => NavTree::hide($in, 'audience.lists'),
    );

    expect(hiddenBy($in, 'audience.lists'))->toBe(['acelle/messenger']);

    MenuOverride::create([
        'surface' => SURFACE_VALUE, 'key' => 'audience.lists', 'is_group' => false, 'is_hidden' => false,
    ]);

    $out = applied($in);

    expect(hiddenBy($out, 'audience.lists'))->toBe([])
        // Overruling a plugin is a decision, not a fault.
        ->and(NavFault::count())->toBe(0);
});

it('keeps BOTH names when this plugin hides what another contributor already hid', function (): void {
    $in = tree();
    $in = NavTree::asContributor(
        'acelle/messenger',
        static fn (): array => NavTree::hide($in, 'audience.lists'),
    );

    MenuOverride::create([
        'surface' => SURFACE_VALUE, 'key' => 'audience.lists', 'is_group' => false, 'is_hidden' => true,
    ]);

    $out = applied($in);

    // Neither contributor is at fault and neither loses its attribution. The
    // pre-tombstone hide() threw UnknownNavKey on the second call — the node was
    // already gone — and rolled this plugin's ENTIRE contribution back over it.
    expect(hiddenBy($out, 'audience.lists'))->toBe(['acelle/messenger', OverrideApplier::SLUG])
        ->and(NavFault::count())->toBe(0);
});

it('applies a per-locale rename as label_override rather than rewriting label_key', function (): void {
    MenuOverride::create([
        'surface' => SURFACE_VALUE, 'key' => 'audience.lists', 'is_group' => false,
        'label_override' => ['en' => 'Address books'],
    ]);

    $out = applied(tree());

    $lists = $out[0]['items'][0];

    expect($lists['label_override'])->toBe(['en' => 'Address books'])
        // The declared key survives, so a locale the admin did not fill still
        // falls back to the built-in wording instead of to English.
        ->and($lists['label_key'])->toBe('refactor/nav.audience.lists');
});

it('orders listed keys first and appends everything else in declared order', function (): void {
    MenuOverride::create([
        'surface' => SURFACE_VALUE, 'key' => 'audience.segments', 'is_group' => false, 'position' => 0,
    ]);

    expect(itemKeys(applied(tree()), 'audience'))
        ->toBe(['audience.segments', 'audience.lists']);
});

// ─────────────────────────────────────────────────────────────────────────────
// Orphans — the part that must never be silent and never be fatal
// ─────────────────────────────────────────────────────────────────────────────

it('marks a stored override whose key is gone, records a fault, and does not throw', function (): void {
    $row = MenuOverride::create([
        'surface' => SURFACE_VALUE, 'key' => 'audience.deleted_in_v5', 'is_group' => false, 'is_hidden' => true,
    ]);

    $out = applied(tree());

    // 1. the rest of the menu is untouched
    expect(groupKeys($out))->toBe(['audience', 'sending'])
        ->and(itemKeys($out, 'audience'))->toBe(['audience.lists', 'audience.segments']);

    // 2. the row is marked durably, with a reason and a "since when"
    $row->refresh();
    expect($row->missing_since)->not->toBeNull()
        ->and($row->missing_reason)->toBe(MenuOverride::MISSING_REASON_UNKNOWN_KEY);

    // 3. a durable core fault names the key and attributes it to this plugin
    $fault = NavFault::where('anchor_key', 'audience.deleted_in_v5')->first();
    expect($fault)->not->toBeNull()
        ->and($fault->source)->toBe(OverrideApplier::SLUG);
});

it('marks a missing target only once, so a stable install stops writing', function (): void {
    $row = MenuOverride::create([
        'surface' => SURFACE_VALUE, 'key' => 'audience.deleted_in_v5', 'is_group' => false, 'is_hidden' => true,
    ]);

    applied(tree());
    $row->refresh();
    $firstMark = $row->missing_since;
    $firstTouch = $row->updated_at;

    applied(tree());
    $row->refresh();

    expect($row->missing_since->eq($firstMark))->toBeTrue()
        ->and($row->updated_at->eq($firstTouch))->toBeTrue();
});

it('clears the orphan mark once the key comes back', function (): void {
    $row = MenuOverride::create([
        'surface' => SURFACE_VALUE, 'key' => 'audience.lists', 'is_group' => false, 'is_hidden' => true,
        'missing_since' => now()->subDay(), 'missing_reason' => MenuOverride::MISSING_REASON_UNKNOWN_KEY,
    ]);

    applied(tree());
    $row->refresh();

    expect($row->missing_since)->toBeNull()
        ->and($row->missing_reason)->toBeNull();
});

it('keeps applying a stored position to an item the admin also hid', function (): void {
    MenuOverride::create([
        'surface' => SURFACE_VALUE, 'key' => 'audience.lists', 'is_group' => false,
        'is_hidden' => true, 'position' => 0,
    ]);

    // Deliberately positioned LAST in the declared tree, so "position 0 was
    // applied" is visible rather than coincidental.
    MenuOverride::create([
        'surface' => SURFACE_VALUE, 'key' => 'audience.segments', 'is_group' => false, 'position' => 1,
    ]);

    $out = applied(tree());

    // A hidden node HOLDS its position, because that is what it comes back to.
    // The pre-tombstone applier had to special-case this: the hide deleted the
    // node, and the stored position then looked like a stale key.
    expect(itemKeys($out, 'audience'))->toBe(['audience.lists', 'audience.segments'])
        ->and(hiddenBy($out, 'audience.lists'))->toBe([OverrideApplier::SLUG])
        // Positioning something the admin also hid is ordinary, not a defect.
        ->and(NavFault::count())->toBe(0);
});

// ─────────────────────────────────────────────────────────────────────────────
// Custom nodes
// ─────────────────────────────────────────────────────────────────────────────

it('inserts a custom item at its anchor', function (): void {
    MenuCustomItem::create([
        'surface' => SURFACE_VALUE, 'key' => MenuCustomItem::keyForSlug('help'), 'is_group' => false,
        'placement' => 'after', 'anchor_key' => 'audience.lists',
        'label' => ['en' => 'Help'], 'icon' => 'help',
        'url_kind' => 'internal', 'url_value' => '/rui/help', 'target' => 'self',
        'active_patterns' => ['rui/help*'], 'enabled' => true,
    ]);

    expect(itemKeys(applied(tree()), 'audience'))
        ->toBe(['audience.lists', 'acelle/menu::help', 'audience.segments']);
});

it('inserts a custom group, then an item anchored to it — phase 1 before phase 2', function (): void {
    MenuCustomItem::create([
        'surface' => SURFACE_VALUE, 'key' => MenuCustomItem::keyForSlug('extra'), 'is_group' => true,
        'placement' => 'after', 'anchor_key' => 'audience',
        'label' => ['en' => 'Extra'], 'enabled' => true,
    ]);

    // Created SECOND, so only groups-before-items ordering makes this resolve.
    MenuCustomItem::create([
        'surface' => SURFACE_VALUE, 'key' => MenuCustomItem::keyForSlug('extra_one'), 'is_group' => false,
        'placement' => 'append', 'anchor_key' => 'acelle/menu::extra',
        'label' => ['en' => 'One'], 'icon' => 'menu',
        'url_kind' => 'internal', 'url_value' => '/rui/one', 'target' => 'self',
        'active_patterns' => ['rui/one*'], 'enabled' => true,
    ]);

    $out = applied(tree());

    expect(groupKeys($out))->toBe(['audience', 'acelle/menu::extra', 'sending'])
        ->and(itemKeys($out, 'acelle/menu::extra'))->toBe(['acelle/menu::extra_one']);
});

it('marks a custom item whose anchor vanished and leaves the tree intact', function (): void {
    $row = MenuCustomItem::create([
        'surface' => SURFACE_VALUE, 'key' => MenuCustomItem::keyForSlug('help'), 'is_group' => false,
        'placement' => 'after', 'anchor_key' => 'audience.deleted_in_v5',
        'label' => ['en' => 'Help'], 'icon' => 'help',
        'url_kind' => 'internal', 'url_value' => '/rui/help', 'target' => 'self',
        'active_patterns' => ['rui/help*'], 'enabled' => true,
    ]);

    $out = applied(tree());

    expect(itemKeys($out, 'audience'))->toBe(['audience.lists', 'audience.segments']);

    $row->refresh();
    expect($row->anchor_missing_since)->not->toBeNull()
        ->and(NavFault::where('anchor_key', 'audience.deleted_in_v5')->exists())->toBeTrue();
});

it('refuses a custom row whose stored placement is outside the enum, without taking the menu down', function (): void {
    MenuCustomItem::create([
        'surface' => SURFACE_VALUE, 'key' => MenuCustomItem::keyForSlug('help'), 'is_group' => false,
        'placement' => 'sideways',   // only reachable by hand-editing the database
        'anchor_key' => 'audience.lists',
        'label' => ['en' => 'Help'], 'icon' => 'help',
        'url_kind' => 'internal', 'url_value' => '/rui/help', 'target' => 'self',
        'active_patterns' => ['rui/help*'], 'enabled' => true,
    ]);

    $out = applied(tree());

    expect(itemKeys($out, 'audience'))->toBe(['audience.lists', 'audience.segments'])
        ->and(NavFault::where('source', OverrideApplier::SLUG)->exists())->toBeTrue();
});

it('skips a disabled custom item entirely', function (): void {
    MenuCustomItem::create([
        'surface' => SURFACE_VALUE, 'key' => MenuCustomItem::keyForSlug('help'), 'is_group' => false,
        'placement' => 'after', 'anchor_key' => 'audience.lists',
        'label' => ['en' => 'Help'], 'icon' => 'help',
        'url_kind' => 'internal', 'url_value' => '/rui/help', 'target' => 'self',
        'active_patterns' => ['rui/help*'], 'enabled' => false,
    ]);

    expect(itemKeys(applied(tree()), 'audience'))
        ->toBe(['audience.lists', 'audience.segments']);
});

// ─────────────────────────────────────────────────────────────────────────────
// Moves — the row that used to take every other override down with it
// ─────────────────────────────────────────────────────────────────────────────

it('refuses a stored move of a BUILT-IN item and still applies every other override', function (): void {
    // Only reachable by hand-editing the database or from a row written before
    // the writer refused it. The platform ties a built-in item's key to its
    // section (NavTree::assertItemKeyShape), but NavTree::move() performs no
    // such check: it produces the moved tree and NavBuilder::assertWellFormed()
    // then rolls back this WHOLE contribution. One row must not do that.
    MenuOverride::create([
        'surface' => SURFACE_VALUE, 'key' => 'sending.blacklist', 'is_group' => false,
        'moved_to_group' => 'audience',
    ]);

    MenuOverride::create([
        'surface' => SURFACE_VALUE, 'key' => 'audience.lists', 'is_group' => false,
        'label_override' => ['en' => 'Address books'],
    ]);

    $out = applied(tree());

    // 1. the move did not happen, and the tree is otherwise exactly as declared
    expect(itemKeys($out, 'sending'))->toBe(['sending.blacklist'])
        ->and(itemKeys($out, 'audience'))->toBe(['audience.lists', 'audience.segments']);

    // 2. the UNRELATED rename still applied — the whole point of refusing the
    //    one row rather than letting core refuse the tree
    expect($out[0]['items'][0]['label_override'])->toBe(['en' => 'Address books']);

    // 3. and the refusal is durable and attributed, not silent
    $fault = NavFault::where('anchor_key', 'sending.blacklist')->first();
    expect($fault)->not->toBeNull()
        ->and($fault->source)->toBe(OverrideApplier::SLUG);
});

it('moves an item the admin created into another section', function (): void {
    MenuCustomItem::create([
        'surface' => SURFACE_VALUE, 'key' => MenuCustomItem::keyForSlug('help'), 'is_group' => false,
        'placement' => 'append', 'anchor_key' => 'audience',
        'label' => ['en' => 'Help'], 'icon' => 'help',
        'url_kind' => 'internal', 'url_value' => '/rui/help', 'target' => 'self',
        'active_patterns' => ['rui/help*'], 'enabled' => true,
    ]);

    MenuOverride::create([
        'surface' => SURFACE_VALUE, 'key' => MenuCustomItem::keyForSlug('help'), 'is_group' => false,
        'moved_to_group' => 'sending',
    ]);

    $out = applied(tree());

    // A plugin-shaped key carries no prefix rule: this is the one shape the
    // capability genuinely works for, and it must keep working.
    expect(itemKeys($out, 'sending'))->toBe(['sending.blacklist', 'acelle/menu::help'])
        ->and(NavFault::count())->toBe(0);
});

it('puts a custom SECTION at the very TOP when its placement is prepend', function (): void {
    // "A new section at the very top" — inexpressible until core grew
    // NavTree::prependGroup(). The form refused the combination, the writer
    // threw and this applier refused any stored row that carried it anyway.
    //
    // The anchor is '' for the same reason appendGroup()'s is: prependGroup()
    // takes no sibling. (Storing a non-empty one here is what the writer
    // refuses, and letting it FALL THROUGH to the writer's "attach to ''"
    // guard is a 500 this suite now pins from the other side — see
    // FormRequestTest.)
    MenuCustomItem::create([
        'surface' => SURFACE_VALUE, 'key' => MenuCustomItem::keyForSlug('top'), 'is_group' => true,
        'placement' => 'prepend', 'anchor_key' => '',
        'label' => ['en' => 'Top'], 'enabled' => true,
    ]);

    $out = applied(tree());

    expect(groupKeys($out))->toBe(['acelle/menu::top', 'audience', 'sending'])
        ->and(NavFault::count())->toBe(0);
});

it('still puts a custom SECTION at the very END when its placement is append', function (): void {
    // The mirror, asserted next to it so a change to either is visible against
    // the other.
    MenuCustomItem::create([
        'surface' => SURFACE_VALUE, 'key' => MenuCustomItem::keyForSlug('tail'), 'is_group' => true,
        'placement' => 'append', 'anchor_key' => '',
        'label' => ['en' => 'Tail'], 'enabled' => true,
    ]);

    expect(groupKeys(applied(tree())))->toBe(['audience', 'sending', 'acelle/menu::tail']);
});
