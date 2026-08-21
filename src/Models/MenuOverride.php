<?php

declare(strict_types=1);

namespace Acelle\Menu\Models;

use App\Services\Nav\NavSurface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * One administrator edit applied to a nav node that already exists.
 *
 * The row DECORATES the node; deleting it restores exactly what core or the owning
 * plugin declares. A row that stores nothing an applier would act on is deleted
 * rather than kept (see {@see isInert()}), so "an untouched item stores nothing"
 * survives a reset instead of leaving an empty row behind that looks like an edit.
 *
 * @property int                       $id
 * @property string                    $surface           NavSurface->value
 * @property string                    $key               core / plugin / custom nav key
 * @property bool                      $is_group
 * @property bool|null                 $is_hidden         TRI-STATE, see {@see isInert()}
 * @property array<string,string>|null $label_override    locale => literal label; never []
 * @property int|null                  $position          NULL = no stated opinion, not "first"
 * @property string|null               $moved_to_group    always NULL when is_group
 * @property string|null               $icon_override
 * @property list<string>|null         $active_override   never non-null for a core-sourced node
 * @property \Illuminate\Support\Carbon|null $missing_since
 * @property string|null               $missing_reason
 * @property int|null                  $updated_by_user_id
 * @property \Illuminate\Support\Carbon $created_at
 * @property \Illuminate\Support\Carbon $updated_at
 * @property string                    $identity_hash
 */
class MenuOverride extends Model
{
    /** Why the last build could not resolve {@see $key}. Total set; the UI match()es it. */
    public const MISSING_REASON_UNKNOWN_KEY = 'unknown_key';
    public const MISSING_REASON_UNKNOWN_SURFACE = 'unknown_surface';

    /** @var list<string> */
    public const MISSING_REASONS = [
        self::MISSING_REASON_UNKNOWN_KEY,
        self::MISSING_REASON_UNKNOWN_SURFACE,
    ];

    protected $table = 'acelle_menu_overrides';

    /**
     * identity_hash is deliberately absent: it is derived, never assigned by a
     * caller, and the saving hook below is its only writer.
     *
     * @var list<string>
     */
    protected $fillable = [
        'surface', 'key', 'is_group', 'is_hidden', 'label_override', 'position',
        'moved_to_group', 'icon_override', 'active_override',
        'missing_since', 'missing_reason', 'updated_by_user_id',
    ];

    /** @var array<string,string> */
    protected $casts = [
        'is_group'        => 'boolean',
        'is_hidden'       => 'boolean',
        'label_override'  => 'array',
        'active_override' => 'array',
        'position'        => 'integer',
        'missing_since'   => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saving(static function (self $row): void {
            $surface = $row->surface;
            $key = $row->key;

            // Not defensive padding: a row without a surface or a key has no identity,
            // and hashing the empty string would give it a PLAUSIBLE one that silently
            // collides with every other such row and never matches a real node. Refuse
            // at the write instead of storing something the applier cannot use.
            if (!is_string($surface) || $surface === '' || !is_string($key) || $key === '') {
                throw new \LogicException(
                    'MenuOverride requires a non-empty surface and key before it can be saved; got surface='
                    .var_export($surface, true).' key='.var_export($key, true)
                );
            }

            $row->identity_hash = self::identityHash($surface, $key);
        });
    }

    /**
     * THE natural key of a row, as a fixed-width ASCII column.
     *
     * Same construction as NavFaults': one hash column instead of a wide composite
     * UNIQUE, because a (surface, key) UNIQUE is 924 bytes under utf8mb4 and fails
     * with error 1071 on an InnoDB COMPACT/REDUNDANT table.
     */
    public static function identityHash(string $surface, string $key): string
    {
        return hash('sha256', $surface.'|'.$key);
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
     * Rows the last build could not resolve — the "Needs attention" panel's input.
     *
     * @param  Builder<self> $q
     * @return Builder<self>
     */
    public function scopeMissing(Builder $q): Builder
    {
        return $q->whereNotNull('missing_since');
    }

    /**
     * Order by the administrator's stated position.
     *
     * Rows with a NULL position carry no opinion and are EXCLUDED BY THE CALLER, not
     * here: NavTree::reorder() is partial-order-with-append, so feeding it a NULL-position
     * key would assert an order the administrator never asked for.
     *
     * @param  Builder<self> $q
     * @return Builder<self>
     */
    public function scopeOrdered(Builder $q): Builder
    {
        return $q->orderBy('position');
    }

    /**
     * True when this row stores nothing an applier would act on.
     *
     * Orphan state (missing_since / missing_reason) is intentionally NOT consulted:
     * it is a record ABOUT a stored edit, so a row that is otherwise inert has no
     * edit left to be missing and must go. updated_by_user_id likewise records who,
     * not what.
     */
    public function isInert(): bool
    {
        // `is_hidden` is a TRI-STATE since W1.1: NULL = the admin stated no
        // opinion · true = they hide it (NavTree::hide) · false = they un-hide
        // it, overruling a contributor that hid it (NavTree::unhide). Only NULL
        // is inert. A stored `false` IS an instruction — it is what keeps a node
        // visible against a plugin that hides it on every render — so treating
        // it as "nothing stored" here would delete the row and let the node go
        // back to hidden the moment the admin saved any other field.
        //
        // The column is `is_hidden` and not `hidden` for a separate reason worth
        // keeping: `hidden` is a real declared Eloquent property
        // (HidesAttributes::$hidden), so `$this->hidden` resolved to that array
        // and never to the column, `[] === false` is false, and this method
        // always answered false — "Reset to default" left an all-neutral row
        // behind for ever.
        return $this->is_hidden === null
            && $this->label_override === null
            && $this->position === null
            && $this->moved_to_group === null
            && $this->icon_override === null
            && $this->active_override === null;
    }
}
