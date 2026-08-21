<?php

declare(strict_types=1);

namespace Acelle\Menu\Requests;

use Acelle\Menu\Models\MenuCustomItem;
use App\Services\Nav\NavSurface;
use Illuminate\Validation\Validator;

/**
 * Creating a menu item or a whole section.
 *
 * The identifier is chosen once, here, and never again — see
 * CustomItemFormRequest for why.
 */
final class StoreCustomItemRequest extends CustomItemFormRequest
{
    public function surface(): NavSurface
    {
        return $this->surfaceFromRoute();
    }

    public function isGroup(): bool
    {
        return $this->boolean('is_group');
    }

    public function slug(): string
    {
        return strtolower(trim((string) $this->input('slug')));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return parent::rules() + [
            'is_group' => ['required', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        parent::withValidator($validator);

        $validator->after(function (Validator $v): void {
            if ($v->errors()->has('slug')) {
                return;
            }

            // Checked against the KEY, not the slug: the key is what every
            // anchor, override row and ordering row will point at, and it is
            // what NavTree::assertKeyFree() refuses a duplicate of at render.
            // Refusing here turns "the whole Menu Manager contribution rolled
            // back with a DuplicateNavKey" into a sentence under a form field.
            if (MenuCustomItem::where('key', MenuCustomItem::keyForSlug($this->slug()))->exists()) {
                $v->errors()->add('slug', trans('menu::messages.error.slug_taken', [
                    'slug' => $this->slug(),
                ]));
            }
        });
    }

    /** @return array<int, mixed> */
    protected function slugRules(): array
    {
        return [
            'required',
            'string',
            // Deliberately narrower than the suffix NavKey::PLUGIN_PATTERN
            // allows, which also permits dots. A dot in a custom slug reads like
            // core's `group.item` convention and would invite an admin to
            // believe the part before it means something. It does not.
            'regex:/^[a-z][a-z0-9_]{1,48}$/',
        ];
    }
}
