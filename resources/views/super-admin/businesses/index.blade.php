<x-super-admin.layout title="Businesses" subtitle="Every business registered on Inventra. Businesses are never deleted; suspend one to stop its access.">
    <section class="sa-card">
        <div class="sa-card-head"><h2>All businesses</h2><span class="sa-muted">{{ number_format($total) }} registered</span></div>
        <x-super-admin.filters :action="route('super-admin.businesses.index')" label="Filter businesses">
            <div class="sa-field sa-field-grow"><label for="business-search">Search</label><input id="business-search" type="search" name="search" value="{{ request()->query('search') }}" maxlength="120" placeholder="Business name or ID"></div>
            <div class="sa-field"><label for="business-status">Status</label>
                <select id="business-status" name="status">
                    <option value="">All statuses</option>
                    <option value="active" @selected(request()->query('status') === 'active')>Active</option>
                    <option value="suspended" @selected(request()->query('status') === 'suspended')>Suspended</option>
                </select>
            </div>
        </x-super-admin.filters>

        @if($businesses->isEmpty())
            <p class="sa-empty">{{ request()->hasAny(['search', 'status']) ? 'No businesses match these filters.' : 'No businesses have registered yet.' }}</p>
        @else
            <div class="sa-table-wrap">
                <table class="sa-table sa-table-stack">
                    <thead>
                        <tr>
                            <th scope="col" class="sa-num sa-col-sn">S/N</th>
                            <x-super-admin.sort key="name" label="Business" default="registered"/>
                            <th scope="col">ID</th>
                            <x-super-admin.sort key="registered" label="Registered" default="registered"/>
                            <x-super-admin.sort key="status" label="Status" default="registered"/>
                            <x-super-admin.sort key="users" label="Users" default="registered" class="sa-num"/>
                            <th scope="col"><span class="sa-sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                    @foreach($businesses as $business)
                        <tr>
                            <td data-label="S/N" class="sa-num sa-muted">{{ $businesses->firstItem() + $loop->index }}</td>
                            <td data-label="Business"><a class="sa-row-link" href="{{ route('super-admin.businesses.show', $business) }}">{{ $business->name }}</a></td>
                            <td data-label="ID" class="sa-code">#{{ $business->id }}</td>
                            <td data-label="Registered" class="sa-nowrap"><time datetime="{{ $business->created_at?->toIso8601String() }}">{{ $business->created_at?->timezone(config('business.timezone'))->format('j M Y') }}</time></td>
                            <td data-label="Status"><x-super-admin.status :value="$business->status"/></td>
                            <td data-label="Users" class="sa-num">{{ number_format($business->users_count) }}</td>
                            <td data-label="Actions" class="sa-actions"><a class="sa-button sa-button-sm sa-button-ghost" href="{{ route('super-admin.businesses.show', $business) }}">View<span class="sa-sr-only"> {{ $business->name }}</span></a></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        <x-super-admin.pagination :paginator="$businesses" noun="business" label="Business pages"/>
    </section>
</x-super-admin.layout>
