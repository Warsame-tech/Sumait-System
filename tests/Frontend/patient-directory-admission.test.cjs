const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const source = fs.readFileSync('resources/views/patients/index.blade.php', 'utf8');
const buttonSource = source.match(/function workflowButton\([\s\S]*?\n            }/)[0];
// Capture the actual action renderer up to its closing function, leaving Blade permission boolean reviewable.
const actionFunction = source.match(/render: function \(value, type, row\) \{\s*if \(type !== 'display'\) return '';[\s\S]*?\n                        },/)[0]
    .replace(/^render: /, '').replace(/,\s*$/, '').replace('@json($canAdmit)', 'true');
const escapeHtml = value => String(value ?? '').replaceAll('&','&amp;').replaceAll('"','&quot;').replaceAll('<','&lt;').replaceAll('>','&gt;');
const context = vm.createContext({escapeHtml, canEdit:true, bool:value=>value===true||value===1||value==='1'});
vm.runInContext(buttonSource, context);
const render = vm.runInContext('('+actionFunction+')', context);

test('admitted rows disable update consultation OPD and admission while keeping history available', () => {
    const html = render(null,'display',{is_active:true,is_admitted:true,active_admission_number:'ADM-2026-00001'});
    for (const action of ['edit','consultation','opd','admission']) {
        const button=html.match(new RegExp('<button[^>]*data-action="'+action+'"[^>]*>'))[0];
        assert.match(button,/disabled aria-disabled="true"/);assert.match(button,/Currently admitted: ADM-2026-00001/);
    }
    assert.doesNotMatch(html.match(/<button[^>]*data-action="history"[^>]*>/)[0],/disabled/);
});

test('outpatient rows keep services enabled and admission numbers are escaped in disabled titles', () => {
    const html=render(null,'display',{is_active:true,is_admitted:false});
    assert.doesNotMatch(html,/disabled/);
    const escaped=render(null,'display',{is_active:true,is_admitted:true,active_admission_number:'ADM-"<test>'});
    assert.match(escaped,/ADM-&quot;&lt;test&gt;/);
    assert.equal(render(null,'sort',{is_active:true}),'');
});
