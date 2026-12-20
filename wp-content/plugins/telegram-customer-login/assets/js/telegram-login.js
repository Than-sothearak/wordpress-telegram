(function () {
  'use strict';

  function start() {
    var webApp = window.Telegram && window.Telegram.WebApp;
    if (!webApp || !webApp.initData || !window.TMCLogin || !window.TMCLogin.endpoint) return;

    webApp.ready();
    var user = webApp.initDataUnsafe && webApp.initDataUnsafe.user;
    var signature = new URLSearchParams(webApp.initData).get('hash');
    var alreadySignedIn = user && String(user.id) === window.TMCLogin.telegramId;
    if (alreadySignedIn && window.sessionStorage.getItem('tmc_logged_in') === signature) return;
    fetch(window.TMCLogin.endpoint, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ initData: webApp.initData }),
      cache: 'no-store'
    }).then(function (response) {
      if (!response.ok) {
        return response.json().then(function (error) {
          throw new Error(error.code || 'tmc_login_failed');
        });
      }
      // Reload once so WooCommerce and the current theme see the authenticated customer.
      if (!alreadySignedIn || window.sessionStorage.getItem('tmc_logged_in') !== signature) {
        window.sessionStorage.setItem('tmc_logged_in', signature);
        window.location.reload();
      }
    }).catch(function (error) {
      if (alreadySignedIn || document.getElementById('tmc-login-notice')) return;
      var notice = document.createElement('div');
      notice.id = 'tmc-login-notice';
      notice.setAttribute('role', 'alert');
      notice.style.padding = '0.75rem 1rem';
      notice.style.textAlign = 'center';
      notice.textContent = error.message === 'tmc_replayed_init_data' || error.message === 'tmc_expired_init_data'
        ? 'Please close and reopen the Telegram Mini App to sign in again.'
        : 'Telegram sign-in could not be completed. Please reopen the Mini App.';
      document.body.prepend(notice);
    });
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
  else start();
}());
