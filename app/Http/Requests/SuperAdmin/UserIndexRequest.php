<?php

namespace App\Http\Requests\SuperAdmin;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use Illuminate\Validation\Rule;

/** Business user accounts across every Business. */
class UserIndexRequest extends ListingRequest
{
    protected function sortable(): array
    {
        return [
            'name' => 'users.name',
            'email' => 'users.email',
            'business' => 'business_name',
            'role' => 'users.role',
            'status' => 'users.status',
            'registered' => 'users.created_at',
        ];
    }

    protected function defaultSort(): string
    {
        return 'registered';
    }

    protected function listingRoute(): string
    {
        return 'super-admin.users.index';
    }

    protected function filterRules(): array
    {
        return [
            'business' => ['nullable', 'integer', 'min:1'],
            'role' => ['nullable', 'string', Rule::enum(UserRole::class)],
            'status' => ['nullable', 'string', Rule::enum(UserStatus::class)],
        ];
    }

    public function businessId(): ?int
    {
        $business = $this->filter('business');

        return $business === '' ? null : (int) $business;
    }

    public function role(): ?UserRole
    {
        return UserRole::tryFrom($this->filter('role'));
    }

    public function status(): ?UserStatus
    {
        return UserStatus::tryFrom($this->filter('status'));
    }
}
