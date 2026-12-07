/* karaoke.js — Tela de karaokê: player, letra sincronizada, slideshow da
 * entidade, download offline e canto com microfone + nota.
 *
 * Nota (0-100): 60% afinação + 40% ritmo.
 *  - Afinação: mediana do pitch da voz do usuário em cada linha, comparada
 *    com o pitch dominante do áudio original na mesma janela (em cents).
 *  - Ritmo: cobertura da janela de cada linha com voz detectada.
 * Sem áudio original não há referência — o microfone fica desabilitado.
 * Com voz insuficiente (menos de 2 s ou menos de 3 linhas medidas), o app
 * informa isso em vez de inventar uma nota.
 */
(function () {
  'use strict';

  var K = window.KARAOKE || null;
  if (!K) return;

  var $ = function (sel) { return document.querySelector(sel); };

  /* ---------- Utilidades ---------- */
  function fmtTempo(seg) {
    if (!isFinite(seg) || seg < 0) seg = 0;
    var m = Math.floor(seg / 60);
    var s = Math.floor(seg % 60);
    return m + ':' + (s < 10 ? '0' : '') + s;
  }

  function fmtTempoCent(seg) {
    if (!isFinite(seg) || seg < 0) seg = 0;
    var m = Math.floor(seg / 60);
    var s = seg - m * 60;
    return (m < 10 ? '0' : '') + m + ':' + (s < 10 ? '0' : '') + s.toFixed(2);
  }

  function mediana(valores) {
    if (!valores.length) return null;
    var v = valores.slice().sort(function (a, b) { return a - b; });
    var meio = Math.floor(v.length / 2);
    return v.length % 2 ? v[meio] : (v[meio - 1] + v[meio]) / 2;
  }

  function limitar(valor, min, max) {
    return Math.max(min, Math.min(max, valor));
  }

  /* ---------- Player + letra sincronizada ---------- */
  var audio = $('#player-audio');
  var btnPlay = $('#btn-play');
  var btnReiniciar = $('#btn-reiniciar');
  var barra = $('#barra-progresso');
  var tempoAtualEl = $('#tempo-atual');
  var tempoTotalEl = $('#tempo-total');
  /* Legenda sobre a imagem (tipo filme): anterior / atual / próxima.
   * Os tempos vêm de K.linhas (arquivo .ponto); não há mais lista de letra
   * embaixo da imagem. Antes de começar, a 1ª linha já aparece como atual. */
  var legendaEl = $('#legenda');
  var legendaAnteriorEl = $('#legenda-anterior');
  var legendaAtualEl = $('#legenda-atual');
  var legendaProximaEl = $('#legenda-proxima');
  /* Zoom-in / zoom-out da letra, sem piscar a imagem: a cada troca de
   * linha, a linha nova (atual) cresce suavemente de 92% até o tamanho
   * final e a linha que acabou de sair do destaque (agora "anterior")
   * encolhe suavemente — só com transform (Web Animations API), na mesma
   * tarefa em que o texto é trocado. A duração é calculada pelo intervalo
   * até a próxima linha (70% do intervalo, piso 600 ms, teto 2,5 s), com
   * uma deriva lenta cobrindo o restante do intervalo — a letra desliza
   * durante o intervalo inteiro, em vez de um zoom rápido e espera parada.
   * Sem opacidade (nunca vai a 0), sem remover/recriar nós do DOM (os 3
   * <p> são sempre os mesmos), sem reflow forçado: o texto nunca some da
   * tela, só muda de tamanho. A imagem NÃO é tocada: o slideshow vive em
   * camada própria dentro do palco (figure.slideshow) e a legenda é uma
   * camada separada por cima. Sem movimento reduzido no sistema e sem
   * acumular animações em linhas curtas seguidas (a anterior é cancelada). */
  var movimentoReduzido = !!(window.matchMedia
    && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
  /* Duração da animação calculada pelo intervalo entre linhas: a troca
   * não é mais um zoom fixo de 450 ms seguido de espera parada — a letra
   * desliza/cresce durante boa parte do intervalo até a próxima linha.
   * intervalo = tempo da próxima linha - tempo da linha atual.
   * duração = 70% do intervalo, com piso de 600 ms e teto de 2,5 s.
   * Ex.: intervalo 1 s -> 700 ms; 3 s -> 2,1 s; 5 s -> 2,5 s (teto).
   * Linhas muito curtas (< 600 ms de intervalo) animam em 70% do próprio
   * intervalo (mín. 180 ms) e cancelam a animação anterior, sem acumular.
   * Última linha: intervalo até o fim do áudio; sem duração conhecida,
   * usa o intervalo anterior ou 3 s. Sem opacidade (nunca vai a 0), sem
   * remover/recriar nós do DOM (os 3 <p> são sempre os mesmos), sem
   * reflow forçado, e a imagem nunca é tocada (camada separada). */
  var animacoesLegenda = []; /* animações correntes da legenda (p/ cancelar/pausar) */
  function cancelarAnimacoesLegenda() {
    animacoesLegenda.forEach(function (a) { try { a.cancel(); } catch (e) {} });
    animacoesLegenda = [];
  }
  function pausarAnimacoesLegenda() {
    animacoesLegenda.forEach(function (a) { try { a.pause(); } catch (e) {} });
  }
  function retomarAnimacoesLegenda() {
    animacoesLegenda.forEach(function (a) { try { a.play(); } catch (e) {} });
  }
  function proximoTempoLinha(idx) {
    for (var j = idx + 1; j < linhas.length; j++) {
      if (linhas[j].tempo !== null) return linhas[j].tempo;
    }
    return null;
  }
  function intervaloLinhaSeg(idx) {
    if (idx < 0 || !linhas[idx] || linhas[idx].tempo === null) return null;
    var t0 = linhas[idx].tempo;
    var t1 = proximoTempoLinha(idx);
    if (t1 !== null && t1 > t0) return t1 - t0;
    if (audio && isFinite(audio.duration) && audio.duration > t0) return audio.duration - t0;
    for (var j = idx - 1; j >= 0; j--) {
      var a = linhas[j].tempo;
      var b = linhas[j + 1] ? linhas[j + 1].tempo : null;
      if (a !== null && b !== null && b > a) return b - a;
    }
    return 3;
  }
  function duracaoAnimacaoLegenda(idx) {
    var intervaloMs = (intervaloLinhaSeg(idx) || 3) * 1000;
    if (!isFinite(intervaloMs) || intervaloMs <= 0) intervaloMs = 3000;
    if (intervaloMs < 600) return Math.max(180, Math.round(intervaloMs * 0.7));
    return Math.min(2500, Math.max(600, Math.round(intervaloMs * 0.7)));
  }
  function animarLegenda(animar, idx) {
    if (!legendaEl || !animar || movimentoReduzido || idx < 0) { cancelarAnimacoesLegenda(); return; }
    /* Navegador antigo sem Web Animations API: troca sem animar — e sem
     * piscar, já que não há fade para opacity 0. */
    if (typeof legendaAtualEl.animate !== 'function') return;
    cancelarAnimacoesLegenda();
    var duracao = duracaoAnimacaoLegenda(idx);
    var intervaloMs = (intervaloLinhaSeg(idx) || 3) * 1000;
    /* Easing suave e espalhado (não concentrado no início): o movimento
     * fica visível durante toda a animação, não só nos primeiros milissegundos. */
    var easing = 'cubic-bezier(0.25, 0.6, 0.3, 1)';
    /* Linha nova: zoom-in + subida contínua — cresce de 92% até o tamanho
     * final e continua subindo devagar até o fim da animação, em vez de
     * um zoom rápido seguido de espera parada. Origem embaixo, no centro. */
    animacoesLegenda.push(legendaAtualEl.animate(
      [
        { transform: 'scale(0.92) translateY(0.45em)' },
        { transform: 'scale(1) translateY(0)' },
        { transform: 'scale(1.015) translateY(-0.12em)' }
      ],
      { duration: duracao, easing: easing }
    ));
    /* Linha que saiu do destaque: zoom-out suave, na mesma duração. Só
     * anima quando há texto (na 1ª linha não há anterior). */
    if (legendaAnteriorEl && legendaAnteriorEl.textContent
      && typeof legendaAnteriorEl.animate === 'function') {
      animacoesLegenda.push(legendaAnteriorEl.animate(
        [
          { transform: 'scale(1.15) translateY(-0.08em)' },
          { transform: 'scale(1) translateY(0)' }
        ],
        { duration: duracao, easing: easing }
      ));
    }
    /* Deriva lenta da linha atual até a próxima troca: cobre o restante
     * do intervalo (quando sobram mais de 400 ms), para o movimento não
     * parar no meio do intervalo. Começa exatamente onde o zoom termina.
     * Teto de 8 s: na última linha o intervalo vai até o fim do áudio e
     * a deriva não precisa durar o resto da música. */
    var restante = Math.min(intervaloMs - duracao, 8000);
    if (restante > 400) {
      animacoesLegenda.push(legendaAtualEl.animate(
        [
          { transform: 'scale(1.015) translateY(-0.12em)' },
          { transform: 'scale(1.02) translateY(-0.28em)' }
        ],
        { duration: restante, delay: duracao, easing: 'linear' }
      ));
    }
  }
  var linhas = (K.linhas || []).map(function (l) {
    return { tempo: (l.tempo === null || l.tempo === undefined) ? null : parseFloat(l.tempo), texto: String(l.texto || '') };
  });
  var indiceAtivo = -1;

  function atualizarLegenda(idx, animar) {
    if (!legendaAtualEl) return;
    var anterior = '', atual = '', proxima = '';
    if (!linhas.length) {
      atual = 'Letra a enviar — este ponto ainda não tem arquivo de letra sincronizada.';
    } else if (idx < 0) {
      atual = linhas[0].texto;
      proxima = linhas.length > 1 ? linhas[1].texto : '';
    } else {
      anterior = idx > 0 ? linhas[idx - 1].texto : '';
      atual = linhas[idx].texto;
      proxima = idx + 1 < linhas.length ? linhas[idx + 1].texto : '';
    }
    legendaAnteriorEl.textContent = anterior;
    legendaAtualEl.textContent = atual;
    legendaProximaEl.textContent = proxima;
    legendaAnteriorEl.setAttribute('aria-hidden', anterior ? 'false' : 'true');
    legendaProximaEl.setAttribute('aria-hidden', proxima ? 'false' : 'true');
    animarLegenda(animar, idx);
  }
  var arrastandoBarra = false;

  /* --- Contagem de execução (ranking): só quando o áudio realmente começa.
   * Uma vez por início de execução; pausar/retomar não conta de novo. */
  var playContado = false;
  function registrarPlay() {
    if (playContado || !K.pontoId) return;
    playContado = true;
    fetch((K.basePath || '') + '/api/play.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ ponto_id: K.pontoId, csrf_token: K.csrfToken })
    }).catch(function () { /* ranking é secundário; o áudio continua */ });
  }

  /* Quando o player global começa, pausa o player desta página. */
  document.addEventListener('karaoke:bar-play', function () {
    if (audio && !audio.paused) audio.pause();
  });

  function linhaAtualIndice(tempo) {
    var idx = -1;
    for (var i = 0; i < linhas.length; i++) {
      if (linhas[i].tempo !== null && linhas[i].tempo <= tempo) idx = i;
      else if (linhas[i].tempo !== null && linhas[i].tempo > tempo) break;
    }
    return idx;
  }

  function destacarLinha(idx) {
    if (idx === indiceAtivo) return;
    indiceAtivo = idx;
    atualizarLegenda(idx, true);
  }

  atualizarLegenda(-1, false); /* 1ª renderização: sem animação de entrada */

  if (audio) {
    audio.addEventListener('loadedmetadata', function () {
      tempoTotalEl.textContent = fmtTempo(audio.duration);
    });
    audio.addEventListener('timeupdate', function () {
      if (!arrastandoBarra) barra.value = String(Math.round((audio.currentTime / (audio.duration || 1)) * 1000));
      tempoAtualEl.textContent = fmtTempo(audio.currentTime);
      destacarLinha(linhaAtualIndice(audio.currentTime));
    });
    audio.addEventListener('play', function () {
      btnPlay.textContent = '⏸ Pausar';
      sincronizarPalcoPlay();
      retomarAnimacoesLegenda(); /* a letra volta a deslizar junto com o áudio */
      if (audio.currentTime < 1) { notaExibida = false; micUsadoNestaExecucao = false; esconderNotaOverlay(); }
      if (window.KaraokePlayer) window.KaraokePlayer.pause();
      registrarPlay();
    });
    audio.addEventListener('pause', function () {
      btnPlay.textContent = '▶ Tocar';
      sincronizarPalcoPlay();
      pausarAnimacoesLegenda(); /* pausa o deslize junto com o áudio */
    });
    audio.addEventListener('ended', function () {
      btnPlay.textContent = '▶ Tocar';
      sincronizarPalcoPlay();
      playContado = false;
      destacarLinha(-1);
      /* Nota automática: se o microfone foi usado nesta execução, a nota
       * aparece sozinha sobre a imagem (sem clicar em encerrar). */
      if (window.KaraokeAutoNota) window.KaraokeAutoNota();
    });
    btnPlay.addEventListener('click', function () {
      if (audio.paused) audio.play();
      else audio.pause();
    });
    btnReiniciar.addEventListener('click', function () {
      playContado = false;
      notaExibida = false;
      micUsadoNestaExecucao = false;
      esconderNotaOverlay();
      audio.currentTime = 0;
      audio.play();
    });
    barra.addEventListener('pointerdown', function () { arrastandoBarra = true; });
    barra.addEventListener('pointerup', function () { arrastandoBarra = false; });
    barra.addEventListener('input', function () {
      if (audio.duration) audio.currentTime = (parseInt(barra.value, 10) / 1000) * audio.duration;
    });
  }

  /* ---------- Fullscreen (TV): só o palco entra em tela cheia ----------
   * Sidebar, player global e resto da página ficam fora do elemento e
   * somem sozinhos. Tecla F alterna; Esc sai (comportamento do navegador). */
  var palco = $('#karaoke-palco');
  var btnFullscreen = $('#btn-fullscreen');
  var btnFullscreenPalco = $('#btn-fullscreen-palco');
  var btnSairFullscreen = $('#btn-sair-fullscreen');
  var btnPalcoPlay = $('#btn-palco-play');
  var notaOverlay = $('#nota-overlay');
  var notaOverlayRotulo = $('#nota-overlay-rotulo');
  var notaOverlayNumero = $('#nota-overlay-numero');
  var notaOverlayDetalhe = $('#nota-overlay-detalhe');
  var notaOverlayStatus = $('#nota-overlay-status');
  var notaExibida = false; // nota desta execução já foi mostrada/salva?
  var micUsadoNestaExecucao = false; // microfone foi ligado nesta execução?

  function emFullscreen() {
    return !!(document.fullscreenElement || document.webkitFullscreenElement);
  }
  function atualizarBotoesFullscreen() {
    var ativo = emFullscreen();
    [btnFullscreen, btnFullscreenPalco].forEach(function (b) {
      if (!b) return;
      b.setAttribute('aria-pressed', ativo ? 'true' : 'false');
      if (b === btnFullscreen) b.textContent = ativo ? '✕ Sair da tela cheia' : '⛶ Tela cheia';
      if (b === btnFullscreenPalco) b.setAttribute('aria-label', ativo ? 'Sair da tela cheia' : 'Entrar em tela cheia');
    });
    if (btnSairFullscreen) btnSairFullscreen.hidden = !ativo;
  }
  function alternarFullscreen() {
    if (!palco) return;
    if (emFullscreen()) {
      if (document.exitFullscreen) document.exitFullscreen();
      else if (document.webkitExitFullscreen) document.webkitExitFullscreen();
      return;
    }
    if (!palco.requestFullscreen && !palco.webkitRequestFullscreen) return;
    var p = palco.requestFullscreen
      ? palco.requestFullscreen()
      : (palco.webkitRequestFullscreen ? palco.webkitRequestFullscreen() : null);
    if (p && p.catch) p.catch(function () { /* gesto/teclado sem permissão: fica no normal */ });
  }
  /* Se o navegador não tem Fullscreen API, os botões somem em vez de
   * ficarem mortos na tela (antes, com JS velho em cache, eles não faziam
   * nada e pareciam quebrados). */
  var fullscreenSuportado = !!(palco && (palco.requestFullscreen || palco.webkitRequestFullscreen));
  if (!fullscreenSuportado) {
    [btnFullscreen, btnFullscreenPalco, btnSairFullscreen].forEach(function (b) {
      if (b) b.style.display = 'none';
    });
  }
  if (palco) {
    [btnFullscreen, btnFullscreenPalco, btnSairFullscreen].forEach(function (b) {
      if (b) b.addEventListener('click', alternarFullscreen);
    });
    document.addEventListener('fullscreenchange', atualizarBotoesFullscreen);
    document.addEventListener('webkitfullscreenchange', atualizarBotoesFullscreen);
    document.addEventListener('keydown', function (e) {
      var alvo = e.target;
      var digitando = alvo && (alvo.tagName === 'INPUT' || alvo.tagName === 'TEXTAREA' || alvo.tagName === 'SELECT' || alvo.isContentEditable);
      if (!digitando && (e.key === 'f' || e.key === 'F')) {
        e.preventDefault();
        alternarFullscreen();
      }
    });
    atualizarBotoesFullscreen();
  }

  /* Botão ▶/⏸ do palco: espelha o player principal. */
  function sincronizarPalcoPlay() {
    if (btnPalcoPlay) btnPalcoPlay.textContent = (audio && !audio.paused) ? '⏸' : '▶';
  }
  if (btnPalcoPlay && audio) {
    btnPalcoPlay.addEventListener('click', function () {
      if (audio.paused) audio.play();
      else audio.pause();
    });
  }

  function esconderNotaOverlay() {
    if (notaOverlay) notaOverlay.hidden = true;
  }
  if ($('#btn-fechar-nota')) {
    $('#btn-fechar-nota').addEventListener('click', esconderNotaOverlay);
  }
  if ($('#btn-cantar-de-novo')) {
    $('#btn-cantar-de-novo').addEventListener('click', function () {
      esconderNotaOverlay();
      notaExibida = false;
      if (audio) { audio.currentTime = 0; audio.play(); }
    });
  }

  /* ---------- Slideshow (percorre as imagens vinculadas ao ponto) -----
   * K.imagens traz as imagens da biblioteca na ordem definida no admin
   * (ou as 2 artes da entidade, sem vínculo). Com 1 imagem só, fica fixa;
   * com 2+, alterna entre os dois <img> a cada 8 s de reprodução. */
  var slideA = $('#slide-a');
  var slideB = $('#slide-b');
  var slides = (K.imagens || []).slice();
  var slideIdx = 0;
  var slideBVisivel = false;
  if (slideA && slideB && audio && slides.length > 1) {
    setInterval(function () {
      if (audio.paused) return;
      slideIdx = (slideIdx + 1) % slides.length;
      var proxima = slides[slideIdx];
      if (slideBVisivel) {
        slideA.src = proxima;
        slideB.classList.add('slide-oculto');
      } else {
        slideB.src = proxima;
        slideB.classList.remove('slide-oculto');
      }
      slideBVisivel = !slideBVisivel;
    }, 8000);
  }

  /* ---------- Download offline (Cache Storage, só logado) ---------- */
  var btnOffline = $('#btn-offline');
  var statusOffline = $('#status-offline');
  var nomeCache = 'karaoke-ponto-' + K.pontoId;

  function urlsOffline() {
    var urls = [];
    if (K.audioUrl) urls.push(K.audioUrl);
    if (K.pontoUrl) urls.push(K.pontoUrl);
    (K.imagens || []).forEach(function (u) { urls.push(u); });
    return urls;
  }

  function atualizarStatusOffline() {
    if (!btnOffline || !('caches' in window) || !K.audioUrl) return;
    caches.match(K.audioUrl).then(function (res) {
      var baixado = !!res;
      btnOffline.textContent = baixado ? 'Remover download offline' : 'Baixar para offline';
      statusOffline.textContent = baixado
        ? 'Disponível offline neste aparelho.'
        : '';
    });
  }

  if (btnOffline && 'caches' in window) {
    atualizarStatusOffline();
    btnOffline.addEventListener('click', function () {
      btnOffline.disabled = true;
      statusOffline.textContent = 'Verificando...';
      caches.match(K.audioUrl).then(function (res) {
        if (res) {
          return caches.delete(nomeCache).then(function () {
            statusOffline.textContent = 'Download removido.';
            atualizarStatusOffline();
          });
        }
        statusOffline.textContent = 'Baixando áudio, letra e imagens...';
        return caches.open(nomeCache).then(function (cache) {
          var urls = urlsOffline();
          return Promise.allSettled(urls.map(function (u) { return cache.add(u); }))
            .then(function (resultados) {
              var ok = resultados.filter(function (r) { return r.status === 'fulfilled'; }).length;
              statusOffline.textContent = ok === urls.length
                ? 'Baixado! Disponível offline neste aparelho.'
                : 'Baixado parcialmente (' + ok + ' de ' + urls.length + ' arquivos).';
              atualizarStatusOffline();
            });
        });
      }).catch(function () {
        statusOffline.textContent = 'Não foi possível baixar. Verifique a conexão.';
      }).finally(function () { btnOffline.disabled = false; });
    });
  }

  /* ---------- Microfone + nota ---------- */
  var btnMic = $('#btn-mic');
  var btnEncerrar = $('#btn-encerrar');
  var micAoVivo = $('#mic-ao-vivo');
  var resultadoNota = $('#resultado-nota');

  /* Microfone + nota automática ao fim da música.
   * O microfone funciona também para visitante: ele vê a nota na tela,
   * mas só a nota de quem está logado é salva (api/nota.php) e entra no
   * ranking de cantores. Sem login, nada é registrado com nome. */
  if (btnMic && K.temAudio) {
    var micAtivo = false;
    var streamMic = null;
    var ctxAudio = null;
    var analisador = null;
    var timerMic = null;
    var amostras = [];       // {t: tempo na música, f: frequência Hz}
    var refFreq = [];        // frequência de referência por linha (ou null)
    var refExtraida = false;
    var duracaoAudio = 0;

    var NOTAS = ['C', 'C#', 'D', 'D#', 'E', 'F', 'F#', 'G', 'G#', 'A', 'A#', 'B'];
    function freqParaNota(freq) {
      var midi = Math.round(69 + 12 * Math.log2(freq / 440));
      return NOTAS[((midi % 12) + 12) % 12] + ' ' + (Math.floor(midi / 12) - 1);
    }

    /* Autocorrelação no domínio do tempo (detecção de pitch). */
    function autoCorrelacao(buf, sampleRate) {
      var tamanho = buf.length;
      var rms = 0;
      for (var i = 0; i < tamanho; i++) rms += buf[i] * buf[i];
      rms = Math.sqrt(rms / tamanho);
      if (rms < 0.01) return -1; // silêncio / ruído baixo demais
      var r1 = 0, r2 = tamanho - 1;
      var limiar = 0.2;
      for (i = 0; i < tamanho / 2; i++) { if (Math.abs(buf[i]) < limiar) { r1 = i; break; } }
      for (i = 1; i < tamanho / 2; i++) { if (Math.abs(buf[tamanho - i]) < limiar) { r2 = tamanho - i; break; } }
      var recorte = buf.slice(r1, r2);
      var c = new Array(recorte.length).fill(0);
      for (i = 0; i < recorte.length; i++) {
        for (var j = 0; j < recorte.length - i; j++) c[i] += recorte[j] * recorte[j + i];
      }
      var d = 0;
      while (d < c.length - 1 && c[d] > c[d + 1]) d++;
      var maxVal = -1, maxPos = -1;
      for (i = d; i < c.length; i++) { if (c[i] > maxVal) { maxVal = c[i]; maxPos = i; } }
      if (maxPos <= 0) return -1;
      var t0 = maxPos;
      var x1 = c[t0 - 1] || 0, x2 = c[t0], x3 = c[t0 + 1] || 0;
      var a = (x1 + x3 - 2 * x2) / 2;
      var b = (x3 - x1) / 2;
      if (a !== 0) t0 = t0 - b / (2 * a);
      var freq = sampleRate / t0;
      if (freq < 65 || freq > 1000) return -1;
      return freq;
    }

    /* Referência de afinação: pitch dominante do áudio original por linha. */
    function extrairReferencia() {
      if (refExtraida) return Promise.resolve();
      refExtraida = true;
      return fetch(K.audioUrl)
        .then(function (res) { return res.arrayBuffer(); })
        .then(function (ab) {
          var ctx = new (window.AudioContext || window.webkitAudioContext)();
          return ctx.decodeAudioData(ab).then(function (buf) {
            var taxa = buf.sampleRate;
            var mono = buf.getChannelData(0);
            if (buf.numberOfChannels > 1) {
              var outro = buf.getChannelData(1);
              for (var i = 0; i < mono.length; i++) mono[i] = (mono[i] + outro[i]) / 2;
            }
            duracaoAudio = buf.duration;
            refFreq = (K.linhas || []).map(function (linha, idx) {
              if (linha.tempo === null || linha.tempo === undefined) return null;
              var inicio = linha.tempo;
              var proxima = null;
              for (var j = idx + 1; j < K.linhas.length; j++) {
                if (K.linhas[j].tempo !== null && K.linhas[j].tempo !== undefined) { proxima = K.linhas[j].tempo; break; }
              }
              var fim = proxima !== null ? proxima : Math.min(inicio + 5, buf.duration);
              if (fim - inicio < 0.3) return null;
              var freqs = [];
              for (var t = inicio + (fim - inicio) * 0.1; t < fim - 0.1; t += 0.15) {
                var off = Math.floor(t * taxa);
                var fatia = mono.slice(off, off + 2048);
                if (fatia.length < 2048) break;
                var f = autoCorrelacao(fatia, taxa);
                if (f > 0) freqs.push(f);
              }
              return freqs.length >= 3 ? mediana(freqs) : null;
            });
            ctx.close();
          });
        })
        .catch(function (err) {
          console.warn('Não foi possível extrair a referência de afinação:', err);
          refFreq = (K.linhas || []).map(function () { return null; });
        });
    }

    function pararMic() {
      micAtivo = false;
      if (timerMic) { clearInterval(timerMic); timerMic = null; }
      if (streamMic) { streamMic.getTracks().forEach(function (tr) { tr.stop(); }); streamMic = null; }
      if (ctxAudio) { ctxAudio.close().catch(function () {}); ctxAudio = null; }
      btnMic.textContent = '🎤 Começar a cantar';
      btnEncerrar.disabled = true;
      micAoVivo.textContent = 'Microfone desligado.';
    }

    function iniciarMic() {
      if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
        micAoVivo.textContent = 'Este navegador não permite acesso ao microfone.';
        return;
      }
      micAoVivo.textContent = 'Pedindo acesso ao microfone...';
      navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: false, noiseSuppression: false } })
        .then(function (stream) {
          streamMic = stream;
          ctxAudio = new (window.AudioContext || window.webkitAudioContext)();
          var fonte = ctxAudio.createMediaStreamSource(stream);
          analisador = ctxAudio.createAnalyser();
          analisador.fftSize = 2048;
          fonte.connect(analisador);
          amostras = [];
          micAtivo = true;
          micUsadoNestaExecucao = true;
          notaExibida = false;
          btnMic.textContent = '■ Parar microfone';
          btnEncerrar.disabled = false;
          resultadoNota.hidden = true;
          micAoVivo.textContent = 'Ouvindo... toque o áudio e cante junto.';
          extrairReferencia();
          var buf = new Float32Array(analisador.fftSize);
          timerMic = setInterval(function () {
            if (!micAtivo || !analisador) return;
            analisador.getFloatTimeDomainData(buf);
            var freq = autoCorrelacao(buf, ctxAudio.sampleRate);
            var tempoMusica = audio ? audio.currentTime : 0;
            if (freq > 0) {
              amostras.push({ t: tempoMusica, f: freq });
              var idx = linhaAtualIndice(tempoMusica);
              var refTxt = '';
              if (idx >= 0 && refFreq[idx]) {
                refTxt = ' · referência da linha: ' + Math.round(refFreq[idx]) + ' Hz (' + freqParaNota(refFreq[idx]) + ')';
              }
              micAoVivo.textContent = 'Você: ' + Math.round(freq) + ' Hz (' + freqParaNota(freq) + ')' + refTxt;
            } else {
              micAoVivo.textContent = 'Ouvindo... (sem voz detectada no momento)';
            }
          }, 120);
        })
        .catch(function () {
          micAoVivo.textContent = 'Não foi possível acessar o microfone. Verifique a permissão do navegador.';
        });
    }

    function calcularNota() {
      var linhasComTempo = (K.linhas || []).map(function (l, i) {
        return { tempo: l.tempo, texto: l.texto, indice: i };
      }).filter(function (l) { return l.tempo !== null && l.tempo !== undefined; });
      var detalhes = [];
      var somaAfin = 0, somaRitmo = 0, n = 0;
      var totalVozSeg = amostras.length * 0.12;

      linhasComTempo.forEach(function (linha, pos) {
        var ref = refFreq[linha.indice];
        if (!ref) return;
        var proxima = pos + 1 < linhasComTempo.length
          ? linhasComTempo[pos + 1].tempo
          : Math.min(linha.tempo + 5, duracaoAudio || (linha.tempo + 5));
        var fim = Math.max(proxima, linha.tempo + 0.5);
        var naJanela = amostras.filter(function (a) { return a.t >= linha.tempo && a.t < fim; });
        if (naJanela.length < 3) return;
        var vozUsuario = mediana(naJanela.map(function (a) { return a.f; }));
        var cents = 1200 * Math.log2(vozUsuario / ref);
        var afinacao = limitar(100 - Math.abs(cents) * 0.5, 0, 100);
        var durJanela = fim - linha.tempo;
        var ritmo = limitar((naJanela.length * 0.12) / durJanela, 0, 1) * 100;
        somaAfin += afinacao;
        somaRitmo += ritmo;
        n++;
        detalhes.push({
          texto: linha.texto, ref: ref, usuario: vozUsuario,
          cents: cents, afinacao: afinacao, ritmo: ritmo
        });
      });

      if (n < 3 || totalVozSeg < 2) {
        return {
          insuficiente: true,
          motivo: 'Voz insuficiente para avaliar: foram medidos ' + totalVozSeg.toFixed(1) +
            ' s de voz em ' + n + ' linha(s). Cante junto com o áudio do início ao fim e tente de novo — sem voz suficiente, o app não inventa nota.'
        };
      }
      var afinacao = somaAfin / n;
      var ritmo = somaRitmo / n;
      return {
        insuficiente: false,
        nota: Math.round((afinacao * 0.6 + ritmo * 0.4) * 10) / 10,
        afinacao: Math.round(afinacao * 10) / 10,
        ritmo: Math.round(ritmo * 10) / 10,
        detalhes: detalhes
      };
    }

    /* Nota automática: mostra o resultado também como overlay grande sobre
     * a imagem (o fluxo principal ao fim da música) e mantém o detalhe
     * por linha na seção do microfone. Só salva quando logado. */
    function mostrarResultado(r) {
      if (notaExibida) return;
      notaExibida = true;
      resultadoNota.hidden = false;
      if (r.insuficiente) {
        resultadoNota.innerHTML =
          '<p class="aviso">' + r.motivo + '</p>';
        if (notaOverlay) {
          notaOverlayRotulo.textContent = 'Sem nota desta vez';
          notaOverlayNumero.textContent = '—';
          notaOverlayDetalhe.textContent = 'Voz insuficiente para avaliar.';
          notaOverlayStatus.textContent = 'Cante junto com o áudio do início ao fim e tente de novo — sem voz suficiente, o app não inventa nota.';
          notaOverlay.hidden = false;
        }
        return;
      }
      if (notaOverlay) {
        notaOverlayRotulo.textContent = 'Sua nota';
        notaOverlayNumero.textContent = r.nota.toFixed(1);
        notaOverlayDetalhe.textContent = 'Afinação ' + r.afinacao.toFixed(1) + ' · Ritmo ' + r.ritmo.toFixed(1);
        notaOverlayStatus.textContent = K.logado
          ? 'Salvando no seu histórico e no ranking de cantores...'
          : 'Nota só na tela — entre na sua conta para salvar no histórico e entrar no ranking de cantores.';
        notaOverlay.hidden = false;
      }
      var html = '<p class="nota-grande">Nota: ' + r.nota.toFixed(1) + ' / 100</p>' +
        '<p>Afinação: ' + r.afinacao.toFixed(1) + ' · Ritmo: ' + r.ritmo.toFixed(1) +
        ' <span class="status-offline">(salvando no seu histórico...)</span></p>' +
        '<table class="tabela"><thead><tr><th>Linha</th><th>Ref.</th><th>Você</th><th>Desvio</th><th>Afinação</th><th>Ritmo</th></tr></thead><tbody>';
      r.detalhes.forEach(function (d) {
        html += '<tr><td>' + escapeHtml(d.texto) + '</td><td>' + Math.round(d.ref) + ' Hz</td>' +
          '<td>' + Math.round(d.usuario) + ' Hz</td><td>' + Math.round(d.cents) + ' cents</td>' +
          '<td>' + d.afinacao.toFixed(0) + '</td><td>' + d.ritmo.toFixed(0) + '</td></tr>';
      });
      html += '</tbody></table>';
      resultadoNota.innerHTML = html;

      if (!K.logado) {
        var spanVisitante = resultadoNota.querySelector('.status-offline');
        if (spanVisitante) spanVisitante.textContent = '(nota só na tela — entre para salvar e entrar no ranking.)';
        return;
      }
      fetch((K.basePath || '') + '/api/nota.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          ponto_id: K.pontoId, nota: r.nota, afinacao: r.afinacao,
          ritmo: r.ritmo, csrf_token: K.csrfToken
        })
      })
        .then(function (res) { return res.json(); })
        .then(function (dados) {
          var span = resultadoNota.querySelector('.status-offline');
          if (span) {
            span.textContent = dados.ok ? '(nota salva no seu histórico.)' : '(não foi possível salvar a nota.)';
          }
          if (notaOverlayStatus) {
            notaOverlayStatus.textContent = dados.ok
              ? 'Nota salva no seu histórico e no ranking de cantores.'
              : 'Não foi possível salvar a nota.';
          }
        })
        .catch(function () {
          var span = resultadoNota.querySelector('.status-offline');
          if (span) span.textContent = '(não foi possível salvar a nota.)';
          if (notaOverlayStatus) notaOverlayStatus.textContent = 'Não foi possível salvar a nota.';
        });
    }

    /* Gatilho automático: chamado quando o áudio termina. Só avalia se o
     * microfone foi usado nesta execução; só ouvir não gera nota. */
    window.KaraokeAutoNota = function () {
      if (!micUsadoNestaExecucao || notaExibida) return;
      pararMic();
      mostrarResultado(calcularNota());
    };

    function escapeHtml(s) {
      return String(s).replace(/[&<>"']/g, function (c) {
        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
      });
    }

    btnMic.addEventListener('click', function () {
      if (micAtivo) pararMic();
      else iniciarMic();
    });
    btnEncerrar.addEventListener('click', function () {
      pararMic();
      mostrarResultado(calcularNota());
    });
  }
})();
