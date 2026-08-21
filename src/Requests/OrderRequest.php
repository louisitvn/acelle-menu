<?php

declare(strict_types=1);

namespace Acelle\Menu\Requests;

use Acelle\Menu\Dto\OrderEdit;
use Acelle\Menu\Rules\NavNodeKnown;
use Acelle\Menu\Support\SurfaceNodes;
use App\Services\Nav\NavSurface;
use Illuminate\Validation\Validator;

/**
 * One saved ordering, submitted by either of the two paths the order form has.
 *
 *   With JavaScript — the row buttons rewrite the hidden `ordered_keys[]` list
 *   in the DOM and the admin clicks Save order once. Nothing here is set except
 *   the list itself.
 *
 *   Without JavaScript — the same ↑ / ↓ buttons are real submit buttons and the
 *   SERVER performs the single-step move against the submitted list. This is a
 *   working degradation path, not a stub that quietly does nothing: the request
 *   arrives with the list in its current order plus the one key to move, and
 *   leaves with the list in its new order.
 *
 * BUILD-SPEC §8 spells the controls `name="move" value="up|down"`. That cannot
 * work: a submit button transmits only its OWN name/value pair, so "which row"
 * has nowhere to ride. The controls are therefore `name="move_up"` /
 * `name="move_down"` with the row's key as the value — one control per row,
 * same behaviour, and the key travels with the verb.
 */
final class OrderRequest extends AdminRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $surface = $this->surfaceFromRoute();

        return [
            // '' is a real, meaningful value here — "order the sections
            // themselves" — so the field is nullable and its meaning is decided
            // in groupKey() rather than by a rule that would treat '' as absent.
            'group_key' => ['nullable', 'string', 'max:191'],

            'ordered_keys'   => ['required', 'array', 'min:1'],
            'ordered_keys.*' => ['required', 'string', 'max:191', new NavNodeKnown($surface)],

            'move_up'   => ['nullable', 'string', 'max:191'],
            'move_down' => ['nullable', 'string', 'max:191'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v): void {
            if ($v->errors()->isNotEmpty()) {
                return;
            }

            $surface  = $this->surfaceFromRoute();
            $submitted = $this->submittedKeys();

            if (count(array_unique($submitted)) !== count($submitted)) {
                $v->errors()->add('ordered_keys', trans('menu::messages.error.order_duplicate_key'));

                return;
            }

            $this->checkMembership($v, $surface, $submitted);

            if ($v->errors()->isNotEmpty()) {
                return;
            }

            $this->checkSingleStepMove($v, $submitted);
        });
    }

    public function toDto(): OrderEdit
    {
        return new OrderEdit(
            surface: $this->surfaceFromRoute(),
            groupKey: $this->groupKey(),
            orderedKeys: $this->orderedKeys(),
        );
    }

    /**
     * null = the sections themselves are being ordered.
     *
     * The form posts an empty string for that case, and '' is turned into null
     * here — once, in one place — so nothing downstream has to remember which
     * spelling of "no group" it is looking at.
     */
    public function groupKey(): ?string
    {
        $raw = $this->input('group_key');

        if (!is_string($raw) || trim($raw) === '') {
            return null;
        }

        return trim($raw);
    }

    /**
     * The final order: the submitted list, with the no-JS single-step move
     * already applied to it.
     *
     * @return list<string>
     */
    public function orderedKeys(): array
    {
        $keys = $this->submittedKeys();
        $move = $this->requestedMove();

        if ($move === null) {
            return $keys;
        }

        [$key, $offset] = $move;

        $from = array_search($key, $keys, true);

        // false and an out-of-range destination are both refused by
        // checkSingleStepMove() before this runs; reaching either here means the
        // validator did not run, which is a defect worth naming rather than a
        // state to smooth over.
        if ($from === false) {
            throw new \LogicException("OrderRequest::orderedKeys() asked to move '{$key}', which is not in the submitted order.");
        }

        $to = $from + $offset;

        if ($to < 0 || $to >= count($keys)) {
            throw new \LogicException("OrderRequest::orderedKeys() asked to move '{$key}' past the end of the list.");
        }

        [$keys[$from], $keys[$to]] = [$keys[$to], $keys[$from]];

        return array_values($keys);
    }

    /** @return list<string> */
    private function submittedKeys(): array
    {
        $raw = $this->input('ordered_keys');

        if (!is_array($raw)) {
            return [];
        }

        $keys = [];

        foreach ($raw as $key) {
            // Non-strings are refused by the `ordered_keys.*` string rule, which
            // runs first; this loop only shapes input the rules accepted.
            if (is_string($key)) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    /**
     * The single-step move the no-JS path asked for.
     *
     * @return array{0: string, 1: int}|null [key, -1 for up | +1 for down]
     */
    private function requestedMove(): ?array
    {
        $up   = $this->input('move_up');
        $down = $this->input('move_down');

        if (is_string($up) && $up !== '') {
            return [$up, -1];
        }

        if (is_string($down) && $down !== '') {
            return [$down, 1];
        }

        return null;
    }

    /**
     * Every key belongs to the thing being ordered.
     *
     * NavTree::reorder() reorders the items INSIDE one group and
     * reorderGroups() reorders the groups; a key from the wrong level would
     * store a position that can never be applied, and the applier would then
     * report it as a missing target — a fault caused by this form, not by an
     * upgrade.
     *
     * @param list<string> $submitted
     */
    private function checkMembership(Validator $v, NavSurface $surface, array $submitted): void
    {
        $groupKey = $this->groupKey();

        if ($groupKey === null) {
            foreach ($submitted as $key) {
                if (SurfaceNodes::isGroup($surface, $key) !== true) {
                    $v->errors()->add('ordered_keys', trans('menu::messages.error.order_not_a_group', [
                        'key' => $key,
                    ]));
                }
            }

            return;
        }

        // One tree, so one resolution. This used to fall back to the applied
        // tree because a section this plugin CREATED was absent from the
        // suspended-applier baseline; there is no second tree to fall back to
        // any more, and no hidden section to miss either.
        $canonicalGroup = SurfaceNodes::canonical($surface, $groupKey);

        if ($canonicalGroup === null || SurfaceNodes::isGroup($surface, $groupKey) !== true) {
            $v->errors()->add('group_key', trans('menu::messages.error.anchor_not_a_group', [
                'key' => $groupKey,
            ]));

            return;
        }

        foreach ($submitted as $key) {
            if (SurfaceNodes::isGroup($surface, $key) !== false
                || SurfaceNodes::groupOf($surface, $key) !== $canonicalGroup) {
                $v->errors()->add('ordered_keys', trans('menu::messages.error.order_wrong_group', [
                    'key'   => $key,
                    'group' => $groupKey,
                ]));
            }
        }
    }

    /**
     * @param list<string> $submitted
     */
    private function checkSingleStepMove(Validator $v, array $submitted): void
    {
        $up   = $this->input('move_up');
        $down = $this->input('move_down');

        $upAsked   = is_string($up) && $up !== '';
        $downAsked = is_string($down) && $down !== '';

        if ($upAsked && $downAsked) {
            $v->errors()->add('move_up', trans('menu::messages.error.move_ambiguous'));

            return;
        }

        $move = $this->requestedMove();

        if ($move === null) {
            return;
        }

        [$key, $offset] = $move;

        $from = array_search($key, $submitted, true);

        if ($from === false) {
            $v->errors()->add('ordered_keys', trans('menu::messages.error.move_unknown_key', ['key' => $key]));

            return;
        }

        $to = $from + $offset;

        // Refused rather than treated as a no-op. A no-op would answer a click
        // with a "New order saved." banner and no change on screen, which is
        // indistinguishable from the save having failed.
        if ($to < 0 || $to >= count($submitted)) {
            $v->errors()->add('ordered_keys', trans('menu::messages.error.move_out_of_range', ['key' => $key]));
        }
    }
}
