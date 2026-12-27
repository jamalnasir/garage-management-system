<?php

namespace App\Http\Requests\Concerns;

/**
 * For forms that use the make and model dropdowns. "Not listed" sends a
 * marker in the dropdown and the typed name beside it; this puts the
 * typed name where the rest of the request expects the make and model.
 */
trait PicksVehicle
{
    protected function resolveVehiclePicker(): void
    {
        foreach (['make', 'model'] as $field) {
            if ($this->input($field) === '__other') {
                $this->merge([$field => trim((string) $this->input("{$field}_other")) ?: null]);
            }
        }
    }
}
