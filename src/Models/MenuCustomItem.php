<?php

declare(strict_types=1);

namespace Acelle\Menu\Models;

use App\Services\Nav\NavSurface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A menu node the administrator invented — an item, or a whole section.
 *
 * The row IS the node. Deleting it deletes the menu entry, which is the whole
 * difference from {@see MenuOverride}, whose row merely decorates a node that
 * exists without it. That is why the two live in two tables: "the node I
 * decorate is gone" and "the anchor I attach to is gone" are different
 * failures, and folding them together would collapse them into one ambiguous
 * flag.
 *
 * @property int                       $id
 * @property string                    $surface              NavSurface->value
 * @property string                    $key                  always self::KEY_PREFIX . slug
 * @property bool                      $is_group
 * @property string                    $placement            a Placement->value
 * @property string                    $anchor_key           '' = "at the end", never NULL
 * @property array<string,string>      $label                locale => literal label
 * @property string|null               $icon                 NULL only when is_group
 * @property string|null               $url_kind             NULL only when is_group
 * @property string|null               $url_value            NULL only when is_group
 * @property string|null               $target               'self' | 'blank'; NULL when is_group
 * @property list<string>|null         $active_patterns      NULL only when is_group
 * @property bool                      $enabled
 * @property \Illuminate\Support\Carbon|null $anchor_missing_since
 * @property int|null                  $created_by_user_id
 */
class MenuCustomItem extends Model
{
    /**
     * The nav key namespace this plugin owns.
     *
     * `NavKey::assertOwned()` is the authority on whether a key may be written
     * by a given contributor; this constant is the single place the prefix is
     * SPELLED, so a key and the slug it came from can never drift apart across
     * the writer, the form and the applier.
     */
    public const KEY_PREFIX = 'acelle/menu::';

    protected $table = 'acelle_menu_custom_items';

    /** @var list<string> */
    protected $fillable = [
        'surface', 'key', 'is_group', 'placement', 'anchor_key', 'label', 'icon',
        'url_kind', 'url_value', 'target', 'active_patterns', 'enabled',
        'anchor_missing_since', 'created_by_user_id',
    ];

    /** @var array<string,string> */
    protected $casts = [
        'is_group'             => 'boolean',
        'enabled'              => 'boolean',
        'label'                => 'array',
        'active_patterns'      => 'array',
        'anchor_missing_since' => 'datetime',
    ];

    /**
     * The nav key for an admin-chosen slug.
     *
     * Generated, never typed: `NavKey::PLUGIN_PATTERN` requires the owning
     * plugin's slug as a prefix, and letting an admin write the whole key would
     * let them claim a namespace this plugin does not own — which core refuses
     * at render, on a customer page, long after the form said "Saved".
     */
    public static function keyForSlug(string $slug): string
    {
        return self::KEY_PREFIX . $slug;
    }

    /**
     * The slug inside one of this plugin's own keys.
     *
     * Only ever called on a key this plugin wrote, so a key without the prefix
     * is a corrupt row rather than a shape to tolerate: returning the whole key
     * would let the edit form re-derive a DIFFERENT key from it and silently
     * create a second node.
     */
    public static function slugForKey(string $key): string
    {
        if (!str_starts_with($key, self::KEY_PREFIX)) {
            throw new \LogicException(
                "MenuCustomItem::slugForKey() was given '{$key}', which is not a key this plugin owns. "
                . 'Every custom node key begins with ' . self::KEY_PREFIX . '.',
            );
        }

        return substr($key, strlen(self::KEY_PREFIX));
    }

    /**
     * @param  Builder<self> $q
     * @return Builder<self>
     */
    public function scopeForSurface(Builder $q, NavSurface $surface): Builder
    {
        return $q->where('surface', $surface->value);
    }

    /**
     * @param  Builder<self> $q
     * @return Builder<self>
     */
    public function scopeEnabled(Builder $q): Builder
    {
        return $q->where('enabled', true);
    }

    /**
     * Sections before items.
     *
     * The applier inserts custom GROUPS in phase 1 and custom ITEMS in phase 2
     * precisely so an item anchored to a new section finds it; reading the rows
     * in this order means the admin can create the two in either order and both
     * still resolve on the first render afterwards.
     *
     * @param  Builder<self> $q
     * @return Builder<self>
     */
    public function scopeGroupsFirst(Builder $q): Builder
    {
        return $q->orderBy('is_group', 'desc')->orderBy('id');
    }

    /**
     * The administrator's edits to this node, when they also hid, renamed or
     * reordered it.
     *
     * A custom node that was then customised has a row in BOTH tables, and that
     * is correct: the applier inserts it in phase 2 and from phase 3 onward
     * treats it exactly like any other node.
     *
     * @return HasOne<MenuOverride, $this>
     */
    public function override(): HasOne
    {
        return $this->hasOne(MenuOverride::class, 'key', 'key')
            ->where('surface', $this->surface);
    }
}
