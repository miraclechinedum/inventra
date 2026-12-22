<?php

namespace App\Http\Requests\SuperAdmin;

use App\Models\PlatformAuditLog;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;

/** Filters for the platform activity table on the Overview. */
class ActivityIndexRequest extends ListingRequest
{
    protected function sortable(): array
    {
        return [
            'date' => 'created_at',
            'administrator' => 'actor_name',
            'activity' => 'action',
        ];
    }

    protected function defaultSort(): string
    {
        return 'date';
    }

    protected function listingRoute(): string
    {
        return 'super-admin.dashboard';
    }

    protected function filterRules(): array
    {
        return [
            'from' => ['nullable', 'string', 'date_format:Y-m-d'],
            'to' => ['nullable', 'string', 'date_format:Y-m-d', 'after_or_equal:from'],
            'type' => ['nullable', 'string', Rule::in(array_keys(PlatformAuditLog::labels()))],
            'admin' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function from(): ?CarbonImmutable
    {
        return $this->utcStartOf('from');
    }

    public function to(): ?CarbonImmutable
    {
        return $this->utcEndOf('to');
    }

    public function type(): string
    {
        return $this->filter('type');
    }

    public function adminId(): ?int
    {
        $admin = $this->filter('admin');

        return $admin === '' ? null : (int) $admin;
    }
}
