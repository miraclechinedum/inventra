<x-super-admin.layout title="Users" subtitle="Business accounts across every business, and the platform's own administrators, kept apart.">
    @include('super-admin.users._tabs')
    <section class="sa-card">
        <div class="sa-card-head"><h2>Business users</h2><span class="sa-muted">Accounts that sign in to a business</span></div>
        <x-super-admin.filters :action="route('super-admin.users.index')" label="Filter business users">
            <div class="sa-field sa-field-grow"><label for="user-search">Search</label><input id="user-search" type="search" name="search" value="{{ request()->query('search') }}" maxlength="120" placeholder="Name, email or phone"></div>
            <div class="sa-field"><label for="user-business">Business</label>
                <select id="user-business" name="business"><option value="">All businesses</option>@foreach($businessOptions as $option)<option value="{{ $option->id }}" @selected((string) request()->query('business') === (string) $option->id)>{{ $option->name }} (#{{ $option->id }})</option>@endforeach</select>
            </div>
            <div class="sa-field"><label for="user-role">Role</label>
                <select id="user-role" name="role"><option value="">All roles</option>@foreach($roles as $role)<option value="{{ $role->value }}" @selected(request()->query('role') === $role->value)>{{ $role->label() }}</option>@endforeach</select>
            </div>
            <div class="sa-field"><label for="user-status">Status</label>
                <select id="user-status" name="status"><option value="">All statuses</option>@foreach($statuses as $status)<option value="{{ $status->value }}" @selected(request()->query('status') === $status->value)>{{ ucfirst($status->value) }}</option>@endforeach</select>
            </div>
        </x-super-admin.filters>

        @if($users->isEmpty())
            <p class="sa-empty">{{ request()->hasAny(['search', 'business', 'role', 'status']) ? 'No users match these filters.' : 'No business user accounts yet.' }}</p>
        @else
            <div class="sa-table-wrap">
                <table class="sa-table sa-table-stack">
                    <thead>
                        <tr>
                            <th scope="col" class="sa-num sa-col-sn">S/N</th>
                            <x-super-admin.sort key="name" label="Name" default="registered"/>
                            <x-super-admin.sort key="email" label="Email" default="registered"/>
                            <th scope="col">Phone</th>
                            <x-super-admin.sort key="business" label="Business" default="registered"/>
                            <x-super-admin.sort key="role" label="Role" default="registered"/>
                            <x-super-admin.sort key="status" label="Status" default="registered"/>
                            <x-super-admin.sort key="registered" label="Registered" default="registered"/>
                        </tr>
                    </thead>
                    <tbody>
                    @foreach($users as $user)
                        <tr>
                            <td data-label="S/N" class="sa-num sa-muted">{{ $users->firstItem() + $loop->index }}</td>
                            <td data-label="Name"><a class="sa-row-link" href="{{ route('super-admin.users.show', $user->id) }}">{{ $user->name }}</a></td>
                            <td data-label="Email" class="sa-break">{{ $user->email }}</td>
                            <td data-label="Phone" class="sa-nowrap">{{ $user->phone ?: '—' }}</td>
                            <td data-label="Business">@if($user->business_id)<a class="sa-link" href="{{ route('super-admin.businesses.show', $user->business_id) }}">{{ $user->business_name }}</a>@else<span class="sa-muted">No business</span>@endif</td>
                            <td data-label="Role" class="sa-nowrap">{{ $user->role->label() }}</td>
                            <td data-label="Status"><x-super-admin.status :value="$user->status"/></td>
                            <td data-label="Registered" class="sa-nowrap">{{ $user->created_at?->timezone(config('business.timezone'))->format('j M Y') }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        <x-super-admin.pagination :paginator="$users" noun="user" label="User pages"/>
    </section>
</x-super-admin.layout>
