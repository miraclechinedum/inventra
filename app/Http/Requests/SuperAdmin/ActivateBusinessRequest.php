<?php

namespace App\Http\Requests\SuperAdmin;

class ActivateBusinessRequest extends PlatformRequest
{
    public function rules(): array
    {
        return [
            'reason' => ['nullable', 'string', 'max:255'],
            'confirm' => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return ['confirm.accepted' => 'Confirm that this business may sign in again.'];
    }

    public function reason(): ?string
    {
        $reason = trim((string) $this->validated('reason'));

        return $reason === '' ? null : $reason;
    }
}
