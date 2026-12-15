/* Products menu on pages other than the home page: on phones the Products link opens/closes the list. */
(function () {
  function isMobile() { return window.matchMedia('(max-width: 899px)').matches; }
  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('.nav-products > a');
    if (!a || !isMobile()) return;
    e.preventDefault();
    e.stopPropagation();
    a.parentNode.classList.toggle('open');
  }, true);

  // Zero-waste prefetch on pointerdown for internal page links.
  var prefetched = {};
  document.addEventListener('pointerdown', function (e) {
    if (navigator.connection && navigator.connection.saveData) return;
    var a = e.target.closest && e.target.closest('a[href]');
    if (!a) return;
    var href = (a.getAttribute('href') || '').split('#')[0];
    if (!href || prefetched[href] || !/^(?:iot-[a-z-]+\.html|index\.html)(?:\?.*)?$/i.test(href)) return;
    prefetched[href] = true;
    var l = document.createElement('link');
    l.rel = 'prefetch';
    l.as = 'document';
    l.href = href;
    document.head.appendChild(l);
  }, { passive: true, capture: true });
})();
