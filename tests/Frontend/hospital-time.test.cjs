const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const { execFileSync } = require('node:child_process');
const source = fs.readFileSync(require('node:path').join(__dirname, '../../public/js/hospital-time.js'), 'utf8');

function helper() {
    const window = {};
    vm.runInNewContext(source, { window, document: { querySelector: () => ({ content: 'Africa/Mogadishu' }) }, Date, Intl });
    return window.HospitalTime;
}

test('the hospital day changes at 21:00 UTC and dates remain ISO calendar values', () => {
    const time = helper();
    assert.equal(time.timeZone, 'Africa/Mogadishu');
    assert.equal(time.today(new Date('2026-11-30T20:59:59Z')), '2026-11-30');
    assert.equal(time.today(new Date('2026-11-30T21:00:00Z')), '2026-12-01');
    assert.equal(time.displayDate('2026-12-01'), '01 Dec 2026');
    assert.equal(time.displayTime('2026-11-30T21:30:15Z'), '00:30:15');
});

test('hospital defaults and age calendar use Mogadishu even on computers in other timezones', () => {
    for (const zone of ['America/Los_Angeles', 'Pacific/Kiritimati', 'UTC']) {
        const code = `const vm=require('node:vm');const window={};vm.runInNewContext(${JSON.stringify(source)},{window,document:{querySelector:()=>({content:'Africa/Mogadishu'})},Date,Intl});const instant=new Date('2026-11-30T21:30:00Z');const day=window.HospitalTime.calendarToday(instant);console.log(JSON.stringify({today:window.HospitalTime.today(instant),year:day.getFullYear(),month:day.getMonth()+1,day:day.getDate(),label:window.HospitalTime.displayDate('2026-12-01')}));`;
        const result = JSON.parse(execFileSync(process.execPath, ['-e', code], { env: { ...process.env, TZ: zone }, encoding: 'utf8' }));
        assert.deepEqual(result, { today: '2026-12-01', year: 2026, month: 12, day: 1, label: '01 Dec 2026' });
    }
});
