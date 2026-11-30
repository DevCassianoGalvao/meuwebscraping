/* Comum a todas as telas: ícones, avisos e chamadas ao servidor. Carregar antes do Alpine. */
(function () {
  const paint = (el, name) => {
    el.classList.add('icon');
    el.setAttribute('aria-hidden', 'true');
    el.innerHTML = window.icon(name);
  };

  document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-icon]').forEach((el) => paint(el, el.dataset.icon));
  });

  document.addEventListener('alpine:init', () => {
    window.Alpine.directive('icon', (el, { expression }, { evaluateLater, effect }) => {
      const get = evaluateLater(expression);
      effect(() => get((name) => paint(el, name)));
    });
  });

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
    box.className = 'fixed inset-x-4 bottom-24 z-[60] mx-auto flex w-fit max-w-md items-center gap-3 rounded-lg border border-line-strong bg-raised py-1.5 pr-2 pl-4 text-sm shadow-2xl md:bottom-6';
    const text = document.createElement('span');
    text.className = 'py-1.5';
    text.textContent = message;
    box.replaceChildren(text);
    if (action) {
      const button = document.createElement('button');
      button.type = 'button';
      button.className = 'btn btn-quiet !text-accent-light';
      button.textContent = action.label;
      button.addEventListener('click', () => { box.remove(); action.run(); });
      box.appendChild(button);
    }
    clearTimeout(timer);
    timer = setTimeout(() => box.remove(), action ? 8000 : 4000);
  };

  /**
   * Chama o servidor com JSON e CSRF. Resolve com o corpo em caso de sucesso;
   * rejeita com um Error que traz .campos (erros por campo) quando houver.
   */
  window.api = async function (path, body) {
    const meta = (name) => document.querySelector('meta[name="' + name + '"]')?.content || '';
    const options = { headers: { Accept: 'application/json' }, credentials: 'same-origin' };
    if (body !== undefined) {
      options.method = 'POST';
      options.headers['Content-Type'] = 'application/json';
      options.headers['X-CSRF-Token'] = meta('csrf-token');
      options.body = JSON.stringify(body);
    }

    let response;
    try {
      response = await fetch(meta('base-path') + path, options);
    } catch (e) {
      throw new Error('Sem conexão com o servidor.');
    }
    if (response.status === 401) {
      location.assign(meta('base-path') + '/login');
    }
    const data = await response.json().catch(() => null);
    if (!response.ok || data === null) {
      const error = new Error(data?.erro || 'O servidor não respondeu como esperado.');
      error.campos = data?.campos || {};
      throw error;
    }
    return data;
  };

  /* Estado inicial enviado pelo servidor num bloco JSON (não executável). */
  window.initialState = () => JSON.parse(document.getElementById('estado')?.textContent || '{}');
})();
