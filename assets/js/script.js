/* Orações — Grupo Perussi
   Filtro ao vivo da lista de orações, como na página de origem. */
document.addEventListener('DOMContentLoaded', function () {
  document.querySelectorAll('.oracoes-gp').forEach(function (root) {
    var input = root.querySelector('.oracoes-gp-busca');
    if (!input) return;
    var cards = root.querySelectorAll('.oracoes-gp-card');
    var empty = root.querySelector('.oracoes-gp-nenhuma');
    input.addEventListener('input', function () {
      var q = input.value.trim().toLowerCase();
      var visible = 0;
      cards.forEach(function (card) {
        var name = card.getAttribute('data-nome') || card.textContent.toLowerCase();
        var show = q === '' || name.indexOf(q) !== -1;
        card.style.display = show ? '' : 'none';
        if (show) visible++;
      });
      if (empty) empty.hidden = visible !== 0;
    });
  });
});
