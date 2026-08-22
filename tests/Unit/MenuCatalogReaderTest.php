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
use Acelle\Menu\Support\LabelMap;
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

// ─────────────────────────────────────────────────────────────────────────────
// Wording — the tree must say what the sidebar says, in whatever language the
// admin is reading it in
// ─────────────────────────────────────────────────────────────────────────────

it('shows a shared rename in a language it does not name', function (): void {
    // THE DEFECT THIS CHANGE EXISTS FOR, from the read side. A rename typed into
    // the one visible box stores '*' and names no locale at all. A reader that
    // asked "is there an entry under this locale code" — which is what this one
    // used to ask — would answer "Lists" here while the customer's sidebar said
    // "Address books": the Manager disagreeing with the menu it manages.
    MenuOverride::create([
        'surface' => READER_SURFACE, 'key' => 'audience.lists', 'is_group' => false,
        'label_override' => [LabelMap::EVERY_LANGUAGE => 'Address books'],
    ]);

    $row = rowsByKey(reader()->view(readerSurface(), 'en'))['audience.lists'];

    expect($row->effectiveLabel)->toBe('Address books')
        // The built-in wording is still carried, because the "Originally: …"
        // line is what makes a rename read as a rename.
        ->and($row->declaredLabel)->toBe('Lists')
        ->and($row->renamed)->toBeTrue()
        ->and($row->rewordedHere())->toBeTrue();
});

it('lets a language of its own outrank the shared name', function (): void {
    // The disclosure's contract: a word typed for one language wins in that
    // language, and '*' covers every language nobody visited. Asserted through
    // a real build, so it is the platform's own resolution being checked and not
    // a copy of it living in this plugin.
    MenuOverride::create([
        'surface' => READER_SURFACE, 'key' => 'audience.lists', 'is_group' => false,
        'label_override' => [LabelMap::EVERY_LANGUAGE => 'Address books', 'en' => 'Mailing lists'],
    ]);

    expect(rowsByKey(reader()->view(readerSurface(), 'en'))['audience.lists']->effectiveLabel)
        ->toBe('Mailing lists');
});

it('does not caption a row "Originally" when the rename is in another language', function (): void {
    // Renamed in German, read in English. The BADGE stays — it is what points
    // the admin at their customisation while they read the tree in English —
    // but the row still says "Lists", so printing "Originally: Lists" under the
    // word "Lists" states a difference that is not there.
    MenuOverride::create([
        'surface' => READER_SURFACE, 'key' => 'audience.lists', 'is_group' => false,
        'label_override' => ['de' => 'Listen'],
    ]);

    $row = rowsByKey(reader()->view(readerSurface(), 'en'))['audience.lists'];

    expect($row->effectiveLabel)->toBe('Lists')
        ->and($row->renamed)->toBeTrue()
        ->and($row->rewordedHere())->toBeFalse();
});

it('does not caption an entry the admin CREATED as renamed from anything', function (): void {
    // A custom node carries its own wording against the plugin's fallback key,
    // so its declared label is "Untitled menu entry". Comparing the two strings
    // alone would caption every such row "Originally: Untitled menu entry" —
    // true, and meaningless. rewordedHere() is about the admin's OVERRIDE, and
    // this node has none.
    MenuCustomItem::create([
        'surface' => READER_SURFACE, 'key' => MenuCustomItem::keyForSlug('handbook'), 'is_group' => false,
        'placement' => 'append', 'anchor_key' => 'audience',
        'label' => [LabelMap::EVERY_LANGUAGE => 'Handbook'], 'icon' => 'menu',
        'url_kind' => 'internal', 'url_value' => '/rui/handbook', 'target' => 'self',
        'active_patterns' => ['rui/handbook*'], 'enabled' => true,
    ]);

    SurfaceNodes::flush();

    $row = rowsByKey(reader()->view(readerSurface(), 'en'))[MenuCustomItem::keyForSlug('handbook')];

    expect($row->effectiveLabel)->toBe('Handbook')
        ->and($row->renamed)->toBeFalse()
        ->and($row->rewordedHere())->toBeFalse();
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
        'label' => ['*' => 'Handbook'], 'icon' => 'menu',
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
        'label' => ['*' => 'Handbook'], 'icon' => 'menu',
        'url_kind' => 'internal', 'url_value' => '/rui/handbook', 'target' => 'self',
        'active_patterns' => ['rui/handbook*'], 'enabled' => true,
    ]);

    // The "Point it at…" select is built from liveKeys, and the writer behind it
    // accepts a custom key — so the rule in front of it must too.
    expect(reader()->view(readerSurface(), 'en')->liveKeys)
        ->toContain(MenuCustomItem::keyForSlug('handbook'));
});
