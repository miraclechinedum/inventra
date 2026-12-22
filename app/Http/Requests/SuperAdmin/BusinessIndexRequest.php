<?php

namespace App\Http\Requests\SuperAdmin;

use App\Enums\BusinessStatus;
use Illuminate\Validation\Rule;

class BusinessIndexRequest extends ListingRequest
{
    protected function sortable(): array
    {
        return [
            'name' => 'businesses.name',
            'registered' => 'businesses.created_at',
            'status' => 'businesses.status',
            'users' => 'users_count',
        ];
    }

    protected function defaultSort(): string
    {
        return 'registered';
    }

    protected function listingRoute(): string
    {
        return 'super-admin.businesses.index';
    }

    protected function filterRules(): array
    {
        return ['status' => ['nullable', 'string', Rule::enum(BusinessStatus::class)]];
    }

    public function status(): ?BusinessStatus
    {
        return BusinessStatus::tryFrom($this->filter('status'));
    }
}
