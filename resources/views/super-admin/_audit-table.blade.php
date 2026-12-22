@php($timezone = config('business.timezone'))
@if($entries->isEmpty())
    <p class="sa-empty">No platform activity recorded yet.</p>
@else
    <div class="sa-table-wrap">
        <table class="sa-table">
            <thead><tr><th>When</th><th>Event</th><th>Administrator</th>@unless($compact)<th>IP address</th><th>Details</th>@endunless</tr></thead>
            <tbody>
            @foreach($entries as $entry)
                <tr>
                    <td class="sa-nowrap"><time datetime="{{ $entry->created_at?->toIso8601String() }}">{{ $entry->created_at?->timezone($timezone)->format('j M Y, H:i') }}</time></td>
                    <td><span @class(['sa-pill', 'sa-pill-warning' => $entry->isFailure(), 'sa-pill-neutral' => ! $entry->isFailure()])>{{ $entry->label() }}</span></td>
                    <td>{{ $entry->actor_name ?? '—' }}@if($entry->actor_email && ! $compact)<br><span class="sa-muted">{{ $entry->actor_email }}</span>@endif</td>
                    @unless($compact)
                        <td class="sa-code sa-nowrap">{{ $entry->ip_address ?? '—' }}</td>
                        <td class="sa-muted">
                            @foreach(($entry->metadata ?? []) as $key => $value)
                                <span class="sa-nowrap">{{ str_replace('_', ' ', $key) }}: {{ is_bool($value) ? ($value ? 'yes' : 'no') : str_replace('_', ' ', (string) $value) }}</span>@if(! $loop->last), @endif
                            @endforeach
                        </td>
                    @endunless
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endif
