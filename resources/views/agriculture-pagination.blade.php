@if ($paginator->hasPages())
    <div class="records-pagination">
        <p>Showing {{ $paginator->firstItem() ?? 0 }}–{{ $paginator->lastItem() ?? 0 }} of {{ $paginator->total() }}</p>
        {{ $paginator->onEachSide(1)->links('pagination::bootstrap-4') }}
    </div>
@endif
