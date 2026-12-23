const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
test('doctor selection and date changes automatically requote eligible follow-ups without fees',()=>{
 const blade=fs.readFileSync('resources/views/patients/consultation.blade.php','utf8');
 const script=blade.match(/<script>([\s\S]*?)<\/script>/)[1]
  .replace(/const doctors = .*;/,'const doctors = [{id:1,consultation_fee:"8.00",department_id:1}], patient={id:1}, canApprove=true;')
  .replace(/const urls = .*;/,'const urls={quote:"quote",store:"store"};')
  .replace(/const csrf = @json\(csrf_token\(\)\)/,'const csrf="token"');
 const nodes=new Map(),timers=[],requests=[];
 function node(id){if(!nodes.has(id))nodes.set(id,{value:'',textContent:'',checked:false,disabled:false,handlers:{},
  classList:{toggle(){},add(){},remove(){}},addEventListener(type,fn){this.handlers[type]=fn;},replaceChildren(){},add(){},querySelectorAll(){return [];}});return nodes.get(id);}
 node('consultationVisitType').value='first_visit';node('consultationDate').value='2026-11-07T10:00';
 function $(selector){const n=node(selector.slice(1));return {select2(){},on(type,fn){n.handlers[type]=fn;},val(value){n.value=value;return this;},trigger(type){n.handlers[type]?.();}};}
 $.ajax=options=>{const request={options,done(fn){this.success=fn;return this;},fail(){return this;},abort(){}};requests.push(request);return request;};
 vm.runInNewContext(script,{$,Option:function(){},document:{getElementById:node,addEventListener(type,fn){fn();}},setTimeout(fn){timers.push(fn);return timers.length;},clearTimeout(){},window:{}});
 function flush(){while(timers.length)timers.shift()();}
 function response(eligible){return {data:{follow_up:{eligible,message:'',previous_visit_date:null},standard_fee:'8.00',consultation_fee:eligible?'0.00':'8.00',final_charge:eligible?'0.00':'8.00',policy:{name:'Policy',follow_up_days:7},payment:{remaining_amount:'0.00',paid_amount:'0.00'},can_register:true,payment_message:''}};}
 node('consultationDoctor').value='1';node('consultationDoctor').handlers.change();flush();
 requests.at(-1).success(response(true));flush();
 assert.equal(node('consultationVisitType').value,'follow_up');
 assert.equal(requests.at(-1).options.data.visit_type,'follow_up');
 assert.equal(requests.at(-1).options.data.paid_amount,'0.00');
 requests.at(-1).success(response(true));assert.equal(node('finalCharge').textContent,'$0.00');
 node('consultationDate').value='2026-12-07T10:00';node('consultationDate').handlers.change();flush();
 requests.at(-1).success(response(false));flush();
 assert.equal(node('consultationVisitType').value,'first_visit');
 assert.equal(requests.at(-1).options.data.visit_type,'first_visit');
 assert.equal(requests.at(-1).options.data.paid_amount,'8.00');
});
