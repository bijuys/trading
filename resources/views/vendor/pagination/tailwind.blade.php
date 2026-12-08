@if ($paginator->hasPages())
    <nav role="navigation" aria-label="Pagination" class="flex items-center justify-between gap-3 text-sm">
        <p class="t-muted">Showing {{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} of {{ $paginator->total() }}</p>
        <div class="flex items-center gap-1">
            @if ($paginator->onFirstPage())
                <span class="btn-ghost btn-sm opacity-50">‹ Prev</span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="btn-ghost btn-sm">‹ Prev</a>
            @endif
            @foreach ($elements as $element)
                @if (is_string($element))<span class="px-2 t-muted">{{ $element }}</span>@endif
                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page == $paginator->currentPage())
                            <span aria-current="page" class="btn-primary btn-sm">{{ $page }}</span>
                        @else
                            <a href="{{ $url }}" class="btn-ghost btn-sm">{{ $page }}</a>
                        @endif
                    @endforeach
                @endif
            @endforeach
            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="btn-ghost btn-sm">Next ›</a>
            @else
                <span class="btn-ghost btn-sm opacity-50">Next ›</span>
            @endif
        </div>
    </nav>
@endif
