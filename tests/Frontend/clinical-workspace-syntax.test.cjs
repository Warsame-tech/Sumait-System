const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.join(__dirname,'../..');
new vm.Script(fs.readFileSync(path.join(root,'public/js/clinical-workspace.js'),'utf8'));
// Execute the actual row renderer without a browser or hospital patient records.
const boxes=Object.fromEntries(['symptom','diagnosis','laboratory','radiology','procedure','prescription','physical_examination'].map(k=>[k,{innerHTML:''}]));
const node={addEventListener(){},options:[],value:'',selectedOptions:[]};
const config={editable:false,orders:[],document:{prescription:[{id:1,text:'Existing Medicine',instructions:'Recorded dosage',days:3,quantity:6,store:'Pharmacy Store'}]}};
vm.runInNewContext(fs.readFileSync(path.join(root,'public/js/clinical-workspace.js'),'utf8'),{
  structuredClone,window:{clinicalWorkspace:config,addEventListener(){}},
  document:{addEventListener(event,callback){if(event==='DOMContentLoaded')callback();},getElementById(){return node;},querySelector(selector){const match=selector.match(/data-lines="([a-z_]+)"/);return match?boxes[match[1]]:node;},querySelectorAll(){return [];}},
});
for(const label of ['Item Name','Dosage','NOD','Total'])assert.ok(boxes.prescription.innerHTML.includes(label));
assert.equal((boxes.prescription.innerHTML.match(/data-rx=/g)||[]).length,3,'Only dosage, days and total are visible per medicine');
for(const obsolete of ['data-rx="dose"','data-rx="route"','data-calculate','Strength (if known)'])assert.ok(!boxes.prescription.innerHTML.includes(obsolete));
assert.ok(boxes.prescription.innerHTML.includes('Recorded dosage'));
console.log('Compact medicine renderer: four columns, three inputs, preserved dosage');

(async()=>{
  const nodes=new Map();let requestBody;
  const getNode=id=>{if(!nodes.has(id))nodes.set(id,{handlers:{},options:[],selectedOptions:[],value:'',addEventListener(event,cb){this.handlers[event]=cb;},scrollIntoView(){}});return nodes.get(id);};
  const freshBoxes=Object.fromEntries(Object.keys(boxes).map(k=>[k,{innerHTML:''}]));
  const complaint={dataset:{field:'chief_complaint'},type:'textarea',value:'Entered complaint'};
  vm.runInNewContext(fs.readFileSync(path.join(root,'public/js/clinical-workspace.js'),'utf8'),{
    structuredClone,window:{clinicalWorkspace:{editable:false,orders:[],document:[],version:0,base:'/clinical/consultations/1',csrf:'test'},addEventListener(){}},
    document:{addEventListener(event,cb){if(event==='DOMContentLoaded')cb();},getElementById:getNode,querySelector(selector){const m=selector.match(/data-lines="([a-z_]+)"/);return m?freshBoxes[m[1]]:getNode(selector);},querySelectorAll(selector){return selector==='[data-field]'?[complaint]:[];}},
    fetch:async(url,options)=>{requestBody=JSON.parse(options.body);return {ok:true,json:async()=>({version:1,document:requestBody.document})};},location:{reload(){}},
  });
  await getNode('cwSave').handlers.click();
  assert.ok(requestBody,'Save Draft must send a request');
  assert.ok(!Array.isArray(requestBody.document),'A new clinical document must serialize as an object');
  assert.equal(requestBody.document.chief_complaint,'Entered complaint');
  for(const kind of Object.keys(boxes))assert.ok(Array.isArray(requestBody.document[kind]),kind+' must survive JSON serialization');
  console.log('Fresh consultation Save Draft: document and all six selection arrays survive request serialization');
})().catch(e=>{console.error(e);process.exitCode=1;});
for (const name of ['workspace','queue','dashboard']) {
  const html=fs.readFileSync(path.join(root,'storage/app/clinical-qa',name+'.html'),'utf8');
  const jquery=html.indexOf('jquery-3.7.1.min.js');
  assert.ok(jquery>=0,name+': jQuery dependency must be present');
  if(name==='workspace'){
    const select2=html.indexOf('dist/js/select2.min.js');
    const workspace=html.indexOf('src="http://localhost/js/clinical-workspace.js');
    assert.ok(select2>jquery,'Select2 must load after jQuery');
    assert.ok(workspace>select2,'Workspace must load after its search dependencies');
    assert.ok(html.includes('dist/css/select2.min.css'),'Search styling must be present');
  }else assert.ok(html.indexOf('js/jquery.dataTables.min.js')>jquery,name+': DataTables must load after jQuery');
  let count=0;
  for(const match of html.matchAll(/<script\b([^>]*)>([\s\S]*?)<\/script>/gi)) {
    if(/\bsrc\s*=/.test(match[1]) || !match[2].trim())continue;
    new vm.Script(match[2],{filename:name+'-inline-'+(++count)+'.js'});
  }
  assert.ok(count>0);
  console.log(name+': '+count+' rendered inline scripts parsed');
}
