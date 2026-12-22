<?php

namespace App\Platform;

use App\Http\Requests\SuperAdmin\SubscriptionIndexRequest;
use App\Models\BusinessSubscription;
use App\Models\Plan;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Read-only view of every Business's subscription and the plan catalogue.
 *
 * Subscriptions change only through App\Subscriptions\SubscriptionLifecycle, and there is no payment
 * integration yet, so nothing here changes a plan or a status and no billing figure is derived.
 */
class SubscriptionDirectory
{
    public function paginate(SubscriptionIndexRequest $request): LengthAwarePaginator
    {
        return BusinessSubscription::acrossBusinesses()
            ->join('businesses', 'businesses.id', '=', 'business_subscriptions.business_id')
            ->join('plans', 'plans.id', '=', 'business_subscriptions.plan_id')
            ->select([
                'business_subscriptions.*',
                'businesses.name as business_name',
                'businesses.status as business_status',
                'plans.name as plan_name',
            ])
            ->when($request->status(), fn (Builder $query, $status) => $query->where('business_subscriptions.status', $status->value))
            ->when($request->planId(), fn (Builder $query, int $plan) => $query->where('business_subscriptions.plan_id', $plan))
            ->when($request->search() !== '', function (Builder $query) use ($request): void {
                $id = ltrim($request->search(), '#');
                $query->where(fn (Builder $scope) => $scope
                    ->where('businesses.name', 'like', $request->likePattern())
                    ->orWhere('plans.name', 'like', $request->likePattern())
                    ->when(ctype_digit($id), fn (Builder $inner) => $inner->orWhere('businesses.id', (int) $id)));
            })
            ->orderBy($request->sortColumn(), $request->direction())
            ->orderByDesc('business_subscriptions.id')
            ->paginate(SubscriptionIndexRequest::PER_PAGE)
            ->withQueryString();
    }

    /** @return Collection<int, Plan> */
    public function plans(): Collection
    {
        return Plan::query()
            ->select('plans.*')
            ->addSelect(['subscriptions_count' => BusinessSubscription::acrossBusinesses()
                ->selectRaw('COUNT(*)')
                ->whereColumn('business_subscriptions.plan_id', 'plans.id')])
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();
    }

    /** @return Collection<string, int> subscription status => count */
    public function statusCounts(): Collection
    {
        return BusinessSubscription::acrossBusinesses()->toBase()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status')
            ->map(fn ($count): int => (int) $count);
    }
}
