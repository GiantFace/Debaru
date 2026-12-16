// Korai indító szkript (a <head>-ben, a React előtt fut). Külön fájlban van, nem a HTML-be
// ágyazva, így a CSP tilthatja a beágyazott szkripteket (script-src 'unsafe-inline' nélkül).
(function () {
  // Előnézet (nem debaru.hu) kizárása az indexből: duplikátum elkerülése
  var h = location.hostname;
  if (h !== 'debaru.hu' && h !== 'www.debaru.hu') {
    var m = document.createElement('meta');
    m.name = 'robots';
    m.content = 'noindex, nofollow';
    document.head.appendChild(m);
  }
  // Gyenge eszköz felismerése: 'lite' osztály, a nehéz effektek (parallax, blur) kikapcsolása
  try {
    var cores = navigator.hardwareConcurrency || 8;
    var mem = navigator.deviceMemory || 8;
    var reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (cores <= 4 || mem <= 4 || reduce) document.documentElement.classList.add('lite');
  } catch (e) {}
})();
