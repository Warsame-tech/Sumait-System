{{-- Pathology / Radiology page title, links between the pages, and messages. Params: title, current, nav, note, navLabel --}}
<header class="lb-head">
    <div><h1>{{ $title }}</h1>@isset($note)<small>{{ $note }}</small>@endisset</div>
    @if(!empty($nav))
    <nav class="lb-nav" aria-label="{{ $navLabel ?? 'Pathology pages' }}">
        @foreach($nav as $key => $link)<a href="{{ $link['url'] }}" class="{{ ($current ?? '') === $key ? 'is-on' : '' }}" @if(($current ?? '') === $key) aria-current="page" @endif>{{ $link['label'] }}</a>@endforeach
    </nav>
    @endif
</header>
@if(session('success'))<div class="lb-alert lb-alert-ok" role="status">{{ session('success') }}</div>@endif
@if($errors->any())<div class="lb-alert lb-alert-error" role="alert">{{ $errors->first() }}</div>@endif
