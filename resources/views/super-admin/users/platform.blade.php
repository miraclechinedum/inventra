<x-super-admin.layout title="Users" subtitle="Business accounts across every business, and the platform's own administrators, kept apart.">
    @include('super-admin.users._tabs')
    <section class="sa-card">
        <div class="sa-card-head"><h2>Platform administrators</h2><span class="sa-muted">Sign in only to this portal. Created and recovered from the server command line.</span></div>
        <x-super-admin.filters :action="route('super-admin.users.platform')" label="Filter platform administrators">
            <div class="sa-field sa-field-grow"><label for="admin-search">Search</label><input id="admin-search" type="search" name="search" value="{{ request()->query('search') }}" maxlength="120" placeholder="Name or email"></div>
            <div class="sa-field"><label for="admin-status">Status</label>
                <select id="admin-status" name="status">
                    <option value="">All</option>
                    <option value="active" @selected(request()->query('status') === 'active')>Active</option>
                    <option value="inactive" @selected(request()->query('status') === 'inactive')>Inactive</option>
                </select>
            </div>
        </x-super-admin.filters>

        @if($admins->isEmpty())
            <p class="sa-empty">No platform administrators match these filters.</p>
        @else
            <div class="sa-table-wrap">
                <table class="sa-table sa-table-stack">
                    <thead>
                        <tr>
                            <th scope="col" class="sa-num sa-col-sn">S/N</th>
                            <x-super-admin.sort key="name" label="Name" default="created"/>
                            <x-super-admin.sort key="email" label="Email" default="created"/>
                            <th scope="col">Status</th>
                            <th scope="col">Two-factor</th>
                            <x-super-admin.sort key="last_sign_in" label="Last sign-in" default="created"/>
                            <x-super-admin.sort key="created" label="Created" default="created"/>
                        </tr>
                    </thead>
                    <tbody>
                    @foreach($admins as $record)
                        <tr>
                            <td data-label="S/N" class="sa-num sa-muted">{{ $admins->firstItem() + $loop->index }}</td>
                            <td data-label="Name"><a class="sa-row-link" href="{{ route('super-admin.users.platform.show', $record->id) }}">{{ $record->name }}</a></td>
                            <td data-label="Email" class="sa-break">{{ $record->email }}</td>
                            <td data-label="Status"><x-super-admin.status :value="$record->is_active ? 'active' : 'inactive'"/></td>
                            <td data-label="Two-factor">{{ $record->mfa_confirmed_at ? 'Enrolled' : 'Not enrolled' }}</td>
                            <td data-label="Last sign-in" class="sa-nowrap">{{ $record->last_login_at?->timezone(config('business.timezone'))->format('j M Y, H:i') ?? '—' }}</td>
                            <td data-label="Created" class="sa-nowrap">{{ $record->created_at?->timezone(config('business.timezone'))->format('j M Y') }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        <x-super-admin.pagination :paginator="$admins" noun="administrator" label="Administrator pages"/>
    </section>
</x-super-admin.layout>
