// Congés RAMSA : amélioration progressive. Sans JavaScript, chaque écran
// reste utilisable (formulaires classiques) ; ce script ajoute l'aperçu en
// direct, l'assistant, les info-bulles des graphiques et les menus.
(() => {
  'use strict';

  document.documentElement.classList.add('js');

  const body = document.body;
  const base = body.dataset.base || '';
  const csrf = body.dataset.csrf || '';
  const $ = (selector, root = document) => root.querySelector(selector);
  const $$ = (selector, root = document) => Array.from(root.querySelectorAll(selector));
  const number = (n) => String(Math.round(n * 10) / 10).replace('.', ',');
  const days = (n) => `${number(n)} ${Math.abs(n) >= 2 ? 'jours' : 'jour'}`;

  const el = (tag, className, text) => {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined) node.textContent = text;
    return node;
  };

  const post = async (path, data) => {
    const response = await fetch(base + path, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': csrf },
      body: JSON.stringify(data),
      credentials: 'same-origin',
    });
    const payload = await response.json().catch(() => ({}));
    if (!response.ok) {
      throw new Error(payload.error || (payload.errors || []).join(' ') || 'La requête a échoué.');
    }
    return payload;
  };

  // Menu (petits écrans) ------------------------------------------------
  const rail = $('#rail');
  const menu = $('.menu-toggle');
  if (rail && menu) {
    const setMenu = (open) => {
      rail.classList.toggle('is-open', open);
      document.body.classList.toggle('menu-open', open);
      menu.setAttribute('aria-expanded', String(open));
      if (open) $('.nav-link', rail)?.focus();
    };
    menu.addEventListener('click', () => setMenu(!rail.classList.contains('is-open')));
    $('[data-close-menu]', rail)?.addEventListener('click', () => { setMenu(false); menu.focus(); });
    // Un toucher en dehors du menu (sur le voile) ou la touche Échap le referment.
    document.addEventListener('click', (event) => {
      if (rail.classList.contains('is-open') && !rail.contains(event.target) && !menu.contains(event.target)) setMenu(false);
    });
    document.addEventListener('keydown', (event) => {
      if (event.key === 'Escape' && rail.classList.contains('is-open')) { setMenu(false); menu.focus(); }
    });
  }

  // Notifications --------------------------------------------------------
  const notifButton = $('[data-toggle="notifications"]');
  const notifPanel = $('#notifications');
  if (notifButton && notifPanel) {
    const close = () => { notifPanel.hidden = true; notifButton.setAttribute('aria-expanded', 'false'); };
    notifButton.addEventListener('click', (event) => {
      event.stopPropagation();
      const open = notifPanel.hidden;
      notifPanel.hidden = !open;
      notifButton.setAttribute('aria-expanded', String(open));
    });
    document.addEventListener('click', (event) => { if (!notifPanel.contains(event.target)) close(); });
    document.addEventListener('keydown', (event) => { if (event.key === 'Escape' && !notifPanel.hidden) { close(); notifButton.focus(); } });
    const markRead = $('[data-mark-read]', notifPanel);
    if (markRead) {
      markRead.addEventListener('submit', async (event) => {
        event.preventDefault();
        try {
          await post('/notifications/lues', {});
          $$('.is-unread', notifPanel).forEach((item) => item.classList.remove('is-unread'));
          $('.count-pill', notifButton)?.remove();
          markRead.remove();
        } catch { markRead.submit(); }
      });
    }
  }

  // Confirmations et filtres automatiques --------------------------------
  $$('form[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (event) => {
      if (!window.confirm(form.dataset.confirm)) event.preventDefault();
    });
  });
  $$('form[data-autosubmit] select').forEach((select) => {
    select.addEventListener('change', () => select.form.submit());
  });

  // Comptes de démonstration (page de connexion) -------------------------
  const loginForm = $('[data-login-form]');
  $$('.demo-account').forEach((button) => {
    button.addEventListener('click', () => {
      if (!loginForm) return;
      $('#email', loginForm).value = button.dataset.email;
      $('#mot_de_passe', loginForm).value = button.dataset.password;
      $('button[type="submit"]', loginForm).focus();
    });
  });

  // Formulaire de demande et aperçu --------------------------------------
  const form = $('[data-request-form]');
  if (form) {
    const typeSelect = $('[data-type-select]', form);
    const preview = $('[data-preview-body]');
    const circuit = $('[data-preview-circuit]');
    const motifLabel = $('[data-motif-label]', form);
    let timer = 0;
    let sequence = 0;

    const applyType = () => {
      const type = typeSelect.value;
      $$('[data-show-for]', form.parentElement).forEach((node) => { node.hidden = !node.dataset.showFor.split(' ').includes(type); });
      $$('[data-hide-for]', form).forEach((node) => { node.hidden = node.dataset.hideFor.split(' ').includes(type); });
      if (motifLabel) {
        motifLabel.innerHTML = '';
        motifLabel.append('Motif ', el('span', 'optional', type === 'sans_solde' ? '(obligatoire)' : '(facultatif)'));
      }
    };

    const renderPreview = (data) => {
      preview.replaceChildren();
      const started = $('#debut', form).value !== '';
      if (data.incomplete && !started) {
        preview.append(el('p', 'preview-empty', 'Choisissez les dates : le nombre de jours décomptés, les jours fériés exclus et votre solde après la demande s\'affichent ici.'));
        return;
      }
      if (!data.incomplete) {
        const figure = el('div', 'preview-days');
        figure.append(el('strong', '', String(data.days)), el('span', '', data.unit));
        preview.append(figure, el('p', 'preview-period', data.period.charAt(0).toUpperCase() + data.period.slice(1)));
        const lines = el('ul', 'preview-lines');
        const line = (label, value) => { const li = el('li'); li.append(el('span', '', label), el('span', '', value)); lines.append(li); };
        if (!data.calendarBased) {
          line('Jours calendaires', String(data.calendarDays));
          line('Jours fériés exclus', data.holidays.length === 0 ? 'aucun' : data.holidays.map((h) => `${h.label} (${h.date}${h.confirmed ? '' : ', prévisionnel'})`).join('\n'));
        }
        if (data.available !== null && data.available !== undefined) {
          line('Disponible aujourd\'hui', days(data.available));
          line('Après cette demande', data.after < 0 ? `insuffisant, il manque ${days(-data.after)}` : days(data.after));
        } else {
          line('Solde annuel', 'non concerné');
        }
        preview.append(lines);
      }
      const messages = el('ul', 'preview-messages');
      (data.errors || []).forEach((text) => messages.append(el('li', 'is-error', text)));
      (data.warnings || []).forEach((text) => messages.append(el('li', 'is-warning', text)));
      if (messages.children.length) preview.append(messages);
      if (circuit && Array.isArray(data.circuit) && data.circuit.length) {
        const list = el('ol', 'circuit-list');
        data.circuit.forEach((level) => {
          const li = el('li');
          li.append(el('strong', '', level.label.charAt(0).toUpperCase() + level.label.slice(1)), ' ', el('span', '', level.names.length ? level.names.join(' ou ') : 'poste vacant'));
          list.append(li);
        });
        const title = el('h4', '', 'Circuit de validation');
        circuit.replaceChildren(title, list);
        if (data.skipped && data.skipped.length) circuit.append(el('p', 'field-hint', `Niveau sans titulaire, sauté : ${data.skipped.join(', ')}.`));
      }
    };

    const refresh = () => {
      window.clearTimeout(timer);
      timer = window.setTimeout(async () => {
        const current = ++sequence;
        const data = Object.fromEntries(new FormData(form).entries());
        delete data._csrf;
        try {
          const result = await post('/api/apercu', data);
          if (current === sequence) renderPreview(result);
        } catch (error) {
          if (current === sequence) { preview.replaceChildren(el('p', 'preview-empty', error.message)); }
        }
      }, 220);
    };

    typeSelect.addEventListener('change', () => { applyType(); refresh(); });
    form.addEventListener('input', refresh);
    applyType();
    if ($('#debut', form).value !== '') refresh();

    const section = $('#nouvelle-demande');
    const focusForm = () => { section.scrollIntoView({ behavior: 'smooth', block: 'start' }); window.setTimeout(() => typeSelect.focus({ preventScroll: true }), 350); };
    $$('[data-new-request]').forEach((link) => link.addEventListener('click', (event) => { event.preventDefault(); history.replaceState(null, '', '#nouvelle-demande'); focusForm(); }));
    if (location.hash === '#nouvelle-demande' && section.dataset.open === '1') focusForm();
  }

  // Info-bulles des graphiques -------------------------------------------
  $$('[data-chart]').forEach((box) => {
    const tooltip = $('[data-tooltip]', box);
    if (!tooltip) return;
    const show = (target, x, y) => {
      tooltip.textContent = target.dataset.tip;
      tooltip.hidden = false;
      const boxRect = box.getBoundingClientRect();
      const left = Math.min(Math.max(8, x - boxRect.left + 14), boxRect.width - tooltip.offsetWidth - 8);
      const top = Math.max(0, y - boxRect.top - tooltip.offsetHeight - 12);
      tooltip.style.left = `${left}px`;
      tooltip.style.top = `${top}px`;
    };
    $$('.hit', box).forEach((hit) => {
      hit.addEventListener('pointermove', (event) => show(hit, event.clientX, event.clientY));
      hit.addEventListener('pointerleave', () => { tooltip.hidden = true; });
      hit.addEventListener('focus', () => { const r = hit.getBoundingClientRect(); show(hit, r.left + r.width / 2, r.top + 20); });
      hit.addEventListener('blur', () => { tooltip.hidden = true; });
    });
  });

  // Assistant ------------------------------------------------------------
  const drawer = $('#assistant');
  if (drawer) {
    const log = $('[data-assistant-log]', drawer);
    const askForm = $('[data-assistant-form]', drawer);
    const input = $('input', askForm);
    const toggles = $$('[data-toggle-assistant]');
    let started = false;
    let busy = false;

    const scroll = () => { log.scrollTop = log.scrollHeight; };

    const renderReply = (reply) => {
      const bubble = el('div', 'msg msg-bot');
      reply.paragraphs.forEach((text) => bubble.append(el('p', '', text)));
      if (reply.facts && reply.facts.length) {
        const dl = el('dl', 'msg-facts');
        reply.facts.forEach((fact) => { const row = el('div'); row.append(el('dt', '', fact.label), el('dd', '', fact.value)); dl.append(row); });
        bubble.append(dl);
      }
      if (reply.link) {
        const a = el('a', 'msg-link', reply.link.label);
        a.href = reply.link.href;
        bubble.append(a);
      }
      if (reply.source) bubble.append(el('p', 'msg-source', `Référence : ${reply.source}`));
      if (reply.chips && reply.chips.length) {
        const chips = el('div', 'chips');
        reply.chips.forEach((chip) => {
          const button = el('button', 'chip', chip.label);
          button.type = 'button';
          button.addEventListener('click', () => ask(chip.question || '', chip.intent || '', chip.label));
          chips.append(button);
        });
        bubble.append(chips);
      }
      log.append(bubble);
      scroll();
    };

    const ask = async (question, intent = '', shown = question) => {
      if (busy) return;
      busy = true;
      if (shown) log.append(el('div', 'msg msg-user', shown));
      const typing = el('div', 'msg msg-bot msg-typing');
      typing.setAttribute('aria-label', 'L\'assistant prépare sa réponse');
      typing.append(el('span'), el('span'), el('span'));
      log.append(typing);
      scroll();
      try {
        renderReply(await post('/api/assistant', { question, intent }));
      } catch (error) {
        renderReply({ paragraphs: [error.message], facts: [], chips: [] });
      } finally {
        typing.remove();
        busy = false;
      }
    };

    const open = () => {
      drawer.hidden = false;
      toggles.forEach((t) => t.setAttribute('aria-expanded', 'true'));
      if (!started) { started = true; ask(''); }
      input.focus();
    };
    const close = () => {
      drawer.hidden = true;
      toggles.forEach((t) => t.setAttribute('aria-expanded', 'false'));
      toggles[0]?.focus();
    };

    toggles.forEach((t) => t.addEventListener('click', () => (drawer.hidden ? open() : close())));
    $('[data-close-assistant]', drawer).addEventListener('click', close);
    document.addEventListener('keydown', (event) => { if (event.key === 'Escape' && !drawer.hidden) close(); });
    askForm.addEventListener('submit', (event) => {
      event.preventDefault();
      const question = input.value.trim();
      // Pendant une réponse en cours, la question reste dans le champ au lieu d'être perdue.
      if (!question || busy) return;
      input.value = '';
      ask(question);
    });
    if (location.hash === '#assistant') open();
  }
})();
