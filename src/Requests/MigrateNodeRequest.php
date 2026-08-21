<?php

declare(strict_types=1);

namespace Acelle\Menu\Requests;

use Acelle\Menu\Rules\NavNodeKnown;
use App\Services\Nav\NavSurface;
use Illuminate\Validation\Validator;

/**
 * Move a stored customisation from a key that is gone onto the key that
 * replaced it.
 *
 * `from` is validated for shape only — it is by definition a key the menu no
 * longer declares, so any existence rule on it would refuse every legitimate
 * migration. `to` is validated with NavNodeKnown, the union oracle, which is
 * exactly the set OverrideWriter::migrateKey() stands behind: a node the
 * application declares, INCLUDING one the admin has hidden (moving a
 * customisation onto a hidden node is how you carry a rename across an upgrade
 * before un-hiding it) and one the admin created (which the "Point it at" select
 * has always offered, because liveKeys unions both catalogs).
 */
final class MigrateNodeRequest extends AdminRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'from' => ['required', 'string', 'max:191'],
            'to'   => ['required', 'string', 'max:191', new NavNodeKnown($this->surfaceFromRoute())],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v): void {
            if ($v->errors()->isNotEmpty()) {
                return;
            }

            // Migrating a key onto itself is not a harmless no-op: it would
            // clear missing_since and declare the orphan repaired while the
            // stored row still points at the key that vanished.
            if ($this->from() === $this->to()) {
                $v->errors()->add('to', trans('menu::messages.error.migrate_same_key'));
            }
        });
    }

    public function surface(): NavSurface
    {
        return $this->surfaceFromRoute();
    }

    public function from(): string
    {
        return (string) $this->input('from');
    }

    public function to(): string
    {
        return (string) $this->input('to');
    }
}
