<?php

declare(strict_types=1);

/**
 * The FORM REQUESTS — the layer both shipped blockers lived in.
 *
 * Every request is driven the way HTTP drives it: real input, a real bound
 * route, authorize() included, then validateResolved(). Testing rules() by
 * reading the array back would have missed both defects, because both were
 * about which ORACLE a rule asked and which FIELD NAME a form posted.
 */

use Acelle\Menu\Dto\CustomItemDraft;
use Acelle\Menu\Models\MenuCustomItem;
use Acelle\Menu\Nav\Placement;
use Acelle\Menu\Models\MenuOverride;
use Acelle\Menu\Requests\BatchOrderRequest;
use Acelle\Menu\Requests\StoreCustomItemRequest;
use Acelle\Menu\Requests\UpdateNodeRequest;
use Acelle\Menu\Support\LabelMap;
use Acelle\Menu\Support\PluginState;
use Acelle\Menu\Support\SurfaceNodes;
use App\Model\NavFault;
use App\Model\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Routing\Route;
use Illuminate\Validation\ValidationException;

uses(Tests\TestCase::class);

/**
 * The language every label field on these forms is filled in for.
 *
 * Made here rather than assumed: the test database carries no `languages` row
 * at all, and this plugin refuses a label in a language the installation does
 * not have enabled — correctly, so the fixture provides one instead of the
 * rules being loosened to accommodate an empty table.
 */
function testLocale(): string
{
    static $code = null;

    if ($code === null) {
        $language = \App\Model\Language::where('code', 'en')->first();

        if ($language === null) {
            $language = new \App\Model\Language([
                'name'   => 'English',
                'code'   => 'en',
                'status' => \App\Model\Language::STATUS_ACTIVE,
            ]);
            $language->uid        = (string) \Illuminate\Support\Str::uuid();
            $language->is_default = true;
            $language->save();
        }

        $code = (string) $language->code;
    }

    return $code;
}

/**
 * An administrator, made here rather than found: the test database carries
 * customers and no admin, and AdminRequest::authorize() asks for one.
 */
function adminUser(): User
{
    static $admin = null;

    if ($admin === null) {
        // AdminFactory hard-codes admin_group_id = 1, and the test database has
        // no admin group at all. Made, not assumed.
        $group = \App\Model\AdminGroup::find(1);

        if ($group === null) {
            $group = new \App\Model\AdminGroup(['name' => 'Menu Manager test administrators']);
            $group->id = 1;
            $group->save();
        }

        $admin = \App\Model\Admin::factory()->create()->user;
    }

    return $admin;
}

const REQUEST_SURFACE = 'sidebar.customer';

/**
 * Resolve $class the way the framework does, and run its validation.
 *
 * @template T of FormRequest
 *
 * @param  class-string<T>      $class
 * @param  array<string, mixed> $input
 * @return T
 * @throws ValidationException  exactly what the controller would never see
 */
function resolveRequest(string $class, array $input): FormRequest
{
    /** @var T $request */
    $request = $class::create('/plugins/acelle/menu/x/' . REQUEST_SURFACE, 'POST', $input);

    $request->setContainer(app())
        ->setRedirector(app(\Illuminate\Routing\Redirector::class));

    // authorize() asks the signed-in user; the `auth` + `backend` middleware
    // provide one in production. Exercised rather than skipped, so a request
    // whose authorize() is wrong fails this file too.
    $request->setUserResolver(static fn (): User => adminUser());

    $route = new Route('POST', 'plugins/acelle/menu/x/{surface}', []);
    $route->bind($request);
    $route->setParameter('surface', REQUEST_SURFACE);

    $request->setRouteResolver(static fn (): Route => $route);

    $request->validateResolved();

    return $request;
}

beforeEach(function (): void {
    MenuOverride::query()->delete();
    MenuCustomItem::query()->delete();
    NavFault::query()->delete();

    PluginState::flush();
    SurfaceNodes::flush();

    testLocale();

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
// UpdateNodeRequest — which nodes may be edited at all
// ─────────────────────────────────────────────────────────────────────────────

it('accepts an edit to a built-in entry', function (): void {
    $request = resolveRequest(UpdateNodeRequest::class, [
        'key'        => 'audience.lists',
        'visibility' => 'hidden',
    ]);

    expect($request->toDto()->key)->toBe('audience.lists')
        ->and($request->toDto()->hidden)->toBeTrue();
});

it('maps the three visibility choices onto the tri-state, and nothing else onto it', function (): void {
    $dto = static fn (?string $choice): ?bool => resolveRequest(
        UpdateNodeRequest::class,
        $choice === null ? ['key' => 'audience.lists'] : ['key' => 'audience.lists', 'visibility' => $choice],
    )->toDto()->hidden;

    // The middle value is a REAL instruction, not the absence of one, which is
    // why the field is a three-way select and not a checkbox: `shown` has to
    // survive being stored, or the admin's override of a plugin's hide would be
    // erased by the next save of any other field on the form.
    expect($dto('inherit'))->toBeNull()
        ->and($dto('hidden'))->toBeTrue()
        ->and($dto('shown'))->toBeFalse()
        // A form that never rendered the field states no opinion.
        ->and($dto(null))->toBeNull();
});

it('refuses a visibility value outside the three', function (): void {
    // Enumerated by Rule::in, so an unknown value is a validation error the
    // admin sees rather than an UnhandledMatchError from toDto() — or, worse, a
    // silent fall-through to "inherit" that discards what they chose.
    expect(static fn (): mixed => resolveRequest(UpdateNodeRequest::class, [
        'key'        => 'audience.lists',
        'visibility' => 'maybe',
    ]))->toThrow(Illuminate\Validation\ValidationException::class);
});

it('accepts an edit to an entry the ADMIN created', function (): void {
    // The blocker: the key rule asked the BASELINE, which is read with this
    // plugin's applier suspended and therefore cannot contain this plugin's own
    // entries. Every custom row had an Edit button that opened a form which
    // could never save, refusing with "The menu declares no entry called …"
    // about an entry the page had just drawn.
    MenuCustomItem::create([
        'surface' => REQUEST_SURFACE, 'key' => MenuCustomItem::keyForSlug('handbook'), 'is_group' => false,
        'placement' => 'append', 'anchor_key' => 'audience',
        'label' => ['*' => 'Handbook'], 'icon' => 'menu',
        'url_kind' => 'internal', 'url_value' => '/rui/handbook', 'target' => 'self',
        'active_patterns' => ['rui/handbook*'], 'enabled' => true,
    ]);

    SurfaceNodes::flush();

    $request = resolveRequest(UpdateNodeRequest::class, [
        'key'    => MenuCustomItem::keyForSlug('handbook'),
        'labels' => [testLocale() => 'Staff handbook'],
    ]);

    $dto = $request->toDto();

    expect($dto->key)->toBe(MenuCustomItem::keyForSlug('handbook'))
        ->and($dto->isGroup)->toBeFalse()
        ->and($dto->labels)->toBe([testLocale() => 'Staff handbook']);
});

it('knows a SECTION the admin created is a section', function (): void {
    MenuCustomItem::create([
        'surface' => REQUEST_SURFACE, 'key' => MenuCustomItem::keyForSlug('extra'), 'is_group' => true,
        'placement' => 'append', 'anchor_key' => '',
        'label' => ['*' => 'Extra'], 'enabled' => true,
    ]);

    SurfaceNodes::flush();

    // isGroup() read the baseline too, so relaxing the key rule alone would have
    // turned the refusal into a LogicException — or worse, sent a section down
    // the item path.
    expect(resolveRequest(UpdateNodeRequest::class, [
        'key'    => MenuCustomItem::keyForSlug('extra'),
        'labels' => [testLocale() => 'Extras'],
    ])->toDto()->isGroup)->toBeTrue();
});

// ─────────────────────────────────────────────────────────────────────────────
// Wording — ONE box that means every language, and a disclosure for the rest
//
// The form these replace rendered a box per installed language with nothing
// meaning "all of them", so which language an admin had renamed was an accident
// of which box they filled: a test filled the alphabetically first one (Czech),
// believed it had renamed the menu, and the English sidebar was unchanged.
// ─────────────────────────────────────────────────────────────────────────────

it('stores the shared box under the key that means every language', function (): void {
    $dto = resolveRequest(UpdateNodeRequest::class, [
        'key'    => 'audience.lists',
        'labels' => [LabelMap::EVERY_LANGUAGE => 'Address books'],
    ])->toDto();

    // Not promoted to `en`, and not expanded into one entry per installed
    // language: '*' stays '*' so "the admin means this everywhere" remains
    // distinguishable from "the admin means this in English", which they can
    // still say through the disclosure.
    expect($dto->labels)->toBe([LabelMap::EVERY_LANGUAGE => 'Address books']);
});

it('keeps the shared name and a language of its own side by side', function (): void {
    $dto = resolveRequest(UpdateNodeRequest::class, [
        'key'    => 'audience.lists',
        'labels' => [
            LabelMap::EVERY_LANGUAGE => 'Address books',
            testLocale()             => 'Lists, renamed',
        ],
    ])->toDto();

    expect($dto->labels)->toBe([
        LabelMap::EVERY_LANGUAGE => 'Address books',
        testLocale()             => 'Lists, renamed',
    ]);
});

it('does not check the shared key against the enabled languages', function (): void {
    // '*' is not a locale and no installation has one. Checking it as though it
    // were would refuse every save the new form makes, with "This installation
    // has no language "*" enabled" — about a box labelled "used in every
    // language".
    expect(resolveRequest(UpdateNodeRequest::class, [
        'key'    => 'audience.lists',
        'labels' => [LabelMap::EVERY_LANGUAGE => 'Address books'],
    ])->toDto()->labels)->toHaveKey(LabelMap::EVERY_LANGUAGE);
});

it('still refuses a language this installation does not have', function (): void {
    // The '*' exemption is exactly one key wide. Everything else in the map is
    // still a locale and is still checked, so a hand-posted `labels[xx]` is
    // refused as it always was.
    expect(static fn (): mixed => resolveRequest(UpdateNodeRequest::class, [
        'key'    => 'audience.lists',
        'labels' => ['zz_NOT_A_LANGUAGE' => 'Nope'],
    ]))->toThrow(ValidationException::class);
});

it('leaves a node renamed in one language only renamed in that language', function (): void {
    // The disclosure's whole purpose: an admin who genuinely wants a different
    // word in one language can still say so, and it must NOT become a shared
    // rename on the way through.
    $dto = resolveRequest(UpdateNodeRequest::class, [
        'key'    => 'audience.lists',
        'labels' => [testLocale() => 'Address books'],
    ])->toDto();

    expect($dto->labels)->toBe([testLocale() => 'Address books'])
        ->and($dto->labels)->not->toHaveKey(LabelMap::EVERY_LANGUAGE);
});

it('treats every box blank as "renamed nowhere", shared box included', function (): void {
    // null, never []: an override that renames in no language is
    // indistinguishable from one that renames in every language, and both the
    // writer and NavTree::relabelLiteral() refuse the empty map for that reason.
    $dto = resolveRequest(UpdateNodeRequest::class, [
        'key'    => 'audience.lists',
        'labels' => [LabelMap::EVERY_LANGUAGE => '  ', testLocale() => ''],
    ])->toDto();

    expect($dto->labels)->toBeNull();
});

it('refuses an edit to a key nothing declares', function (): void {
    $call = fn (): FormRequest => resolveRequest(UpdateNodeRequest::class, [
        'key' => 'audience.no_such_entry',
    ]);

    expect($call)->toThrow(ValidationException::class);
});

it('refuses highlight patterns on a built-in entry', function (): void {
    // Ruling D5, refused at the form so the admin gets a sentence instead of a
    // rolled-back contribution on the next render.
    $call = fn (): FormRequest => resolveRequest(UpdateNodeRequest::class, [
        'key'    => 'audience.lists',
        'active' => ['rui/anything*'],
    ]);

    expect($call)->toThrow(ValidationException::class);
});

// ─────────────────────────────────────────────────────────────────────────────
// CustomItemFormRequest — the fields a new entry carries
// ─────────────────────────────────────────────────────────────────────────────

/** @return array<string, mixed> */
function customItemInput(array $overrides = []): array
{
    return $overrides + [
        'surface'    => REQUEST_SURFACE,
        'is_group'   => '0',
        'slug'       => 'handbook',
        'placement'  => 'append',
        'anchor_key' => 'audience',
        // The SHARED box, which is the one the form shows and the one a node the
        // admin invents is required to carry: it has no built-in wording behind
        // it, so a language it does not name would have no name at all.
        'labels'     => [LabelMap::EVERY_LANGUAGE => 'Handbook'],
        'icon'       => 'menu',
        'url_kind'   => 'internal',
        'url_value'  => '/rui/handbook',
        'active'     => ['rui/handbook*'],
        'enabled'    => '1',
    ];
}

it('stores "open in a new tab" as the target the applier reads', function (): void {
    // The form posted `target`, nothing validated it, and the request read an
    // absent `target_blank` — so every entry saved as "same tab" under a green
    // "Saved." banner and the applier's attrs branch was unreachable.
    $draft = resolveRequest(StoreCustomItemRequest::class, customItemInput([
        'target_blank' => '1',
    ]))->toDraft();

    expect($draft->target)->toBe(CustomItemDraft::TARGET_BLANK);
});

it('defaults to the same tab when the switch is off', function (): void {
    $draft = resolveRequest(StoreCustomItemRequest::class, customItemInput([
        'target_blank' => '0',
    ]))->toDraft();

    expect($draft->target)->toBe(CustomItemDraft::TARGET_SELF);
});

it('accepts a link to another website with no highlight patterns', function (): void {
    // There is nothing true to type: the browser leaves this application, so no
    // pattern over its paths can match. Requiring one was a hard stop on the
    // most obvious custom entry there is.
    $draft = resolveRequest(StoreCustomItemRequest::class, customItemInput([
        'url_kind'  => 'external',
        'url_value' => 'https://help.example.com',
        'active'    => [],
    ]))->toDraft();

    expect($draft->activePatterns)->toBe([CustomItemDraft::NEVER_HIGHLIGHTS]);
});

it('still requires a highlight pattern for a link inside this application', function (): void {
    $call = fn (): FormRequest => resolveRequest(StoreCustomItemRequest::class, customItemInput([
        'active' => [],
    ]));

    expect($call)->toThrow(ValidationException::class);
});

it('refuses a node the admin creates with per-language names but no shared one', function (): void {
    // A node the admin invents has NO built-in wording behind it. With only a
    // German name, every other language would render this plugin's own
    // "Untitled menu entry" — an honest description of a state nobody means to
    // create, which is why the shared box is required here and optional on the
    // node form.
    $call = fn (): FormRequest => resolveRequest(StoreCustomItemRequest::class, customItemInput([
        'labels' => [testLocale() => 'Handbook'],
    ]));

    expect($call)->toThrow(ValidationException::class);
});

it('lets a node the admin creates carry a shared name and a language of its own', function (): void {
    $draft = resolveRequest(StoreCustomItemRequest::class, customItemInput([
        'labels' => [
            LabelMap::EVERY_LANGUAGE => 'Handbook',
            testLocale()             => 'Staff handbook',
        ],
    ]))->toDraft();

    expect($draft->labels)->toBe([
        LabelMap::EVERY_LANGUAGE => 'Handbook',
        testLocale()             => 'Staff handbook',
    ]);
});

it('refuses an icon, an address or highlight patterns on a SECTION', function (): void {
    $call = fn (): FormRequest => resolveRequest(StoreCustomItemRequest::class, [
        'surface'    => REQUEST_SURFACE,
        'is_group'   => '1',
        'slug'       => 'extra',
        'placement'  => 'append',
        'anchor_key' => '',
        'labels'     => [LabelMap::EVERY_LANGUAGE => 'Extra'],
        // A section declares none of these; they are refused rather than
        // ignored, so a form bug cannot post them and be silently dropped.
        'icon'      => 'menu',
        'url_kind'  => 'internal',
        'url_value' => '/rui/extra',
        'active'    => ['rui/extra*'],
    ]);

    expect($call)->toThrow(ValidationException::class);
});

it('ACCEPTS a SECTION at the very top, which the platform can now express', function (): void {
    // This case used to be refused outright: core shipped insertGroupAfter,
    // insertGroupBefore and appendGroup and NO prependGroup, so "at the very
    // top" had no primitive behind it and the option was rendered disabled.
    // NavTree::prependGroup() closed that.
    $dto = resolveRequest(StoreCustomItemRequest::class, [
        'surface'    => REQUEST_SURFACE,
        'is_group'   => '1',
        'slug'       => 'extra',
        'placement'  => 'prepend',
        // EMPTY, and that is the point: prependGroup() takes no anchor, exactly
        // like appendGroup(). "The very top" names no sibling.
        'anchor_key' => '',
        'labels'     => [LabelMap::EVERY_LANGUAGE => 'Extra'],
    ])->toDraft();

    expect($dto->placement)->toBe(Placement::Prepend)
        ->and($dto->isGroup)->toBeTrue()
        ->and($dto->anchorKey)->toBe('');
});

it('refuses a prepended SECTION that names an anchor, because there is no sibling to name', function (): void {
    $call = fn (): FormRequest => resolveRequest(StoreCustomItemRequest::class, [
        'surface'    => REQUEST_SURFACE,
        'is_group'   => '1',
        'slug'       => 'extra',
        'placement'  => 'prepend',
        'anchor_key' => 'audience',
        'labels'     => [LabelMap::EVERY_LANGUAGE => 'Extra'],
    ]);

    expect($call)->toThrow(ValidationException::class);
});

// ─────────────────────────────────────────────────────────────────────────────
// BatchOrderRequest — the page's one Save order button
// ─────────────────────────────────────────────────────────────────────────────

it('turns the sections and each changed section into one OrderEdit each', function (): void {
    $reader   = new \Acelle\Menu\Services\MenuCatalogReader();
    $sections = array_reverse($reader->scopeKeys(\App\Services\Nav\NavSurface::from(REQUEST_SURFACE), null, 'en'));
    $entries  = array_reverse($reader->scopeKeys(\App\Services\Nav\NavSurface::from(REQUEST_SURFACE), 'audience', 'en'));

    $edits = resolveRequest(BatchOrderRequest::class, [
        'sections' => $sections,
        'entries'  => ['audience' => $entries],
    ])->toDtos();

    expect($edits)->toHaveCount(2)
        ->and($edits[0]->groupKey)->toBeNull()
        ->and($edits[0]->orderedKeys)->toBe($sections)
        ->and($edits[1]->groupKey)->toBe('audience')
        ->and($edits[1]->orderedKeys)->toBe($entries);
});

it('refuses the whole save when one section lists an entry of another', function (): void {
    $reader  = new \Acelle\Menu\Services\MenuCatalogReader();
    $entries = $reader->scopeKeys(\App\Services\Nav\NavSurface::from(REQUEST_SURFACE), 'audience', 'en');
    $foreign = $reader->scopeKeys(\App\Services\Nav\NavSurface::from(REQUEST_SURFACE), 'campaigns', 'en')[0];

    $resolve = fn () => resolveRequest(BatchOrderRequest::class, [
        'entries' => ['audience' => [...$entries, $foreign]],
    ]);

    expect($resolve)->toThrow(ValidationException::class);
});

it('refuses a save that carries no order at all', function (): void {
    expect(fn () => resolveRequest(BatchOrderRequest::class, []))->toThrow(ValidationException::class);
});
