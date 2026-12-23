const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync(require('node:path').join(__dirname, '../../public/js/pharmacy-sale.js'), 'utf8');

function screen(available = '30.000', selected = true) {
    const element = (value = '') => ({ value, textContent: '', listeners: {}, addEventListener(event, callback) { this.listeners[event] = callback; } });
    const checkbox = { ...element(), checked: selected, disabled: false };
    const quantity = { ...element('8.000'), setCustomValidity(message) { this.validationMessage = message; } }, discount = element('0.00');
    const button = element(), net = element(), paid = element('0.00');
    const dialog = { ...element(), showModal() {}, close() {} };
    const fields = {
        '[type=checkbox]': checkbox,
        '[name$="[quantity]"]': quantity,
        '[name$="[discount]"]': discount,
        '[data-line-net]': net,
        dialog, '[data-open-options]': element(), '[data-close-options]': element(),
    };
    const row = {
        dataset: { available, price: '0.0498', medicine: 'Synthetic medicine' },
        classList: { toggle() {} },
        querySelector: selector => fields[selector],
        querySelectorAll: () => [quantity],
    };
    const summary = Object.fromEntries(['gross', 'discount', 'net', 'outstanding'].map(key => [key, element()]));
    const form = {
        ...element(),
        querySelectorAll: selector => selector === '[data-medicine]' ? [row] : [checkbox, quantity, discount, paid],
        querySelector: selector => selector === '[data-sale-submit]' ? button : paid,
    };
    const document = {
        getElementById: id => id === 'pharmacySaleForm' ? form : id === 'medicineSearch' ? element() : null,
        querySelector: selector => summary[selector.match(/data-estimate="([^"]+)"/)[1]],
    };
    const window = element();
    vm.runInNewContext(source, { document, console, window });
    return { checkbox, quantity, button, summary, net, form, window };
}

test('selected doctor quantities calculate immediately and manual partial quantities update the total', () => {
    const page = screen();
    assert.equal(page.quantity.value, '8.000');
    assert.equal(page.checkbox.checked, true);
    assert.equal(page.summary.net.textContent, 'USD 0.40');
    page.quantity.value = '3.000';
    page.quantity.listeners.input();
    assert.equal(page.net.textContent, '0.15');
});

test('excluded medicines are not counted or required', () => {
    const page = screen('30.000', false);
    assert.equal(page.summary.net.textContent, 'USD 0.00');
    assert.equal(page.quantity.required, false);
    page.checkbox.checked = true;
    page.checkbox.listeners.input();
    assert.equal(page.quantity.required, true);
    assert.equal(page.summary.net.textContent, 'USD 0.40');
});

test('stock validation blocks an excessive issue but accepts a smaller partial quantity', () => {
    const page = screen('3.000');
    assert.match(page.quantity.validationMessage, /exceeds stock/);
    page.quantity.value = '3.000';
    page.quantity.listeners.input();
    assert.equal(page.quantity.validationMessage, '');
    assert.equal(page.summary.net.textContent, 'USD 0.15');
});

test('submitting prevents a second click and browser back restores the button', () => {
    const page = screen();
    let prevented = 0;
    const event = { preventDefault() { prevented++; } };
    page.form.listeners.submit(event);
    assert.equal(page.button.disabled, true);
    assert.equal(prevented, 0);
    page.form.listeners.submit(event);
    assert.equal(prevented, 1);
    page.window.listeners.pageshow();
    assert.equal(page.button.disabled, false);
    page.form.listeners.submit(event);
    assert.equal(prevented, 1);
});
