@php
    $themeService = app(\App\Services\ThemeService::class);
    $themeColors = $themeService->colors();
@endphp
<style id="erp-theme-values">:root {
@foreach($themeService->variables($themeColors) as $themeVariable => $themeValue)
{{ $themeVariable }}: {{ $themeValue }};
@endforeach
}</style>
