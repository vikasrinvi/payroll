{{-- The app's font, text size, text colour and hover colours, from Settings (one place for every page, the login page too). --}}
@php
    $fonts = config('payroll.fonts');
    $sizes = config('payroll.font_sizes');
    $font = $fonts[$appSettings['font_family'] ?? ''] ?? $fonts[config('payroll.defaults.font_family')];
    $size = $sizes[$appSettings['font_size'] ?? ''] ?? $sizes[config('payroll.defaults.font_size')];
    // Text colour: only in light mode (dark mode keeps its light text).
    $colorKey = $appSettings['font_color'] ?? config('payroll.defaults.font_color');
    $color = config('payroll.font_colors.' . $colorKey) ?: config('payroll.font_colors.default');
    if ($colorKey === 'custom') {
        $custom = preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($appSettings['font_color_custom'] ?? '')) ? $appSettings['font_color_custom'] : config('payroll.defaults.font_color_custom');
        $color = ['body' => $custom, 'heading' => $custom, 'muted' => \App\Support\AccentColors::mix($custom, 72, '#ffffff')];
    }
    $light = ($appSettings['theme_mode'] ?? 'light') !== 'dark';
    $applyColor = $color['body'] && $light;
    // Hover colours (light mode): table rows, and menus / lists.
    $hex = function ($key) use ($appSettings) {
        $value = (string) ($appSettings[$key] ?? '');

        return preg_match('/^#[0-9a-fA-F]{6}$/', $value) ? $value : config('payroll.defaults.' . $key);
    };
    $tableHover = $hex('hover_table_color');
    $otherHover = $hex('hover_other_color');
@endphp
@if($font['google'])
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family={{ $font['google'] }}&display=swap">
@endif
<style>
    :root { --bs-font-sans-serif: {!! $font['stack'] !!}; --bs-body-font-family: var(--bs-font-sans-serif); --bs-body-font-size: {{ $size['size'] }}; }
    body, .select2-container, .swal2-popup, .tooltip, .popover, .dropdown-menu { font-family: var(--bs-font-sans-serif); }
    body { font-size: var(--bs-body-font-size); }
    @if($applyColor)
    :root { --bs-body-color: {{ $color['body'] }}; --bs-heading-color: {{ $color['heading'] }}; }
    body, .table, .form-control, .form-select, .form-label, .form-check-label, label, .card, .dropdown-item,
    .select2-container--default .select2-selection__rendered, .menu-inner .menu-link, .breadcrumb-item, .keka-line { color: {{ $color['body'] }}; }
    .table { --bs-table-color: {{ $color['body'] }}; }
    h1, h2, h3, h4, h5, h6, .h1, .h2, .h3, .h4, .h5, .h6, .card-title, .text-heading, .fw-medium, .fw-semibold, th { color: {{ $color['heading'] }}; }
    .text-muted, .form-text, .text-body-secondary { color: {!! $color['muted'] !!} !important; }
    @endif
    @if($light)
    .table { --bs-table-hover-bg: {{ $tableHover }}; --bs-table-hover-color: inherit; }
    .table-hover > tbody > tr:hover > * { --bs-table-accent-bg: {{ $tableHover }}; }
    .quick-salary-table tbody tr:not(:focus-within):hover > td, .salary-master-row:hover > td { background: {{ $tableHover }}; }
    html:not(.layout-menu-collapsed) .bg-menu-theme .menu-inner .menu-item:not(.active) > .menu-link:hover,
    .layout-menu-hover.layout-menu-collapsed .bg-menu-theme .menu-inner .menu-item:not(.active) > .menu-link:hover,
    .dropdown-item:hover, .dropdown-item:focus, .list-group-item-action:not(.active):hover,
    .formula-suggest .list-group-item:not(.active):hover { background: {{ $otherHover }}; }
    @endif
</style>
