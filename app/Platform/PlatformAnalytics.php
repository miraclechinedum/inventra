<?php

namespace App\Platform;

use App\Enums\BusinessStatus;
use App\Enums\SaleStatus;
use App\Models\Business;
use App\Models\BusinessSubscription;
use App\Models\Sale;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Platform-wide analytics from stored records, for a window of business-timezone dates.
 *
 * Counts only. There is no payment ledger for subscriptions, so no revenue, MRR, ARR or conversion
 * figure exists to report, and tenant sale amounts are not totalled across businesses. Registrations
 * are bucketed by their timestamp converted to the business timezone; sale activity by each Sale's
 * own business date. Every figure is platform-wide: rows are counted, never attributed to the wrong
 * Business, and no CurrentBusiness is involved.
 */
class PlatformAnalytics
{
    /** Ranges longer than this are bucketed by month rather than by day. */
    public const DAILY_LIMIT = 62;

    /** @return array<string, mixed> */
    public function report(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $timezone = config('business.timezone');
        $from = $from->setTimezone($timezone)->startOfDay();
        $to = $to->setTimezone($timezone)->startOfDay();
        $monthly = $from->diffInDays($to) + 1 > self::DAILY_LIMIT;
        $window = [$from->utc(), $to->endOfDay()->utc()];

        $businessDates = Business::query()->toBase()->whereBetween('created_at', $window)->pluck('created_at');
        $userDates = User::query()->toBase()->whereBetween('created_at', $window)->pluck('created_at');
        $completedSales = Sale::acrossBusinesses()
            ->where('status', SaleStatus::Completed->value)
            ->whereBetween('sale_date', [$from->toDateString(), $to->toDateString()]);
        $salesByDate = (clone $completedSales)->toBase()
            ->selectRaw('sale_date, COUNT(*) as aggregate')
            ->groupBy('sale_date')
            ->pluck('aggregate', 'sale_date');

        $byStatus = Business::query()->toBase()->selectRaw('status, COUNT(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status');

        return [
            'monthly' => $monthly,
            'totals' => [
                'businesses' => (int) $byStatus->sum(),
                'active' => (int) ($byStatus[BusinessStatus::Active->value] ?? 0),
                'suspended' => (int) ($byStatus[BusinessStatus::Suspended->value] ?? 0),
                'users' => User::query()->count(),
            ],
            'period' => [
                'businesses' => $businessDates->count(),
                'users' => $userDates->count(),
                'sales' => (int) $salesByDate->sum(),
                'tradingBusinesses' => (clone $completedSales)->distinct()->count('business_id'),
            ],
            'series' => [
                'businesses' => $this->series($this->countTimestamps($businessDates, $monthly), $from, $to, $monthly),
                'users' => $this->series($this->countTimestamps($userDates, $monthly), $from, $to, $monthly),
                'sales' => $this->series($this->countDates($salesByDate, $monthly), $from, $to, $monthly),
            ],
            'usersByRole' => $this->countsBy(User::query()->toBase(), 'role'),
            'usersByStatus' => $this->countsBy(User::query()->toBase(), 'status'),
            'subscriptionsByStatus' => $this->countsBy(BusinessSubscription::acrossBusinesses()->toBase(), 'status'),
        ];
    }

    /** @return array<string, int> bucket key => count */
    private function countTimestamps(Collection $timestamps, bool $monthly): array
    {
        $timezone = config('business.timezone');

        return $timestamps
            ->map(fn ($value): string => CarbonImmutable::parse($value, 'UTC')->setTimezone($timezone)->format($monthly ? 'Y-m' : 'Y-m-d'))
            ->countBy()
            ->all();
    }

    /** @return array<string, int> */
    private function countDates(Collection $countsByDate, bool $monthly): array
    {
        $buckets = [];

        foreach ($countsByDate as $date => $count) {
            $key = $monthly ? substr((string) $date, 0, 7) : substr((string) $date, 0, 10);
            $buckets[$key] = ($buckets[$key] ?? 0) + (int) $count;
        }

        return $buckets;
    }

    /**
     * Every bucket in the window, in order, including the empty ones.
     *
     * @param  array<string, int>  $counts
     * @return array{points: array<int, array{key: string, label: string, value: int}>, max: int, total: int}
     */
    private function series(array $counts, CarbonImmutable $from, CarbonImmutable $to, bool $monthly): array
    {
        $points = [];
        $cursor = $monthly ? $from->startOfMonth() : $from;

        while ($cursor->lessThanOrEqualTo($to)) {
            $key = $cursor->format($monthly ? 'Y-m' : 'Y-m-d');
            $points[] = ['key' => $key, 'label' => $cursor->format($monthly ? 'M Y' : 'j M'), 'value' => (int) ($counts[$key] ?? 0)];
            $cursor = $monthly ? $cursor->addMonthNoOverflow() : $cursor->addDay();
        }

        $values = array_column($points, 'value');

        return ['points' => $points, 'max' => $values === [] ? 0 : max($values), 'total' => array_sum($values)];
    }

    /** @return array<string, int> */
    private function countsBy($query, string $column): array
    {
        return $query->selectRaw($column.', COUNT(*) as aggregate')
            ->groupBy($column)
            ->orderBy($column)
            ->pluck('aggregate', $column)
            ->map(fn ($count): int => (int) $count)
            ->all();
    }
}
