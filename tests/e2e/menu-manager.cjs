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
 * start rather than assuming a clean database.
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
const RENAMED_TO = 'Broadcasts (e2e)';

/** Items core declares but a plan or a config flag hides from this customer. */
const PLAN_HIDDEN_SAMPLES = ['sending.senders', 'sending.signatures', 'content.products'];

// ---------------------------------------------------------------------------
// customer-side reading
// ---------------------------------------------------------------------------

/**
 * Log a SECOND context in as the customer and read the rendered sidebar.
 *
 * Returns the nav keys in render order plus the visible label of each, both
 * taken from the data attributes the W1 renderer emits — never from position,
 * which is what a reorderable menu breaks by construction.
 */
async function readCustomerSidebar(browser) {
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
        await page.goto(`${BASE}/dashboard`, { waitUntil: 'domcontentloaded', timeout: 30000 });
        await page.waitForSelector('.mc-sidebar-nav', { timeout: 15000 });

        const nav = await page.$$eval('.mc-sidebar-nav [data-nav-key]', els => els.map(el => ({
            key: el.getAttribute('data-nav-key'),
            label: (el.querySelector('.mc-nav-item-label') || {}).textContent?.trim() || '',
        })));

        return { nav, errors };
    } finally {
        await context.close();
    }
}

const keysOf = nav => nav.map(n => n.key);
const labelOf = (nav, key) => (nav.find(n => n.key === key) || {}).label;

// ---------------------------------------------------------------------------
// admin-side writing, through the real UI
// ---------------------------------------------------------------------------

/** Open a node's edit form. Returns the locale the form is editing. */
async function openNodeForm(page, key) {
    await page.goto(`${BASE}/plugins/acelle/menu/node/${SURFACE}/edit?key=${encodeURIComponent(key)}`,
        { waitUntil: 'domcontentloaded', timeout: 30000 });
    await page.waitForSelector('input[name="key"]', { timeout: 15000 });

    return page.inputValue('input[name="locale"]');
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
    await submitAndWait(page, page.locator('form[action$="/node/' + SURFACE + '"] button[type="submit"]').first());
}

/**
 * Set the label for the locale the form is editing.
 *
 * Targets `labels[<locale>]` EXPLICITLY. A `name^="labels["` selector picks the
 * first input in DOM order, which is the alphabetically-first language on this
 * install (`cs`) — so the rename landed in Czech, the English sidebar was
 * unchanged, and the test reported a product failure that was its own.
 */
async function setLabel(page, key, label) {
    const locale = await openNodeForm(page, key);
    await page.fill(`input[name="labels[${locale}]"]`, label);
    await submitAndWait(page, page.locator('form[action$="/node/' + SURFACE + '"] button[type="submit"]').first());

    return locale;
}

/** Drop every stored override for a node — the Manager's own reset action. */
async function resetNode(page, key) {
    await openNodeForm(page, key);
    const reset = page.locator('form[action*="/reset"] button[type="submit"]').first();
    if (await reset.count() === 0) {
        return false;   // nothing stored for this node — already at baseline
    }
    await submitAndWait(page, reset);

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

    const baseline = await readCustomerSidebar(browser);
    check('Customer sidebar renders a baseline', baseline.nav.length > 0,
        `got ${baseline.nav.length} items`);
    check('Baseline sidebar has no JS errors', baseline.errors.length === 0,
        baseline.errors.join(' | '));

    const baseKeys = keysOf(baseline.nav);
    check(`Baseline contains ${HIDE_TARGET}`, baseKeys.includes(HIDE_TARGET));
    check(`Baseline contains ${RENAME_TARGET}`, baseKeys.includes(RENAME_TARGET));

    // ── 1. the Manager lists what the customer cannot see ────────────────────
    await page.goto(MANAGER, { waitUntil: 'domcontentloaded', timeout: 30000 });
    await page.waitForSelector('[data-menu-key]', { timeout: 15000 });
    await screenshot('01-manager');

    const managerKeys = await page.$$eval('[data-menu-key]', els =>
        els.map(el => el.getAttribute('data-menu-key')));

    check('Manager lists more nodes than the customer sees',
        managerKeys.length > baseline.nav.length,
        `manager ${managerKeys.length} vs sidebar ${baseline.nav.length}`);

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
    const afterHide = await readCustomerSidebar(browser);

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

    // ── 3. rename reaches the customer ───────────────────────────────────────
    await setLabel(page, RENAME_TARGET, RENAMED_TO);
    const afterRename = await readCustomerSidebar(browser);

    check(`Renaming ${RENAME_TARGET} changes the customer-facing label`,
        labelOf(afterRename.nav, RENAME_TARGET) === RENAMED_TO,
        `got "${labelOf(afterRename.nav, RENAME_TARGET)}"`);
    check('Rename did not disturb the key',
        keysOf(afterRename.nav).includes(RENAME_TARGET));

    // ── 4. unhide puts it back ───────────────────────────────────────────────
    await setVisibility(page, HIDE_TARGET, 'shown');
    const afterUnhide = await readCustomerSidebar(browser);
    check(`Unhiding ${HIDE_TARGET} returns it to the customer sidebar`,
        keysOf(afterUnhide.nav).includes(HIDE_TARGET));

    // ── 5. reset restores the baseline exactly ───────────────────────────────
    await resetNode(page, HIDE_TARGET);
    await resetNode(page, RENAME_TARGET);

    const restored = await readCustomerSidebar(browser);
    await screenshot('03-restored');

    // Name WHAT differs, not how many. A bare count sent the first run of this
    // suite hunting a reset bug when the real cause was a concurrent process
    // hiding an unrelated item between the two reads — a diff says that in one
    // line, a count says nothing.
    const restoredKeys = keysOf(restored.nav);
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
    check('Reset restores the original label',
        labelOf(restored.nav, RENAME_TARGET) === labelOf(baseline.nav, RENAME_TARGET),
        `"${labelOf(restored.nav, RENAME_TARGET)}" vs "${labelOf(baseline.nav, RENAME_TARGET)}"`);
    check('Restored sidebar has no JS errors',
        restored.errors.length === 0, restored.errors.join(' | '));

}, { admin: true });
