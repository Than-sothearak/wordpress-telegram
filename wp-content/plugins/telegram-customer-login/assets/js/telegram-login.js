(function () {
  'use strict';

  function start() {
    var webApp = window.Telegram && window.Telegram.WebApp;
    if (!webApp || !webApp.initData || !window.TMCLogin || !window.TMCLogin.endpoint) return;

    webApp.ready();
    fetch(window.TMCLogin.endpoint, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ initData: webApp.initData }),
      cache: 'no-store'
    }).then(function (response) {
      if (!response.ok) throw new Error('Telegram sign-in failed');
      // Reload once so WooCommerce and the current theme see the authenticated customer.
      if (!window.sessionStorage.getItem('tmc_logged_in')) {
        window.sessionStorage.setItem('tmc_logged_in', '1');
        window.location.reload();
      }
    }).catch(function () {
      // Do not print initData or server response details to the console.
    });
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
  else start();
}());
