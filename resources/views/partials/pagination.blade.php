@if ($paginator->hasPages())
    <nav class="btn-row" aria-label="Navigasi halaman" style="justify-content:center; align-items:center">
        @if ($paginator->onFirstPage())
            <span class="btn btn-sm" aria-disabled="true" style="opacity:.5">‹ Sebelumnya</span>
        @else
            <a class="btn btn-sm" href="{{ $paginator->previousPageUrl() }}" rel="prev">‹ Sebelumnya</a>
        @endif

        <span class="muted" style="flex:none; padding:0 6px">Hal. {{ $paginator->currentPage() }} / {{ $paginator->lastPage() }}</span>

        @if ($paginator->hasMorePages())
            <a class="btn btn-sm" href="{{ $paginator->nextPageUrl() }}" rel="next">Berikutnya ›</a>
        @else
            <span class="btn btn-sm" aria-disabled="true" style="opacity:.5">Berikutnya ›</span>
        @endif
    </nav>
@endif
