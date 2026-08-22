/**
 * acelle/menu — headless end-to-end proof.
 *
 * Unit tests prove the pieces; this proves the PRODUCT: that an admin editing a
 * menu in the Manager changes what a *customer* sees in their sidebar, and that
 * undoing it puts the sidebar back exactly as it was.
 *
 * Every claim is checked across TWO browser contexts — an admin one driving the
 * Manager, and a separate customer one reading the rendered sidebar — because a
 * single-context test can only prove the admin's own page re-rendered, which is
 * the one thing nobody doubts.
 *
 * The suite is self-restoring: it snapshots the customer sidebar first, and the
 * final check asserts the sidebar is byte-for-byte back to that snapshot. A run
 * that dies half-way leaves overrides behind, so it re-resets defensively at the
 * start rather than assuming a clean database. It also restores the customer's
 * READING LANGUAGE, which the wording checks below have to change in order to
 * observe a per-language override at all.
 *
 *   node tests/e2e/menu-manager.cjs            (from the plugin root, or by path)
 *   node tests/e2e/menu-manager.cjs --headed   (watch it)
 *
 * Requires the host's e2e helper for .env, login and JS-error capture.
 */

const path = require('path');
const HOST = '/home/nghi/mailixa';
const { runTest, BASE, CUSTOMER_EMAIL, CUSTOMER_PASSWORD } = require(path.join(HOST, 'docs/e2e/_helpers.cjs'));

const SURFACE = 'sidebar.customer';
const MANAGER = `${BASE}/plugins/acelle/menu/surface/${SURFACE}`;

/** A core item nothing else in this suite touches, gated by a policy. */
const HIDE_TARGET = 'campaigns.automation';
/** A core item that is always visible, so a rename is observable on any plan. */
const RENAME_TARGET = 'campaigns.email';

/**
 * The wording the SHARED box stores — one field, every language.
 *
 * It posts under `labels[*]`, the reserved key the platform resolves after a
 * specific locale and before the built-in wording
 * (App\Services\Nav\NavShapes::labelOverride).
 */
const SHARED_LABEL = 'Broadcasts (e2e shared)';

/** The wording ONE language gets, typed behind the "Other languages" disclosure. */
const GERMAN_LABEL = 'Rundmails (e2e de)';
const GERMAN = 'de';

/**
 * The WITNESS locale: a language this suite never types a word into.
 *
 * Czech deliberately, and not arbitrarily. The form used to render a label box
 * for every installed language at once, so an earlier version of THIS FILE
 * filled the alphabetically first one — Czech — believed it had renamed the
 * menu, and asserted against an English sidebar that was of course unchanged.
 * Reading Czech here turns that exact accident into the assertion that proves
 * the fix: nobody typed Czech, so Czech must show the SHARED word.
 */
const WITNESS = 'cs';

/** Every locale the wording checks read the sidebar in. */
const PROBE_LOCALES = ['en', GERMAN, WITNESS];

/** Items core declares but a plan or a config flag hides from this customer. */
const PLAN_HIDDEN_SAMPLES = ['sending.senders', 'sending.signatures', 'content.products'];

// ---------------------------------------------------------------------------
// customer-side reading
// ---------------------------------------------------------------------------

/**
 * Open a SECOND context, log it in as the customer, and hand it to `fn`.
 *
 * One context per phase rather than one per read: every read below would
 * otherwise pay for its own login, and the wording checks read in three
 * languages twice over.
 */
async function withCustomer(browser, fn) {
    const context = await browser.newContext({ viewport: { width: 1440, height: 900 } });
    const page = await context.newPage();
    const errors = [];
    page.on('pageerror', e => errors.push(e.message));

    try {
        await page.goto(`${BASE}/login`, { waitUntil: 'domcontentloaded', timeout: 30000 });
        await page.fill('input[name="email"]', CUSTOMER_EMAIL);
        await page.fill('input[name="password"]', CUSTOMER_PASSWORD);
        await Promise.all([
            page.waitForURL(u => !String(u).includes('/login'), { timeout: 30000 }),
            page.click('button[type="submit"]'),
        ]);

        return await fn(page, errors);
    } finally {
        await context.close();
    }
}

/**
 * Read the rendered sidebar, and report the locale it was rendered in.
 *
 * Returns the nav keys in render order plus the visible label of each, both
 * taken from the data attributes the W1 renderer emits — never from position,
 * which is what a reorderable menu breaks by construction.
 *
 * `locale` comes from <html lang>, which the layout prints from
 * app()->getLocale(). It is what lets a caller ASSERT which language it just
 * read instead of assuming.
 */
async function readSidebar(page) {
    await page.goto(`${BASE}/dashboard`, { waitUntil: 'domcontentloaded', timeout: 30000 });
    await page.waitForSelector('.mc-sidebar-nav', { timeout: 15000 });

    const nav = await page.$$eval('.mc-sidebar-nav [data-nav-key]', els => els.map(el => ({
        key: el.getAttribute('data-nav-key'),
        label: (el.querySelector('.mc-nav-item-label') || {}).textContent?.trim() || '',
    })));

    return { nav, locale: await page.getAttribute('html', 'lang') };
}

/**
 * Switch the customer's own reading language, through the customer's own UI.
 *
 * A per-language override is only observable to somebody actually READING in
 * that language, so the wording checks below have to move the customer between
 * languages. This drives `/rui/account/languages` — the page a customer really
 * uses — rather than writing `customers.language_id`, so a broken switcher
 * fails here instead of being stepped around.
 *
 * TWO REFUSALS, because a test that silently reads the wrong language is the
 * bug this whole change exists to fix:
 *
 *   · the card is matched by its two-letter code and the match must be UNIQUE.
 *     `zh`/`zh-TW` and `pt`/`pt-BR` both render "ZH" and "PT", so a prefix match
 *     could pick either; picking the first is exactly the coin-flip that made
 *     the old suite rename Czech and assert English.
 *   · after the switch the locale is re-read from <html lang> and must EQUAL
 *     the one asked for.
 *
 * Both throw. Neither falls back.
 */
async function switchCustomerLocale(page, code) {
    // The TOPBAR dropdown, not /rui/account/languages: it is on every customer
    // page, so no extra navigation is needed, and it is the control a customer
    // reaches for day to day. Scoping matters — the account page renders a
    // SECOND set of .mc-lang-item cards, so an unscoped selector matches 38
    // elements here and settles on a collapsed dropdown entry that is never
    // visible.
    const dropdown = page.locator('.mc-topbar-lang-dropdown');
    if (await dropdown.count() === 0) {
        throw new Error(
            'No topbar language switcher on this page. It renders only when the install '
            + 'has more than one active language, so the wording checks cannot run.',
        );
    }

    await page.locator('.mc-topbar-lang-btn').click();

    const prefix = code.slice(0, 2).toUpperCase();
    const found = await dropdown.evaluate((root, want) => {
        const hits = [...root.querySelectorAll('.mc-lang-item[data-lang-uid]')].filter(el =>
            ((el.querySelector('.mc-lang-code') || {}).textContent || '').trim() === want);

        return hits.length === 1 ? hits[0].getAttribute('data-lang-uid') : { count: hits.length };
    }, prefix);

    if (typeof found !== 'string') {
        throw new Error(
            `Cannot switch to "${code}": ${found.count} language entries show "${prefix}". `
            + 'Refusing to guess which one — pick a locale whose two-letter code is unique on this install.',
        );
    }

    const item = dropdown.locator(`.mc-lang-item[data-lang-uid="${found}"]`);
    await item.waitFor({ state: 'visible', timeout: 10000 });

    // Wait for the POST itself: the response is the moment the change is
    // committed, and it carries the server's own verdict.
    const [response] = await Promise.all([
        page.waitForResponse(
            r => r.url().includes('/account/change-language') && r.request().method() === 'POST',
            { timeout: 30000 },
        ),
        item.click(),
    ]);

    const body = await response.json();
    if (body.status !== 'success') {
        throw new Error(`Language switch to "${code}" was refused: ${JSON.stringify(body)}`);
    }

    // The handler schedules window.location.reload() 600ms after the response.
    // Let it happen before the caller navigates, so its own reload cannot fire
    // mid-flight and abort that navigation. Correctness does not rest on this
    // wait — readSidebarsIn re-reads <html lang> and refuses a wrong locale.
    await page.waitForTimeout(1200);

    return code;
}

/**
 * Read the sidebar in each of `locales`, in one login.
 *
 * `entryLocale` is the language the customer was already in before anything was
 * switched — what the final step puts them back to.
 */
async function readSidebarsIn(browser, locales) {
    return withCustomer(browser, async (page, errors) => {
        const entry = await readSidebar(page);
        const byLocale = {};

        for (const locale of locales) {
            await switchCustomerLocale(page, locale);
            const read = await readSidebar(page);

            if (read.locale !== locale) {
                throw new Error(
                    `Asked to read the sidebar in "${locale}" but the page rendered in `
                    + `"${read.locale}". Every wording assertion in this suite would be `
                    + 'meaningless — refusing to continue.',
                );
            }

            byLocale[locale] = read;
        }

        return { entryLocale: entry.locale, entryNav: entry.nav, byLocale, errors };
    });
}

/** Put the customer back in the language they were reading before this run. */
async function restoreCustomerLocale(browser, code) {
    return withCustomer(browser, async page => {
        // Land on a page that HAS the topbar before reaching for its dropdown.
        await readSidebar(page);
        await switchCustomerLocale(page, code);
        const back = await readSidebar(page);

        return back.locale === code;
    });
}

const keysOf = nav => nav.map(n => n.key);
const labelOf = (nav, key) => (nav.find(n => n.key === key) || {}).label;

// ---------------------------------------------------------------------------
// admin-side writing, through the real UI
// ---------------------------------------------------------------------------

/**
 * The SAVE form. Scoped by action, because the edit page carries two forms and
 * they share field names: `key` and `locale` appear in the save form AND in the
 * reset form beside it. Only the save form's action ends at `/node/<surface>` —
 * reset's ends at `/node/<surface>/reset`.
 */
const nodeForm = page => page.locator(`form[action$="/node/${SURFACE}"]`);

/**
 * Open a node's edit form. Returns the locale the form is editing.
 *
 * The wait is on the FORM, not on `input[name="key"]`. That input is
 * `type="hidden"`, so waitForSelector's default "visible" state could never be
 * satisfied and this helper timed out on every call — the suite could not get
 * past its own step 0. It is a pre-existing break, unrelated to the shared
 * label, and confirmed by running the committed file unchanged.
 */
async function openNodeForm(page, key) {
    await page.goto(`${BASE}/plugins/acelle/menu/node/${SURFACE}/edit?key=${encodeURIComponent(key)}`,
        { waitUntil: 'domcontentloaded', timeout: 30000 });

    const form = nodeForm(page);
    await form.waitFor({ state: 'visible', timeout: 15000 });

    return form.locator('input[name="locale"]').inputValue();
}

/**
 * Submit a form on the node edit page and WAIT FOR THE NAVIGATION IT CAUSES.
 *
 * waitForLoadState() is the wrong wait here and cost this suite two false
 * failures: the page is already loaded when the click fires, so it resolves
 * immediately, the helper returns, and the next goto() can abort the POST that
 * was still in flight. waitForURL() waits for the response to actually land.
 */
async function submitAndWait(page, locator) {
    await Promise.all([
        page.waitForURL(() => true, { waitUntil: 'domcontentloaded', timeout: 30000 }),
        locator.click(),
    ]);
}

/** The node form's save button — the one that posts to /node/<surface>. */
const saveButton = page => nodeForm(page).locator('button[type="submit"]').first();

/**
 * Set a node's visibility radio and submit.
 *
 * Driven through the form rather than by POSTing the route directly: a raw POST
 * would pass even if the control the admin actually clicks were missing, which
 * is exactly the failure this suite exists to catch.
 *
 * @param {'inherit'|'hidden'|'shown'} visibility
 */
async function setVisibility(page, key, visibility) {
    await openNodeForm(page, key);
    await page.check(`input[name="visibility"][value="${visibility}"]`);
    await submitAndWait(page, saveButton(page));
}

/** Is the "Other languages" disclosure open right now? */
const languagesOpen = page =>
    page.locator('details.mn-form-languages').evaluate(el => el.open);

/**
 * Reveal the per-language boxes by clicking the disclosure, as an admin does.
 *
 * The inputs exist in the DOM while the <details> is shut but are not visible,
 * so page.fill() on one times out. That is the whole point of the new form and
 * this helper is the suite's acknowledgement of it — NOT a workaround: the
 * summary is clicked, exactly as a human reveals them.
 */
async function openLanguages(page) {
    if (!await languagesOpen(page)) {
        await page.locator('details.mn-form-languages summary').click();
        await page.waitForSelector('details.mn-form-languages[open]', { timeout: 5000 });
    }
}

/**
 * Type into the SHARED label box — the one field the form shows by default,
 * which means every language.
 *
 * The box is found by its data attribute and its `name` is then ASSERTED to be
 * `labels[*]`. Finding it by name alone would pass against a form that had
 * quietly gone back to promoting some locale; checking the name pins the
 * storage contract from the browser side, where the bug was.
 */
async function setSharedLabel(page, key, label) {
    await openNodeForm(page, key);

    const box = page.locator('input[data-menu-shared-label]');
    const name = await box.getAttribute('name');
    if (name !== 'labels[*]') {
        throw new Error(`The shared label box posts as "${name}", not "labels[*]".`);
    }

    await box.fill(label);
    await submitAndWait(page, saveButton(page));
}

/**
 * Type a different word for ONE language, behind the disclosure.
 *
 * This is the deliberate act the new form asks for, and the reason the old
 * blanket rule ("an override is a rename, not a translation") was the wrong
 * one: a single named language, filled on purpose, is intent.
 */
async function setLanguageLabel(page, key, locale, label) {
    await openNodeForm(page, key);
    await openLanguages(page);
    await page.fill(`input[name="labels[${locale}]"]`, label);
    await submitAndWait(page, saveButton(page));
}

/**
 * Drop every stored override for a node — the Manager's own reset action.
 *
 * THE RESET IS CONFIRMED, AND THE CONFIRMATION IS NOT window.confirm. The reset
 * form carries `data-menu-confirm`, which _form_scripts.blade.php intercepts to
 * raise McDialog — an in-page modal. Playwright auto-dismisses NATIVE dialogs,
 * but it never touches this one, so the previous helper clicked reset, waited
 * for a navigation that the intercept had already cancelled, and moved on as if
 * the node had been restored.
 *
 * That is why this suite's own overrides were still in the database days later,
 * and why a stale Czech rename from a much older run was sitting on
 * `campaigns.email` when this file was reworked: reset has never once run to
 * completion. The modal's confirm button is clicked here, deliberately.
 *
 * If the modal does not appear the helper THROWS rather than assuming the form
 * posted straight through. A reset that silently did nothing is precisely the
 * failure being fixed, and it must not be able to hide again.
 */
async function resetNode(page, key) {
    await openNodeForm(page, key);

    const reset = page.locator('form[action*="/reset"] button[type="submit"]').first();
    if (await reset.count() === 0) {
        return false;   // nothing stored for this node — already at baseline
    }

    await reset.click();

    const confirm = page.locator('[data-dialog-confirm]');
    try {
        await confirm.waitFor({ state: 'visible', timeout: 10000 });
    } catch (e) {
        // Specifically the "modal never opened" case, re-thrown with the reason
        // rather than swallowed: everything downstream would otherwise read as a
        // product failure instead of a broken confirmation step.
        throw new Error(
            `Reset of "${key}" raised no confirmation dialog, so nothing was reset. `
            + `The reset form's data-menu-confirm intercept may have changed. (${e.message})`,
        );
    }

    await submitAndWait(page, confirm);

    return true;
}

// ---------------------------------------------------------------------------

runTest('menu-manager-e2e', async ({ page, check, screenshot, browser }) => {

    // ── 0. defensive reset, then baseline ────────────────────────────────────
    // A previous run that died half-way would otherwise make every assertion
    // below read as a failure of THIS run.
    for (const key of [HIDE_TARGET, RENAME_TARGET]) {
        await resetNode(page, key);
    }

    const baseline = await readSidebarsIn(browser, PROBE_LOCALES);
    const baseNav = baseline.byLocale.en.nav;

    check('Customer sidebar renders a baseline', baseNav.length > 0,
        `got ${baseNav.length} items`);
    check('Baseline sidebar has no JS errors', baseline.errors.length === 0,
        baseline.errors.join(' | '));

    const baseKeys = keysOf(baseNav);
    check(`Baseline contains ${HIDE_TARGET}`, baseKeys.includes(HIDE_TARGET));
    check(`Baseline contains ${RENAME_TARGET}`, baseKeys.includes(RENAME_TARGET));

    // The wording checks are only meaningful if the built-in word actually
    // DIFFERS per language — otherwise "the shared word reached Czech" and "the
    // core word was already that" are the same observation.
    const coreWords = {};
    for (const locale of PROBE_LOCALES) {
        coreWords[locale] = labelOf(baseline.byLocale[locale].nav, RENAME_TARGET);
    }
    check(`${RENAME_TARGET} is translated differently per language at baseline`,
        new Set(Object.values(coreWords)).size === PROBE_LOCALES.length,
        PROBE_LOCALES.map(l => `${l}="${coreWords[l]}"`).join(' '));

    // ── 1. the Manager lists what the customer cannot see ────────────────────
    await page.goto(MANAGER, { waitUntil: 'domcontentloaded', timeout: 30000 });
    await page.waitForSelector('[data-menu-key]', { timeout: 15000 });
    await screenshot('01-manager');

    const managerKeys = await page.$$eval('[data-menu-key]', els =>
        els.map(el => el.getAttribute('data-menu-key')));

    check('Manager lists more nodes than the customer sees',
        managerKeys.length > baseNav.length,
        `manager ${managerKeys.length} vs sidebar ${baseNav.length}`);

    for (const hidden of PLAN_HIDDEN_SAMPLES) {
        const inManager = managerKeys.includes(hidden);
        const inSidebar = baseKeys.includes(hidden);
        // THE claim no surveyed framework gives you for free: a plan-gated item
        // is enumerable without being rendered.
        check(`${hidden}: listed in Manager, absent from this customer's sidebar`,
            inManager && !inSidebar, `manager=${inManager} sidebar=${inSidebar}`);
    }

    const bodyText = await page.textContent('body');
    check('The "hiding is not access control" line is on the page',
        /reachable by its URL/i.test(bodyText || ''),
        'doctrinal sentence missing from the Manager');

    // ── 2. hide reaches the customer ─────────────────────────────────────────
    await setVisibility(page, HIDE_TARGET, 'hidden');
    const afterHide = await withCustomer(browser, async (p, errors) => {
        const read = await readSidebar(p);

        return { ...read, errors };
    });

    check(`Hiding ${HIDE_TARGET} removes it from the customer sidebar`,
        !keysOf(afterHide.nav).includes(HIDE_TARGET));
    check('Hiding one item leaves the rest intact',
        keysOf(afterHide.nav).length === baseKeys.length - 1,
        `${keysOf(afterHide.nav).length} vs expected ${baseKeys.length - 1}`);
    check('Hide produced no JS error on the customer page',
        afterHide.errors.length === 0, afterHide.errors.join(' | '));

    await page.goto(MANAGER, { waitUntil: 'domcontentloaded', timeout: 30000 });
    await page.waitForSelector('[data-menu-key]', { timeout: 15000 });
    await screenshot('02-manager-after-hide');
    const keysWhileHidden = await page.$$eval('[data-menu-key]', els =>
        els.map(el => el.getAttribute('data-menu-key')));
    // The tombstone's whole point: a hidden node stays listable and reversible.
    check('A hidden node is still listed in the Manager',
        keysWhileHidden.includes(HIDE_TARGET));

    // ── 3. the form shows ONE label box, and it means every language ─────────
    await openNodeForm(page, RENAME_TARGET);

    const sharedName = await page.getAttribute('input[data-menu-shared-label]', 'name');
    check('The form shows a single shared label box, posting as labels[*]',
        sharedName === 'labels[*]', `got name="${sharedName}"`);
    check('The per-language boxes start folded away',
        await languagesOpen(page) === false,
        'the "Other languages" disclosure was already open on an untouched node');

    // Counted, not hardcoded to this install's nineteen: a fixed number would
    // fail on any install with a different language set, which is a false
    // failure of exactly the kind this suite has already told once. The claim
    // is "the per-language boxes are all still there, behind the fold" — so
    // every locale this suite reads in must have one, and there must be more
    // besides, proving the disclosure holds the whole set and not a shortlist.
    const hiddenCount = await page.locator('details.mn-form-languages input[data-menu-language-label]').count();
    check('The per-language boxes are all still there, behind the disclosure',
        hiddenCount > PROBE_LOCALES.length, `found ${hiddenCount} per-language boxes`);

    for (const locale of PROBE_LOCALES) {
        const boxes = await page.locator(`details.mn-form-languages input[name="labels[${locale}]"]`).count();
        check(`"${locale}" has exactly one box behind the disclosure`, boxes === 1, `found ${boxes}`);
    }
    await screenshot('03-form-collapsed');

    await openLanguages(page);
    await screenshot('04-form-languages-open');

    // ── 3a. the shared label reaches EVERY language ──────────────────────────
    await setSharedLabel(page, RENAME_TARGET, SHARED_LABEL);
    const afterShared = await readSidebarsIn(browser, PROBE_LOCALES);

    for (const locale of PROBE_LOCALES) {
        const got = labelOf(afterShared.byLocale[locale].nav, RENAME_TARGET);
        check(`Shared label reaches the customer sidebar in "${locale}"`,
            got === SHARED_LABEL,
            `got "${got}" (core word here is "${coreWords[locale]}")`);
    }
    check('Shared rename did not disturb the key',
        keysOf(afterShared.byLocale.en.nav).includes(RENAME_TARGET));
    check('Shared rename produced no JS error on the customer page',
        afterShared.errors.length === 0, afterShared.errors.join(' | '));

    // ── 3b. one language may still differ, and only that one ─────────────────
    await setLanguageLabel(page, RENAME_TARGET, GERMAN, GERMAN_LABEL);
    const afterGerman = await readSidebarsIn(browser, PROBE_LOCALES);

    check(`A word typed for "${GERMAN}" wins in ${GERMAN}`,
        labelOf(afterGerman.byLocale[GERMAN].nav, RENAME_TARGET) === GERMAN_LABEL,
        `got "${labelOf(afterGerman.byLocale[GERMAN].nav, RENAME_TARGET)}"`);

    for (const locale of PROBE_LOCALES.filter(l => l !== GERMAN)) {
        const got = labelOf(afterGerman.byLocale[locale].nav, RENAME_TARGET);
        // The old rule, kept: one language's word must NOT leak into the others.
        check(`"${locale}" still shows the shared word, not the ${GERMAN} one`,
            got === SHARED_LABEL, `got "${got}"`);
    }

    // Reopening a node somebody customised must SHOW the customisation; a
    // per-language word folded out of sight is one the next save silently drops.
    await openNodeForm(page, RENAME_TARGET);
    check('Returning to a node with a per-language word reopens the disclosure',
        await languagesOpen(page) === true,
        'the disclosure was shut over a stored per-language override');
    check('The shared box comes back filled',
        await page.inputValue('input[data-menu-shared-label]') === SHARED_LABEL);
    check(`The ${GERMAN} box comes back filled`,
        await page.inputValue(`input[name="labels[${GERMAN}]"]`) === GERMAN_LABEL);
    await screenshot('05-form-both-stored');

    // ── 4. unhide puts it back ───────────────────────────────────────────────
    await setVisibility(page, HIDE_TARGET, 'shown');
    const afterUnhide = await withCustomer(browser, p => readSidebar(p));
    check(`Unhiding ${HIDE_TARGET} returns it to the customer sidebar`,
        keysOf(afterUnhide.nav).includes(HIDE_TARGET));

    // ── 5. reset restores the baseline exactly ───────────────────────────────
    await resetNode(page, HIDE_TARGET);
    await resetNode(page, RENAME_TARGET);

    const restored = await readSidebarsIn(browser, PROBE_LOCALES);
    await screenshot('06-restored');

    // Name WHAT differs, not how many. A bare count sent the first run of this
    // suite hunting a reset bug when the real cause was a concurrent process
    // hiding an unrelated item between the two reads — a diff says that in one
    // line, a count says nothing.
    const restoredKeys = keysOf(restored.byLocale.en.nav);
    const lost = baseKeys.filter(k => !restoredKeys.includes(k));
    const gained = restoredKeys.filter(k => !baseKeys.includes(k));
    const sameSet = lost.length === 0 && gained.length === 0;
    const sameOrder = JSON.stringify(restoredKeys) === JSON.stringify(baseKeys);

    check('Reset restores the exact key order', sameOrder,
        sameSet
            ? `same items, different order: ${restoredKeys.join(',')}`
            : `set changed — lost [${lost.join(',')}] gained [${gained.join(',')}]. `
              + 'If these keys are unrelated to this test, something else mutated the '
              + 'database mid-run.');

    // Reset must restore the built-in wording in EVERY language, not just the
    // one the admin happened to be reading — a shared override that survived in
    // Czech alone is precisely the residue this design had to stop leaving.
    for (const locale of PROBE_LOCALES) {
        const got = labelOf(restored.byLocale[locale].nav, RENAME_TARGET);
        check(`Reset restores the built-in wording in "${locale}"`,
            got === coreWords[locale], `"${got}" vs baseline "${coreWords[locale]}"`);
    }
    check('Restored sidebar has no JS errors',
        restored.errors.length === 0, restored.errors.join(' | '));

    // ── 6. put the customer's own language back ──────────────────────────────
    // The wording checks moved them; leaving them in Czech would be this suite
    // mutating the install it measures.
    check(`Customer language restored to "${baseline.entryLocale}"`,
        await restoreCustomerLocale(browser, baseline.entryLocale),
        `could not put the customer back into "${baseline.entryLocale}"`);

}, { admin: true });
