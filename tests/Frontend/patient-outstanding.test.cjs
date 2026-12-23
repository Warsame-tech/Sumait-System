const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
test('patient outstanding inline script compiles and preserves unified export ordering',()=>{
 const source=fs.readFileSync('resources/views/reports/patient-outstanding/index.blade.php','utf8');
 const script=source.match(/<script>([\s\S]*?)<\/script>/)[1]
  .replace(/const endpoint = .*;/,'const endpoint = "/reports/patient-outstanding";')
  .replace(/const columns = .*;/,'const columns = {};');
 assert.doesNotThrow(()=>new vm.Script(script));
 assert.ok(script.includes("'order[0][column]':ordering[0]"));
 assert.ok(script.includes("export:format==='excel'?'excel':'data'"));
});
