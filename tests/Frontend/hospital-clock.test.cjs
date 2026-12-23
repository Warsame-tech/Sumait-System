const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

test('header clock advances the server time in Mogadishu through midnight without trusting the workstation clock', () => {
    const clock={dataset:{serverTime:String(Date.parse('2026-11-30T20:59:59Z'))}};
    let elapsed=100, tick;
    const window={setInterval(fn,delay){tick=fn;assert.equal(delay,1000);}};
    const document={hidden:false,querySelector:()=>({content:'Africa/Mogadishu'}),querySelectorAll:()=>[clock],addEventListener(){}};
    const context=vm.createContext({window,document,Date,Intl,performance:{now:()=>elapsed}});
    vm.runInContext(fs.readFileSync(path.join(__dirname,'../../public/js/hospital-time.js'),'utf8'),context);
    vm.runInContext(fs.readFileSync(path.join(__dirname,'../../public/js/hospital-clock.js'),'utf8'),context);
    assert.equal(clock.textContent,'30 Nov 2026 · 23:59:59 EAT');
    elapsed+=2000;tick();
    assert.equal(clock.textContent,'01 Dec 2026 · 00:00:01 EAT');
    assert.equal(clock.dateTime,'2026-11-30T21:00:01.000Z');
});
