(function () {
  'use strict';
  function render() {
    var app = window.Telegram && window.Telegram.WebApp;
    var user = app && app.initDataUnsafe && app.initDataUnsafe.user;
    if (!app || !app.initData || !user || !window.TMNAccess ||
        String(user.id) !== window.TMNAccess.telegramId || user.allows_write_to_pm ||
        typeof app.requestWriteAccess !== 'function' || document.getElementById('tmn-write-access')) return;
    var target = document.querySelector('form.checkout, .wc-block-checkout, .woocommerce-MyAccount-content');
    if (!target) return;
    var box = document.createElement('div');
    box.id = 'tmn-write-access';
    box.style.margin = '0.75rem 0';
    var button = document.createElement('button');
    button.type = 'button';
    button.className = 'button';
    button.textContent = 'Enable Telegram order notifications';
    var status = document.createElement('p');
    status.setAttribute('role', 'status');
    button.addEventListener('click', function () {
      app.requestWriteAccess(function (allowed) {
        status.textContent = allowed ? 'Telegram order notifications enabled.' : 'You can enable notifications later.';
        if (allowed) button.remove();
      });
    });
    box.append(button, status);
    target.insertAdjacentElement('beforebegin', box);
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', render);
  else render();
}());
