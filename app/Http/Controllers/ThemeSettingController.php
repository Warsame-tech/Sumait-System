<?php
namespace App\Http\Controllers;
use App\Services\ThemeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;
class ThemeSettingController extends Controller
{
    public function update(Request $request,ThemeService $theme)
    {
        $rules=[];
        foreach(ThemeService::DEFAULTS as $key=>$value) $rules[$key]=['sometimes','required','string','regex:/^#[0-9a-fA-F]{6}$/D'];
        $rules+=['logo'=>['nullable','file','image','mimetypes:image/png,image/jpeg,image/webp','mimes:png,jpg,jpeg,webp','max:2048','dimensions:min_width=32,min_height=32,max_width=4096,max_height=4096'], 'logo_width'=>['sometimes','required','integer','between:80,240'],'remove_logo'=>['sometimes','boolean'],'restore_defaults'=>['sometimes','boolean']];
        $data=$request->validate($rules);$reset=$request->boolean('restore_defaults');
        $colors=$reset?ThemeService::DEFAULTS:array_replace($theme->colors(),array_intersect_key($data,ThemeService::DEFAULTS));
        foreach(['sidebar','header','page'] as $surface) if(ThemeService::contrast($colors[$surface.'_bg'],$colors[$surface.'_text'])<($surface==='sidebar'?3:4.5)) throw ValidationException::withMessages([$surface.'_text'=>ucfirst($surface).' text does not have enough contrast against its background.']);
        $branding=$theme->branding();$newPath=null;
        if($reset || $request->boolean('remove_logo')) $branding=['logo_path'=>null,'logo_width'=>180];
        if(!$reset && isset($data['logo_width'])) $branding['logo_width']=(int)$data['logo_width'];
        try {
            if(!$reset && $request->hasFile('logo')) {
                $file=$request->file('logo');$extension=['image/png'=>'png','image/jpeg'=>'jpg','image/webp'=>'webp'][$file->getMimeType()];
                $newPath=$file->storeAs('branding',Str::uuid().'.'.$extension,'local');
                if(!$newPath) throw ValidationException::withMessages(['logo'=>'The logo could not be stored. Your previous logo is unchanged.']);
                $branding['logo_path']=$newPath;
            }
            $theme->save($colors,(int)$request->user()->id,$branding);
        } catch(ValidationException $e) {
            if($newPath) Storage::disk('local')->delete($newPath);
            throw $e;
        } catch(Throwable $e) {
            if($newPath) Storage::disk('local')->delete($newPath);
            report($e);
            return response()->json(['message'=>'Appearance could not be saved. Your previous colors and logo are unchanged.'],500);
        }
        // Keep previous files private for recovery; only the currently configured logo can be served.
        return response()->json(['message'=>'Appearance and branding saved for all users.','colors'=>$theme->colors(),'branding'=>$theme->branding(),'logo_url'=>$theme->logoUrl()]);
    }
    public function logo(string $version,ThemeService $theme)
    {
        $path=$theme->branding()['logo_path'];
        abort_unless($path && pathinfo($path,PATHINFO_FILENAME)===$version,404);
        return Storage::disk('local')->response($path,null,['Cache-Control'=>'no-cache, private','X-Content-Type-Options'=>'nosniff','Content-Security-Policy'=>"default-src 'none'; sandbox"],'inline');
    }
}
