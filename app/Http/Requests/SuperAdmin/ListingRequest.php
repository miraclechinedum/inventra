<?php

namespace App\Http\Requests\SuperAdmin;

use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;

/**
 * Search, filters, sorting and paging for a portal listing, all read from the query string.
 *
 * Each value is validated as a bounded scalar: an array where a string belongs is rejected, never
 * coerced. Sorting is by a key from sortable(), mapped to a column on the server, so no request
 * value ever names a column. An invalid query sends the operator back to the unfiltered listing.
 */
abstract class ListingRequest extends PlatformRequest
{
    public const PER_PAGE = 10;

    /** @return array<string, string> sort key => qualified column */
    abstract protected function sortable(): array;

    abstract protected function defaultSort(): string;

    /** The listing's own route, where an invalid query is sent back to. */
    abstract protected function listingRoute(): string;

    /** @return array<string, array<int, mixed>> */
    protected function filterRules(): array
    {
        return [];
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:120'],
            'sort' => ['nullable', 'string', Rule::in(array_keys($this->sortable()))],
            'direction' => ['nullable', 'string', Rule::in(['asc', 'desc'])],
            'page' => ['nullable', 'integer', 'min:1'],
            ...$this->filterRules(),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return route($this->listingRoute());
    }

    public function search(): string
    {
        return trim((string) $this->validated('search'));
    }

    public function sortKey(): string
    {
        return (string) ($this->validated('sort') ?: $this->defaultSort());
    }

    public function sortColumn(): string
    {
        return $this->sortable()[$this->sortKey()];
    }

    public function direction(): string
    {
        return (string) ($this->validated('direction') ?: $this->defaultDirection());
    }

    protected function defaultDirection(): string
    {
        return 'desc';
    }

    /** A LIKE pattern for the search term, with the wildcard characters escaped. */
    public function likePattern(): string
    {
        return '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $this->search()).'%';
    }

    protected function filter(string $key): string
    {
        return trim((string) $this->validated($key));
    }

    /** The start of a business-timezone date in UTC, for comparing against stored timestamps. */
    protected function utcStartOf(string $key): ?CarbonImmutable
    {
        $date = $this->filter($key);

        return $date === '' ? null : CarbonImmutable::parse($date, config('business.timezone'))->startOfDay()->utc();
    }

    protected function utcEndOf(string $key): ?CarbonImmutable
    {
        $date = $this->filter($key);

        return $date === '' ? null : CarbonImmutable::parse($date, config('business.timezone'))->endOfDay()->utc();
    }
}
