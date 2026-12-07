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
  var linhasEl = Array.prototype.slice.call(document.querySelectorAll('.linha-letra'));
  var linhas = linhasEl.map(function (el) {
    var t = el.getAttribute('data-tempo');
    return { el: el, tempo: t === '' ? null : parseFloat(t) };
  });
  var indiceAtivo = -1;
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
    if (indiceAtivo >= 0 && linhas[indiceAtivo]) {
      linhas[indiceAtivo].el.classList.remove('linha-ativa');
    }
    indiceAtivo = idx;
    if (idx >= 0 && linhas[idx]) {
      linhas[idx].el.classList.add('linha-ativa');
      linhas[idx].el.scrollIntoView({ block: 'center', behavior: 'smooth' });
    }
  }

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
      if (window.KaraokePlayer) window.KaraokePlayer.pause();
      registrarPlay();
    });
    audio.addEventListener('pause', function () { btnPlay.textContent = '▶ Tocar'; });
    audio.addEventListener('ended', function () {
      btnPlay.textContent = '▶ Tocar';
      playContado = false;
      destacarLinha(-1);
    });
    btnPlay.addEventListener('click', function () {
      if (audio.paused) audio.play();
      else audio.pause();
    });
    btnReiniciar.addEventListener('click', function () {
      playContado = false;
      audio.currentTime = 0;
      audio.play();
    });
    barra.addEventListener('pointerdown', function () { arrastandoBarra = true; });
    barra.addEventListener('pointerup', function () { arrastandoBarra = false; });
    barra.addEventListener('input', function () {
      if (audio.duration) audio.currentTime = (parseInt(barra.value, 10) / 1000) * audio.duration;
    });
  }

  /* ---------- Slideshow da entidade (alterna as 2 imagens) ---------- */
  var slideB = $('#slide-b');
  if (slideB && audio) {
    setInterval(function () {
      if (!audio.paused) slideB.classList.toggle('slide-oculto');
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

  if (btnMic && K.temAudio && K.logado) {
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

    function mostrarResultado(r) {
      resultadoNota.hidden = false;
      if (r.insuficiente) {
        resultadoNota.innerHTML =
          '<p class="aviso">' + r.motivo + '</p>';
        return;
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
        })
        .catch(function () {
          var span = resultadoNota.querySelector('.status-offline');
          if (span) span.textContent = '(não foi possível salvar a nota.)';
        });
    }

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
