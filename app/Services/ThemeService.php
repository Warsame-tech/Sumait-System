<?php
namespace App\Services;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Throwable;
class ThemeService
{
    private array $settings = [];
    public const DEFAULTS = [
        'primary'=>'#20A34A', 'secondary'=>'#4691CE', 'accent'=>'#EC3137',
        'sidebar_bg'=>'#FFFFFF', 'sidebar_text'=>'#4691CE', 'sidebar_active'=>'#DCFCE7',
        'header_bg'=>'#FFFFFF', 'header_text'=>'#1E293B',
        'page_bg'=>'#F1F5F9', 'page_text'=>'#1E293B',
        'button'=>'#20A34A', 'link'=>'#4691CE', 'border'=>'#CBD5E1',
    ];
    public function setting(string $key): array
    {
        if (array_key_exists($key, $this->settings)) return $this->settings[$key];
        try {
            if (!Schema::hasTable('system_settings')) return $this->settings[$key] = [];
            $saved=json_decode(DB::table('system_settings')->where('key',$key)->value('value') ?? '{}',true);
            return $this->settings[$key] = is_array($saved)?$saved:[];
        } catch(Throwable $e) { report($e); return []; }
    }
    public function colors(): array { return $this->normalize($this->setting('theme')); }
    public function normalize(array $colors): array
    {
        $safe=self::DEFAULTS;
        foreach($safe as $key=>$default) if(isset($colors[$key]) && is_string($colors[$key]) && preg_match('/^#[0-9a-fA-F]{6}$/D',$colors[$key])) $safe[$key]=strtoupper($colors[$key]);
        // Existing themes acquire new controls without overwriting previously saved colors.
        foreach(['sidebar','header','page'] as $surface) {
            $bg=$surface.'_bg';$text=$surface.'_text';
            if(self::contrast($safe[$bg],$safe[$text])<($surface==='sidebar'?3:4.5)) $safe[$text]=self::foreground($safe[$bg]);
        }
        return $safe;
    }
    public function branding(): array
    {
        $saved=$this->setting('branding');$path=$saved['logo_path']??null;
        if(!is_string($path) || !preg_match('~^branding/[a-f0-9-]+\.(png|jpg|webp)$~D',$path) || !Storage::disk('local')->exists($path)) $path=null;
        return ['logo_path'=>$path,'logo_width'=>max(80,min(240,(int)($saved['logo_width']??180)))];
    }
    public function logoUrl(): string
    {
        $path=$this->branding()['logo_path'];
        return $path ? route('branding.logo',['version'=>pathinfo($path,PATHINFO_FILENAME)]) : asset('images/sumait-logo.png');
    }
    // Sidebar shows the logo on the sidebar colour: the official logo uses its transparent-background copy.
    public function sidebarLogoUrl(): string
    {
        return $this->branding()['logo_path'] ? $this->logoUrl() : asset('images/sumait-logo-transparent.png');
    }
    public static function luminance(string $color): float
    {
        $rgb=array_map(function($v){$c=hexdec($v)/255;return $c<=.04045?$c/12.92:(($c+.055)/1.055)**2.4;},str_split(substr($color,1),2));
        return .2126*$rgb[0]+.7152*$rgb[1]+.0722*$rgb[2];
    }
    public static function contrast(string $a,string $b): float { $x=self::luminance($a);$y=self::luminance($b);return (max($x,$y)+.05)/(min($x,$y)+.05); }
    public static function foreground(string $bg): string { return self::contrast($bg,'#FFFFFF')>=self::contrast($bg,'#000000')?'#FFFFFF':'#000000'; }
    // Text on brand-coloured buttons and bars: white unless it falls below 3:1 (WCAG minimum for bold text and controls).
    public static function brandText(string $bg): string { return self::contrast($bg,'#FFFFFF')>=3?'#FFFFFF':'#000000'; }
    public static function ink(string $color, string $background='#FFFFFF'): string
    {
        // Content uses neutral black or white; brand colors remain on surfaces and borders.
        return self::foreground($background);
    }
    public function variables(array $colors): array
    {
        $c=$this->normalize($colors);$vars=[];
        foreach($c as $key=>$value) $vars['--theme-'.str_replace('_','-',$key)]=$value;
        foreach(['primary','secondary','accent','button','sidebar_active'] as $key) $vars['--theme-'.str_replace('_','-',$key).'-text']=self::brandText($c[$key]);
        // A light active highlight keeps the sidebar text colour when it stays readable (3:1).
        if(self::contrast($c['sidebar_active'],$c['sidebar_text'])>=3) $vars['--theme-sidebar-active-text']=$c['sidebar_text'];
        foreach(['primary','secondary','accent'] as $key) $vars['--theme-'.$key.'-ink']=self::ink($c[$key]);
        $vars['--theme-header-bg-text']=$c['header_text'];$vars['--theme-page-bg-text']=$c['page_text'];
        $vars['--theme-link-ink']=self::ink($c['link']);
        $vars['--theme-preview-link']=self::ink($c['link'],$c['page_bg']);
        $vars['--theme-content-text']=self::foreground($c['page_bg']);
        $vars['--theme-logo-width']=$this->branding()['logo_width'].'px';
        return $vars;
    }
    public function canEdit(): bool { return app(PermissionService::class)->can(auth()->user(),'group-permissions.index','can_edit'); }
    public function save(array $colors,int $userId,?array $branding=null): void
    {
        DB::transaction(function()use($colors,$userId,$branding){
            $rows=[['key'=>'theme','value'=>json_encode($this->normalize($colors)),'updated_by'=>$userId,'created_at'=>now(),'updated_at'=>now()]];
            if($branding!==null) $rows[]=['key'=>'branding','value'=>json_encode($branding),'updated_by'=>$userId,'created_at'=>now(),'updated_at'=>now()];
            DB::table('system_settings')->upsert($rows,['key'],['value','updated_by','updated_at']);
        });
        $this->settings = [];
    }
}
