{{-- Livewire pagination in the mockup's shape: count on the left, pages on the right. --}}
@php($pageName = $paginator->getPageName())
<nav class="pagination" aria-label="Pages">
    <span>
        @if ($paginator->total() > 0)
            Showing {{ number_format($paginator->firstItem()) }}–{{ number_format($paginator->lastItem()) }} of {{ number_format($paginator->total()) }}
        @else
            Showing 0 of 0
        @endif
    </span>
    @if ($paginator->hasPages())
        <div class="pagination-pages">
            <button class="button button-secondary" type="button" wire:click="previousPage('{{ $pageName }}')" @disabled($paginator->onFirstPage())>Previous</button>
            @foreach ($elements as $element)
                @if (is_string($element))
                    <span class="page-number" aria-hidden="true">…</span>
                @else
                    @foreach ($element as $page => $url)
                        <button class="page-number" type="button" wire:click="gotoPage({{ $page }}, '{{ $pageName }}')" @if ($page === $paginator->currentPage()) aria-current="page" @endif aria-label="Page {{ $page }}">{{ $page }}</button>
                    @endforeach
                @endif
            @endforeach
            <button class="button button-secondary" type="button" wire:click="nextPage('{{ $pageName }}')" @disabled(! $paginator->hasMorePages())>Next</button>
        </div>
    @endif
</nav>
