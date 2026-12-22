<?php

namespace App\Http\Requests\SuperAdmin;

class SuspendBusinessRequest extends PlatformRequest
{
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:5', 'max:255'],
            'confirm' => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'reason.required' => 'Give a reason for the suspension.',
            'reason.min' => 'Give a reason for the suspension.',
            'confirm.accepted' => 'Confirm that every account of this business will be signed out.',
        ];
    }

    public function reason(): string
    {
        return trim((string) $this->validated('reason'));
    }
}
