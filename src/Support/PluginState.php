<?php

declare(strict_types=1);

namespace Acelle\Menu\Support;

use App\Model\Plugin;

/**
 * Is this plugin switched on — answered WITHOUT touching the database.
 *
 * WHY THIS EXISTS, precisely. `OverrideApplier::apply()` runs inside the nav
 * hook chain, which runs on every customer page render, and its first act is to
 * ask whether this plugin is active at all. Asking `Plugin::getByName()` there
 * costs a `select * from plugins where name = ?` on EVERY BUILD — including
 * builds of an installation where this plugin is switched off and contributes
 * nothing. An inactive plugin that still costs a query per menu render is not
 * invisible, and invisibility is the whole contract of being inactive: the host
 * suite's own `NavBuilderTest > it issues zero queries for a healthy build`
 * failed on exactly that query while this plugin was DISABLED.
 *
 * THE ORACLE IS THE PLUGIN MASTER FILE, `storage/app/plugins/index.json`, and
 * that is a deliberate choice rather than a convenience:
 *
 *   · It is the boot-time registry. docs/plugin/SOURCE_OF_TRUTH.md is explicit
 *     — "At boot time, index.json is the file that decides what gets loaded",
 *     and boot-time discovery uses it, NOT the database. Deciding whether this
 *     plugin's CONTRIBUTION participates from the same file that decided
 *     whether its CODE participates keeps one question with one answer.
 *   · `Plugin::activate()` and `Plugin::disable()` each write the database row
 *     and this file in the same operation, so the two cannot drift under normal
 *     use.
 *   · It costs no connection, which matters because this runs before anything
 *     has established that a menu render needs the database at all.
 *
 * The DB row stays the oracle for the ADMIN UI: the host's `plugin.active` guards HTTP
 * access with `Plugin::getByName()`, where one query is free and where a broken
 * `plugins` table must surface as the error it is rather than as a 404. The two
 * are answering two different questions — "may this person open the Manager?"
 * and "does the customer's menu carry this plugin's edits?" — and each asks the
 * source that owns its question.
 *
 * Memoised for the life of the request. Activation state cannot change during a
 * request: activating IS a request, and it ends before the next one reads this.
 */
final class PluginState
{
    public const SLUG = 'acelle/menu';

    /** null = not read yet this request. Distinct from false, which is "read, and it is off". */
    private static ?bool $active = null;

    public static function isActive(): bool
    {
        if (self::$active === null) {
            self::$active = self::readActive();
        }

        return self::$active;
    }

    /** Drop the memo. For tests, which activate and deactivate inside one process. */
    public static function flush(): void
    {
        self::$active = null;
    }

    private static function readActive(): bool
    {
        $path = Plugin::getPluginMasterFile();

        if (!file_exists($path)) {
            // No master file at all is a fresh or broken installation, and in
            // both cases nothing is installed, so nothing of ours is switched
            // on. A real state, not corruption — Plugin::register() creates the
            // file, so its absence simply means no plugin has ever been
            // installed here.
            return false;
        }

        $raw = file_get_contents($path);

        if ($raw === false) {
            // The file is there and cannot be read: a permissions or IO fault,
            // never a domain state. Refusing loudly beats treating it as "off",
            // which would silently strip every administrator override from the
            // customer menu and look exactly like the edits were never saved.
            throw new \RuntimeException(
                'The plugin master file at ' . $path . ' exists but could not be read, so the Menu '
                . 'Manager cannot tell whether it is switched on. Fix the file permissions.',
            );
        }

        $index = json_decode($raw, true);

        if (!is_array($index)) {
            throw new \RuntimeException(
                'The plugin master file at ' . $path . ' does not hold a JSON object, so the Menu '
                . 'Manager cannot tell whether it is switched on.',
            );
        }

        // Absent = this plugin is not installed. Plugin::deleteAndCleanup()
        // removes the entry, so absence is the designed spelling of "gone".
        if (!array_key_exists(self::SLUG, $index)) {
            return false;
        }

        $entry = $index[self::SLUG];

        if (!is_array($entry) || !array_key_exists('status', $entry)) {
            throw new \RuntimeException(
                'The plugin master file records ' . self::SLUG . ' with no status, so the Menu Manager '
                . 'cannot tell whether it is switched on.',
            );
        }

        return $entry['status'] === Plugin::STATUS_ACTIVE;
    }
}
