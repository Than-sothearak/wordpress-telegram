(function () {
  'use strict';
  var config = window.TMCCambodia;
  if (!config) return;

  function address(prefix) {
    var block = document.getElementById(prefix + '-city');
    var city = document.getElementById(prefix + '_city') || block;
    var country = document.getElementById(prefix + '_country') || document.getElementById(prefix + '-country');
    var province = document.getElementById(prefix + '_state') || document.getElementById(prefix + '-state');
    var existing = document.getElementById('tmc-city-choice-' + prefix);
    var cart = block && window.wp && wp.data && wp.data.select('wc/store/cart');
    var details = cart && cart.getCustomerData();
    var values = details && details[prefix + 'Address'];
    var countryCode = country ? country.value : (values && values.country) || config.defaultCountry;
    if (!city || countryCode !== 'KH') {
      if (existing) existing.remove();
      return;
    }
    var selectedProvince = province ? province.value : (values && values.state);
    var cities = config.cities[selectedProvince] || Object.values(config.cities).reduce(function (all, list) { return all.concat(list); }, []);
    cities = Array.from(new Set(cities)).sort();
    var signature = cities.join('|');
    if (existing && existing.dataset.options === signature && existing.previousElementSibling === (city.closest('.form-row, .wc-block-components-text-input') || city)) return;
    if (existing) existing.remove();

    var wrapper = document.createElement('div');
    wrapper.id = 'tmc-city-choice-' + prefix;
    wrapper.dataset.options = signature;
    wrapper.style.margin = '0 0 0.8rem';
    var select = document.createElement('select');
    select.style.width = '100%';
    select.setAttribute('aria-label', 'Choose a town or city');
    select.append(new Option('Choose a town / city (or type it above)', ''));
    cities.forEach(function (name) { select.append(new Option(name, name)); });
    select.addEventListener('change', function () {
      if (!select.value) return;
      if (block && cart) {
        var actions = wp.data.dispatch('wc/store/cart');
        var current = cart.getCustomerData()[prefix + 'Address'];
        if (prefix === 'billing') actions.setBillingAddress(Object.assign({}, current, {city: select.value}));
        else actions.setShippingAddress(Object.assign({}, current, {city: select.value}));
      } else {
        city.value = select.value;
        city.dispatchEvent(new Event('input', {bubbles: true}));
        city.dispatchEvent(new Event('change', {bubbles: true}));
      }
      select.value = '';
    });
    wrapper.append(select);
    (city.closest('.form-row, .wc-block-components-text-input') || city).insertAdjacentElement('afterend', wrapper);
  }

  function render() {
    address('billing');
    address('shipping');
  }

  function start() {
    render();
    document.addEventListener('change', render);
    new MutationObserver(render).observe(document.body, {childList: true, subtree: true});
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
  else start();
}());
