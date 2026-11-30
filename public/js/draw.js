/* The Oekaki window. channel.js opens it from the Draw button and receives a PNG. */
(() => {
  'use strict';

  const MAX = 1200;
  /** A canvas side within the allowed range. */
  const fit = (value) => Math.min(MAX, Math.max(16, Math.round(Number(value)) || 400));
  const SWATCHES = ['#000000', '#ffffff', '#7f7f7f', '#800000', '#e00000', '#ff8800', '#ffdd00', '#117743', '#44bb44', '#0044cc', '#66aaff', '#8822aa', '#ff77aa', '#f0e0d6', '#8b5a2b'];

  function open({ t, source, width: startWidth, height: startHeight, done }) {
    if (document.querySelector('dialog.drawing')) return;
    const el = (tag, props = {}, ...children) => {
      const node = Object.assign(document.createElement(tag), props);
      node.append(...children);
      return node;
    };
    const button = (label, action, props = {}) => {
      const node = el('button', { type: 'button', textContent: label, ...props });
      node.addEventListener('click', action);
      return node;
    };

    const base = el('canvas', { className: 'drawBase' });
    const over = el('canvas', { className: 'drawOver' });
    const stage = el('div', { className: 'drawStage' }, base, over);
    const paint = base.getContext('2d', { willReadFrequently: true });
    const stroke = over.getContext('2d');

    const colour = el('input', { type: 'color', value: '#000000' });
    const size = el('input', { type: 'range', min: 1, max: 64, value: 4 });
    const opacity = el('input', { type: 'range', min: 5, max: 100, value: 100 });
    const width = el('input', { type: 'number', min: 16, max: MAX, value: 400 });
    const height = el('input', { type: 'number', min: 16, max: MAX, value: 400 });

    let tool = 'pen';
    let dirty = false;
    let undone = [];
    let history = [];

    const tools = [['pen', t('Pen'), 'b'], ['eraser', t('Eraser'), 'e'], ['fill', t('Fill'), 'f'], ['pick', t('Pick colour'), 'i'],
      ['line', t('Line'), 'l'], ['rect', t('Rectangle'), 'r'], ['ellipse', t('Ellipse'), 'o']];
    const toolButtons = new Map(tools.map(([id, label, key]) => [id, button(label, () => choose(id), { title: `${label} (${key.toUpperCase()})` })]));
    function choose(id) {
      tool = id;
      toolButtons.forEach((node, key) => node.setAttribute('aria-pressed', String(key === id)));
    }

    const reading = (range, unit) => {
      const out = el('output', { textContent: range.value + unit });
      range.addEventListener('input', () => { out.textContent = range.value + unit; });
      return out;
    };
    const sizeReading = reading(size, 'px');

    function resize(w, h) {
      base.width = over.width = w;
      base.height = over.height = h;
      stage.style.width = w + 'px';
      stage.style.aspectRatio = `${w} / ${h}`;
      width.value = w;
      height.value = h;
      paint.fillStyle = '#ffffff';
      paint.fillRect(0, 0, w, h);
      history = [];
      undone = [];
    }

    const snapshot = () => paint.getImageData(0, 0, base.width, base.height);
    function remember() {
      history.push(snapshot());
      if (history.length > 30) history.shift();
      undone = [];
      dirty = true;
    }
    function step(from, to) {
      if (!from.length) return;
      to.push(snapshot());
      paint.putImageData(from.pop(), 0, 0);
    }
    const undo = () => step(history, undone);
    const redo = () => step(undone, history);

    function fill(x, y) {
      const image = snapshot();
      const data = image.data;
      const { width: w, height: h } = image;
      const at = (y * w + x) * 4;
      const from = [data[at], data[at + 1], data[at + 2]];
      const to = [1, 3, 5].map((i) => parseInt(colour.value.slice(i, i + 2), 16));
      const alpha = opacity.value / 100;
      const seen = new Uint8Array(w * h);
      const queue = [y * w + x];
      seen[queue[0]] = 1;
      while (queue.length) {
        const pixel = queue.pop();
        const i = pixel * 4;
        // A little tolerance covers the soft edges of strokes.
        if (Math.abs(data[i] - from[0]) + Math.abs(data[i + 1] - from[1]) + Math.abs(data[i + 2] - from[2]) > 96) continue;
        for (let c = 0; c < 3; c++) data[i + c] = to[c] * alpha + data[i + c] * (1 - alpha);
        const px = pixel % w;
        for (const next of [px > 0 ? pixel - 1 : -1, px < w - 1 ? pixel + 1 : -1, pixel - w, pixel + w]) {
          if (next >= 0 && next < w * h && !seen[next]) {
            seen[next] = 1;
            queue.push(next);
          }
        }
      }
      paint.putImageData(image, 0, 0);
    }

    const point = (event) => {
      const box = over.getBoundingClientRect();
      return { x: (event.clientX - box.left) * (over.width / box.width), y: (event.clientY - box.top) * (over.height / box.height) };
    };

    function segment(from, to, event) {
      // A stylus varies the width with pressure.
      stroke.lineWidth = event.pointerType === 'pen' ? Math.max(1, size.value * event.pressure * 2) : Number(size.value);
      stroke.beginPath();
      stroke.moveTo(from.x, from.y);
      stroke.lineTo(to.x, to.y);
      stroke.stroke();
    }

    function shape(from, to) {
      stroke.clearRect(0, 0, over.width, over.height);
      stroke.lineWidth = Number(size.value);
      stroke.beginPath();
      if (tool === 'line') {
        stroke.moveTo(from.x, from.y);
        stroke.lineTo(to.x, to.y);
      } else if (tool === 'rect') {
        stroke.rect(Math.min(from.x, to.x), Math.min(from.y, to.y), Math.abs(to.x - from.x), Math.abs(to.y - from.y));
      } else {
        stroke.ellipse((from.x + to.x) / 2, (from.y + to.y) / 2, Math.abs(to.x - from.x) / 2, Math.abs(to.y - from.y) / 2, 0, 0, Math.PI * 2);
      }
      stroke.stroke();
    }

    let start = null;
    let last = null;
    over.addEventListener('pointerdown', (event) => {
      if (event.button !== 0) return;
      event.preventDefault();
      const here = point(event);
      const x = Math.min(base.width - 1, Math.max(0, Math.floor(here.x)));
      const y = Math.min(base.height - 1, Math.max(0, Math.floor(here.y)));
      if (tool === 'pick') {
        const [r, g, b] = paint.getImageData(x, y, 1, 1).data;
        colour.value = '#' + [r, g, b].map((v) => v.toString(16).padStart(2, '0')).join('');
        return;
      }
      if (tool === 'fill') {
        remember();
        fill(x, y);
        return;
      }
      over.setPointerCapture(event.pointerId);
      start = last = here;
      stroke.strokeStyle = tool === 'eraser' ? '#ffffff' : colour.value;
      stroke.lineCap = stroke.lineJoin = 'round';
      over.style.opacity = opacity.value / 100;
      if (tool === 'pen' || tool === 'eraser') segment(here, here, event);
    });
    over.addEventListener('pointermove', (event) => {
      if (!start) return;
      const here = point(event);
      if (tool === 'pen' || tool === 'eraser') segment(last, here, event);
      else shape(start, here);
      last = here;
    });
    const finish = () => {
      if (!start) return;
      start = null;
      remember();
      paint.globalAlpha = opacity.value / 100;
      paint.drawImage(over, 0, 0);
      paint.globalAlpha = 1;
      stroke.clearRect(0, 0, over.width, over.height);
    };
    over.addEventListener('pointerup', finish);
    over.addEventListener('pointercancel', finish);

    const dialog = el('dialog', { className: 'drawing' });
    dialog.setAttribute('aria-label', 'Oekaki');
    const close = () => { dialog.close(); dialog.remove(); };
    const cancel = () => { if (!dirty || confirm(t('Discard this Oekaki?'))) close(); };
    const use = () => base.toBlob((blob) => { done(blob); close(); }, 'image/png');

    const swatches = el('span', { className: 'swatches' }, ...SWATCHES.map((value) => {
      const node = button('', () => { colour.value = value; }, { title: value });
      node.style.background = value;
      return node;
    }));
    dialog.append(
      el('div', { className: 'panelHead' }, el('span', { textContent: 'Oekaki' })),
      el('div', { className: 'drawBar' }, ...toolButtons.values()),
      el('div', { className: 'drawBar' }, el('label', {}, t('Colour') + ' ', colour), swatches),
      el('div', { className: 'drawBar' },
        el('label', {}, t('Size') + ' ', size, ' ', sizeReading), el('label', {}, t('Opacity') + ' ', opacity, ' ', reading(opacity, '%')),
        button(t('Undo'), undo, { title: 'Ctrl+Z' }), button(t('Redo'), redo, { title: 'Ctrl+Y' }),
        button(t('Clear'), () => { remember(); paint.fillStyle = '#ffffff'; paint.fillRect(0, 0, base.width, base.height); })),
      el('div', { className: 'drawScroll' }, stage),
      el('div', { className: 'drawBar' },
        el('label', {}, t('Width') + ' ', width), el('label', {}, t('Height') + ' ', height),
        button(t('New canvas'), () => {
          if (dirty && !confirm(t('Discard this Oekaki?'))) return;
          resize(fit(width.value), fit(height.value));
          dirty = false;
        }),
        el('span', { className: 'drawEnd' }, button(t('Finish'), use), ' ', button(t('Cancel'), cancel))),
    );

    dialog.addEventListener('cancel', (event) => { event.preventDefault(); cancel(); });
    dialog.addEventListener('keydown', (event) => {
      if (event.target.matches('input[type=number]')) return;
      const key = event.key.toLowerCase();
      if (event.ctrlKey || event.metaKey) {
        if (key === 'z') { event.preventDefault(); event.shiftKey ? redo() : undo(); }
        if (key === 'y') { event.preventDefault(); redo(); }
        return;
      }
      const match = tools.find((entry) => entry[2] === key);
      if (match) choose(match[0]);
      if (key === '[' || key === ']') {
        size.value = Number(size.value) + (key === ']' ? 1 : -1);
        size.dispatchEvent(new Event('input'));
      }
    });

    resize(fit(startWidth), fit(startHeight));
    choose('pen');
    document.body.append(dialog);
    dialog.showModal();

    // Start from the chosen picture, so a drawing can be reopened and changed.
    if (source) {
      createImageBitmap(source).then((picture) => {
        const scale = Math.min(1, MAX / Math.max(picture.width, picture.height));
        resize(Math.max(1, Math.round(picture.width * scale)), Math.max(1, Math.round(picture.height * scale)));
        paint.drawImage(picture, 0, 0, base.width, base.height);
      }).catch(() => { /* Not a picture the browser can read; keep the blank canvas. */ });
    }
  }

  window.ChannelDraw = { open };
})();
