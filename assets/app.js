// klxm/routes: registers the service worker of the web app (offline mode). The address comes from data-sw.
(() => {
  const script = document.currentScript;
  const sw = script && script.dataset.sw;
  if (!sw || !('serviceWorker' in navigator)) return;
  window.addEventListener('load', () => navigator.serviceWorker.register(sw).catch(() => {}));
})();
