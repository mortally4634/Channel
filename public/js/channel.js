/* Channel's browser features. Every page also works without this file. */
(() => {
  'use strict';

  const $ = (selector, root = document) => root.querySelector(selector);
  const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];
  const el = (tag, props = {}, ...children) => {
    const node = Object.assign(document.createElement(tag), props);
    node.append(...children);
    return node;
  };

  // Storage falls back to memory when the browser blocks it.
  const memory = new Map();
  const store = {
    get(key, fallback) {
      try {
        const raw = localStorage.getItem('channel.' + key);
        return raw === null ? (memory.has(key) ? memory.get(key) : fallback) : JSON.parse(raw);
      } catch (e) {
        return memory.has(key) ? memory.get(key) : fallback;
      }
    },
    set(key, value) {
      memory.set(key, value);
      try { localStorage.setItem('channel.' + key, JSON.stringify(value)); } catch (e) { /* memory only */ }
    },
  };

  // Translations arrive with the page; English is used when there are none.
  const strings = JSON.parse(document.getElementById('strings')?.textContent || '{}');
  const t = (english, values = {}) => (strings[english] || english).replace(/\{(\w+)\}/g, (all, key) => values[key] ?? all);

  const { base, board } = document.body.dataset;
  const thread = Number(document.body.dataset.thread);
  const OPTIONS = {
    quickReply: [t('Quick reply'), t('Clicking a post number opens a floating reply box.'), true],
    preview: [t('Quote previews'), t('Hovering a >>link shows that post.'), true],
    backlinks: [t('Backlinks'), t('Each post lists the replies that quote it.'), true],
    localTime: [t('Local time'), t('Show dates in your time zone.'), true],
    hiding: [t('Hide buttons'), t('Let the post menu hide threads and posts.'), true],
    watcher: [t('Thread watcher'), t('Keep a list of threads and see new replies.'), true],
    hoverZoom: [t('Image hover'), t('Hovering a thumbnail shows the full image.'), false],
    autoUpdate: [t('Auto-update threads'), t('Check for new replies without pressing Update.'), false],
    shortcuts: [t('Keyboard shortcuts'), t('Press ? to see them.'), true],
  };
  const on = (name) => store.get('settings', {})[name] ?? OPTIONS[name][2];
  const mine = () => store.get('mine.' + board, []);

  /* ---------- Post links ---------- */

  const linkTarget = (a) => {
    const match = (a.getAttribute('href') || '').match(/([a-z0-9]+)\/thread\/(\d+)#p(\d+)$/);
    return match ? { board: match[1], thread: Number(match[2]), no: Number(match[3]) } : null;
  };

  const pageCache = new Map();
  async function fetchDocument(url, fresh) {
    if (!fresh && pageCache.has(url) && Date.now() - pageCache.get(url).at < 30000) return pageCache.get(url).doc;
    const response = await fetch(url, { credentials: 'same-origin', cache: 'no-cache' });
    if (!response.ok) throw Object.assign(new Error('Request failed'), { status: response.status });
    const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
    pageCache.set(url, { doc, at: Date.now() });
    return doc;
  }

  /* ---------- Decorating posts ---------- */

  function decorate(container) {
    const post = $('.post', container);
    if (!post || post.dataset.ready) return;
    post.dataset.ready = '1';
    const no = Number(post.id.slice(1));
    const opening = post.classList.contains('op');
    const home = container.closest('.thread');
    const threadNo = home ? Number(home.id.slice(1)) : thread;

    if (on('localTime')) {
      const date = $('.dateTime', post);
      if (date) {
        const time = new Date(date.dataset.utc * 1000);
        const pad = (n) => String(n).padStart(2, '0');
        const day = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'][time.getDay()];
        date.textContent = `${pad(time.getMonth() + 1)}/${pad(time.getDate())}/${pad(time.getFullYear() % 100)}(${day})${pad(time.getHours())}:${pad(time.getMinutes())}:${pad(time.getSeconds())}`;
        date.addEventListener('mouseenter', () => { date.title = ago(date.dataset.utc); });
      }
    }

    if (mine().includes(no)) $('.nameBlock', post)?.append(' ' + t('(You)'));
    $$('.postMessage .quotelink', post).forEach((a) => {
      const target = linkTarget(a);
      if (!target || target.board !== board) return;
      if (target.no === target.thread) a.append(' ' + t('(OP)'));
      if (mine().includes(target.no)) a.append(' ' + t('(You)'));
    });

    // The menu behind the arrow beside each post.
    const info = $('.postInfo', post);
    if (!board || !info || !container.closest('#delform')) return;
    const hide = hiding(container, opening, no, threadNo);
    const button = el('button', { type: 'button', className: 'menuButton', textContent: '▶', title: t('Post menu') });
    button.setAttribute('aria-expanded', 'false');
    button.addEventListener('click', () => {
      const open = button.getAttribute('aria-expanded') === 'true';
      closeMenu();
      if (open) return;
      const items = [el('a', { href: `${base}report/${board}/${no}`, textContent: t('Report post') })];
      const add = (label, action) => {
        const item = el('button', { type: 'button', textContent: label });
        item.addEventListener('click', () => { closeMenu(); action(); });
        items.push(item);
      };
      if (hide) add(hide.label(), hide.toggle);
      if (mine().includes(no)) add(t('Delete my post'), () => deleteOwn(container, no, opening));
      if (opening && on('watcher')) add(watched()[`${board}/${threadNo}`] ? t('Unwatch thread') : t('Watch thread'), () => toggleWatch(threadNo, container));
      const menu = el('div', { className: 'postMenu' }, ...items);
      const at = button.getBoundingClientRect();
      document.body.append(menu);
      menu.style.left = Math.min(at.left, innerWidth - menu.offsetWidth - 4) + scrollX + 'px';
      menu.style.top = at.bottom + scrollY + 'px';
      button.setAttribute('aria-expanded', 'true');
    });
    info.append(button);
  }

  /** Deletes one of the visitor's own posts using the password kept for them. */
  async function deleteOwn(container, no, opening) {
    if (!confirm(t('This cannot be undone. Continue?'))) return;
    const cookie = document.cookie.match(/(?:^|; )channel_password=([^;]*)/);
    const password = $('#postForm [name=password]')?.value || (cookie ? decodeURIComponent(cookie[1]) : '');
    const body = new URLSearchParams({ board, password, action: 'delete' });
    body.append('ids[]', no);
    try {
      const response = await fetch(base + 'delete', { method: 'POST', body, headers: { Accept: 'application/json' }, credentials: 'same-origin' });
      const result = await response.json();
      if (!response.ok) throw new Error(result.error);
      if (opening && thread) location.href = `${base}${board}/`;
      else (opening ? container.parentElement : container).remove();
    } catch (e) {
      alert(e.message || t('Posting failed.'));
    }
  }

  function closeMenu() {
    $('.postMenu')?.remove();
    $$('.menuButton[aria-expanded="true"]').forEach((b) => b.setAttribute('aria-expanded', 'false'));
  }

  function ago(utc) {
    const seconds = Math.max(0, Math.floor(Date.now() / 1000 - utc));
    if (seconds >= 86400) { const n = Math.floor(seconds / 86400); return n === 1 ? t('1 day ago') : t('{n} days ago', { n }); }
    if (seconds >= 3600) { const n = Math.floor(seconds / 3600); return n === 1 ? t('1 hour ago') : t('{n} hours ago', { n }); }
    if (seconds >= 60) { const n = Math.floor(seconds / 60); return n === 1 ? t('1 minute ago') : t('{n} minutes ago', { n }); }
    return t('just now');
  }

  function backlinks() {
    if (!on('backlinks')) return;
    $$('#delform .post').forEach((post) => {
      const from = Number(post.id.slice(1));
      $$('.postMessage .quotelink', post).forEach((a) => {
        const target = linkTarget(a);
        if (!target || target.board !== board) return;
        const quoted = $('#delform #p' + target.no);
        if (!quoted || $(`.backlinks a[data-from="${from}"]`, quoted)) return;
        let list = $('.backlinks', quoted);
        if (!list) {
          list = el('span', { className: 'backlinks' });
          $('.postInfo', quoted).append(list);
        }
        const href = thread ? `${base}${board}/thread/${thread}#p${from}` : $('.postNum a', post).getAttribute('href');
        const link = el('a', { className: 'quotelink', href, textContent: '>>' + from });
        link.dataset.from = from;
        list.append(link);
      });
    });
  }

  /* ---------- Maths ---------- */

  function typeset(node, formula, block) {
    node.dataset.typeset = '1';
    // trust: false blocks links and raw HTML; the size and expansion limits stop huge output.
    window.katex.render(formula, node, { displayMode: block, throwOnError: false, trust: false, maxSize: 20, maxExpand: 200, strict: 'ignore' });
  }

  function renderMath(root = document) {
    if (!window.katex) return;
    $$('.math:not([data-typeset])', root).forEach((node) => typeset(node, node.textContent, node.classList.contains('mathBlock')));
  }

  /** Shows the formulas in a comment while it is being written. */
  function previewMath(box, comment) {
    box.replaceChildren();
    if (!window.katex) return;
    for (const match of [...comment.matchAll(/\[(math|eqn)\]([\s\S]*?)\[\/\1\]/g)].slice(0, 20)) {
      const node = el('div');
      typeset(node, match[2], match[1] === 'eqn');
      box.append(node);
    }
  }

  const refresh = () => { $$('#delform .postContainer').forEach(decorate); backlinks(); renderMath(); };

  /* ---------- Hiding ---------- */

  /** Hides replies anywhere, and whole threads on board pages. Returns null where neither applies. */
  function hiding(container, opening, no, threadNo) {
    if (!on('hiding') || (opening && thread)) return null;
    const target = opening ? container.parentElement : container;
    const key = `hidden.${opening ? 'threads' : 'posts'}.${board}`;
    const id = opening ? threadNo : no;
    const className = opening ? 'threadHidden' : 'replyHidden';
    const hidden = () => store.get(key, []).includes(id);
    if (hidden()) target.classList.add(className);
    return {
      hidden,
      label() {
        if (opening) return hidden() ? t('Show thread') : t('Hide thread');
        return hidden() ? t('Show post') : t('Hide post');
      },
      toggle() {
        const list = new Set(store.get(key, []));
        list.has(id) ? list.delete(id) : list.add(id);
        store.set(key, [...list].slice(-1000));
        target.classList.toggle(className, list.has(id));
      },
    };
  }

  /* ---------- Quote previews and image hover ---------- */

  let previewFor = null;
  async function showPreview(a) {
    const target = linkTarget(a);
    if (!target) return;
    previewFor = a;
    let source = target.board === board ? $('#delform #p' + target.no) : null;
    if (!source) {
      try {
        const doc = await fetchDocument(a.href.split('#')[0]);
        source = doc.getElementById('p' + target.no);
      } catch (e) { return; }
    }
    if (!source || previewFor !== a) return;
    hidePreview();
    previewFor = a;
    const copy = source.cloneNode(true);
    copy.removeAttribute('id');
    const box = el('div', { id: 'postPreview' }, copy);
    renderMath(copy);
    document.body.append(box);
    const at = a.getBoundingClientRect();
    const left = Math.max(4, Math.min(at.right + 8, innerWidth - box.offsetWidth - 8));
    const below = left < at.right;
    const top = below ? at.bottom + 4 : Math.max(4, Math.min(at.top - box.offsetHeight / 2, innerHeight - box.offsetHeight - 4));
    box.style.left = left + scrollX + 'px';
    box.style.top = top + scrollY + 'px';
  }
  function hidePreview() {
    previewFor = null;
    $('#postPreview')?.remove();
  }

  document.addEventListener('mouseover', (event) => {
    const quote = event.target.closest('a.quotelink');
    if (quote && on('preview')) showPreview(quote);
    const thumb = event.target.closest('.fileThumb:not(.expanded)');
    if (thumb && on('hoverZoom') && !/\.(webm|mp4)$/.test(thumb.href) && !$('#imageHover')) {
      document.body.append(el('img', { id: 'imageHover', src: thumb.href, alt: '' }));
    }
  });
  document.addEventListener('mouseout', (event) => {
    if (event.target.closest('a.quotelink')) hidePreview();
    if (event.target.closest('.fileThumb')) $('#imageHover')?.remove();
  });

  /* ---------- Image expanding ---------- */

  function setExpanded(link, expanded) {
    if (link.classList.contains('expanded') === expanded) return;
    const img = $('img', link);
    link.classList.toggle('expanded', expanded);
    $('#imageHover')?.remove();
    if (/\.(webm|mp4)$/.test(link.href)) {
      if (expanded) {
        const video = el('video', { src: link.href, controls: true, autoplay: true, loop: true });
        const close = el('button', { type: 'button', textContent: t('Close video') });
        close.addEventListener('click', (e) => { e.preventDefault(); setExpanded(link, false); });
        img.hidden = true;
        link.append(video, close);
      } else {
        $$('video, button', link).forEach((node) => node.remove());
        img.hidden = false;
      }
      return;
    }
    if (expanded) {
      img.dataset.thumb = JSON.stringify([img.getAttribute('src'), img.getAttribute('width'), img.getAttribute('height')]);
      img.src = link.href;
      img.width = link.dataset.w;
      img.height = link.dataset.h;
    } else {
      const [src, width, height] = JSON.parse(img.dataset.thumb);
      img.src = src;
      img.width = width;
      img.height = height;
    }
  }

  /* ---------- Posting ---------- */

  // Third-party verification widgets all offer render(element, { sitekey }) and reset(id).
  const widgets = new WeakMap();
  function renderCaptcha(box, tries = 0) {
    const api = window[box.dataset.object];
    if (typeof api?.render !== 'function') {
      if (tries < 100) setTimeout(() => renderCaptcha(box, tries + 1), 200);
      return;
    }
    if (!widgets.has(box) && box.isConnected) widgets.set(box, api.render(box, { sitekey: box.dataset.sitekey }));
  }

  function newCaptcha(scope = document) {
    $$('img.captcha', scope).forEach((img) => { img.src = base + (base.includes('?') ? 'captcha&r=' : 'captcha?r=') + Date.now(); });
    $$('.captchaWidget', scope).forEach((box) => { if (widgets.has(box)) window[box.dataset.object].reset(widgets.get(box)); });
  }

  function setUpForm(form) {
    const comment = form.elements.comment;
    const file = form.elements.file;
    const error = $('.formError', form);
    const counter = $('.counter', form);
    const preview = $('.preview', form);
    const max = Number($('#postForm').dataset.max);
    const draftKey = `draft.${board}.${thread}`;
    const formulas = $('.mathPreview', form);
    const count = () => {
      counter.textContent = `${[...comment.value].length} / ${max}`;
      if (formulas) previewMath(formulas, comment.value);
    };

    // The tripcode password after # is never written to storage.
    const remembered = store.get('name', '');
    if (form.elements.name && !form.elements.name.value) form.elements.name.value = remembered;
    const draft = store.get(draftKey, {});
    if (!comment.value) comment.value = draft.comment || '';
    if (form.elements.subject && !form.elements.subject.value) form.elements.subject.value = draft.subject || '';
    count();
    form.addEventListener('input', () => {
      count();
      store.set(draftKey, { comment: comment.value, subject: form.elements.subject?.value || '' });
    });

    const showFile = () => {
      preview.replaceChildren();
      const chosen = file.files[0];
      if (!chosen) return;
      const url = URL.createObjectURL(chosen);
      preview.append(el(chosen.type.startsWith('video/') ? 'video' : 'img', { src: url, alt: t('Chosen file') }));
    };
    file.addEventListener('change', showFile);
    const attach = (list) => {
      if (!list.length) return false;
      const transfer = new DataTransfer();
      transfer.items.add(list[0]);
      file.files = transfer.files;
      showFile();
      return true;
    };
    $('[data-draw]', form)?.addEventListener('click', () => {
      const current = file.files[0];
      window.ChannelDraw?.open({
        t,
        source: current?.type.startsWith('image/') ? current : null,
        width: Number($('[data-oekaki-width]', form)?.value),
        height: Number($('[data-oekaki-height]', form)?.value),
        done: (blob) => attach([new File([blob], 'oekaki.png', { type: 'image/png' })]),
      });
    });
    // Clear removes an attached Oekaki, and leaves any other chosen file alone.
    $('[data-draw-clear]', form)?.addEventListener('click', () => {
      if (file.files[0]?.name !== 'oekaki.png') return;
      file.value = '';
      showFile();
    });
    form.addEventListener('dragover', (e) => { e.preventDefault(); form.classList.add('dragging'); });
    form.addEventListener('dragleave', () => form.classList.remove('dragging'));
    form.addEventListener('drop', (e) => { e.preventDefault(); form.classList.remove('dragging'); attach(e.dataTransfer.files); });
    form.addEventListener('paste', (e) => { if (attach(e.clipboardData.files)) e.preventDefault(); });

    let sending = false;
    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      if (sending) return;
      sending = true;
      error.textContent = '';
      const buttons = $$('button', form);
      buttons.forEach((b) => { b.disabled = true; });
      try {
        const response = await fetch(form.getAttribute('action'), { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        const result = await response.json().catch(() => ({ error: t('The server sent an unreadable reply.') }));
        if (result.banned) { location.href = base + 'banned'; return; }
        if (!response.ok) throw new Error(result.error || t('Posting failed.'));
        store.set('mine.' + board, [...mine(), result.no].slice(-2000));
        if (form.elements.name) store.set('name', form.elements.name.value.split('#')[0]);
        store.set(draftKey, {});
        if (thread) {
          comment.value = '';
          file.value = '';
          preview.replaceChildren();
          count();
          $('#quickReply')?.remove();
          await update(true);
          location.hash = 'p' + result.no;
        } else {
          location.href = `${base}${board}/thread/${result.thread}#p${result.no}`;
        }
      } catch (e) {
        error.textContent = e.message === 'Failed to fetch' ? t('Could not reach the server. Your comment is still here.') : e.message;
      } finally {
        sending = false;
        buttons.forEach((b) => { b.disabled = false; });
        if (form.elements.captcha) form.elements.captcha.value = '';
        newCaptcha(form);
      }
    });
  }

  function insertQuote(form, no) {
    const comment = form.elements.comment;
    const at = comment.selectionStart ?? comment.value.length;
    const selected = String(getSelection()).trim();
    let text = `>>${no}\n`;
    if (selected) text += selected.split('\n').map((line) => '>' + line).join('\n') + '\n';
    comment.value = comment.value.slice(0, at) + text + comment.value.slice(comment.selectionEnd ?? at);
    comment.dispatchEvent(new Event('input', { bubbles: true }));
    comment.focus({ preventScroll: true });
    comment.selectionStart = comment.selectionEnd = at + text.length;
  }

  function reply(no) {
    const main = $('#postForm');
    if (!main) return;
    if (!on('quickReply')) {
      main.classList.add('open');
      if (no) insertQuote(main, no);
      main.scrollIntoView({ block: 'nearest' });
      return;
    }
    let panel = $('#quickReply');
    if (!panel) {
      const form = main.cloneNode(true);
      form.removeAttribute('id');
      form.className = 'postForm open panelBody';
      $('.formRules', form)?.remove();
      form.elements.comment.value = '';
      $$('th', form).forEach((th) => th.remove());
      const hints = { name: t('Name'), subject: t('Subject'), comment: t('Comment'), captcha: t('Type the code') };
      // Quick reply has no labels, so the Email hint has to name the field too.
      if (form.elements.options) form.elements.options.placeholder = `${t('Email')} ${t('[don\'t put your personal email in here.]')}`;
      for (const [field, hint] of Object.entries(hints)) if (form.elements[field]) form.elements[field].placeholder ||= hint;
      $$('.captchaWidget', form).forEach((box) => box.replaceChildren());
      panel = makePanel('quickReply', t('Reply to thread No.{n}', { n: thread }), form);
      setUpForm(form);
      $$('.captchaWidget', form).forEach(renderCaptcha);
      newCaptcha(form);
    }
    const form = $('form', panel);
    if (no) insertQuote(form, no);
    else form.elements.comment.focus();
  }

  /* ---------- Panels ---------- */

  function makePanel(id, title, body) {
    $('#' + id)?.remove();
    const close = el('button', { type: 'button', textContent: '✕', title: t('Close') });
    const head = el('div', { className: 'panelHead' }, el('span', { textContent: title }), close);
    const panel = el('div', { id, className: 'panel' }, head, body);
    close.addEventListener('click', () => panel.remove());
    head.addEventListener('pointerdown', (down) => {
      if (down.target === close) return;
      const box = panel.getBoundingClientRect();
      const move = (e) => {
        panel.style.transform = 'none';
        panel.style.right = 'auto';
        panel.style.left = Math.max(0, Math.min(innerWidth - box.width, box.left + e.clientX - down.clientX)) + 'px';
        panel.style.top = Math.max(0, Math.min(innerHeight - 30, box.top + e.clientY - down.clientY)) + 'px';
      };
      head.setPointerCapture(down.pointerId);
      head.addEventListener('pointermove', move);
      head.addEventListener('pointerup', () => head.removeEventListener('pointermove', move), { once: true });
    });
    document.body.append(panel);
    return panel;
  }

  function openSettings() {
    const body = el('div', { className: 'panelBody' });
    for (const [key, [label, description]] of Object.entries(OPTIONS)) {
      const box = el('input', { type: 'checkbox', checked: on(key) });
      box.addEventListener('change', () => store.set('settings', { ...store.get('settings', {}), [key]: box.checked }));
      body.append(el('label', {}, box, ' ' + label, el('small', { textContent: description })));
    }
    const apply = el('button', { type: 'button', textContent: t('Save and reload') });
    apply.addEventListener('click', () => location.reload());
    body.append(apply);
    makePanel('settings', t('Settings'), body);
  }

  function openHelp() {
    const keys = [['Q', t('Quick reply')], ['R', t('Update thread')], ['E', t('Expand or shrink all images')], ['B', t('Go to board')], ['C', t('Go to catalog')], ['Esc', t('Close panels')], ['?', t('This list')]];
    const body = el('div', { className: 'panelBody' }, ...keys.map(([key, text]) => el('div', {}, el('kbd', { textContent: key }), ' ' + text)));
    makePanel('help', t('Keyboard shortcuts'), body);
  }

  /* ---------- Thread watcher ---------- */

  const watched = () => store.get('watched', {});

  function toggleWatch(no, container) {
    const list = watched();
    const key = `${board}/${no}`;
    if (list[key]) delete list[key];
    else {
      const title = ($('.subject', container)?.textContent || $('.postMessage', container)?.textContent || '').trim().slice(0, 40);
      const posts = thread ? $$('#delform .post') : [];
      const last = posts.length ? Number(posts[posts.length - 1].id.slice(1)) : no;
      list[key] = { title: title || t('Thread {n}', { n: no }), seen: last, unread: 0 };
    }
    store.set('watched', list);
    watcherClosed = false;
    drawWatcher();
  }

  let watcherClosed = false;
  function drawWatcher() {
    if (!on('watcher') || watcherClosed) return;
    const entries = Object.entries(watched());
    const old = $('#watcher');
    if (!entries.length || innerWidth <= 600 && !old) { old?.remove(); return; }
    const list = el('ul');
    for (const [key, item] of entries) {
      const [b, no] = key.split('/');
      const remove = el('button', { type: 'button', textContent: '✕', title: t('Stop watching') });
      remove.addEventListener('click', () => {
        const all = watched();
        delete all[key];
        store.set('watched', all);
        drawWatcher();
      });
      const label = `${item.dead ? `[${t('gone')}] ` : item.unread ? `(${item.unread}) ` : ''}/${b}/ - ${item.title}`;
      list.append(el('li', {}, remove, el('a', { href: `${base}${b}/thread/${no}`, textContent: label, className: item.unread ? 'unread' : '' })));
    }
    const panel = makePanel('watcher', t('Thread Watcher'), el('div', { className: 'panelBody' }, list));
    if (old) panel.style.cssText = old.style.cssText;
    $('.panelHead button', panel).addEventListener('click', () => { watcherClosed = true; });
  }

  async function pollWatched() {
    const list = watched();
    if (thread && list[`${board}/${thread}`]) {
      const posts = $$('#delform .post');
      Object.assign(list[`${board}/${thread}`], { seen: Number(posts[posts.length - 1].id.slice(1)), unread: 0 });
    }
    // One request per second keeps polling light on the server.
    for (const [key, item] of Object.entries(list)) {
      if (item.dead || key === `${board}/${thread}`) continue;
      const [b, no] = key.split('/');
      try {
        const response = await fetch(`${base}${b}/thread/${no}.json`);
        if (response.status === 404) item.dead = true;
        else if (response.ok) item.unread = (await response.json()).posts.filter((p) => p.no > item.seen).length;
      } catch (e) { /* try again later */ }
      await new Promise((done) => setTimeout(done, 1000));
    }
    // Keep removals made while polling.
    const current = watched();
    for (const key of Object.keys(current)) if (list[key]) current[key] = list[key];
    store.set('watched', current);
    drawWatcher();
  }

  /* ---------- Thread updating ---------- */

  let updating = null;
  let delay = 10;
  let remaining = 10;
  let unseen = 0;
  const originalTitle = document.title;
  const status = (text) => $$('[data-status]').forEach((node) => { node.textContent = text; });

  function update(quiet) {
    if (updating) return updating.then(() => update(quiet));
    updating = (async () => {
      if (!quiet) status(t('Updating...'));
      try {
        const doc = await fetchDocument(location.pathname + location.search, true);
        const live = $('#delform .thread');
        const incoming = $$('#delform .postContainer', doc);
        const ids = new Set(incoming.map((node) => node.id));
        let added = 0;
        for (const node of incoming) {
          if (!document.getElementById(node.id)) {
            live.append(document.importNode(node, true));
            added++;
          }
        }
        $$('.postContainer', live).forEach((node) => { if (!ids.has(node.id)) node.classList.add('replyHidden'); });
        $$('[data-stat]').forEach((node) => {
          const fresh = $(`[data-stat="${node.dataset.stat}"]`, doc);
          if (fresh) node.textContent = fresh.textContent;
        });
        refresh();
        if (document.hidden) unseen += added;
        document.title = (unseen ? `(${unseen}) ` : '') + originalTitle;
        delay = added ? 10 : Math.min(delay * 2, 300);
        status(added === 1 ? t('1 new post') : added ? t('{n} new posts', { n: added }) : quiet ? '' : t('No new posts'));
      } catch (e) {
        status(e.status === 404 ? t('This thread is gone.') : t('Update failed.'));
        delay = Math.min(delay * 2, 300);
        if (e.status === 404) $$('[data-auto]').forEach((box) => { box.checked = false; });
      } finally {
        remaining = delay;
        updating = null;
      }
    })();
    return updating;
  }
  document.addEventListener('visibilitychange', () => {
    if (!document.hidden) { unseen = 0; document.title = originalTitle; }
  });

  /* ---------- Catalog ---------- */

  function setUpCatalog() {
    const grid = $('#threads');
    if (!grid) return;
    const sort = $('[data-sort]');
    const size = $('[data-size]');
    const teaser = $('[data-teaser]');
    const search = $('[data-search]');
    const saved = store.get('catalog', {});
    sort.value = saved.sort || 'bumped';
    size.value = saved.size || 'small';
    teaser.value = saved.teaser || 'on';
    const apply = () => {
      const cards = $$('.card', grid);
      const key = sort.value;
      cards.sort((a, b) => key === 'bumped'
        ? a.dataset.bumped - b.dataset.bumped
        : b.dataset.sticky - a.dataset.sticky || b.dataset[key] - a.dataset[key]);
      const wanted = search.value.trim().toLowerCase();
      cards.forEach((card) => {
        card.hidden = wanted !== '' && !$('.teaser', card).textContent.toLowerCase().includes(wanted);
        grid.append(card);
      });
      grid.classList.toggle('large', size.value === 'large');
      grid.classList.toggle('noTeaser', teaser.value === 'off');
      store.set('catalog', { sort: sort.value, size: size.value, teaser: teaser.value });
    };
    [sort, size, teaser].forEach((control) => control.addEventListener('change', apply));
    search.addEventListener('input', apply);
    search.value = new URLSearchParams(location.hash.slice(1)).get('s') || '';
    apply();
  }

  /* ---------- Page events ---------- */

  document.addEventListener('click', async (event) => {
    if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey) return;
    const target = event.target;
    const risky = target.closest('[data-confirm]');
    if (risky && !confirm(risky.dataset.confirm)) {
      event.preventDefault();
      return;
    }
    if (target.closest('[data-back]') && history.length > 1) {
      event.preventDefault();
      history.back();
      return;
    }
    if (!target.closest('.menuButton, .postMenu')) closeMenu();
    const thumb = target.closest('.fileThumb');
    if (thumb && !target.closest('video, button')) {
      event.preventDefault();
      setExpanded(thumb, !thumb.classList.contains('expanded'));
      return;
    }
    const quote = target.closest('[data-quote]');
    if (quote && thread) {
      event.preventDefault();
      reply(Number(quote.dataset.quote));
      return;
    }
    if (target.closest('[data-toggle-form]')) {
      event.preventDefault();
      $('#postForm').classList.toggle('open');
      return;
    }
    if (target.closest('[data-update]')) {
      event.preventDefault();
      update();
      return;
    }
    if (target.matches('img.captcha')) newCaptcha(target.closest('form'));
    const expand = target.closest('[data-expand]');
    if (expand) {
      event.preventDefault();
      const home = expand.closest('.thread');
      try {
        const doc = await fetchDocument(expand.href, true);
        const opening = $('.opContainer', home);
        const replies = $$('.replyContainer', doc).map((node) => document.importNode(node, true));
        $$('.replyContainer, .summary', home).forEach((node) => node.remove());
        opening.after(...replies);
        refresh();
      } catch (e) {
        location.href = expand.href;
      }
    }
  });

  document.addEventListener('keydown', (event) => {
    if ($('dialog[open]')) return; // The Oekaki window handles its own keys.
    if (event.key === 'Enter' && event.target.matches('[data-op-search]')) {
      location.href = `${event.target.dataset.catalog}#s=${encodeURIComponent(event.target.value)}`;
    }
    if (event.key === 'Escape') {
      closeMenu();
      $$('.panel:not(#watcher)').forEach((panel) => panel.remove());
      hidePreview();
      return;
    }
    if (!on('shortcuts') || event.ctrlKey || event.metaKey || event.altKey || event.target.closest('input, textarea, select, [contenteditable]')) return;
    const key = event.key.toLowerCase();
    if (key === '?') openHelp();
    else if (key === 'q' && thread && $('#postForm')) { event.preventDefault(); reply(); }
    else if (key === 'r' && thread) update();
    else if (key === 'b' && board) location.href = `${base}${board}/`;
    else if (key === 'c' && board) location.href = `${base}${board}/catalog`;
    else if (key === 'e') {
      const thumbs = $$('#delform .fileThumb').filter((link) => !/\.(webm|mp4)$/.test(link.href));
      const expand = thumbs.some((link) => !link.classList.contains('expanded'));
      thumbs.forEach((link) => setExpanded(link, expand));
    }
  });

  /* ---------- Start ---------- */

  const tools = $('[data-slot="tools"]');
  if (tools) {
    const settings = el('a', { href: '#', textContent: t('Settings') });
    settings.addEventListener('click', (e) => { e.preventDefault(); openSettings(); });
    tools.append('[', settings, '] ');
  }
  $$('[data-style]').forEach((select) => {
    select.value = store.get('theme', '');
    select.addEventListener('change', () => {
      store.set('theme', select.value);
      document.documentElement.dataset.theme = select.value || document.documentElement.dataset.boardTheme;
    });
  });
  const form = $('#postForm');
  if (form) {
    setUpForm(form);
    if (form.elements.comment.value) form.classList.add('open');
  }
  $$('.captchaWidget').forEach((box) => renderCaptcha(box));
  refresh();
  setUpCatalog();
  drawWatcher();
  pollWatched();
  setInterval(pollWatched, 60000);

  const quoted = location.hash.match(/^#q(\d+)$/);
  if (quoted && thread && form) {
    $('#p' + quoted[1])?.scrollIntoView();
    reply(Number(quoted[1]));
  }

  if (thread) {
    const boxes = $$('[data-auto]');
    boxes.forEach((box) => {
      box.checked = on('autoUpdate');
      box.addEventListener('change', () => {
        boxes.forEach((other) => { other.checked = box.checked; });
        delay = remaining = 10;
        if (!box.checked) status('');
      });
    });
    setInterval(() => {
      if (!boxes.some((box) => box.checked) || updating) return;
      remaining -= 1;
      if (remaining <= 0) update(true);
      else status(String(remaining));
    }, 1000);
  }
})();
