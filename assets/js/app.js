/* app.js — Comportamento geral: registro do Service Worker, favoritos
 * e indicador de offline. Carregado em todas as páginas. */
(function () {
  'use strict';

  var basePath = document.body ? (document.body.dataset.basePath || '') : '';

  function url(path) {
    return basePath + '/' + path.replace(/^\//, '');
  }

  function csrfToken() {
    var meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.getAttribute('content') : '';
  }

  /* --- Service Worker (escopo = BASE_PATH) --- */
  if ('serviceWorker' in navigator) {
    window.addEventListener('load', function () {
      navigator.serviceWorker.register(url('sw.js'), { scope: basePath + '/' })
        .catch(function (err) {
          console.warn('Service Worker não registrado:', err);
        });
    });
  }

  /* --- Indicador de conexão --- */
  function atualizarConexao() {
    document.body.classList.toggle('offline', !navigator.onLine);
  }
  window.addEventListener('online', atualizarConexao);
  window.addEventListener('offline', atualizarConexao);
  atualizarConexao();

  /* --- Favoritos (botões .botao-favorito com data-ponto-id) --- */
  document.addEventListener('click', function (event) {
    var botao = event.target.closest('button.botao-favorito[data-ponto-id]');
    if (!botao) return;
    var pontoId = parseInt(botao.dataset.pontoId, 10);
    if (!pontoId) return;

    botao.disabled = true;
    fetch(url('api/favorito.php'), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ ponto_id: pontoId, csrf_token: csrfToken() })
    })
      .then(function (res) { return res.json(); })
      .then(function (dados) {
        if (dados.erro) {
          alert(dados.erro);
          return;
        }
        var ativo = !!dados.favorito;
        botao.classList.toggle('favorito-ativo', ativo);
        botao.setAttribute('aria-pressed', ativo ? 'true' : 'false');
        botao.textContent = ativo ? '♥ Favorito' : '♡ Favoritar';
      })
      .catch(function () { alert('Não foi possível atualizar o favorito. Tente de novo.'); })
      .finally(function () { botao.disabled = false; });
  });
})();
