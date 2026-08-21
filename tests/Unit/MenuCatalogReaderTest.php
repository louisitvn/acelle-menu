<?php

declare(strict_types=1);

/**
 * The READ side — what the Manager page draws.
 *
 * The defect this file exists for: the page 500ed on precisely the corrupt row
 * its own applier is built to survive, so the only screen that can repair the
 * row was unreachable while it existed. Everything here runs against the real
 * customer sidebar, because the reader draws its rows from a real catalog build
 * — ONE, since W1.1; it used to weave two.
 */

use Acelle\Menu\Dto\AttentionKind;
use Acelle\Menu\Models\MenuCustomItem;
use Acelle\Menu\Models\MenuOverride;
use Acelle\Menu\Nav\OverrideApplier;
use Acelle\Menu\Services\MenuCatalogReader;
use Acelle\Menu\Support\PluginState;
use Acelle\Menu\Support\SurfaceNodes;
use App\Model\NavFault;
use App\Library\Facades\Hook;
use App\Services\Nav\NavPriority;
use App\Services\Nav\NavSurface;
use App\Services\Nav\NavTree;

uses(Tests\TestCase::class);

const READER_SURFACE = 'sidebar.customer';

function readerSurface(): NavSurface
{
    return NavSurface::from(READER_SURFACE);
}

function reader(): MenuCatalogReader
{
    $reader = new MenuCatalogReader();
    $reader->flush();

    return $reader;
}

/** @return array<string, \Acelle\Menu\Dto\ManagerRow> */
function rowsByKey(\Acelle\Menu\Dto\ManagerView $view): array
{
    $out = [];

    foreach ($view->rows as $row) {
        $out[$row->key] = $row;
    }

    return $out;
}

beforeEach(function (): void {
    MenuOverride::query()->delete();
    MenuCustomItem::query()->delete();
    NavFault::query()->delete();

    PluginState::flush();
    SurfaceNodes::flush();

    expect(PluginState::isActive())
        ->toBeTrue('acelle/menu must be ACTIVE to run its own suite.');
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
// A corrupt stored row must not kill the page that repairs it
// ─────────────────────────────────────────────────────────────────────────────

it('does not throw on a label override holding an array instead of text', function (): void {
    // The exact shape a hand-edited row (or one from an older release) can
    // hold. OverrideApplier::labelMap() refuses it loudly on every render; the
    // reader used to return it straight out of a ?string method and TypeError.
    MenuOverride::create([
        'surface' => READER_SURFACE, 'key' => 'audience.lists', 'is_group' => false,
        'label_override' => ['en' => ['nested' => 'oops']],
    ]);

    $view = reader()->view(readerSurface(), 'en');

    $rows = rowsByKey($view);

    expect($rows)->toHaveKey('audience.lists')
        // Falls through to the declared wording rather than to a half-rendered
        // row — and says so on the panel, which is the next assertion.
        ->and($rows['audience.lists']->effectiveLabel)->toBeString();
});

it('lists a corrupt stored row on the attention panel with a live key to act on', function (): void {
    $row = MenuOverride::create([
        'surface' => READER_SURFACE, 'key' => 'audience.lists', 'is_group' => false,
        'label_override' => ['en' => ['nested' => 'oops']],
    ]);

    $view = reader()->view(readerSurface(), 'en');

    $corrupt = array_values(array_filter(
        $view->attention,
        static fn ($a): bool => $a->kind === AttentionKind::CorruptOverride,
    ));

    expect($corrupt)->toHaveCount(1)
        ->and($corrupt[0]->overrideId)->toBe((int) $row->id)
        // Non-null currentKey is what lets the panel offer Edit as well as
        // Delete: the ENTRY is fine, only the stored row is not.
        ->and($corrupt[0]->currentKey)->toBe('audience.lists')
        ->and($corrupt[0]->reason)->toBeString();
});

it('names an empty highlight-pattern list as corrupt', function (): void {
    MenuOverride::create([
        'surface' => READER_SURFACE, 'key' => 'audience.lists', 'is_group' => false,
        'active_override' => [],
    ]);

    $kinds = array_map(
        static fn ($a): AttentionKind => $a->kind,
        reader()->view(readerSurface(), 'en')->attention,
    );

    expect($kinds)->toContain(AttentionKind::CorruptOverride);
});

it('names a stored move of a built-in entry as corrupt', function (): void {
    MenuOverride::create([
        'surface' => READER_SURFACE, 'key' => 'audience.lists', 'is_group' => false,
        'moved_to_group' => 'campaigns',
    ]);

    $kinds = array_map(
        static fn ($a): AttentionKind => $a->kind,
        reader()->view(readerSurface(), 'en')->attention,
    );

    expect($kinds)->toContain(AttentionKind::CorruptOverride);
});

it('leaves a healthy install with nothing on the attention panel', function (): void {
    MenuOverride::create([
        'surface' => READER_SURFACE, 'key' => 'audience.lists', 'is_group' => false,
        'label_override' => ['en' => 'Address books'],
    ]);

    expect(reader()->view(readerSurface(), 'en')->attention)->toBe([]);
});

// ─────────────────────────────────────────────────────────────────────────────
// Hidden nodes — one read, and the hider is NAMED
// ─────────────────────────────────────────────────────────────────────────────

it('still lists an entry the admin hid, attributed to this plugin and reversible', function (): void {
    MenuOverride::create([
        'surface' => READER_SURFACE, 'key' => 'audience.lists', 'is_group' => false,
        'is_hidden' => true,
    ]);

    $rows = rowsByKey(reader()->view(readerSurface(), 'en'));

    expect($rows)->toHaveKey('audience.lists')
        // Attribution comes off CatalogRow.hidden_by — the tombstone the applier
        // wrote — and no longer from "present in one tree and absent from
        // another", which is what the deleted second catalog read was for.
        ->and($rows['audience.lists']->hiddenBy)->toBe([OverrideApplier::SLUG])
        ->and($rows['audience.lists']->hiddenByAdmin())->toBeTrue()
        ->and($rows['audience.lists']->hiddenByOthers())->toBe([])
        ->and($rows['audience.lists']->unhideable())->toBeTrue();
});

it('reads the hider off the TOMBSTONE, not off the stored row', function (): void {
    // A contributor that is NOT the stored-override path hides the node: a plain
    // Hook::modify at PLUGIN priority, exactly as an installed plugin registers.
    // There is deliberately NO MenuOverride row, so a `hiddenBy` that arrives
    // here can only have come from CatalogRow.hidden_by — which is the point.
    // Before W1.1 this row did not reach the Manager at all: hide() DELETED the
    // node, the reader inferred "hidden by somebody" from its absence in one of
    // TWO catalog reads, and it could name nobody.
    //
    // The name itself is 'acelle/menu' rather than a foreign slug, and that is
    // NavSource being right rather than the test being wrong: it attributes a
    // closure by the file that defines it, and this file lives inside the
    // plugin's own directory. A genuinely foreign name cannot be produced from
    // in here at all — nesting asContributor('acelle/messenger') inside the
    // callback would make NavBuilder::assertNoForgedTombstones() refuse the
    // whole contribution, which is that guard doing its job. Two contributors
    // with two real slugs are covered at the tree level in OverrideApplierTest.
    Hook::modify(
        readerSurface()->hook(),
        static fn (array $groups): array => NavTree::hide($groups, 'audience.lists'),
        NavPriority::PLUGIN,
    );

    $rows = rowsByKey(reader()->view(readerSurface(), 'en'));

    expect(MenuOverride::count())->toBe(0)
        ->and($rows)->toHaveKey('audience.lists')
        ->and($rows['audience.lists']->hiddenBy)->toHaveCount(1)
        ->and($rows['audience.lists']->hidden())->toBeTrue()
        // AND REVERSIBLE — the half of design §8.4 point 6 the old API could not
        // give the admin at all.
        ->and($rows['audience.lists']->unhideable())->toBeTrue();
});

it('splits its hiders into "the admin" and "everyone else", by name', function (): void {
    // The amber chip's exact data, as a pure unit: the reader hands hidden_by
    // through verbatim (above), and THIS is the rule the badge and the edit form
    // both read. Asserted here rather than through a build because a foreign
    // slug is not producible from inside this plugin's own directory.
    $row = static fn (array $hiddenBy): Acelle\Menu\Dto\ManagerRow => new Acelle\Menu\Dto\ManagerRow(
        isGroup: false, key: 'audience.lists', parentKey: 'audience', groupKey: 'audience',
        labelKey: 'refactor/nav.audience.lists', declaredLabel: 'Lists', effectiveLabel: 'Lists',
        icon: 'menu', gateSentence: null, active: ['rui/lists*'], source: 'core',
        editableActive: false, hiddenBy: $hiddenBy, renamed: false, moved: false,
        isCustom: false, deprecatedKey: false, overrideId: null, customItemId: null,
    );

    $mine    = $row([OverrideApplier::SLUG]);
    $theirs  = $row(['acelle/messenger']);
    $both    = $row(['acelle/messenger', OverrideApplier::SLUG]);
    $nobody  = $row([]);

    expect($mine->hiddenByAdmin())->toBeTrue()
        ->and($mine->hiddenByOthers())->toBe([])
        ->and($theirs->hiddenByAdmin())->toBeFalse()
        ->and($theirs->hiddenByOthers())->toBe(['acelle/messenger'])
        // Two plugins hiding one node is legitimate and BOTH keep their name —
        // the grey badge and one amber chip, not a choice between them.
        ->and($both->hiddenByAdmin())->toBeTrue()
        ->and($both->hiddenByOthers())->toBe(['acelle/messenger'])
        // unhideable() is TRUE for a hide this plugin did not make: it runs at
        // ADMIN_OVERRIDE, last, so its unhide() is the final word.
        ->and($theirs->unhideable())->toBeTrue()
        ->and($nobody->hidden())->toBeFalse()
        ->and($nobody->unhideable())->toBeFalse();
});

it('lets the admin OVERRULE another contributor\'s hide, because it runs last', function (): void {
    Hook::modify(
        readerSurface()->hook(),
        static fn (array $groups): array => NavTree::hide($groups, 'audience.lists'),
        NavPriority::PLUGIN,
    );

    // false = "always show", the tri-state's third value.
    MenuOverride::create([
        'surface' => READER_SURFACE, 'key' => 'audience.lists', 'is_group' => false,
        'is_hidden' => false,
    ]);

    $rows = rowsByKey(reader()->view(readerSurface(), 'en'));

    expect($rows['audience.lists']->hiddenBy)->toBe([])
        ->and($rows['audience.lists']->hidden())->toBeFalse();
});

it('lists an entry the admin created, and marks it as theirs', function (): void {
    MenuCustomItem::create([
        'surface' => READER_SURFACE, 'key' => MenuCustomItem::keyForSlug('handbook'), 'is_group' => false,
        'placement' => 'append', 'anchor_key' => 'audience',
        'label' => ['en' => 'Handbook'], 'icon' => 'menu',
        'url_kind' => 'internal', 'url_value' => '/rui/handbook', 'target' => 'self',
        'active_patterns' => ['rui/handbook*'], 'enabled' => true,
    ]);

    $rows = rowsByKey(reader()->view(readerSurface(), 'en'));

    $key = MenuCustomItem::keyForSlug('handbook');

    expect($rows)->toHaveKey($key)
        ->and($rows[$key]->isCustom)->toBeTrue()
        ->and($rows[$key]->effectiveLabel)->toBe('Handbook')
        // Its highlight patterns ARE editable — the read-only rule is about
        // built-in entries, and getting this backwards would freeze the field on
        // an entry the admin owns outright.
        ->and($rows[$key]->editableActive)->toBeTrue();
});

it('offers an entry the admin created as a migration target', function (): void {
    MenuCustomItem::create([
        'surface' => READER_SURFACE, 'key' => MenuCustomItem::keyForSlug('handbook'), 'is_group' => false,
        'placement' => 'append', 'anchor_key' => 'audience',
        'label' => ['en' => 'Handbook'], 'icon' => 'menu',
        'url_kind' => 'internal', 'url_value' => '/rui/handbook', 'target' => 'self',
        'active_patterns' => ['rui/handbook*'], 'enabled' => true,
    ]);

    // The "Point it at…" select is built from liveKeys, and the writer behind it
    // accepts a custom key — so the rule in front of it must too.
    expect(reader()->view(readerSurface(), 'en')->liveKeys)
        ->toContain(MenuCustomItem::keyForSlug('handbook'));
});
