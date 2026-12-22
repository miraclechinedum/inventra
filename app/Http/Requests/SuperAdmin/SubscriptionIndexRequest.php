<?php

namespace App\Http\Requests\SuperAdmin;

use App\Enums\SubscriptionStatus;
use Illuminate\Validation\Rule;

class SubscriptionIndexRequest extends ListingRequest
{
    protected function sortable(): array
    {
        return [
            'business' => 'businesses.name',
            'plan' => 'plans.name',
            'status' => 'business_subscriptions.status',
            'started' => 'business_subscriptions.created_at',
            'trial_ends' => 'business_subscriptions.trial_ends_at',
            'period_ends' => 'business_subscriptions.current_period_ends_at',
        ];
    }

    protected function defaultSort(): string
    {
        return 'started';
    }

    protected function listingRoute(): string
    {
        return 'super-admin.subscriptions.index';
    }

    protected function filterRules(): array
    {
        return [
            'status' => ['nullable', 'string', Rule::enum(SubscriptionStatus::class)],
            'plan' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function status(): ?SubscriptionStatus
    {
        return SubscriptionStatus::tryFrom($this->filter('status'));
    }

    public function planId(): ?int
    {
        $plan = $this->filter('plan');

        return $plan === '' ? null : (int) $plan;
    }
}
