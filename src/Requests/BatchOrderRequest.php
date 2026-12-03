<?php

declare(strict_types=1);

namespace Acelle\Menu\Requests;

use Acelle\Menu\Dto\OrderEdit;
use Acelle\Menu\Rules\NavNodeKnown;
use Acelle\Menu\Support\OrderScopeCheck;
use Illuminate\Validation\Validator;

/**
 * Every order the admin changed on the page, saved by the ONE Save order button.
 *
 *   sections[]           the sections in their new order — present only when
 *                        the admin reordered the sections
 *   entries[<section>][] the entries of one section in their new order — one
 *                        list per section whose entries the admin reordered
 *
 * ONLY CHANGED SCOPES ARE SENT, and that is a contract, not an optimisation:
 * OverrideWriter::reorder() stores a position for every key it is given, so a
 * scope sent unchanged would be pinned to today's declared order, and an entry
 * a later release adds or moves in that section would no longer follow the
 * application. The page script sends a scope only when its order differs from
 * the one the page was rendered with.
 *
 * Each scope is checked exactly as OrderRequest checks its one scope
 * (OrderScopeCheck). One bad scope refuses the whole save, and nothing is
 * written: the writer runs every scope in one transaction.
 *
 * The single-step move without JavaScript stays on OrderRequest; this request is
 * only ever built by the page script.
 */
final class BatchOrderRequest extends AdminRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $surface = $this->surfaceFromRoute();

        return [
            'sections'    => ['sometimes', 'array', 'min:1'],
            'sections.*'  => ['required', 'string', 'max:191', new NavNodeKnown($surface)],
            'entries'     => ['sometimes', 'array', 'min:1'],
            'entries.*'   => ['required', 'array', 'min:1'],
            'entries.*.*' => ['required', 'string', 'max:191', new NavNodeKnown($surface)],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v): void {
            if ($v->errors()->isNotEmpty()) {
                return;
            }

            if (!$this->has('sections') && !$this->has('entries')) {
                // The button is only shown when something changed, so an empty
                // save is a broken page script, and saying "saved" to it would
                // hide that.
                $v->errors()->add('sections', trans('menu::messages.error.order_nothing_to_save'));

                return;
            }

            foreach ($this->toDtos() as $edit) {
                $field  = $edit->groupKey === null ? 'sections' : 'entries.' . $edit->groupKey;
                $errors = OrderScopeCheck::errors($edit->surface, $edit->groupKey, $edit->orderedKeys);

                foreach ([...$errors['group'], ...$errors['keys']] as $message) {
                    $v->errors()->add($field, $message);
                }
            }
        });
    }

    /**
     * One OrderEdit per scope sent: the sections first, then each section's
     * entries in the order they were sent.
     *
     * @return list<OrderEdit>
     */
    public function toDtos(): array
    {
        $surface = $this->surfaceFromRoute();
        $edits   = [];

        if ($this->has('sections')) {
            $edits[] = new OrderEdit($surface, null, $this->keyList($this->input('sections')));
        }

        if ($this->has('entries')) {
            /** @var array<string, mixed> $entries the `entries` rule made it an array */
            $entries = $this->input('entries');

            foreach ($entries as $groupKey => $keys) {
                // An integer array key is a section key PHP turned into an int
                // (a key spelled "0"); the stored key is the string.
                $edits[] = new OrderEdit($surface, (string) $groupKey, $this->keyList($keys));
            }
        }

        return $edits;
    }

    /**
     * @return list<string>
     */
    private function keyList(mixed $raw): array
    {
        // Shaped only after the rules ran: `sections.*` / `entries.*.*` already
        // refused anything but strings, so this cannot drop a value silently.
        return array_values(array_filter((array) $raw, 'is_string'));
    }
}
