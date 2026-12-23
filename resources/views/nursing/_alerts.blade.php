@if(session('success'))<div class="ns-alert ns-success" role="status">{{ session('success') }}</div>@endif
@if($errors->any())<div class="ns-alert ns-error" role="alert"><strong>Please review:</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
