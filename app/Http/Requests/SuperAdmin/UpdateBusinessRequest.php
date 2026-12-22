<?php

namespace App\Http\Requests\SuperAdmin;

/** The platform may change a Business's account name; nothing else about the tenant. */
class UpdateBusinessRequest extends PlatformRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => preg_replace('/\s+/u', ' ', trim($this->input('name')))]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
        ];
    }

    public function name(): string
    {
        return (string) $this->validated('name');
    }
}
