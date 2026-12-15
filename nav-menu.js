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
})();
