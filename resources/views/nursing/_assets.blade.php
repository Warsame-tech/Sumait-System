@push('styles')<link rel="stylesheet" href="{{ asset('css/nursing.css').'?v='.filemtime(public_path('css/nursing.css')) }}">@endpush
@push('scripts')<script src="{{ asset('js/nursing.js').'?v='.filemtime(public_path('js/nursing.js')) }}" defer></script>@endpush
