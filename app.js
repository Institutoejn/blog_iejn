(() => {
  const toggle = document.querySelector('.menu-toggle');
  const nav = document.querySelector('#navigation');
  toggle?.addEventListener('click', () => {
    const open = toggle.getAttribute('aria-expanded') !== 'true';
    toggle.setAttribute('aria-expanded', String(open));
    toggle.setAttribute('aria-label', open ? 'Fechar menu' : 'Abrir menu');
    nav.classList.toggle('open', open);
  });
  document.addEventListener('keydown', event => {
    if (event.key !== 'Escape') return;
    document.querySelectorAll('details[open]').forEach(el => el.removeAttribute('open'));
    if (nav.classList.contains('open')) { nav.classList.remove('open'); toggle.setAttribute('aria-expanded', 'false'); toggle.setAttribute('aria-label', 'Abrir menu'); toggle.focus(); }
  });
  document.addEventListener('click', event => {
    document.querySelectorAll('.dropdown[open]').forEach(el => { if (!el.contains(event.target)) el.removeAttribute('open'); });
  });
  document.querySelectorAll('.dropdown').forEach(menu => {
    menu.addEventListener('mouseenter', () => { if (matchMedia('(hover: hover) and (min-width: 861px)').matches) menu.open = true; });
    menu.addEventListener('mouseleave', () => { if (!menu.contains(document.activeElement)) menu.open = false; });
  });
  const reduced = matchMedia('(prefers-reduced-motion: reduce)').matches;
  const canObserve = 'IntersectionObserver' in window;
  const reveal = canObserve && !reduced ? new IntersectionObserver(entries => {
    entries.forEach(entry => { if (entry.isIntersecting) { entry.target.classList.add('visible'); reveal.unobserve(entry.target); } });
  }, { threshold: 0.08 }) : null;
  const animate = cards => cards.forEach((card, i) => {
    if (!reveal) return;
    card.style.setProperty('--delay', `${(i % 3) * 85}ms`);
    card.classList.add('reveal'); reveal.observe(card);
  });
  animate([...document.querySelectorAll('.card.loaded')]);

  document.querySelectorAll('.copy-link').forEach(button => {
    button.addEventListener('click', async () => {
      const status = document.getElementById(button.getAttribute('aria-describedby'));
      const url = button.dataset.shareUrl;
      try {
        if (!navigator.clipboard?.writeText) throw new Error('clipboard_unavailable');
        await navigator.clipboard.writeText(url);
        status.textContent = 'Link copiado!';
        button.querySelector('span').textContent = 'Copiado';
      } catch {
        status.textContent = 'Selecione e copie o endereço: ';
        const input = document.createElement('input');
        input.type = 'text'; input.readOnly = true; input.value = url;
        input.setAttribute('aria-label', 'Link da publicação para copiar');
        status.append(input); input.focus(); input.select();
      }
    });
  });
  const progress = document.querySelector('.reading-progress span');
  const articleBody = document.querySelector('.article-body');
  if (progress && articleBody) {
    let scheduled = false;
    const update = () => {
      scheduled = false;
      const rect = articleBody.getBoundingClientRect();
      const start = scrollY + rect.top - innerHeight * .2;
      const length = Math.max(1, rect.height - innerHeight * .6);
      progress.style.transform = `scaleX(${Math.max(0, Math.min(1, (scrollY - start) / length))})`;
    };
    const schedule = () => { if (!scheduled) { scheduled = true; requestAnimationFrame(update); } };
    addEventListener('scroll', schedule, { passive: true });
    addEventListener('resize', schedule); update();
  }

  const feed = document.querySelector('.feed');
  if (!feed) return;
  const cards = [...feed.querySelectorAll('.card')];
  const sections = [...feed.querySelectorAll('.post-section')];
  const form = document.querySelector('.blog-search');
  const query = document.querySelector('#blog-query');
  const dateFrom = document.querySelector('#date-from');
  const dateTo = document.querySelector('#date-to');
  const dateError = document.querySelector('#date-filter-error');
  const selectedInput = document.querySelector('#active-category');
  const filters = [...document.querySelectorAll('[data-filter]')];
  const reset = document.querySelector('#reset-filters');
  const empty = document.querySelector('#empty-results');
  const summary = document.querySelector('#search-summary');
  const tail = document.querySelector('.feed-tail');
  const button = document.querySelector('#load-more');
  const trigger = document.querySelector('#load-trigger');
  const status = document.querySelector('#feed-status');
  const count = document.querySelector('#post-count');
  const normalize = text => text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/\s+/g, ' ').trim();
  let category = feed.dataset.selectedCategory || '';
  let results = cards.filter(card => !card.hidden);
  let displayed = Math.min(3, results.length);
  let loading = false;
  let observer;
  let debounce;
  const updateDatePlaceholders = () => {
    [dateFrom, dateTo].forEach(input => {
      input.closest('.date-control').dataset.empty = String(!input.value);
    });
  };
  const range = () => {
    const start = dateFrom.value, end = dateTo.value;
    const error = start && end && start > end ? 'A data final deve ser igual ou posterior à inicial.' : '';
    return { start, end, error };
  };
  const inRange = card => {
    const { start, end, error } = range();
    return !error && (!start || card.dataset.date >= start) && (!end || card.dataset.date <= end);
  };
  const paramsFor = id => {
    const params = new URLSearchParams();
    if (query.value.trim()) params.set('q', query.value.trim());
    if (id) params.set('categoria', id);
    if (dateFrom.value) params.set('de', dateFrom.value);
    if (dateTo.value) params.set('ate', dateTo.value);
    return params;
  };
  const reorderSections = () => {
    const latest = section => Math.max(-Infinity, ...[...section.querySelectorAll('.card')].filter(card => !card.hidden).map(card => Number(card.dataset.published)));
    sections.sort((a, b) => {
      const at = latest(a), bt = latest(b);
      return at === bt ? Number(a.dataset.sectionOrder) - Number(b.dataset.sectionOrder) : bt > at ? 1 : -1;
    });
    sections.forEach(section => feed.insertBefore(section, empty));
  };
  const updateSections = () => sections.forEach(section => {
    const group = [...section.querySelectorAll('.card')];
    const matched = group.filter(card => !card.hidden);
    section.hidden = matched.length === 0;
    section.classList.toggle('section-visible', matched.some(card => card.classList.contains('loaded')));
    section.querySelector('[data-section-count]').textContent = `${matched.length} ${matched.length === 1 ? 'publicação' : 'publicações'}`;
  });
  const updateProgress = () => {
    tail.hidden = results.length === 0;
    count.textContent = `${String(displayed).padStart(2, '0')} / ${String(results.length).padStart(2, '0')}`;
    const end = displayed >= results.length;
    button.hidden = end;
    status.textContent = end && results.length > 3 ? 'Você chegou ao fim das publicações desta seleção.' : '';
  };
  const append = manual => {
    if (loading || displayed >= results.length) return;
    loading = true; observer?.unobserve(trigger);
    const next = results.slice(displayed, displayed + 3);
    next.forEach(card => card.classList.add('loaded'));
    displayed += next.length; updateSections(); animate(next); updateProgress();
    if (manual) {
      next[0]?.querySelector('h3 a')?.focus({ preventScroll: true });
      if (displayed < results.length) status.textContent = `${next.length} publicações exibidas.`;
    }
    requestAnimationFrame(() => { loading = false; if (displayed < results.length) observer?.observe(trigger); });
  };
  if (canObserve) observer = new IntersectionObserver(entries => {
    if (entries.some(entry => entry.isIntersecting)) append(false);
  }, { rootMargin: '0px 0px 40px 0px', threshold: 0.1 });
  const syncFilters = () => {
    const term = normalize(query.value);
    filters.forEach(filter => {
      const id = filter.dataset.filter;
      const n = cards.filter(card => (!id || card.dataset.category === id) && card.dataset.search.includes(term) && inRange(card)).length;
      filter.querySelector('[data-filter-count]').textContent = n;
      const active = category === id;
      filter.classList.toggle('active', active);
      if (active) filter.setAttribute('aria-current', 'true'); else filter.removeAttribute('aria-current');
      const params = paramsFor(id);
      filter.href = '/blog/' + (params.size ? '?' + params.toString() : '');
    });
  };
  const applyFilters = (changeURL = true) => {
    clearTimeout(debounce); observer?.unobserve(trigger); loading = false;
    const term = normalize(query.value);
    updateDatePlaceholders();
    const selectedRange = range();
    dateFrom.max = selectedRange.end; dateTo.min = selectedRange.start;
    dateTo.setCustomValidity(selectedRange.error);
    dateError.textContent = selectedRange.error; dateError.hidden = !selectedRange.error;
    if (selectedRange.error) dateTo.setAttribute('aria-invalid', 'true'); else dateTo.removeAttribute('aria-invalid');
    cards.forEach(card => {
      reveal?.unobserve(card); card.classList.remove('loaded', 'reveal', 'visible');
      card.hidden = !((!category || card.dataset.category === category) && card.dataset.search.includes(term) && inRange(card));
    });
    reorderSections();
    results = sections.flatMap(section => [...section.querySelectorAll('.card')]).filter(card => !card.hidden); displayed = Math.min(3, results.length);
    const first = results.slice(0, displayed); first.forEach(card => card.classList.add('loaded'));
    selectedInput.value = category; updateSections(); animate(first); updateProgress(); syncFilters();
    empty.hidden = results.length !== 0; reset.hidden = !term && !category && !dateFrom.value && !dateTo.value;
    const filtered = term || category || dateFrom.value || dateTo.value;
    summary.textContent = `${results.length} ${results.length === 1 ? 'publicação' : 'publicações'}${filtered ? (results.length === 1 ? ' encontrada' : ' encontradas') : ' para explorar'}`;
    if (changeURL) {
      const params = paramsFor(category);
      history.replaceState(null, '', '/blog/' + (params.size ? '?' + params.toString() : ''));
    }
    if (displayed < results.length) observer?.observe(trigger);
  };
  query.addEventListener('input', () => { clearTimeout(debounce); debounce = setTimeout(() => applyFilters(), 160); });
  [dateFrom, dateTo].forEach(input => {
    input.addEventListener('input', () => { updateDatePlaceholders(); clearTimeout(debounce); debounce = setTimeout(() => applyFilters(), 160); });
    input.addEventListener('change', () => applyFilters());
  });
  form.addEventListener('submit', event => { event.preventDefault(); applyFilters(); });
  filters.forEach(filter => filter.addEventListener('click', event => {
    if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    event.preventDefault(); category = filter.dataset.filter; applyFilters();
  }));
  document.querySelectorAll('.clear-filters').forEach(link => link.addEventListener('click', event => {
    if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    event.preventDefault(); query.value = ''; dateFrom.value = ''; dateTo.value = ''; category = ''; applyFilters(); query.focus();
  }));
  button.addEventListener('click', () => append(true));
  updateDatePlaceholders();
  updateSections(); updateProgress();
  if (displayed < results.length) observer?.observe(trigger);
})();
