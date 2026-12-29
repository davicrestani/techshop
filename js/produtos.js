// Catálogo: os filtros da URL (categoria, grupo, q, oferta, ordem) vão direto para dados-produtos.php
document.addEventListener('DOMContentLoaded', async () => {
  const form = document.getElementById('catalogForm');
  form.querySelectorAll('select, input[type=checkbox]').forEach(el => el.addEventListener('change', () => form.submit()));

  const params = Object.fromEntries(new URLSearchParams(location.search).entries());
  delete params.id; delete params.limite; delete params.todos;
  const grid = document.getElementById('catalogGrid');
  const info = document.getElementById('resultInfo');
  const list = await tsFillGrid(grid, params, 'Nenhum produto encontrado. Tente outra categoria ou outra busca.');
  info.textContent = list.length === 1 ? '1 produto encontrado' : `${list.length} produtos encontrados`;
});
