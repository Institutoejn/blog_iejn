// Curtidas do post. Sem cookies: guarda no localStorage um código aleatório deste navegador
// e a lista dos posts que ele curtiu. O servidor só recebe o código (e grava o hash dele).
(() => {
  const buttons = [...document.querySelectorAll('[data-like]')];
  if (!buttons.length) return;
  const url = (window.IEJN_BASE_PATH || '') + '/api/curtidas';
  const reduced = matchMedia('(prefers-reduced-motion: reduce)').matches;
  const store = {
    get(key) { try { return localStorage.getItem(key); } catch { return null; } },
    set(key, value) { try { localStorage.setItem(key, value); } catch { /* modo privado: vale só nesta página */ } },
  };
  const token = (() => {
    let value = store.get('iejn_curtidas_id');
    if (!/^[a-f0-9]{32,64}$/.test(value || '')) {
      const bytes = new Uint8Array(16);
      crypto.getRandomValues(bytes);
      value = [...bytes].map(b => b.toString(16).padStart(2, '0')).join('');
      store.set('iejn_curtidas_id', value);
    }
    return value;
  })();
  const likedSet = new Set((() => { try { return JSON.parse(store.get('iejn_curtidas') || '[]'); } catch { return []; } })());
  const saveLiked = () => store.set('iejn_curtidas', JSON.stringify([...likedSet].slice(-500)));
  const format = n => n.toLocaleString('pt-BR');
  const label = n => (n === 1 ? '1 curtida' : `${format(n)} curtidas`);

  const statusFor = button => button.closest('.share-block')?.querySelector('.share-status');
  const say = (button, message) => {
    const status = statusFor(button);
    if (!status) return;
    status.textContent = message;
    clearTimeout(status.likeTimer);
    status.likeTimer = setTimeout(() => { if (status.textContent === message) status.textContent = ''; }, 4000);
  };

  const render = (post, liked, count) => {
    buttons.filter(b => b.dataset.likePost === post).forEach(button => {
      button.setAttribute('aria-pressed', String(liked));
      button.classList.toggle('is-liked', liked);
      button.querySelector('.like-text').textContent = liked ? 'Curtiu' : 'Curtir';
      const counter = button.querySelector('[data-like-count]');
      if (typeof count === 'number') {
        button.dataset.count = String(count);
        counter.textContent = format(count);
        counter.hidden = count === 0;
        button.setAttribute('aria-label', `${liked ? 'Descurtir' : 'Curtir'} esta publicação (${label(count)})`);
      }
    });
  };

  // Animação: o ícone pula e solta pequenas cópias dele mesmo ao redor.
  const burst = button => {
    if (reduced) return;
    const wrap = button.querySelector('.like-icon-wrap');
    wrap.classList.remove('is-popping');
    void wrap.offsetWidth;
    wrap.classList.add('is-popping');
    const svg = wrap.querySelector('.like-icon--bold') || wrap.querySelector('svg');
    const pieces = 8;
    for (let i = 0; i < pieces; i += 1) {
      const angle = (Math.PI * 2 * i) / pieces + (Math.random() - 0.5) * 0.5;
      const distance = 26 + Math.random() * 14;
      const piece = document.createElement('span');
      piece.className = 'like-particle';
      piece.setAttribute('aria-hidden', 'true');
      piece.style.setProperty('--dx', `${Math.cos(angle) * distance}px`);
      piece.style.setProperty('--dy', `${Math.sin(angle) * distance}px`);
      piece.style.setProperty('--rot', `${(Math.random() - 0.5) * 120}deg`);
      piece.style.setProperty('--size', `${10 + Math.random() * 7}px`);
      piece.style.animationDelay = `${Math.random() * 60}ms`;
      piece.append(svg.cloneNode(true));
      piece.addEventListener('animationend', () => piece.remove(), { once: true });
      wrap.append(piece);
    }
    const ring = document.createElement('span');
    ring.className = 'like-ring';
    ring.setAttribute('aria-hidden', 'true');
    ring.addEventListener('animationend', () => ring.remove(), { once: true });
    wrap.append(ring);
  };

  const pending = new Set();
  buttons.forEach(button => {
    const post = button.dataset.likePost;
    if (likedSet.has(post)) render(post, true, Number(button.querySelector('[data-like-count]').textContent.replace(/\D/g, '')) || 0);
    button.addEventListener('click', async () => {
      if (pending.has(post)) return;
      const wasLiked = button.getAttribute('aria-pressed') === 'true';
      const liked = !wasLiked;
      const before = Number(button.dataset.count ?? button.querySelector('[data-like-count]').textContent.replace(/\D/g, '')) || 0;
      render(post, liked, Math.max(0, before + (liked ? 1 : -1)));
      if (liked) burst(button);
      if (button.hasAttribute('data-like-preview')) { say(button, 'Prévia: a curtida não é gravada.'); return; }
      pending.add(post);
      try {
        const data = new FormData();
        data.append('post', post);
        data.append('token', token);
        data.append('acao', liked ? 'curtir' : 'descurtir');
        const response = await fetch(url, { method: 'POST', body: data, credentials: 'same-origin', headers: { Accept: 'application/json' } });
        const result = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(result.error || 'Não foi possível registrar a curtida agora.');
        if (result.liked) likedSet.add(post); else likedSet.delete(post);
        saveLiked();
        render(post, result.liked, result.count);
        say(button, result.liked ? 'Valeu pela curtida!' : 'Curtida removida.');
      } catch (error) {
        render(post, wasLiked, before);
        say(button, error instanceof Error ? error.message : 'Não foi possível registrar a curtida agora.');
      } finally {
        pending.delete(post);
      }
    });
  });
})();
