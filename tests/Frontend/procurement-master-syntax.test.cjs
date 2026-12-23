// Syntax checks only: rendered-browser/modal interaction remains a separate audit gate.
const fs=require('node:fs'),path=require('node:path'),vm=require('node:vm'),assert=require('node:assert/strict');
function removeBladeJson(source){
 let start;while((start=source.indexOf('@json('))!==-1){let i=start+6,depth=1,quote=null,escaped=false;for(;i<source.length;i++){const c=source[i];if(quote){if(escaped){escaped=false;continue;}if(c==='\\'){escaped=true;continue;}if(c===quote)quote=null;}else if(c==='"'||c==="'")quote=c;else if(c==='(')depth++;else if(c===')'&&!--depth)break;}assert.equal(depth,0);source=source.slice(0,start)+'null'+source.slice(i+1);}return source;
}
let checked=0;
for(const name of ['items','item-categories','suppliers']){
 const file=path.resolve(__dirname,'../../resources/views/procurement',name,'index.blade.php');const blade=fs.readFileSync(file,'utf8');
 for(const match of blade.matchAll(/<script\b([^>]*)>([\s\S]*?)<\/script>/g)){
  if(/\bsrc=/.test(match[1])||!match[2].trim())continue;new vm.Script(removeBladeJson(match[2]),{filename:name+'-inline.js'});checked++;
 }
}
assert.ok(checked>=3);console.log('PASS: '+checked+' master-page inline scripts parse; this does not claim browser interaction was tested.');
