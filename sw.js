/* sw.js — Service Worker do Karaokê de Pontos.
 * Escopo: /karaoke/ (o arquivo vive em /karaoke/sw.js).
 * Estratégia: cache-first do app shell; navegação network-first com
 * fallback para o catálogo em cache; demais GET same-origin vão para o
 * cache após o primeiro uso. Downloads de ponto (áudio + .ponto + imagens)
 * são salvos sob demanda pela página, em caches "karaoke-ponto-<id>".
 * URLs relativas: resolvem a partir da localização deste arquivo, então
 * o mesmo sw.js funciona sob /karaoke/ e na raiz local.
 */

'use strict';

var VERSAO_CACHE = 'karaoke-app-v11';
/* IMPORTANTE: ao mudar CSS/JS, suba APP_VERSAO (includes/bootstrap.php) e
 * VERSAO_CACHE aqui JUNTOS. A versão anterior (v2) nunca foi subida entre o
 * redesign Spotify e a legenda sobre a imagem: o SW novo instalou com o
 * mesmo nome de cache, o activate() manteve as entradas antigas e o
 * cache-first continuou servindo CSS/JS velhos para sempre, enquanto o
 * HTML (network-first) já era o novo — a letra aparecia como lista estática
 * abaixo da imagem e nunca avançava. As URLs com ?v=... garantem que mesmo
 * um SW antigo busque os arquivos novos da rede. */

var SHELL = [
  './',
  './index.php',
  './manifest.json',
  './assets/css/style.css?v=11',
  './assets/js/app.js?v=11',
  './assets/js/karaoke.js?v=11',
  './assets/js/editor.js?v=11',
  './assets/css/biblioteca.css?v=11',
  './assets/icons/icon-192.svg',
  './assets/icons/icon-512.svg',
  './assets/img/entidades/geral.svg',
  './assets/img/entidades/geral-fundo.svg',
  './assets/img/entidades/oxala.svg',
  './assets/img/entidades/oxala-fundo.svg',
  './assets/img/entidades/oxum.svg',
  './assets/img/entidades/oxum-fundo.svg',
  './assets/img/entidades/iansa.svg',
  './assets/img/entidades/iansa-fundo.svg',
  './assets/img/entidades/ogum.svg',
  './assets/img/entidades/ogum-fundo.svg',
  './assets/img/entidades/preto-velho.svg',
  './assets/img/entidades/preto-velho-fundo.svg',
  './assets/img/entidades/caboclo.svg',
  './assets/img/entidades/caboclo-fundo.svg',
  './assets/img/entidades/iemanja.svg',
  './assets/img/entidades/iemanja-fundo.svg'
];

self.addEventListener('install', function (event) {
  event.waitUntil(
    caches.open(VERSAO_CACHE).then(function (cache) {
      // Um item fora do ar não pode derrubar a instalação inteira.
      return Promise.allSettled(SHELL.map(function (url) { return cache.add(url); }));
    }).then(function () { return self.skipWaiting(); })
  );
});

self.addEventListener('activate', function (event) {
  event.waitUntil(
    caches.keys().then(function (nomes) {
      return Promise.all(nomes.map(function (nome) {
        if (nome !== VERSAO_CACHE && nome.indexOf('karaoke-ponto-') !== 0) {
          return caches.delete(nome);
        }
        return null;
      }));
    }).then(function () { return self.clients.claim(); })
  );
});

self.addEventListener('fetch', function (event) {
  var req = event.request;
  if (req.method !== 'GET') return;
  var url = new URL(req.url);
  if (url.origin !== self.location.origin) return;

  // Navegação: tenta a rede; sem rede, serve o catálogo em cache.
  if (req.mode === 'navigate') {
    event.respondWith(
      fetch(req).then(function (resposta) {
        var copia = resposta.clone();
        caches.open(VERSAO_CACHE).then(function (cache) {
          if (resposta.ok) cache.put(req, copia);
        });
        return resposta;
      }).catch(function () {
        return caches.match('./index.php').then(function (r) {
          return r || caches.match('./');
        });
      })
    );
    return;
  }

  // Demais GET same-origin: cache-first, rede como fallback (e alimenta o cache).
  event.respondWith(
    caches.match(req, { ignoreSearch: false }).then(function (emCache) {
      if (emCache) return emCache;
      return fetch(req).then(function (resposta) {
        if (resposta && resposta.ok) {
          var copia = resposta.clone();
          caches.open(VERSAO_CACHE).then(function (cache) { cache.put(req, copia); });
        }
        return resposta;
      });
    })
  );
});
