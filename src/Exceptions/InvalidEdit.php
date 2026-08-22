<?php

declare(strict_types=1);

namespace Acelle\Menu\Exceptions;

/**
 * A write service refused an edit that broke one of its stored-row invariants.
 *
 * This is the LAST line, not the first. Every one of these conditions also has
 * a validation rule in front of it, so reaching here means the form and the
 * writer disagree — a defect in this plugin, which is why the controller logs
 * it at warning before turning it into a field error rather than treating it as
 * ordinary user error.
 *
 * It exists so a stored row can never make the applier throw at render: a row
 * that would break NavTree::set() or relabelLiteral() is refused before it is
 * written, and the refusal is a named exception rather than a boolean the
 * caller may ignore.
 */
final class InvalidEdit extends \RuntimeException
{
    public static function coreActiveIsReadOnly(string $key): self
    {
        return new self(
            "Refusing to store highlight patterns for the built-in menu node '{$key}'. Core owns "
            . "them: NavTree::set() throws on 'active' against a core-sourced node, so the stored "
            . 'row would take the whole Menu Manager contribution down on the next render.',
        );
    }

    public static function groupCannotMove(string $key): self
    {
        return new self(
            "Refusing to store a parent group for '{$key}': it is a section, and a section has no "
            . 'parent.',
        );
    }

    /**
     * A BUILT-IN item asked to change section.
     *
     * Core ties a built-in item's identifier to its section:
     * NavTree::itemKeyFitsGroup() answers the rule and
     * NavTree::assertItemKeyShape() enforces it, so `sending.blacklist` is only
     * ever well-formed inside `sending`. Both the writer and the applier ASK
     * core that question — this class supplies only the sentence the admin
     * reads, and holds no copy of the rule.
     *
     * NavTree::move() refuses the combination itself since W1.1. Refusing at the
     * write is still where this belongs: the admin is standing there, and a
     * stored row written by an older release must cost one refused row at render
     * rather than the whole Menu Manager contribution.
     */
    public static function coreItemCannotChangeGroup(string $key, string $toGroup): self
    {
        $declaredIn = substr($key, 0, (int) strpos($key, '.'));

        return new self(
            "Refusing to move the built-in entry '{$key}' into '{$toGroup}': the platform ties a "
            . "built-in entry's identifier to its section, so this entry can only live in "
            . "'{$declaredIn}'. Hide it here and add an entry of your own in the other section "
            . 'instead.',
        );
    }

    public static function emptyLabelOverride(string $key): self
    {
        return new self(
            "Refusing to store an empty label override for '{$key}'. A rename that renames in no "
            . 'language is indistinguishable from one that renames in every language; store no '
            . 'override instead.',
        );
    }

    /**
     * A node the ADMIN invented, with per-language wordings but no shared one.
     *
     * Only a custom node can hit this. A node the application declares always
     * has a built-in label behind it, so an override that names two languages
     * and stops is a complete, meaningful instruction there. A custom node has
     * nothing behind it: every language the admin did not name would render
     * OverrideApplier::FALLBACK_LABEL_KEY, "Untitled menu entry".
     */
    public static function missingSharedLabel(string $key): self
    {
        return new self(
            "Refusing to store '{$key}' without a name that applies to every language ('"
            . \Acelle\Menu\Support\LabelMap::EVERY_LANGUAGE . "'). An entry you create has no "
            . 'built-in wording behind it, so a language you have not named would have no name at '
            . 'all.',
        );
    }

    public static function unknownNode(string $surface, string $key): self
    {
        return new self(
            "No stored customisation for '{$key}' on menu '{$surface}'.",
        );
    }

    public static function duplicateKey(string $key): self
    {
        return new self(
            "Refusing to create '{$key}': that identifier is already in use by another menu node.",
        );
    }

    public static function unknownAnchor(string $anchorKey): self
    {
        return new self(
            "Refusing to attach to '{$anchorKey}': the menu declares no node with that key.",
        );
    }

    /**
     * Migrating a customisation onto a node that already carries one. Merging
     * the two would drop one of them with no trace of which.
     */
    public static function keyAlreadyCustomised(string $key): self
    {
        return new self(
            "Refusing to move this customisation onto '{$key}': that node already carries one. "
            . 'Delete whichever of the two is stale first.',
        );
    }

    /**
     * An item that highlights on nothing. Legal nowhere: NavTree's shape check
     * refuses an item whose `active` and `active_routes` are both empty, and
     * this plugin never writes `active_routes`, so an empty pattern list would
     * roll back the whole Menu Manager contribution on the next render.
     */
    public static function emptyActivePatterns(string $key): self
    {
        return new self(
            "Refusing to store an empty highlight-pattern list for '{$key}': an item with no pattern "
            . 'could never highlight, and core refuses such an item outright.',
        );
    }

    /**
     * A core policy call — NavKey, NavIcons or NavUrl — refused the input.
     *
     * The core message is carried through verbatim rather than replaced with a
     * generic sentence: it names the exact rule and the exact value, which is
     * what an admin needs in order to fix the field.
     */
    public static function refusedByCore(string $key, string $coreMessage): self
    {
        return new self(
            "Refusing to store '{$key}': {$coreMessage}",
        );
    }
}
