{{--
    The one pagination of the app: « first, ‹ previous, page numbers, › next, » last.
    A "…" opens the pages it hides; with very many pages it lists every few pages plus a
    "Go to page" box (payroll-ajax.js), so the bar never grows.

    $current, $last: page numbers.
    Buttons: $attr = the data attribute the table's JS listens to (e.g. 'data-st-page'),
             $nextAttr = extra attribute on "next" (optional, used to pre-load the next page).
    Links:   $url = fn(int $page): string (Laravel paginator).
--}}
@php
    $current = (int) $current;
    $last = (int) $last;
    $attr = $attr ?? null;
    $nextAttr = $nextAttr ?? null;
    $url = $url ?? null;
    $label = $label ?? 'Pages';

    // Numbers shown: first, last and two on each side of the current page. A gap of one page shows that page.
    $shown = collect(range(max(1, $current - 2), min($last, $current + 2)))->merge([1, $last])->unique()->sort()->values();
    $items = [];
    foreach ($shown as $index => $page) {
        $previous = $index > 0 ? $shown[$index - 1] : null;
        if ($previous !== null && $page - $previous === 2) {
            $items[] = ['page' => $previous + 1];
        } elseif ($previous !== null && $page - $previous > 2) {
            $items[] = ['from' => $previous + 1, 'to' => $page - 1];
        }
        $items[] = ['page' => $page];
    }

    $target = function (int $page, bool $off = false) use ($attr, $url) {
        if ($url) {
            return $off ? '' : 'href="' . e($url($page)) . '"';
        }

        return $attr . '="' . $page . '"' . ($off ? ' disabled' : '');
    };
    $tag = $url ? 'a' : 'button';
    $type = $url ? '' : 'type="button"';
    $template = $url ? $url(987654321) : null;
    // Pages listed under one "…": all of them up to $listLimit, otherwise every few (first and last kept).
    $listLimit = 120;
    $hidden = function (int $from, int $to) use ($listLimit) {
        $step = max(1, (int) ceil(($to - $from + 1) / $listLimit));
        $pages = range($from, $to, $step);
        if (end($pages) !== $to) {
            $pages[] = $to;
        }

        return [$pages, $step > 1];
    };
@endphp
<nav aria-label="{{ $label }}" class="payroll-pager" data-pager-last="{{ $last }}"
     @if($template) data-pager-url="{{ $template }}" @else data-pager-attr="{{ $attr }}" @endif>
    <ul class="pagination pagination-sm mb-0">
        @foreach([['first', 1, '«', 'First page', $current === 1], ['prev', $current - 1, '‹', 'Previous page', $current === 1]] as [$key, $page, $sign, $title, $off])
            <li class="page-item {{ $off ? 'disabled' : '' }}">
                <{{ $tag }} {!! $type !!} class="page-link" {!! $target($page, $off) !!} title="{{ $title }}" aria-label="{{ $title }}">{{ $sign }}</{{ $tag }}>
            </li>
        @endforeach
        @foreach($items as $item)
            @if(isset($item['from']))
                <li class="page-item dropdown pager-gap">
                    <button type="button" class="page-link" data-bs-toggle="dropdown" data-bs-auto-close="outside"
                        data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false"
                        title="Pages {{ $item['from'] }}–{{ $item['to'] }}" aria-label="Show pages {{ $item['from'] }} to {{ $item['to'] }}">…</button>
                    @php [$hiddenPages, $withJump] = $hidden($item['from'], $item['to']); @endphp
                    <div class="dropdown-menu pager-menu">
                        @if($withJump)
                            <div class="input-group input-group-sm mb-2" data-pager-jump>
                                <input type="number" class="form-control" min="1" max="{{ $last }}" placeholder="Go to page" aria-label="Go to page">
                                <button type="button" class="btn btn-primary" data-pager-go>Go</button>
                            </div>
                        @endif
                        <div class="pager-menu-grid">
                            @foreach($hiddenPages as $page)
                                <{{ $tag }} {!! $type !!} class="pager-menu-item" {!! $target($page) !!} @if($url) data-pager-link @endif>{{ $page }}</{{ $tag }}>
                            @endforeach
                        </div>
                    </div>
                </li>
            @else
                <li class="page-item {{ $item['page'] === $current ? 'active' : '' }}">
                    <{{ $tag }} {!! $type !!} class="page-link" {!! $target($item['page']) !!} @if($item['page'] === $current) aria-current="page" @endif>{{ $item['page'] }}</{{ $tag }}>
                </li>
            @endif
        @endforeach
        @foreach([['next', $current + 1, '›', 'Next page', $current === $last, $nextAttr], ['last', $last, '»', 'Last page', $current === $last, null]] as [$key, $page, $sign, $title, $off, $extra])
            <li class="page-item {{ $off ? 'disabled' : '' }}">
                <{{ $tag }} {!! $type !!} class="page-link" {!! $target($page, $off) !!} @if($extra && ! $url) {{ $extra }} @endif title="{{ $title }}" aria-label="{{ $title }}">{{ $sign }}</{{ $tag }}>
            </li>
        @endforeach
    </ul>
</nav>
