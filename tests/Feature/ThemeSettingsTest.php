<?php
use App\Models\{Group, User, Menu, Submenu, Permission};
use App\Services\ThemeService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Storage};
beforeEach(function () {
    config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:']); DB::purge('sqlite');
    foreach(glob(database_path('migrations/2026_10_2[123]_*.php')) as $file) (require $file)->up();
    (require database_path('migrations/2026_10_28_120000_create_system_settings_table.php'))->up();
    Storage::fake('local');
    $group=Group::create(['name'=>'Appearance administrators','is_active'=>true]);
    $this->themeUser=User::create(['group_id'=>$group->id,'username'=>'themeadmin','email'=>'theme@example.test','password'=>'password','is_active'=>true]);
    $menu=Menu::create(['name'=>'Administration','is_active'=>true]);
    $submenu=Submenu::create(['menu_id'=>$menu->id,'name'=>'Group Permissions','route_name'=>'group-permissions.index','is_active'=>true]);
    $this->themePermission=Permission::create(['group_id'=>$group->id,'submenu_id'=>$submenu->id,'can_view'=>true,'can_edit'=>true]);
});
it('uses official factory colors and default logo without saved settings', function () {
    expect(app(ThemeService::class)->colors())->toBe(ThemeService::DEFAULTS);
    expect(ThemeService::DEFAULTS['primary'])->toBe('#20A34A');
    expect(ThemeService::DEFAULTS['secondary'])->toBe('#4691CE');
    expect(app(ThemeService::class)->logoUrl())->toBe(asset('images/sumait-logo.png'));
});
it('preserves legacy custom settings and adds new controls without a reset', function () {
    DB::table('system_settings')->insert(['key'=>'theme','value'=>json_encode(['primary'=>'#123456','secondary'=>'#225533','sidebar_bg'=>'#163C54','sidebar_text'=>'#FFFFFF'])]);
    $this->actingAs($this->themeUser)->putJson(route('system-settings.theme.update'),['accent'=>'#990000'])->assertOk()->assertJsonPath('colors.primary','#123456')->assertJsonPath('colors.accent','#990000');
    expect(app(ThemeService::class)->colors()['secondary'])->toBe('#225533');
});
it('persists appearance and restores official defaults in one existing table', function () {
    $this->actingAs($this->themeUser)->putJson(route('system-settings.theme.update'),array_replace(ThemeService::DEFAULTS,['primary'=>'#123456']))->assertOk();
    expect(DB::table('system_settings')->where('key','theme')->value('updated_by'))->toBe($this->themeUser->id);
    $this->putJson(route('system-settings.theme.update'),['restore_defaults'=>true])->assertOk();
    expect(app(ThemeService::class)->colors())->toBe(ThemeService::DEFAULTS);
    expect(DB::table('system_settings')->count())->toBe(2);
});
it('denies guests and users without existing edit permission', function () {
    $this->putJson(route('system-settings.theme.update'),ThemeService::DEFAULTS)->assertUnauthorized();
    $this->themePermission->update(['can_edit'=>false]);
    $this->actingAs($this->themeUser)->putJson(route('system-settings.theme.update'),ThemeService::DEFAULTS)->assertForbidden();
    expect(DB::table('system_settings')->count())->toBe(0);
});
it('rejects malformed colors and poor sidebar header and page contrast', function () {
    $this->actingAs($this->themeUser)->putJson(route('system-settings.theme.update'),['primary'=>'red;display:none'])->assertUnprocessable()->assertJsonValidationErrors('primary');
    foreach(['sidebar','header','page'] as $surface) $this->putJson(route('system-settings.theme.update'),[$surface.'_bg'=>'#FFFFFF',$surface.'_text'=>'#FFFFFF'])->assertUnprocessable()->assertJsonValidationErrors($surface.'_text');
    expect(DB::table('system_settings')->count())->toBe(0);
});
it('permits a readable dark page background and derives readable brand text', function () {
    $this->actingAs($this->themeUser)->putJson(route('system-settings.theme.update'),['page_bg'=>'#000000','page_text'=>'#FFFFFF'])->assertOk();
    foreach(['#FFFFFF','#000000','#4691CE','#20A34A','#EC3137'] as $color) {
        expect(ThemeService::contrast($color,ThemeService::foreground($color)))->toBeGreaterThanOrEqual(4.5);
        expect(ThemeService::contrast('#FFFFFF',ThemeService::ink($color)))->toBeGreaterThanOrEqual(4.5);
    }
});
it('uses white brand text whenever it reaches 3:1 and black on light brand colours', function () {
    foreach(['#20A34A','#4691CE','#EC3137','#000000'] as $color) expect(ThemeService::brandText($color))->toBe('#FFFFFF');
    foreach(['#FFFFFF','#FACC15','#A7F3D0'] as $color) expect(ThemeService::brandText($color))->toBe('#000000');
    foreach(['#FFFFFF','#000000','#4691CE','#20A34A','#EC3137','#FACC15'] as $color)
        expect(ThemeService::contrast($color,ThemeService::brandText($color)))->toBeGreaterThanOrEqual(3);
});
it('keeps the sidebar text colour on a light active highlight only when readable', function () {
    $vars=app(ThemeService::class)->variables(ThemeService::DEFAULTS);
    expect($vars['--theme-sidebar-active'])->toBe('#DCFCE7')->and($vars['--theme-sidebar-active-text'])->toBe('#4691CE');
    $dark=app(ThemeService::class)->variables(['sidebar_bg'=>'#FFFFFF','sidebar_text'=>'#4691CE','sidebar_active'=>'#4691CE']);
    expect($dark['--theme-sidebar-active-text'])->toBe('#FFFFFF');
});
it('falls back safely for malformed data or missing custom files', function () {
    DB::table('system_settings')->insert(['key'=>'theme','value'=>'broken']);
    expect(app(ThemeService::class)->colors())->toBe(ThemeService::DEFAULTS);
    DB::table('system_settings')->insert(['key'=>'branding','value'=>json_encode(['logo_path'=>'../../.env','logo_width'=>9999])]);
    expect(app(ThemeService::class)->branding())->toBe(['logo_path'=>null,'logo_width'=>240]);
});
it('uploads a private logo and uses it on login with configured size', function () {
    $response=$this->actingAs($this->themeUser)->post(route('system-settings.theme.update'),['_method'=>'PUT','logo'=>UploadedFile::fake()->image('hospital.png',400,180),'logo_width'=>210],['Accept'=>'application/json'])->assertOk();
    $path=$response->json('branding.logo_path');Storage::disk('local')->assertExists($path);
    expect($path)->toStartWith('branding/')->not->toContain('hospital');
    $url=$response->json('logo_url');$this->get($url)->assertOk()->assertHeader('X-Content-Type-Options','nosniff');
    auth()->logout();$this->get(route('login'))->assertOk()->assertSee($url,false)->assertSee('--theme-logo-width: 210px;',false);
});
it('replaces the logo and serves only the active file', function () {
    $this->actingAs($this->themeUser);
    $first=$this->post(route('system-settings.theme.update'),['_method'=>'PUT','logo'=>UploadedFile::fake()->image('first.jpg',200,100)],['Accept'=>'application/json'])->assertOk()->json();
    $second=$this->post(route('system-settings.theme.update'),['_method'=>'PUT','logo'=>UploadedFile::fake()->image('second.png',200,100)],['Accept'=>'application/json'])->assertOk()->json();
    expect($second['logo_url'])->not->toBe($first['logo_url']);
    $this->get($first['logo_url'])->assertNotFound();$this->get($second['logo_url'])->assertOk();
    Storage::disk('local')->assertExists($first['branding']['logo_path']);
});
it('rejects invalid logo formats sizes dimensions and width without changing branding', function () {
    $this->actingAs($this->themeUser);
    $first=$this->post(route('system-settings.theme.update'),['_method'=>'PUT','logo'=>UploadedFile::fake()->image('good.png',200,100)],['Accept'=>'application/json'])->assertOk()->json();
    foreach([UploadedFile::fake()->create('bad.svg',1,'image/svg+xml'),UploadedFile::fake()->image('tiny.png',10,10),UploadedFile::fake()->image('big.png',50,50)->size(2049)] as $file) $this->post(route('system-settings.theme.update'),['_method'=>'PUT','logo'=>$file],['Accept'=>'application/json'])->assertUnprocessable()->assertJsonValidationErrors('logo');
    $this->putJson(route('system-settings.theme.update'),['logo_width'=>500])->assertUnprocessable()->assertJsonValidationErrors('logo_width');
    expect(app(ThemeService::class)->logoUrl())->toBe($first['logo_url']);
});
it('restores the official logo and colors without changing the original asset', function () {
    $hash=hash_file('sha256',public_path('images/sumait-logo.png'));
    $this->actingAs($this->themeUser)->post(route('system-settings.theme.update'),['_method'=>'PUT','logo'=>UploadedFile::fake()->image('custom.png',200,100)],['Accept'=>'application/json'])->assertOk();
    $this->putJson(route('system-settings.theme.update'),['remove_logo'=>true])->assertOk()->assertJsonPath('branding.logo_path',null);
    $this->putJson(route('system-settings.theme.update'),['primary'=>'#112233'])->assertOk();
    $this->putJson(route('system-settings.theme.update'),['restore_defaults'=>true])->assertOk();
    expect(app(ThemeService::class)->colors())->toBe(ThemeService::DEFAULTS);
    expect(app(ThemeService::class)->logoUrl())->toBe(asset('images/sumait-logo.png'));
    expect(hash_file('sha256',public_path('images/sumait-logo.png')))->toBe($hash);
});
it('renders the branding editor only for authorized users', function () {
    $this->actingAs($this->themeUser);
    expect(view('partials.theme-settings')->render())->toContain('Appearance &amp; Branding Settings','Restore Official Defaults','appearanceLogo');
    $this->themePermission->update(['can_edit'=>false]);
    expect(view('partials.theme-settings')->render())->not->toContain('appearanceLogo');
});
it('preserves the previous logo if saving the new branding fails', function () {
    $this->actingAs($this->themeUser);
    $first=$this->post(route('system-settings.theme.update'),['_method'=>'PUT','logo'=>UploadedFile::fake()->image('first.png',200,100)],['Accept'=>'application/json'])->assertOk()->json();
    $this->partialMock(ThemeService::class,fn($mock)=>$mock->shouldReceive('save')->once()->andThrow(new RuntimeException('Simulated database failure')));
    $this->post(route('system-settings.theme.update'),['_method'=>'PUT','logo'=>UploadedFile::fake()->image('next.png',200,100)],['Accept'=>'application/json'])->assertServerError();
    $this->app->forgetInstance(ThemeService::class);
    expect((new ThemeService)->logoUrl())->toBe($first['logo_url']);
    expect(Storage::disk('local')->files('branding'))->toHaveCount(1);
});
it('accepts WebP logos through MIME-validated private storage', function () {
    $this->actingAs($this->themeUser)->post(route('system-settings.theme.update'),['_method'=>'PUT','logo'=>UploadedFile::fake()->image('brand.webp',160,80)],['Accept'=>'application/json'])->assertOk();
    expect(app(ThemeService::class)->branding()['logo_path'])->toEndWith('.webp');
});
it('renders the saved logo in the sidebar header and printable accounting report', function () {
    $this->actingAs($this->themeUser);
    $response=$this->post(route('system-settings.theme.update'),['_method'=>'PUT','logo'=>UploadedFile::fake()->image('report.png',200,100)],['Accept'=>'application/json'])->assertOk();
    $url=$response->json('logo_url');
    $report=['totals'=>['opening'=>0,'debit'=>0,'credit'=>0,'closing'=>0], 'accounts'=>[], 'balanced'=>true];
    $html=view('accounting.reports.index',['title'=>'General Ledger','kind'=>'general-ledger','report'=>$report,'reportError'=>false,'from'=>'2026-01-01','to'=>'2026-12-31','ledgerAccounts'=>collect(),'selectedAccount'=>null,'showZero'=>false,'generatedAt'=>'2026-10-27','preparedBy'=>'Administrator'])->render();
    expect(substr_count($html,$url))->toBeGreaterThanOrEqual(3);
    expect($html)->toContain('data-hospital-logo','--theme-primary: #20A34A;');
});

it('uses black content text on light surfaces and white content text on dark surfaces',function(){
    $service=app(ThemeService::class);
    foreach(['#20A34A','#4691CE','#EC3137'] as $brand){
        expect(ThemeService::ink($brand,'#FFFFFF'))->toBe('#000000');
        expect(ThemeService::ink($brand,'#000000'))->toBe('#FFFFFF');
    }
    $light=$service->variables(ThemeService::DEFAULTS);
    expect($light['--theme-primary-ink'])->toBe('#000000')->and($light['--theme-content-text'])->toBe('#000000');
    $dark=$service->variables(array_replace(ThemeService::DEFAULTS,['page_bg'=>'#000000','page_text'=>'#FFFFFF']));
    expect($dark['--theme-content-text'])->toBe('#FFFFFF');
});
