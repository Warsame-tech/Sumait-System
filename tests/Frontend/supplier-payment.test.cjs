const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict'),path=require('node:path');
const blade=fs.readFileSync(path.join(__dirname,'../../resources/views/procurement/supplier-payments/index.blade.php'),'utf8');
const script=blade.match(/<script>\s*([\s\S]*?)<\/script>/)[1].replace(/'use strict';const base=[^\r\n]+/,"'use strict';const base='/payments',permissions={},today='2026-11-03';");new vm.Script(script);
const calculate=blade.split(/\r?\n/).find(line=>line.trim().startsWith('function calculate('));
const helpers=['paymentCents','centsText'].map(name=>blade.split(/\r?\n/).find(line=>line.trim().startsWith('function '+name+'('))).join('\n');
const rows=[{dataset:{invoice:'1'},selected:true,amount:'100.00'},{dataset:{invoice:'2'},selected:true,amount:'138.00'}],outputs={};let account='1';
function $(target){if(typeof target==='object')return{find:selector=>({prop:(k,v)=>{if(v===undefined)return target.selected;target.disabled=v;},val:()=>target.amount})};if(target==='#allocationRows tr')return{each:fn=>rows.forEach(row=>fn.call(row))};return{val:()=>account,text:v=>outputs[target]=v,prop:(k,v)=>outputs[target+':'+k]=v};}
const context={$ ,invoiceRows:[{id:1,available:'100.00'},{id:2,available:'138.00'}],busy:false,loading:false,money:v=>Number(v||0).toFixed(2)};vm.createContext(context);vm.runInContext(helpers+'\n'+calculate,context);
assert.equal(context.calculate(),true);assert.equal(outputs['#paymentTotal'],'Total Payment: USD 238.00');assert.equal(outputs['#savePayment:disabled'],false);
rows[1].amount='138.01';assert.equal(context.calculate(),false);assert.equal(outputs['#savePayment:disabled'],true);
rows[1].amount='-1';assert.equal(context.calculate(),false);
rows[1].amount='1.001';assert.equal(context.calculate(),false);
assert.equal(context.paymentCents('0.29'),29n);
assert.equal(context.centsText(context.paymentCents('9999999999999999.99')),'9999999999999999.99');
rows[1].selected=false;assert.equal(context.calculate(),true);assert.equal(outputs['#paymentTotal'],'Total Payment: USD 100.00');assert.equal(rows[1].disabled,true);
context.loading=true;context.calculate();assert.equal(outputs['#savePayment:disabled'],true);context.loading=false;account='';context.calculate();assert.equal(outputs['#savePayment:disabled'],true);
console.log('PASS: payment script syntax, multiple allocations, totals, overpayment/negative checks, selection, loading state and required account.');
