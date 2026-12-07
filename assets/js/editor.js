/* editor.js — Editor de sincronismo (admin).
 * Fluxo: envia o MP3, carrega o TXT da letra (ou a letra já salva), dá play,
 * clica em "Marcar" para gravar o tempo atual em cada linha, corrige os
 * tempos na caixinha, ouve a partir de qualquer linha e exporta ou salva
 * o arquivo .ponto. O TXT fica só no navegador até salvar/exportar.
 */
(function () {
  'use strict';

  var E = window.EDITOR || null;
  if (!E || E.pontoId === null) return;

  var $ = function (sel) { return document.querySelector(sel); };
  var audio = $('#editor-audio');
  var linhas = []; // [{tempo: number|null, texto: string}]

  /* ---------- Formatação de tempo ---------- */
  function fmtTempoCent(seg) {
    if (seg === null || seg === undefined || !isFinite(seg) || seg < 0) return '';
    var m = Math.floor(seg / 60);
    var s = seg - m * 60;
    return (m < 10 ? '0' : '') + m + ':' + (s < 10 ? '0' : '') + s.toFixed(2);
  }

  function parseTempo(str) {
    str = String(str || '').trim();
    if (str === '') return null;
    var m = str.match(/^(\d{1,3}):(\d{1,2})(?:[.,](\d{1,3}))?$/);
    if (m) {
      var seg = parseInt(m[2], 10);
      if (seg >= 60) return NaN;
      return parseInt(m[1], 10) * 60 + seg + (m[3] ? parseFloat('0.' + m[3]) : 0);
    }
    var num = parseFloat(str.replace(',', '.'));
    return isFinite(num) && num >= 0 ? num : NaN;
  }

  /* ---------- Renderização das linhas ---------- */
  var listaEl = $('#editor-linhas');
  var previaEl = $('#previa-ponto');
  var statusEl = $('#status-editor');

  /* Duração do áudio carregado (NaN até o metadata carregar). Linhas com
   * tempo maior que a duração nunca são cantadas — é o caso do Hino da
   * Umbanda, cuja letra tinha mais texto que o áudio. */
  function duracaoAudio() {
    if (!audio || !isFinite(audio.duration) || audio.duration <= 0) return null;
    return audio.duration;
  }

  function linhasAlemAudio() {
    var dur = duracaoAudio();
    if (dur === null) return [];
    var idx = [];
    linhas.forEach(function (linha, i) {
      if (linha.tempo !== null && linha.tempo !== undefined && linha.tempo > dur) idx.push(i);
    });
    return idx;
  }

  function render() {
    if (!linhas.length) {
      listaEl.innerHTML = '<p class="vazio">Nenhuma linha carregada. Envie o TXT da letra (passo 2) ou carregue a letra já salva.</p>';
      atualizarPrevia();
      return;
    }
    var alem = linhasAlemAudio();
    var dur = duracaoAudio();
    var html = '';
    if (alem.length && dur !== null) {
      html += '<p class="aviso editor-aviso-alem">⚠ ' + alem.length + ' linha(s) com tempo além da duração do áudio (' + fmtTempoCent(dur) + ') — esse texto não chega a ser cantado. Use <strong>Excluir</strong> na linha se for texto que sobra.</p>';
    }
    linhas.forEach(function (linha, i) {
      var alemAudio = alem.indexOf(i) !== -1;
      html += '<div class="editor-linha' + (alemAudio ? ' linha-alem-audio' : '') + '" data-indice="' + i + '">' +
        '<input type="text" class="tempo-input" data-indice="' + i + '" value="' + fmtTempoCent(linha.tempo) + '" placeholder="mm:ss.cc" aria-label="Tempo da linha ' + (i + 1) + '">' +
        '<span class="texto"></span>' +
        (alemAudio ? '<span class="aviso-linha" title="Tempo além da duração do áudio">⚠ além do áudio</span>' : '') +
        '<button type="button" class="botao botao-secundario btn-marcar" data-indice="' + i + '">Marcar agora</button>' +
        '<button type="button" class="botao botao-secundario btn-ouvir" data-indice="' + i + '">Ouvir daqui</button>' +
        '<button type="button" class="botao botao-perigo btn-excluir" data-indice="' + i + '" aria-label="Excluir linha ' + (i + 1) + '">✕ Excluir</button>' +
        '</div>';
    });
    listaEl.innerHTML = html;
    linhas.forEach(function (linha, i) {
      var span = listaEl.querySelector('.editor-linha[data-indice="' + i + '"] .texto');
      if (span) span.textContent = linha.texto;
    });
    atualizarPrevia();
  }

  function atualizarPrevia() {
    previaEl.textContent = gerarConteudo() || '(vazia — carregue a letra e marque os tempos)';
  }

  /* ---------- Geração do .ponto ---------- */
  function gerarConteudo() {
    if (!linhas.length) return '';
    var nomeAudio = '';
    if (E.audioUrl) {
      var partes = E.audioUrl.split('/');
      nomeAudio = partes[partes.length - 1];
    }
    var out = [];
    out.push('#titulo: ' + E.titulo);
    out.push('#entidade: ' + E.entidade);
    out.push('#linha: ' + E.linha);
    if (nomeAudio) out.push('#audio: ' + nomeAudio);
    linhas.forEach(function (linha) {
      if (linha.tempo === null || linha.tempo === undefined) out.push(linha.texto);
      else out.push('[' + fmtTempoCent(linha.tempo) + '] ' + linha.texto);
    });
    return out.join('\n') + '\n';
  }

  function temposEmOrdem() {
    var anterior = -1;
    for (var i = 0; i < linhas.length; i++) {
      if (linhas[i].tempo === null || linhas[i].tempo === undefined) continue;
      if (linhas[i].tempo < anterior) return false;
      anterior = linhas[i].tempo;
    }
    return true;
  }

  /* Duas linhas com o MESMO tempo quase sempre são erro de marcação (foi
   * o que aconteceu no ponto 1: 20 linhas marcadas em 01:38.96, o fim do
   * áudio — elas nunca aparecem direito na legenda). */
  function temposDuplicados() {
    var vistos = {};
    for (var i = 0; i < linhas.length; i++) {
      var t = linhas[i].tempo;
      if (t === null || t === undefined) continue;
      var chave = String(Math.round(t * 100));
      if (vistos[chave]) return true;
      vistos[chave] = true;
    }
    return false;
  }

  /* ---------- Carregar letra ---------- */
  var inputTxt = $('#input-txt');
  if (inputTxt) {
    inputTxt.addEventListener('change', function () {
      var arquivo = inputTxt.files && inputTxt.files[0];
      if (!arquivo) return;
      var leitor = new FileReader();
      leitor.onload = function () {
        var texto = String(leitor.result || '');
        linhas = texto.split(/\r\n|\r|\n/).map(function (l) { return l.trim(); })
          .filter(function (l) { return l !== ''; })
          .map(function (l) {
            // Se o TXT já vier com tempos [mm:ss.cc], aproveita.
            var m = l.match(/^\[([0-9:.]+)\]\s*(.*)$/);
            if (m) {
              var t = parseTempo(m[1]);
              return { tempo: isFinite(t) ? t : null, texto: m[2] };
            }
            return { tempo: null, texto: l };
          });
        render();
        statusEl.textContent = linhas.length + ' linha(s) carregada(s) do TXT. Marque os tempos.';
      };
      leitor.readAsText(arquivo, 'UTF-8');
    });
  }

  var btnCarregar = $('#btn-carregar-existente');
  if (btnCarregar) {
    btnCarregar.addEventListener('click', function () {
      fetch((E.basePath || '') + '/api/ponto.php?id=' + E.pontoId)
        .then(function (res) { return res.json(); })
        .then(function (dados) {
          if (dados.erro) { statusEl.textContent = dados.erro; return; }
          if (!dados.linhas || !dados.linhas.length) {
            statusEl.textContent = 'Este ponto ainda não tem letra salva.';
            return;
          }
          linhas = dados.linhas.map(function (l) {
            return { tempo: (l.tempo === null || l.tempo === undefined) ? null : parseFloat(l.tempo), texto: l.texto };
          });
          render();
          statusEl.textContent = linhas.length + ' linha(s) carregada(s) da letra salva.';
        })
        .catch(function () { statusEl.textContent = 'Não foi possível carregar a letra salva.'; });
    });
  }

  /* ---------- Interações na lista ---------- */
  listaEl.addEventListener('click', function (event) {
    var btn = event.target.closest('button[data-indice]');
    if (!btn) return;
    var i = parseInt(btn.dataset.indice, 10);
    if (btn.classList.contains('btn-excluir')) {
      var textoLinha = linhas[i] ? linhas[i].texto : '';
      var resumo = textoLinha.length > 60 ? textoLinha.slice(0, 60) + '…' : textoLinha;
      if (!window.confirm('Excluir a linha ' + (i + 1) + '?\n"' + resumo + '"\nA linha sai da lista e não entra no arquivo .ponto ao salvar/exportar.')) return;
      linhas.splice(i, 1);
      render();
      statusEl.textContent = 'Linha excluída. Restam ' + linhas.length + ' linha(s). Salve ou exporte para gravar a mudança.';
      return;
    }
    if (btn.classList.contains('btn-marcar')) {
      if (!audio || !audio.src) { statusEl.textContent = 'Envie o MP3 antes de marcar tempos.'; return; }
      linhas[i].tempo = audio.currentTime;
      render();
      statusEl.textContent = 'Linha ' + (i + 1) + ' marcada em ' + fmtTempoCent(audio.currentTime) + '.';
    }
    if (btn.classList.contains('btn-ouvir')) {
      if (!audio || !audio.src) { statusEl.textContent = 'Envie o MP3 antes de ouvir.'; return; }
      audio.currentTime = linhas[i].tempo || 0;
      audio.play();
    }
  });

  listaEl.addEventListener('change', function (event) {
    var input = event.target.closest('.tempo-input');
    if (!input) return;
    var i = parseInt(input.dataset.indice, 10);
    var t = parseTempo(input.value);
    if (isNaN(t)) {
      statusEl.textContent = 'Tempo inválido na linha ' + (i + 1) + ' — use mm:ss.cc (ex.: 00:04.50).';
      input.value = fmtTempoCent(linhas[i].tempo);
      return;
    }
    linhas[i].tempo = t;
    atualizarPrevia();
  });

  /* ---------- Player: tempo atual + destaque ---------- */
  var tempoAtualEl = $('#tempo-atual');
  if (audio) {
    // A duração só existe depois do metadata carregar — é aí que dá para
    // destacar as linhas que passam do fim do áudio.
    audio.addEventListener('loadedmetadata', function () {
      if (linhas.length) render();
    });
    audio.addEventListener('timeupdate', function () {
      if (tempoAtualEl) tempoAtualEl.textContent = fmtTempoCent(audio.currentTime);
      var ativo = -1;
      linhas.forEach(function (linha, i) {
        if (linha.tempo !== null && linha.tempo <= audio.currentTime) ativo = i;
      });
      listaEl.querySelectorAll('.editor-linha').forEach(function (row, i) {
        row.classList.toggle('linha-ativa', i === ativo);
      });
    });
  }

  /* ---------- Upload de MP3 ---------- */
  var formAudio = $('#form-audio');
  var statusAudio = $('#status-audio');
  if (formAudio) {
    formAudio.addEventListener('submit', function (event) {
      event.preventDefault();
      var arquivo = $('#input-audio').files && $('#input-audio').files[0];
      if (!arquivo) { statusAudio.textContent = 'Escolha um arquivo MP3.'; return; }
      var fd = new FormData();
      fd.append('acao', 'upload_audio');
      fd.append('ponto_id', String(E.pontoId));
      fd.append('csrf_token', E.csrfToken);
      fd.append('audio', arquivo);
      statusAudio.textContent = 'Enviando...';
      fetch((E.basePath || '') + '/api/upload.php', { method: 'POST', body: fd })
        .then(function (res) { return res.json(); })
        .then(function (dados) {
          if (dados.erro) { statusAudio.textContent = dados.erro; return; }
          statusAudio.textContent = 'Áudio enviado. Recarregando o editor...';
          window.location.reload();
        })
        .catch(function () { statusAudio.textContent = 'Falha no envio do MP3.'; });
    });
  }

  /* ---------- Exportar e salvar ---------- */
  var btnExportar = $('#btn-exportar');
  if (btnExportar) {
    btnExportar.addEventListener('click', function () {
      if (!linhas.length) { statusEl.textContent = 'Nada para exportar — carregue a letra primeiro.'; return; }
      if (!temposEmOrdem()) {
        statusEl.textContent = 'Atenção: há tempos fora de ordem. Corrija antes de salvar (a exportação continua).';
      }
      if (temposDuplicados()) {
        statusEl.textContent = 'Atenção: há linhas com o MESMO tempo. Corrija antes de salvar (a exportação continua) — linhas com tempo igual não aparecem direito na legenda. Se for texto que sobra, use Excluir na linha.';
      }
      var blob = new Blob([gerarConteudo()], { type: 'text/plain;charset=utf-8' });
      var a = document.createElement('a');
      a.href = URL.createObjectURL(blob);
      a.download = 'ponto-' + E.pontoId + '.ponto';
      document.body.appendChild(a);
      a.click();
      a.remove();
      setTimeout(function () { URL.revokeObjectURL(a.href); }, 1000);
      if (temposEmOrdem()) statusEl.textContent = 'Arquivo .ponto exportado.';
    });
  }

  var btnSalvar = $('#btn-salvar');
  if (btnSalvar) {
    btnSalvar.addEventListener('click', function () {
      if (!linhas.length) { statusEl.textContent = 'Nada para salvar — carregue a letra primeiro.'; return; }
      var semTempo = linhas.filter(function (l) { return l.tempo === null || l.tempo === undefined; }).length;
      if (semTempo > 0) {
        statusEl.textContent = semTempo + ' linha(s) sem tempo. Marque os tempos antes de salvar.';
        return;
      }
      if (!temposEmOrdem()) {
        statusEl.textContent = 'Há tempos fora de ordem. Corrija antes de salvar.';
        return;
      }
      if (temposDuplicados()) {
        statusEl.textContent = 'Há linhas com o MESMO tempo. Corrija o tempo ou exclua as linhas que sobram (botão Excluir) antes de salvar — linhas com tempo igual não aparecem direito na legenda (ex.: várias linhas marcadas no fim do áudio).';
        return;
      }
      btnSalvar.disabled = true;
      statusEl.textContent = 'Salvando...';
      fetch((E.basePath || '') + '/api/upload.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          acao: 'save_ponto', ponto_id: E.pontoId,
          conteudo: gerarConteudo(), csrf_token: E.csrfToken
        })
      })
        .then(function (res) { return res.json(); })
        .then(function (dados) {
          if (dados.erro) { statusEl.textContent = dados.erro; return; }
          statusEl.textContent = 'Salvo no ponto: ' + dados.arquivo + ' (' + dados.linhas + ' linhas).';
        })
        .catch(function () { statusEl.textContent = 'Falha ao salvar o .ponto.'; })
        .finally(function () { btnSalvar.disabled = false; });
    });
  }

  render();
})();
