<?php

declare(strict_types=1);

namespace Acelle\Menu\Requests;

use App\Services\Nav\NavSurface;

/**
 * "Restore this node to what the application declares" — delete the stored row.
 *
 * The key carries NO existence rule, and that is the point: the loudest reason
 * to reset a customisation is that the node it decorates no longer exists. A
 * NavNodeKnown here would make an orphan row permanently unremovable through
 * the UI, which is the exact state the "Needs attention" panel exists to clear.
 */
final class ResetNodeRequest extends AdminRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'key' => ['required', 'string', 'max:191'],
        ];
    }

    public function surface(): NavSurface
    {
        return $this->surfaceFromRoute();
    }

    public function key(): string
    {
        return (string) $this->input('key');
    }
}
