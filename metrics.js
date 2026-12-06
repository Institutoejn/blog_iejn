// Sinal de presença para o indicador "online agora" do EJN Hub.
// Sem cookies e sem dados pessoais: o servidor só registra que esta aba continua aberta.
(() => {
  const script = document.currentScript;
  const post = script?.dataset.post || '';
  const url = (window.IEJN_BASE_PATH || '') + '/api/metrics/ping';
  const send = () => {
    if (document.visibilityState !== 'visible') return;
    const data = new FormData();
    data.append('post', post);
    if (navigator.sendBeacon) navigator.sendBeacon(url, data);
    else fetch(url, { method: 'POST', body: data, keepalive: true, credentials: 'same-origin' }).catch(() => {});
  };
  setInterval(send, 60000);
  document.addEventListener('visibilitychange', send);
})();
