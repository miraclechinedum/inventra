@php($total = array_sum($counts))
@if($total === 0)
    <p class="sa-empty">{{ $empty }}</p>
@else
    <ul class="sa-breakdown">
        @foreach($counts as $key => $count)
            @php($share = (int) round($count / $total * 100))
            <li>
                <span class="sa-breakdown-label">{{ $label($key) }}</span>
                <span class="sa-breakdown-value">{{ number_format($count) }} <span class="sa-muted">· {{ $share }}%</span></span>
                <svg class="sa-breakdown-bar" viewBox="0 0 100 6" preserveAspectRatio="none" aria-hidden="true"><rect width="100" height="6" rx="3" class="sa-breakdown-track"/><rect width="{{ max($share, 1) }}" height="6" rx="3" class="sa-breakdown-fill"/></svg>
            </li>
        @endforeach
    </ul>
@endif
