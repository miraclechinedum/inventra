@props(['paginator', 'noun' => 'record', 'label' => 'Pages'])
@php
    use Illuminate\Pagination\UrlWindow;
    $total = $paginator->total();
    $window = UrlWindow::make($paginator->onEachSide(1));
    $pages = array_filter([
        $window['first'],
        is_array($window['slider']) ? '…' : null,
        $window['slider'],
        is_array($window['last']) ? '…' : null,
        $window['last'],
    ]);
@endphp
<div class="sa-pager">
    <p class="sa-pager-count">
        @if($total === 0)
            No {{ Str::plural($noun) }}
        @else
            Showing {{ number_format($paginator->firstItem()) }}–{{ number_format($paginator->lastItem()) }} of {{ number_format($total) }} {{ Str::plural($noun, $total) }}
        @endif
    </p>
    @if($paginator->hasPages())
        <nav aria-label="{{ $label }}">
            <ul class="sa-pager-links">
                <li>@if($paginator->onFirstPage())<span class="sa-page is-disabled" aria-disabled="true">Previous</span>@else<a class="sa-page" href="{{ $paginator->previousPageUrl() }}" rel="prev">Previous</a>@endif</li>
                @foreach($pages as $element)
                    @if(is_string($element))
                        <li><span class="sa-page is-gap" aria-hidden="true">{{ $element }}</span></li>
                    @else
                        @foreach($element as $page => $url)
                            <li>@if($page === $paginator->currentPage())<span class="sa-page is-current" aria-current="page">{{ $page }}</span>@else<a class="sa-page" href="{{ $url }}" aria-label="Page {{ $page }}">{{ $page }}</a>@endif</li>
                        @endforeach
                    @endif
                @endforeach
                <li>@if($paginator->hasMorePages())<a class="sa-page" href="{{ $paginator->nextPageUrl() }}" rel="next">Next</a>@else<span class="sa-page is-disabled" aria-disabled="true">Next</span>@endif</li>
            </ul>
        </nav>
    @endif
</div>
