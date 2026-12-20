const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync(require('node:path').join(__dirname, '../assets/js/telegram-phone.js'), 'utf8');

async function test(mode, shared = true) {
  const nodes = {};
  const calls = [];
  class Element {
    constructor(tag) { this.tag = tag; this.style = {}; this.children = []; this.textContent = ''; }
    append(...children) { this.children.push(...children); }
    setAttribute() {}
    querySelector(selector) { return this.children.find(child => child.tag === (selector === 'button' ? 'button' : 'span')); }
    addEventListener(event, handler) { this[event] = handler; }
    closest() { return this; }
    insertAdjacentElement(position, element) { nodes[element.id] = element; }
    dispatchEvent(event) { calls.push(event.type); }
  }
  class Input extends Element {
    get value() { return this.number; }
    set value(number) { this.number = number; }
  }
  const input = new Input('input');
  input.id = mode === 'classic' ? 'billing_phone' : 'billing-phone';
  const app = {
    initData: 'test',
    initDataUnsafe: {user: {id: 123}},
    isVersionAtLeast: () => true,
    requestContact: cb => { calls.push('prompt'); cb(shared); }
  };
  const wp = {data: {
    select: key => key === 'wc/store/cart' ? {getCustomerData: () => ({billingAddress: {city: 'Test'}, shippingAddress: {}})} : {getUseShippingAsBilling: () => false},
    dispatch: () => ({setBillingAddress: data => { calls.push(data); }})
  }};
  const context = {
    window: {Telegram: mode === 'outside' ? undefined : {WebApp: app}, TMCPhone: {endpoint: '/phone/', nonce: 'nonce', telegramId: '123'}, wp},
    wp, HTMLInputElement: Input, Event: class {constructor(type) {this.type = type;}},
    document: {body: {}, querySelector: () => input, getElementById: id => nodes[id], createElement: tag => new Element(tag)},
    MutationObserver: class {observe() {}}, setTimeout, Date,
    fetch: async (url, options) => {
      assert.equal(options.headers['X-WP-Nonce'], 'nonce');
      calls.push(url);
      return {ok: true, json: async () => url.endsWith('start') ? {requestId: 'request'} : {status: 'complete', phone: '+85512345678'}};
    }
  };
  vm.runInNewContext(source, context);
  if (mode === 'outside') { assert.equal(nodes['tmc-share-phone'], undefined); return; }
  nodes['tmc-share-phone'].querySelector('button').click();
  await new Promise(resolve => setImmediate(resolve));
  assert(calls.includes('prompt'));
  if (!shared) { assert(calls.includes('/phone/cancel')); assert.equal(input.value, undefined); return; }
  if (mode === 'classic') assert.equal(input.value, '+85512345678');
  else assert(calls.some(call => call.phone === '+85512345678' && call.city === 'Test'));
}
(async () => {
  await test('classic');
  await test('block');
  await test('classic', false);
  await test('outside');
  console.log('PASS: Classic field, Block address state, decline and non-Telegram visibility');
})().catch(error => { console.error(error); process.exit(1); });
