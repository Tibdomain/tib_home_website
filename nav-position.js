/* Desktop Products menu: first list sits under the "Products" link; the topic and model lists open on its right.
   Products is on the right side of the header, so the first list is moved left just enough for all three lists to fit on screen. */
(function () {
  var mq = window.matchMedia('(min-width: 900px)');
  var MEGA_W = 256;
  function place() {
    var wrap = document.querySelector('.nav-products');
    if (!wrap) return;
    var mega = wrap.querySelector('.mega');
    var link = wrap.querySelector(':scope > a');
    if (!mega || !link) return;
    if (!mq.matches) { mega.style.left = ''; mega.style.right = ''; return; }
    var vw = document.documentElement.clientWidth;
    var sw = vw < 1440 ? 222 : 242;                 // same widths as --sw / --mw / --aw in CSS
    var mw = vw < 1440 ? 176 : 198;
    var aw = vw < 1440 ? 192 : 208;
    var left = link.getBoundingClientRect().left - 13;
    left = Math.min(left, vw - (MEGA_W + aw + sw + mw + 4) - 8);   // room for the three lists that open on the right (topics, product topics, models)
    left = Math.max(left, 8);
    var op = mega.offsetParent ? mega.offsetParent.getBoundingClientRect().left : 0;
    mega.style.right = 'auto';
    mega.style.left = (left - op) + 'px';
  }
  function onEnter(e) {
    if (e.target && e.target.closest && e.target.closest('.nav-products')) place();
  }
  document.addEventListener('mouseover', onEnter);
  document.addEventListener('focusin', onEnter);
  if (document.fonts && document.fonts.ready) document.fonts.ready.then(place);
  window.addEventListener('resize', place);
  window.addEventListener('load', place);
  place();
})();
