<?php

declare(strict_types=1);

/**
 * The WRITE side, against the real customer sidebar.
 *
 * OverrideApplierTest covers what a stored row does at render. This covers what
 * may become a stored row at all — the half where both shipped defects lived:
 * the writer stored a "move" for a built-in entry that core then refused at
 * render, rolling back every other override with it.
 *
 * The real surface, not a synthetic tree: the writer's guards ask SurfaceNodes,
 * which builds the actual menu, and a fake tree would prove the guards agree
 * with themselves rather than with the application.
 */

use Acelle\Menu\Dto\OrderEdit;
use Acelle\Menu\Dto\OverrideEdit;
use Acelle\Menu\Exceptions\InvalidEdit;
use Acelle\Menu\Models\MenuCustomItem;
use Acelle\Menu\Models\MenuOverride;
use Acelle\Menu\Services\MenuCatalogReader;
use Acelle\Menu\Services\OverrideWriter;
use Acelle\Menu\Support\PluginState;
use Acelle\Menu\Support\SurfaceNodes;
use App\Model\NavFault;
use App\Services\Nav\NavSurface;

uses(Tests\TestCase::class);

const WRITER_SURFACE = 'sidebar.customer';

function writerSurface(): NavSurface
{
    return NavSurface::from(WRITER_SURFACE);
}

function writer(): OverrideWriter
{
    $reader = new MenuCatalogReader();
    $reader->flush();

    return new OverrideWriter($reader);
}

/** @param array<string, mixed> $overrides */
function edit(array $overrides = []): OverrideEdit
{
    return new OverrideEdit(
        surface: writerSurface(),
        key: $overrides['key'] ?? 'audience.lists',
        isGroup: $overrides['isGroup'] ?? false,
        // The TRI-STATE's neutral value, and the right default for a helper
        // that most cases use to test something other than visibility. `false`
        // would be an active "always show" instruction and would keep every row
        // alive, because isInert() correctly refuses to call it nothing.
        hidden: $overrides['hidden'] ?? null,
        labels: $overrides['labels'] ?? null,
        movedToGroup: $overrides['movedToGroup'] ?? null,
        icon: $overrides['icon'] ?? null,
        active: $overrides['active'] ?? null,
    );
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
// Moving — the capability that was offered for every built-in entry and worked
// for none of them
// ─────────────────────────────────────────────────────────────────────────────

it('refuses to move a BUILT-IN entry into another section, and stores nothing', function (): void {
    $write = fn (): ?MenuOverride => writer()->apply(
        edit(['key' => 'audience.lists', 'movedToGroup' => 'campaigns']),
        1,
    );

    expect($write)->toThrow(InvalidEdit::class);

    // Refused BEFORE it stored: the whole point is that the row never exists,
    // because a stored one disables every other override on the next render.
    expect(MenuOverride::count())->toBe(0);
});

it('allows an entry the admin created to change section', function (): void {
    MenuCustomItem::create([
        'surface' => WRITER_SURFACE, 'key' => MenuCustomItem::keyForSlug('handbook'), 'is_group' => false,
        'placement' => 'append', 'anchor_key' => 'audience',
        'label' => ['*' => 'Handbook'], 'icon' => 'menu',
        'url_kind' => 'internal', 'url_value' => '/rui/handbook', 'target' => 'self',
        'active_patterns' => ['rui/handbook*'], 'enabled' => true,
    ]);

    SurfaceNodes::flush();

    $row = writer()->apply(
        edit(['key' => MenuCustomItem::keyForSlug('handbook'), 'movedToGroup' => 'campaigns']),
        1,
    );

    // A plugin-shaped key carries no prefix rule, so core can and does move it.
    expect($row)->not->toBeNull()
        ->and($row->moved_to_group)->toBe('campaigns');
});

it('refuses to move a SECTION, which has no parent', function (): void {
    $write = fn (): ?MenuOverride => writer()->apply(
        edit(['key' => 'audience', 'isGroup' => true, 'movedToGroup' => 'campaigns']),
        1,
    );

    expect($write)->toThrow(InvalidEdit::class);
});

// ─────────────────────────────────────────────────────────────────────────────
// Reset, and the "an untouched entry stores nothing" promise
// ─────────────────────────────────────────────────────────────────────────────

it('DELETES the row on reset rather than leaving a neutral one behind', function (): void {
    writer()->apply(edit(['key' => 'audience.lists', 'hidden' => true]), 1);

    expect(MenuOverride::count())->toBe(1);

    writer()->reset(writerSurface(), 'audience.lists');

    expect(MenuOverride::count())->toBe(0);
});

it('deletes the row when an edit leaves nothing behind', function (): void {
    writer()->apply(edit(['key' => 'audience.lists', 'hidden' => true]), 1);

    // Going back to "no opinion" on an otherwise untouched entry must not leave
    // an all-neutral row: isInert() decides that, and it read the wrong `hidden`
    // for a while.
    writer()->apply(edit(['key' => 'audience.lists', 'hidden' => null]), 1);

    expect(MenuOverride::count())->toBe(0);
});

it('KEEPS the row for an explicit "always show", which is an instruction and not a default', function (): void {
    // The state that only became storable once hide() tombstoned. A contributor
    // hides this node on every render, so deleting the row as "inert" would let
    // the node go back to hidden the moment the admin saved any other field —
    // the exact silent loss the tri-state exists to prevent.
    writer()->apply(edit(['key' => 'audience.lists', 'hidden' => false]), 1);

    $row = MenuOverride::first();

    expect($row)->not->toBeNull()
        ->and($row->is_hidden)->toBeFalse()
        ->and($row->isInert())->toBeFalse();
});

it('keeps the row when the edit still stores something', function (): void {
    writer()->apply(edit(['key' => 'audience.lists', 'hidden' => true, 'labels' => ['en' => 'Address books']]), 1);
    writer()->apply(edit(['key' => 'audience.lists', 'hidden' => false, 'labels' => ['en' => 'Address books']]), 1);

    $row = MenuOverride::first();

    expect($row)->not->toBeNull()
        ->and($row->is_hidden)->toBeFalse()
        ->and($row->label_override)->toBe(['en' => 'Address books']);
});

// ─────────────────────────────────────────────────────────────────────────────
// Ordering
// ─────────────────────────────────────────────────────────────────────────────

it('clears a stored position for a key the new order does not list', function (): void {
    $reader = new MenuCatalogReader();
    $writer = new OverrideWriter($reader);

    $scope = $reader->scopeKeys(writerSurface(), 'audience', 'en');

    expect(count($scope))->toBeGreaterThan(1);

    $writer->reorder(new OrderEdit(writerSurface(), 'audience', array_values($scope)), 1);

    $positioned = MenuOverride::whereNotNull('position')->count();
    expect($positioned)->toBe(count($scope));

    // The same scope, minus its last member: that key's stored position must go,
    // or it would keep asserting an order nobody asked for any more. It is also
    // otherwise inert, so the row goes with it.
    $shorter = array_slice($scope, 0, -1);
    $dropped = $scope[count($scope) - 1];

    $reader->flush();
    $writer->reorder(new OrderEdit(writerSurface(), 'audience', $shorter), 1);

    expect(MenuOverride::where('key', $dropped)->exists())->toBeFalse()
        ->and(MenuOverride::whereNotNull('position')->count())->toBe(count($shorter));
});

it('refuses an order that names one key twice', function (): void {
    $write = fn (): int => writer()->reorder(
        new OrderEdit(writerSurface(), 'audience', ['audience.lists', 'audience.lists']),
        1,
    );

    expect($write)->toThrow(InvalidEdit::class);
});

it('saves the sections and a section\'s entries together, in one call', function (): void {
    $reader   = new MenuCatalogReader();
    $sections = array_reverse($reader->scopeKeys(writerSurface(), null, 'en'));
    $entries  = array_reverse($reader->scopeKeys(writerSurface(), 'audience', 'en'));

    writer()->reorderMany([
        new OrderEdit(writerSurface(), null, $sections),
        new OrderEdit(writerSurface(), 'audience', $entries),
    ], 1);

    $positionOf = fn (string $key): ?int => MenuOverride::where('key', $key)->value('position');

    expect($positionOf($sections[0]))->toBe(0)
        ->and($positionOf($entries[0]))->toBe(0)
        ->and(MenuOverride::whereNotNull('position')->count())->toBe(count($sections) + count($entries));
});

it('writes nothing when one of the scopes is refused — all or nothing', function (): void {
    $reader   = new MenuCatalogReader();
    $sections = array_reverse($reader->scopeKeys(writerSurface(), null, 'en'));

    $save = fn (): int => writer()->reorderMany([
        new OrderEdit(writerSurface(), null, $sections),
        new OrderEdit(writerSurface(), 'audience', ['audience.lists', 'audience.lists']),
    ], 1);

    // The sections were written first, then the second scope threw: the
    // transaction takes the sections back with it.
    expect($save)->toThrow(InvalidEdit::class)
        ->and(MenuOverride::whereNotNull('position')->count())->toBe(0);
});

// ─────────────────────────────────────────────────────────────────────────────
// Row lookup across a rename
// ─────────────────────────────────────────────────────────────────────────────

it('edits the EXISTING row rather than creating a second one', function (): void {
    writer()->apply(edit(['key' => 'audience.lists', 'hidden' => true]), 1);
    writer()->apply(edit(['key' => 'audience.lists', 'hidden' => true, 'icon' => 'menu']), 1);

    // Two rows resolving to one node is the state the applier has to refuse and
    // put on the attention panel; the writer must not create it.
    expect(MenuOverride::where('key', 'audience.lists')->count())->toBe(1);
});
