/* app.js — Comportamento geral: registro do Service Worker, favoritos,
 * indicador de offline e o player global fixo (estilo Spotify).
 *
 * O player global toca o áudio de qualquer ponto sem sair da página:
 * o botão ▶ dos cards e do ranking carrega o áudio via api/ponto.php.
 * A execução só é contada (api/play.php) quando o áudio realmente começa
 * a tocar; pausar e retomar não conta de novo, e um mesmo início só é
 * contado uma vez. Sem áudio, o botão fica desabilitado e nada é contado.
 * Quando o player da página de karaokê começa, o player global pausa
 * (e vice-versa) — nunca tocam dois áudios ao mesmo tempo.
 */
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

  function fmtTempo(seg) {
    if (!isFinite(seg) || seg < 0) seg = 0;
    var m = Math.floor(seg / 60);
    var s = Math.floor(seg % 60);
    return m + ':' + (s < 10 ? '0' : '') + s;
  }

  function textoPlays(n) {
    return n === 1 ? '1 execução' : n + ' execuções';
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

  /* --- Contagem de execução (só quando o áudio realmente começa) --- */
  function registrarPlay(pontoId) {
    return fetch(url('api/play.php'), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ ponto_id: pontoId, csrf_token: csrfToken() })
    })
      .then(function (res) { return res.json(); })
      .then(function (dados) {
        if (dados.ok && typeof dados.plays === 'number') {
          document.querySelectorAll('[data-plays-for="' + pontoId + '"]').forEach(function (el) {
            el.textContent = textoPlays(dados.plays);
          });
        }
      })
      .catch(function () { /* ranking é secundário; o áudio continua tocando */ });
  }

  /* --- Player global (barra fixa embaixo) --- */
  var audio = document.getElementById('player-bar-audio');
  var btnPlay = document.getElementById('pb-play');
  var btnAnterior = document.getElementById('pb-anterior');
  var btnProximo = document.getElementById('pb-proximo');
  var barra = document.getElementById('pb-barra');
  var volume = document.getElementById('pb-volume');
  var tempoAtualEl = document.getElementById('pb-tempo-atual');
  var tempoTotalEl = document.getElementById('pb-tempo-total');
  var tituloEl = document.getElementById('pb-titulo');
  var entidadeEl = document.getElementById('pb-entidade');
  var capaEl = document.getElementById('pb-capa');
  var linkKaraoke = document.getElementById('pb-karaoke');

  var pontoAtual = null;      // {id, titulo, entidade, imagem, audio_url}
  var playContado = false;    // esta execução já foi contada?
  var arrastandoBarra = false;

  // Fila: pontos com botão de play na página, na ordem em que aparecem.
  function filaIds() {
    return Array.prototype.map.call(
      document.querySelectorAll('[data-play-id]:not([disabled])'),
      function (el) { return parseInt(el.getAttribute('data-play-id'), 10); }
    ).filter(function (id, i, arr) { return id && arr.indexOf(id) === i; });
  }

  function atualizarBotoesFila() {
    var fila = filaIds();
    var idx = pontoAtual ? fila.indexOf(pontoAtual.id) : -1;
    if (btnAnterior) btnAnterior.disabled = idx <= 0;
    if (btnProximo) btnProximo.disabled = idx < 0 || idx >= fila.length - 1;
  }

  function carregarPonto(ponto) {
    pontoAtual = ponto;
    playContado = false;
    audio.src = ponto.audio_url;
    audio.load();
    tituloEl.textContent = ponto.titulo;
    entidadeEl.textContent = ponto.entidade;
    capaEl.src = ponto.imagem;
    capaEl.alt = 'Arte da linha de ' + ponto.entidade;
    linkKaraoke.href = url('ponto.php?id=' + ponto.id);
    btnPlay.disabled = false;
    atualizarBotoesFila();
  }

  function tocarPonto(id) {
    fetch(url('api/ponto.php?id=' + id))
      .then(function (res) { return res.json(); })
      .then(function (dados) {
        if (dados.erro) { alert(dados.erro); return; }
        if (!dados.tem_audio || !dados.audio_url) {
          alert('O áudio deste ponto ainda não foi enviado.');
          return;
        }
        // Se já é o ponto atual, só alterna play/pause.
        if (pontoAtual && pontoAtual.id === dados.id) {
          if (audio.paused) audio.play();
          else audio.pause();
          return;
        }
        carregarPonto({
          id: dados.id, titulo: dados.titulo, entidade: dados.entidade,
          imagem: dados.imagens[0], audio_url: dados.audio_url
        });
        audio.play();
      })
      .catch(function () { alert('Não foi possível carregar o áudio. Tente de novo.'); });
  }

  function tocarVizinho(delta) {
    var fila = filaIds();
    var idx = pontoAtual ? fila.indexOf(pontoAtual.id) : -1;
    var alvo = idx + delta;
    if (alvo >= 0 && alvo < fila.length) tocarPonto(fila[alvo]);
  }

  // API usada pela página de karaokê: pausar o player global.
  window.KaraokePlayer = {
    pause: function () { if (audio && !audio.paused) audio.pause(); },
    isPlaying: function () { return !!audio && !audio.paused; }
  };

  if (audio) {
    audio.volume = 0.8;
    audio.addEventListener('play', function () {
      btnPlay.textContent = '⏸';
      // Pausa qualquer outro <audio> da página (ex.: player do karaokê).
      document.querySelectorAll('audio').forEach(function (outro) {
        if (outro !== audio && !outro.paused) outro.pause();
      });
      document.dispatchEvent(new CustomEvent('karaoke:bar-play'));
      // Conta a execução uma única vez por início.
      if (pontoAtual && !playContado) {
        playContado = true;
        registrarPlay(pontoAtual.id);
      }
    });
    audio.addEventListener('pause', function () { btnPlay.textContent = '▶'; });
    audio.addEventListener('ended', function () {
      btnPlay.textContent = '▶';
      playContado = false;
      tocarVizinho(1); // avança para o próximo da fila, como uma playlist
    });
    audio.addEventListener('loadedmetadata', function () {
      tempoTotalEl.textContent = fmtTempo(audio.duration);
    });
    audio.addEventListener('timeupdate', function () {
      if (!arrastandoBarra) barra.value = String(Math.round((audio.currentTime / (audio.duration || 1)) * 1000));
      tempoAtualEl.textContent = fmtTempo(audio.currentTime);
    });
    btnPlay.addEventListener('click', function () {
      if (!pontoAtual) return;
      if (audio.paused) audio.play();
      else audio.pause();
    });
    if (btnAnterior) btnAnterior.addEventListener('click', function () { tocarVizinho(-1); });
    if (btnProximo) btnProximo.addEventListener('click', function () { tocarVizinho(1); });
    barra.addEventListener('pointerdown', function () { arrastandoBarra = true; });
    barra.addEventListener('pointerup', function () { arrastandoBarra = false; });
    barra.addEventListener('input', function () {
      if (audio.duration) audio.currentTime = (parseInt(barra.value, 10) / 1000) * audio.duration;
    });
    volume.addEventListener('input', function () {
      audio.volume = parseInt(volume.value, 10) / 100;
    });
  }

  /* --- Botões ▶ dos cards e do ranking --- */
  document.addEventListener('click', function (event) {
    var botao = event.target.closest('[data-play-id]');
    if (!botao || botao.disabled) return;
    // O botão de favorito também tem data-ponto-id, não data-play-id: sem conflito.
    var id = parseInt(botao.getAttribute('data-play-id'), 10);
    if (id) tocarPonto(id);
  });

  atualizarBotoesFila();
})();
