<?php

declare(strict_types=1);

/**
 * The '*' convention, as a pure unit.
 *
 * LabelMap owns the reserved key and the two derived answers a FORM needs; it
 * deliberately owns no copy of the resolution order, which lives in
 * NavRenderer::label() and NavCatalog::preview() where the menu actually
 * renders. What is asserted here is therefore the convention and the form
 * behaviour, not the rendering.
 */

use Acelle\Menu\Support\LabelMap;

uses(Tests\TestCase::class);

// ─────────────────────────────────────────────────────────────────────────────
// shared() — reading the one reserved key out of a column that may hold anything
// ─────────────────────────────────────────────────────────────────────────────

it('reads the shared name out of the map', function (): void {
    expect(LabelMap::shared([LabelMap::EVERY_LANGUAGE => 'Address books']))->toBe('Address books');
});

it('answers null when the admin only ever named specific languages', function (): void {
    // A real, ordinary state — the disclosure used on its own — and NOT a
    // corrupt one. The node keeps its built-in wording everywhere else.
    expect(LabelMap::shared(['de' => 'Listen']))->toBeNull();
});

it('answers null for a node nobody renamed', function (): void {
    expect(LabelMap::shared(null))->toBeNull();
});

it('does not coerce a corrupt shared entry into a string', function (): void {
    // `label_override` is an Eloquent `array` cast over a JSON column, so a
    // hand-edited row can hold anything. Answering null lets the admin reach the
    // attention panel that offers to delete it; casting would print `Array` on
    // the very page that repairs it.
    expect(LabelMap::shared([LabelMap::EVERY_LANGUAGE => ['nested' => 'oops']]))->toBeNull()
        ->and(LabelMap::shared([LabelMap::EVERY_LANGUAGE => '']))->toBeNull();
});

// ─────────────────────────────────────────────────────────────────────────────
// inheritedFrom() — the grey text in a language box, which is a promise
// ─────────────────────────────────────────────────────────────────────────────

it('shows a blank language the shared name it will inherit', function (): void {
    expect(LabelMap::inheritedFrom('Address books', 'Lists'))->toBe('Address books');
});

it('shows the built-in wording when there is no shared name', function (): void {
    expect(LabelMap::inheritedFrom(null, 'Lists'))->toBe('Lists')
        // A shared box the admin has emptied is the same answer as one they
        // never filled: '' is not a name of zero characters.
        ->and(LabelMap::inheritedFrom('', 'Lists'))->toBe('Lists');
});

it('shows nothing for a section that declares no wording at all', function (): void {
    // home and api carry no label_key. A real declared state, not a value that
    // failed to arrive.
    expect(LabelMap::inheritedFrom(null, null))->toBeNull();
});

// ─────────────────────────────────────────────────────────────────────────────
// box() — a refused save must not be silently undone
// ─────────────────────────────────────────────────────────────────────────────

it('prefers what the admin just submitted over what is stored', function (): void {
    expect(LabelMap::box('Typed but refused', 'Stored'))->toBe('Typed but refused');
});

it('keeps a box the admin deliberately emptied empty', function (): void {
    // THE ONE THAT MATTERS. '' is a submitted value, not a missing one:
    // refilling it from the stored row would silently undo the clearing they
    // just asked for, and they would save the old name back without noticing.
    expect(LabelMap::box('', 'Stored'))->toBe('');
});

it('falls back to the stored value when there was no refused save', function (): void {
    expect(LabelMap::box(null, 'Stored'))->toBe('Stored')
        ->and(LabelMap::box(null, null))->toBe('');
});

it('shows an empty box rather than crashing on a corrupt stored value', function (): void {
    expect(LabelMap::box(null, ['nested' => 'oops']))->toBe('')
        // Old input can be malformed too — `labels[en][x]=y` is postable, and
        // the `labels.*` string rule reports it; this must not be what reports
        // it, by dying.
        ->and(LabelMap::box(['x' => 'y'], 'Stored'))->toBe('');
});

// ─────────────────────────────────────────────────────────────────────────────
// The reserved key must mean one thing
// ─────────────────────────────────────────────────────────────────────────────

it('carries on when no language collides with the reserved key', function (): void {
    // Which is every real installation: a language code is letters, digits, '-'
    // and '_'.
    LabelMap::assertReservedKeyIsNotALanguage(['en', 'de', 'cs']);

    expect(true)->toBeTrue();
});

it('refuses to carry on if a language is actually called "*"', function (): void {
    // Then the shared box and that language's box post to one key and one of
    // them silently wins — the admin's German applied everywhere, or their
    // "everywhere" applied to German alone. There is no sensible way to pick, so
    // this refuses instead of picking.
    expect(static fn (): mixed => LabelMap::assertReservedKeyIsNotALanguage(['en', LabelMap::EVERY_LANGUAGE]))
        ->toThrow(RuntimeException::class);
});
