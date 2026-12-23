@if(app(\App\Services\ThemeService::class)->canEdit())
@php
$appearanceService=app(\App\Services\ThemeService::class);
$themeInitial=$appearanceService->colors();
$brandingInitial=$appearanceService->branding();
$appearanceConfig=['colors'=>$themeInitial,'defaults'=>\App\Services\ThemeService::DEFAULTS,'logoUrl'=>$appearanceService->logoUrl(),'logoWidth'=>$brandingInitial['logo_width'],'defaultLogoUrl'=>asset('images/sumait-logo.png'),'saveUrl'=>route('system-settings.theme.update')];
@endphp
<section class="erp-card mb-6 rounded-xl border border-slate-200 bg-white p-5" id="themeSettings">
 <div class="flex flex-wrap items-center justify-between gap-3"><div><h2 class="text-lg font-bold">Appearance &amp; Branding</h2><p class="text-sm text-slate-500">Hospital colors and logo, shared across the ERP.</p></div><button type="button" id="themeOpen" class="erp-btn erp-btn-primary">Appearance &amp; Branding Settings</button></div>
 <dialog id="themeDialog" class="erp-theme-dialog rounded-xl border-0 p-0 shadow-xl" aria-labelledby="themeDialogTitle">
 <form id="themeForm" class="p-6" enctype="multipart/form-data">
  <h2 id="themeDialogTitle" class="mb-4 text-xl font-bold">Appearance &amp; Branding Settings</h2>
  <section class="appearance-preview mb-5 overflow-hidden rounded-lg" aria-label="Live appearance preview">
   <div class="appearance-preview-header"><img data-hospital-logo src="{{ $appearanceService->logoUrl() }}" alt="Hospital logo preview"><strong>Hospital ERP</strong></div>
   <div class="flex"><nav class="appearance-preview-sidebar p-3"><p class="mb-3">Dashboard</p><p class="appearance-preview-active rounded p-2">Active Menu</p></nav><div class="appearance-preview-page flex-1 p-4"><p>Live Preview</p><button type="button" class="appearance-preview-button my-3 rounded px-4 py-2">Save Changes</button><p><a href="#" class="appearance-preview-link" id="themePreviewLink">Example link</a></p></div></div>
  </section>
  <h3 class="mb-3 font-semibold">Theme Colors</h3>
  <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
   @foreach(\App\Services\ThemeService::DEFAULTS as $key=>$value)
   <label class="flex items-center justify-between gap-4 rounded-lg border border-slate-200 p-3"><span>{{ str($key)->replace('_',' ')->title() }}</span><input type="color" name="{{ $key }}" aria-label="{{ str($key)->replace('_',' ')->title() }}" value="{{ $themeInitial[$key] }}" class="h-10 w-14 cursor-pointer"></label>
   @endforeach
  </div>
  <h3 class="mb-3 mt-6 font-semibold">Hospital Logo</h3>
  <label class="block text-sm">Upload logo<input id="appearanceLogo" name="logo" type="file" accept="image/png,image/jpeg,image/webp" class="mt-2 block w-full rounded border p-2"></label>
  <p class="my-2 text-xs text-slate-500">PNG, JPG or WebP · up to 2 MB · 32–4096 pixels per side.</p>
  <label class="my-3 flex items-center gap-3 text-sm">Logo width (80–240 px)<input type="number" min="80" max="240" step="1" name="logo_width" value="{{ $brandingInitial['logo_width'] }}" class="w-24 rounded border p-2"></label>
  <button type="button" id="themeRemoveLogo" class="erp-btn erp-btn-secondary">Use Official Default Logo</button>
  <p id="themeMessage" class="my-3 text-sm" role="status" aria-live="polite"></p>
  <div class="mt-5 flex flex-wrap justify-end gap-3"><button type="button" id="themeDefaults" class="erp-btn erp-btn-secondary">Restore Official Defaults</button><button type="button" id="themeCancel" class="erp-btn erp-btn-secondary">Cancel Changes</button><button type="submit" id="themeSave" class="erp-btn erp-btn-success">Save Changes</button></div>
 </form>
 </dialog>
</section>
@push('scripts')
<script id="appearance-config" type="application/json">@json($appearanceConfig)</script>
<script src="{{ asset('js/appearance.js') . '?v=' . filemtime(public_path('js/appearance.js')) }}" defer></script>
@endpush
@endif
