(function () {
  'use strict';

  var app = window.Telegram && window.Telegram.WebApp;
  var settings = window.TMCNavigation;
  if (!app || !settings || !app.BackButton || !app.isVersionAtLeast('6.1')) return;
  if (!app.initData && (!app.platform || app.platform === 'unknown')) return;

  var backButton = app.BackButton;
  var isHome = settings.isHome === '1';

  function canGoBack() {
    // The Navigation API only exposes history entries from the current origin.
    if (window.navigation && window.navigation.currentEntry) {
      return window.navigation.canGoBack;
    }

    // Older Telegram webviews expose only the history length and document referrer.
    return window.history.length > 1 && document.referrer &&
      new URL(document.referrer).origin === window.location.origin;
  }

  function updateBackButton() {
    if (isHome) backButton.hide();
    else backButton.show();
  }

  backButton.onClick(function () {
    if (isHome) return;
    if (canGoBack()) window.history.back();
    else window.location.replace(settings.homeUrl);
  });

  // Restore the native header when the browser restores a cached page.
  window.addEventListener('pageshow', updateBackButton);
  window.addEventListener('pagehide', function () {
    backButton.hide();
  });
  updateBackButton();
}());
