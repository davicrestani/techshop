// Página do produto: comprar, avaliar e produtos relacionados.
document.addEventListener('DOMContentLoaded', () => {
  const buy = document.getElementById('buyBtn');
  buy?.addEventListener('click', async () => {
    buy.disabled = true;
    const ok = await tsAddToCart(buy.dataset.id, document.getElementById('qtd').value);
    buy.disabled = false;
    if (ok) buy.textContent = 'Adicionar mais';
  });

  const form = document.getElementById('reviewForm');
  form?.addEventListener('submit', async event => {
    event.preventDefault();
    const data = new FormData(form);
    const button = form.querySelector('button');
    button.disabled = true;
    try {
      const out = await tsRequest('dados-avaliacao.php', {
        method: 'POST',
        body: JSON.stringify({ produto_id: Number(form.dataset.id), nota: Number(data.get('nota')), comentario: data.get('comentario') })
      });
      tsToast(out.message);
      setTimeout(() => location.reload(), 900);
    } catch (error) {
      tsToast(error.message, true);
      button.disabled = false;
    }
  });

  const related = document.getElementById('relatedGrid');
  if (related) {
    tsFillGrid(related, { categoria: related.dataset.categoria, excluir: related.dataset.excluir, limite: 4 }, 'Nenhum produto relacionado.')
      .then(list => { if (!list.length) related.closest('.related').hidden = true; });
  }
});
