<?php

namespace App\Http\Requests\SuperAdmin;

use Illuminate\Validation\Rule;

/** Platform administrators: a different identity from business users, listed on its own. */
class PlatformAdminIndexRequest extends ListingRequest
{
    protected function sortable(): array
    {
        return [
            'name' => 'name',
            'email' => 'email',
            'last_sign_in' => 'last_login_at',
            'created' => 'created_at',
        ];
    }

    protected function defaultSort(): string
    {
        return 'created';
    }

    protected function listingRoute(): string
    {
        return 'super-admin.users.platform';
    }

    protected function filterRules(): array
    {
        return ['status' => ['nullable', 'string', Rule::in(['active', 'inactive'])]];
    }

    public function status(): string
    {
        return $this->filter('status');
    }
}
