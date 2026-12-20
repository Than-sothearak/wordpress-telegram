(function () {
  'use strict';

  var app = window.Telegram && window.Telegram.WebApp;
  var config = window.TMCPhone;
  if (!config || !app || !app.initData || !app.initDataUnsafe ||
      String((app.initDataUnsafe.user || {}).id) !== config.telegramId ||
      typeof app.requestContact !== 'function' ||
      (app.isVersionAtLeast && !app.isVersionAtLeast('6.9'))) return;

  var busy = false;
  var message = '';
  var button;

  function post(action, data) {
    return fetch(config.endpoint + action, {
      method: 'POST',
      credentials: 'same-origin',
      cache: 'no-store',
      headers: {'Content-Type': 'application/json', 'X-WP-Nonce': config.nonce},
      body: JSON.stringify(data || {})
    }).then(function (response) {
      if (!response.ok) throw new Error('Phone request failed');
      return response.json();
    });
  }

  function findPhone() {
    var billing = document.querySelector('#billing_phone, input[name="billing_phone"], #billing-phone');
    if (billing) return billing;
    var checkout = window.wp && wp.data && wp.data.select('wc/store/checkout');
    return checkout && checkout.getUseShippingAsBilling && checkout.getUseShippingAsBilling() ?
      document.querySelector('.wc-block-checkout #shipping-phone') : null;
  }

  function fillPhone(phone) {
    var input = findPhone();
    if (input && input.id !== 'billing_phone' && window.wp && wp.data) {
      var cart = wp.data.select('wc/store/cart');
      var checkout = wp.data.select('wc/store/checkout');
      var actions = wp.data.dispatch('wc/store/cart');
      if (cart && actions && actions.setBillingAddress) {
        var customer = cart.getCustomerData();
        actions.setBillingAddress(Object.assign({}, customer.billingAddress, {phone: phone}));
        if (checkout && checkout.getUseShippingAsBilling() && actions.setShippingAddress) {
          actions.setShippingAddress(Object.assign({}, customer.shippingAddress, {phone: phone}));
        }
        return;
      }
    }
    if (input) {
      var setter = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value').set;
      setter.call(input, phone);
      input.dispatchEvent(new Event('input', {bubbles: true}));
      input.dispatchEvent(new Event('change', {bubbles: true}));
    }
  }

  function render() {
    var input = findPhone();
    var existing = document.getElementById('tmc-share-phone');
    if (!input) {
      if (existing) existing.remove();
      return;
    }
    if (existing) {
      button = existing.querySelector('button');
      var status = existing.querySelector('[role="status"]');
      if (status.textContent !== message) status.textContent = message;
      button.disabled = busy;
      return;
    }
    var wrapper = document.createElement('div');
    wrapper.id = 'tmc-share-phone';
    wrapper.style.marginTop = '0.5rem';
    button = document.createElement('button');
    button.type = 'button';
    button.className = 'button';
    button.textContent = 'Share Telegram Phone Number';
    button.disabled = busy;
    button.addEventListener('click', share);
    var status = document.createElement('span');
    status.setAttribute('role', 'status');
    status.style.display = 'block';
    status.textContent = message;
    wrapper.append(button, status);
    var field = input.closest('.form-row, .wc-block-components-text-input') || input;
    field.insertAdjacentElement('afterend', wrapper);
  }

  function finish(text) {
    busy = false;
    message = text;
    render();
  }

  function poll(requestId, deadline) {
    if (Date.now() >= deadline) {
      post('cancel', {requestId: requestId}).catch(function () {});
      finish('The phone number did not arrive in time. You can enter it manually.');
      return;
    }
    post('status', {requestId: requestId}).then(function (result) {
      if (result.status === 'complete' && result.phone) {
        fillPhone(result.phone);
        finish('Phone number added.');
      } else if (result.status === 'expired') {
        finish('Phone sharing expired. Please try again or enter your number.');
      } else {
        setTimeout(function () { poll(requestId, deadline); }, 1200);
      }
    }).catch(function () {
      finish('Unable to retrieve your number. Please enter it manually.');
    });
  }

  function share() {
    if (busy) return;
    busy = true;
    message = 'Waiting for Telegram…';
    render();
    post('start').then(function (result) {
      var deadline = Date.now() + 110000;
      app.requestContact(function (shared) {
        if (!shared) {
          post('cancel', {requestId: result.requestId}).catch(function () {});
          finish('You can enter your phone number manually.');
          return;
        }
        message = 'Receiving your phone number…';
        render();
        poll(result.requestId, deadline);
      });
    }).catch(function () {
      finish('Phone sharing is unavailable. Please enter your number manually.');
    });
  }

  render();
  new MutationObserver(render).observe(document.body, {childList: true, subtree: true});
}());
