/* Comum às telas do protótipo: menu, avisos (toast), ícones e formatos brasileiros. */
(function () {
  const MENU = [
    ['hoje', 'Hoje', 'sun', 'hoje.html'],
    ['leads', 'Leads', 'users', null],
    ['campanhas', 'Campanhas', 'megaphone', 'campanhas.html'],
    ['pipeline', 'Pipeline', 'kanban', null],
    ['configuracoes', 'Configurações', 'settings', 'configuracoes.html'],
  ];

  function buildNav() {
    const nav = document.getElementById('nav');
    if (!nav) return;
    const active = document.body.dataset.page;
    const items = MENU.map(([key, label, ico, href]) => {
      const on = key === active;
      const cls = 'flex min-h-14 flex-col items-center justify-center gap-1 rounded-lg px-1 text-[11px] font-medium md:min-h-11 md:flex-row md:justify-start md:gap-3 md:px-3 md:text-sm '
        + (on ? 'bg-accent/18 text-txt' : 'text-muted hover:bg-white/5 hover:text-txt');
      const inner = '<span class="icon text-[20px] md:text-[18px] ' + (on ? 'text-accent-light' : '') + '">' + window.icon(ico) + '</span>'
        + '<span class="max-w-full truncate">' + (key === 'configuracoes' ? '<span class="md:hidden">Ajustes</span><span class="hidden md:inline">' + label + '</span>' : label) + '</span>';
      return href
        ? '<a href="' + href + '" class="' + cls + '"' + (on ? ' aria-current="page"' : '') + '>' + inner + '</a>'
        : '<button type="button" class="' + cls + '" data-soon="' + label + '">' + inner + '</button>';
    }).join('');

    nav.className = 'fixed inset-x-0 bottom-0 z-30 border-t border-line bg-surface pb-[env(safe-area-inset-bottom)] md:inset-y-0 md:right-auto md:flex md:w-60 md:flex-col md:border-t-0 md:border-r md:p-4';
    nav.innerHTML =
      '<a href="hoje.html" class="mb-6 hidden items-center gap-2.5 px-2 font-semibold md:flex"><img src="assets/favicon.svg" alt="" class="size-8 rounded-lg">Meu Web Scraping</a>'
      + '<div class="grid grid-cols-5 gap-1 p-1 md:grid-cols-1 md:p-0">' + items + '</div>'
      + '<div class="mt-auto hidden rounded-lg border border-line p-3 text-xs text-muted md:block">'
      + '<div class="flex justify-between"><span>API no mês</span><span class="tabular-nums text-txt">US$ 0,38</span></div>'
      + '<div class="progress mt-2"><span style="width:8%"></span></div>'
      + '<div class="mt-1.5">limite de US$ 5,00</div></div>';

    nav.querySelectorAll('[data-soon]').forEach((b) => b.addEventListener('click', () => {
      window.toast(b.dataset.soon + ' fica para uma próxima etapa do protótipo.');
    }));
  }

  /* Avisos no rodapé, com ação opcional (ex.: Desfazer). */
  let timer;
  window.toast = function (message, action) {
    let box = document.getElementById('toast');
    if (!box) {
      box = document.createElement('div');
      box.id = 'toast';
      box.setAttribute('role', 'status');
      box.setAttribute('aria-live', 'polite');
      document.body.appendChild(box);
    }
    box.className = 'fixed inset-x-4 bottom-24 z-[60] mx-auto flex w-fit max-w-md items-center gap-3 rounded-lg border border-line-strong bg-raised py-2 pr-2 pl-4 text-sm shadow-2xl md:bottom-6';
    box.innerHTML = '';
    const text = document.createElement('span');
    text.textContent = message;
    text.className = 'py-1.5';
    box.appendChild(text);
    if (action) {
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'btn btn-quiet !text-accent-light';
      btn.textContent = action.label;
      btn.addEventListener('click', () => { action.run(); box.remove(); });
      box.appendChild(btn);
    }
    clearTimeout(timer);
    timer = setTimeout(() => box.remove(), action ? 7000 : 3500);
  };

  window.fmt = {
    usd: (v) => 'US$ ' + v.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }),
    num: (v) => v.toLocaleString('pt-BR'),
    nota: (v) => v.toLocaleString('pt-BR', { minimumFractionDigits: 1 }),
    words: (t) => (t.trim() ? t.trim().split(/\s+/).length : 0),
  };

  document.addEventListener('DOMContentLoaded', buildNav);

  document.addEventListener('alpine:init', () => {
    window.Alpine.directive('icon', (el, { expression }, { evaluateLater, effect }) => {
      const get = evaluateLater(expression);
      el.classList.add('icon');
      el.setAttribute('aria-hidden', 'true');
      effect(() => get((name) => { el.innerHTML = window.icon(name); }));
    });
  });
})();
