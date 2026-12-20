(function () {
  'use strict';

  function start() {
    var webApp = window.Telegram && window.Telegram.WebApp;
    if (!webApp || !webApp.initData || !window.TMCLogin || !window.TMCLogin.endpoint) return;

    webApp.ready();
    var user = webApp.initDataUnsafe && webApp.initDataUnsafe.user;
    if (user && String(user.id) === window.TMCLogin.telegramId) return;
    fetch(window.TMCLogin.endpoint, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ initData: webApp.initData }),
      cache: 'no-store'
    }).then(function (response) {
      if (!response.ok) throw new Error('Telegram sign-in failed');
      // Reload once so WooCommerce and the current theme see the authenticated customer.
      var signature = new URLSearchParams(webApp.initData).get('hash');
      if (window.sessionStorage.getItem('tmc_logged_in') !== signature) {
        window.sessionStorage.setItem('tmc_logged_in', signature);
        window.location.reload();
      }
    }).catch(function () {
      // Do not print initData or server response details to the console.
    });
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
  else start();
}());
