<?php

namespace App\Http\Requests;

class UpdateJobCardRequest extends StoreJobCardRequest
{
    public function rules(): array
    {
        $rules = parent::rules();

        unset($rules['vehicle_id']);

        return [
            ...$rules,
            'diagnosis' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
