(() => {
    'use strict';
    const init = () => {
        const configNode = document.getElementById('appearance-config');
        if (!configNode) return;
        const config = JSON.parse(configNode.textContent);
        const dialog = document.getElementById('themeDialog'), form = document.getElementById('themeForm');
        const message = document.getElementById('themeMessage'), save = document.getElementById('themeSave');
        const upload = document.getElementById('appearanceLogo'), root = document.documentElement;
        let saved = {...config.colors}, savedLogo = config.logoUrl, savedWidth = config.logoWidth;
        let removeLogo = false, blobUrl = null, saving = false;
        const lum = c => c.slice(1).match(/../g).map(x => parseInt(x,16)/255).map(x => x<=.04045?x/12.92:((x+.055)/1.055)**2.4).reduce((s,v,i)=>s+v*[.2126,.7152,.0722][i],0);
        const contrast = (a,b) => (Math.max(lum(a),lum(b))+.05)/(Math.min(lum(a),lum(b))+.05);
        const fg = c => contrast(c,'#ffffff')>=contrast(c,'#000000')?'#ffffff':'#000000';
        const brandFg = c => contrast(c,'#ffffff')>=3?'#ffffff':'#000000';
        const ink = (c,bg='#FFFFFF') => fg(bg);
        const field = key => form.elements.namedItem(key);
        const values = () => Object.fromEntries(Object.keys(config.defaults).map(k=>[k,field(k).value]));
        const set = (key,value) => root.style.setProperty('--theme-'+key.replaceAll('_','-'),value);
        const apply = colors => {
            Object.entries(colors).forEach(([k,v])=>set(k,v));
            ['primary','secondary','accent','button','sidebar_active'].forEach(k=>set(k+'_text',brandFg(colors[k])));
            if(contrast(colors.sidebar_active,colors.sidebar_text)>=3) set('sidebar_active_text',colors.sidebar_text);
            ['primary','secondary','accent'].forEach(k=>set(k+'_ink',ink(colors[k])));
            set('header_bg_text',colors.header_text);set('page_bg_text',colors.page_text);set('link_ink',ink(colors.link));set('preview_link',ink(colors.link,colors.page_bg));
            set('content_text',fg(colors.page_bg));
        };
        const logos = url => document.querySelectorAll('img[data-hospital-logo]').forEach(img=>{img.src=url;});
        const revoke = () => {if(blobUrl) URL.revokeObjectURL(blobUrl);blobUrl=null;};
        const fill = colors => Object.entries(colors).forEach(([k,v])=>field(k).value=v);
        const validate = () => {
            const colors=values();
            for(const surface of ['sidebar','header','page']) if(contrast(colors[surface+'_bg'],colors[surface+'_text'])<(surface==='sidebar'?3:4.5)) return surface[0].toUpperCase()+surface.slice(1)+' text needs more contrast against its background.';
            const width=Number(field('logo_width').value);
            if(!Number.isInteger(width)||width<80||width>240) return 'Logo width must be between 80 and 240 pixels.';
            return '';
        };
        const preview = () => {apply(values());set('logo_width',field('logo_width').value+'px');const error=validate();save.disabled=saving||!!error;message.textContent=error||'Live preview — save to apply for all users.';};
        document.getElementById('themeOpen').onclick=()=>{fill(saved);field('logo_width').value=savedWidth;removeLogo=false;upload.value='';logos(savedLogo);message.textContent='';save.disabled=false;dialog.showModal();};
        form.addEventListener('input',e=>{if(e.target!==upload)preview();});
        document.getElementById('themePreviewLink').onclick=e=>e.preventDefault();
        upload.addEventListener('change',async()=>{
            const file=upload.files[0];if(!file)return;
            if(!['image/png','image/jpeg','image/webp'].includes(file.type)||file.size>2*1024*1024){upload.value='';logos(removeLogo?config.defaultLogoUrl:savedLogo);revoke();message.textContent='Choose a PNG, JPG or WebP logo up to 2 MB.';return;}
            const candidate=URL.createObjectURL(file);
            try {
                const image=new Image();image.src=candidate;await image.decode();
                if(image.width<32||image.height<32||image.width>4096||image.height>4096)throw new Error('Logo dimensions must be 32–4096 pixels per side.');
                if(upload.files[0]!==file){URL.revokeObjectURL(candidate);return;}revoke();blobUrl=candidate;removeLogo=false;logos(blobUrl);preview();
            } catch(error){URL.revokeObjectURL(candidate);upload.value='';logos(removeLogo?config.defaultLogoUrl:savedLogo);revoke();message.textContent=error.message||'Unable to preview this logo.';}
        });
        document.getElementById('themeRemoveLogo').onclick=()=>{upload.value='';removeLogo=true;logos(config.defaultLogoUrl);revoke();preview();};
        document.getElementById('themeDefaults').onclick=async()=>{
            const result=await Swal.fire({title:'Restore official defaults?',text:'This previews the official colors and logo. Save Changes to apply them.',icon:'question',showCancelButton:true,confirmButtonText:'Restore Defaults'});
            if(!result.isConfirmed)return;
            fill(config.defaults);field('logo_width').value=180;upload.value='';removeLogo=true;logos(config.defaultLogoUrl);revoke();preview();
        };
        const cancel=()=>{if(saving)return;apply(saved);set('logo_width',savedWidth+'px');logos(savedLogo);revoke();fill(saved);field('logo_width').value=savedWidth;upload.value='';removeLogo=false;dialog.close();};
        document.getElementById('themeCancel').onclick=cancel;
        dialog.addEventListener('cancel',e=>{e.preventDefault();cancel();});
        form.addEventListener('submit',async e=>{
            e.preventDefault();if(saving)return;const error=validate();if(error){message.textContent=error;return;}
            saving=true;save.disabled=true;message.textContent='Saving…';
            const body=new FormData(form);body.set('_method','PUT');body.set('remove_logo',removeLogo?'1':'0');
            if(!upload.files.length)body.delete('logo');
            try {
                const response=await fetch(config.saveUrl,{method:'POST',headers:{Accept:'application/json','X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]').content},body});
                const data=await response.json();if(!response.ok)throw new Error(Object.values(data.errors||{}).flat().join(' ')||data.message||'Unable to save appearance.');
                saved=data.colors;savedLogo=data.logo_url;savedWidth=data.branding.logo_width;
                apply(saved);set('logo_width',savedWidth+'px');logos(savedLogo);revoke();upload.value='';removeLogo=false;dialog.close();
                Swal.fire({icon:'success',title:'Appearance saved',text:data.message});
            } catch(error){message.textContent=error.message;}finally{saving=false;save.disabled=!!validate();}
        });
    };
    if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init);else init();
})();
