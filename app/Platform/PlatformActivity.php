<?php

namespace App\Platform;

use App\Http\Requests\SuperAdmin\ActivityIndexRequest;
use App\Models\PlatformAdmin;
use App\Models\PlatformAuditLog;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Read-only listing of the platform audit trail for the Overview.
 *
 * Rows are shown as recorded: the actor and target come from the snapshots taken when the entry was
 * written, and every stored value has already been redacted by PlatformAuditLogger. Nothing here
 * writes, and the stored metadata and before/after values are not part of the table at all.
 */
class PlatformActivity
{
    public function paginate(ActivityIndexRequest $request): LengthAwarePaginator
    {
        return PlatformAuditLog::query()
            ->select(['id', 'platform_admin_id', 'actor_name', 'actor_email', 'action', 'target_type', 'target_id', 'target_label', 'ip_address', 'created_at'])
            ->when($request->from(), fn (Builder $query, $from) => $query->where('created_at', '>=', $from))
            ->when($request->to(), fn (Builder $query, $to) => $query->where('created_at', '<=', $to))
            ->when($request->type() !== '', fn (Builder $query) => $query->where('action', $request->type()))
            ->when($request->adminId(), fn (Builder $query, int $admin) => $query->where('platform_admin_id', $admin))
            ->when($request->search() !== '', fn (Builder $query) => $this->search($query, $request))
            ->tap(fn (Builder $query) => $this->sort($query, $request))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(ActivityIndexRequest::PER_PAGE)
            ->withQueryString();
    }

    /** @return array<string, string> action => label, alphabetical by label */
    public function typeOptions(): array
    {
        $labels = PlatformAuditLog::labels();
        asort($labels);

        return $labels;
    }

    /** @return Collection<int, PlatformAdmin> */
    public function adminOptions(): Collection
    {
        return PlatformAdmin::query()->orderBy('name')->get(['id', 'name']);
    }

    private function sort(Builder $query, ActivityIndexRequest $request): void
    {
        if ($request->sortKey() !== 'activity') {
            $query->orderBy($request->sortColumn(), $request->direction());

            return;
        }

        // Activity sorts by the label shown, not the stored action key. The actions are bound in
        // label order; FIELD() places each row by its position in that list.
        $actions = array_keys($this->typeOptions());
        $placeholders = implode(', ', array_fill(0, count($actions), '?'));
        $query->orderByRaw("FIELD(action, {$placeholders}) ".($request->direction() === 'asc' ? 'asc' : 'desc'), $actions);
    }

    private function search(Builder $query, ActivityIndexRequest $request): void
    {
        $pattern = $request->likePattern();
        $term = mb_strtolower($request->search());
        // Activity names are labels, not stored text, so a search for "suspended" is matched against
        // the labels and becomes a filter on the actions they describe.
        $actions = array_keys(array_filter(
            PlatformAuditLog::labels(),
            fn (string $label, string $action): bool => str_contains(mb_strtolower($label), $term) || str_contains($action, $term),
            ARRAY_FILTER_USE_BOTH,
        ));

        $query->where(function (Builder $scope) use ($pattern, $actions): void {
            $scope->where('target_label', 'like', $pattern)
                ->orWhere('actor_name', 'like', $pattern)
                ->orWhere('actor_email', 'like', $pattern)
                ->orWhere('ip_address', 'like', $pattern)
                ->when($actions !== [], fn (Builder $inner) => $inner->orWhereIn('action', $actions));
        });
    }
}
