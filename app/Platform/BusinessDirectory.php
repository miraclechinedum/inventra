<?php

namespace App\Platform;

use App\Enums\SaleStatus;
use App\Enums\UserRole;
use App\Http\Requests\SuperAdmin\BusinessIndexRequest;
use App\Models\AuditLog;
use App\Models\Business;
use App\Models\BusinessSetting;
use App\Models\BusinessSubscription;
use App\Models\PlatformAuditLog;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Read-only views of Businesses for the platform portal.
 *
 * Every tenant-owned read names its Business explicitly through acrossBusinesses()->where(...), so
 * one Business's records can never be shown on another's page, and no CurrentBusiness is set. Only
 * identity, status, counts and event names are read: never a tenant's customers, prices or stock.
 */
class BusinessDirectory
{
    public const USERS_SHOWN = 50;

    public const EVENTS_SHOWN = 10;

    public function paginate(BusinessIndexRequest $request): LengthAwarePaginator
    {
        return Business::query()
            ->select(['businesses.id', 'businesses.name', 'businesses.status', 'businesses.created_at'])
            ->withCount('users')
            ->when($request->status(), fn (Builder $query, $status) => $query->where('businesses.status', $status->value))
            ->when($request->search() !== '', function (Builder $query) use ($request): void {
                $id = ltrim($request->search(), '#');
                $query->where(function (Builder $scope) use ($request, $id): void {
                    $scope->where('businesses.name', 'like', $request->likePattern())
                        ->when(ctype_digit($id), fn (Builder $inner) => $inner->orWhere('businesses.id', (int) $id));
                });
            })
            ->orderBy($request->sortColumn(), $request->direction())
            ->orderByDesc('businesses.id')
            ->paginate(BusinessIndexRequest::PER_PAGE)
            ->withQueryString();
    }

    /** @return array<string, mixed> */
    public function details(Business $business): array
    {
        $id = $business->getKey();

        return [
            'profile' => BusinessSetting::query()->where('business_id', $id)->first([
                'business_name', 'legal_name', 'business_type', 'currency', 'tax_number', 'business_phone',
                'business_email', 'business_address', 'city', 'state', 'updated_at',
            ]),
            'users' => User::query()
                ->where('business_id', $id)
                ->orderByRaw("FIELD(role, 'admin', 'manager', 'sales_rep')")
                ->orderBy('name')
                ->limit(self::USERS_SHOWN)
                ->get(['id', 'name', 'email', 'role', 'status', 'created_at', 'last_login_at']),
            'userCount' => User::query()->where('business_id', $id)->count(),
            'roleCounts' => User::query()->where('business_id', $id)->toBase()->selectRaw('role, COUNT(*) as aggregate')->groupBy('role')->pluck('aggregate', 'role'),
            'owner' => User::query()->where('business_id', $id)->where('role', UserRole::Admin->value)->orderBy('created_at')->orderBy('id')->first(['id', 'name', 'email', 'email_verified_at', 'email_verification_required']),
            'subscription' => BusinessSubscription::forBusiness($business)?->load('plan:id,name,key'),
            'lastSuspension' => PlatformAuditLog::query()
                ->where('target_type', 'Business')->where('target_id', $id)->where('action', 'business.suspended')
                ->latest('created_at')->latest('id')->first(),
            'platformHistory' => PlatformAuditLog::query()
                ->where('target_type', 'Business')->where('target_id', $id)
                ->latest('created_at')->latest('id')->limit(self::EVENTS_SHOWN)->get(),
            'recentEvents' => AuditLog::acrossBusinesses()->where('business_id', $id)
                ->latest('created_at')->latest('id')->limit(self::EVENTS_SHOWN)
                ->get(['id', 'action', 'actor_name_snapshot', 'created_at']),
            'completedSales' => Sale::acrossBusinesses()->where('business_id', $id)->where('status', SaleStatus::Completed->value)->count(),
            'lastSaleDate' => Sale::acrossBusinesses()->where('business_id', $id)->max('sale_date'),
        ];
    }
}
