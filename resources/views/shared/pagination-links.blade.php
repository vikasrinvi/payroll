{{-- Laravel ->links(): the app's common pagination (shared.pager) with page links. --}}
@if($paginator->hasPages())
    @include('shared.pager', ['current' => $paginator->currentPage(), 'last' => $paginator->lastPage(), 'url' => function ($page) use ($paginator) {
        return $paginator->url($page);
    }])
@endif
