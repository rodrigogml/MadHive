(() => {
  'use strict';

  const topics = [
    // id, pai, linha, ícone, título, resumo da definição vigente
    ['purpose',      null,          3.5, 'file-text',    'Briefing',          'Calculadora de descontos'],
    ['channels',     'purpose',     1,   'layers',       'Produto',           'Dois canais'],
    ['actors',       'channels',    0,   'users',        'Público',           'Três vendedores'],
    ['access',       'actors',      0,   'key-round',    'Acesso',            'Sem login'],
    ['quality',      'channels',    1,   'calculator',   'Cálculo',           'Desconto em %'],
    ['recovery',     'quality',     1,   'undo-2',       'Correção de erros', 'Preservar o preço'],
    ['constraints',  'channels',    2,   'shield-check', 'Restrições',        'Operação local'],
    ['integration',  'constraints', 2,   'unplug',       'Integrações',       'Sem troca de dados'],
    ['desktop',      'purpose',     3.5, 'monitor',      'Desktop',           'Windows 11'],
    ['languages',    'desktop',     3,   'languages',    'Idiomas e escrita', 'Português (Brasil)'],
    ['appearance',   'desktop',     4,   'palette',      'Tema e texto',      'Claro · Sistema'],
    ['spacing',      'appearance',  4,   'rows-2',       'Espaçamento',       'Inicial em aberto'],
    ['console',      'purpose',     5.5, 'terminal',     'Terminal Linux',    'Menus interativos'],
    ['menus',        'console',     5,   'list',         'Navegação',         'Setas, Enter e Esc'],
    ['terminalText', 'console',     6,   'languages',    'Idiomas e escrita', 'Português (Brasil)']
  ];

  const tree = new Map();
  for (const [id, parentId, row, glyph, name, summary] of topics) {
    const parent = tree.get(parentId);
    const depth = parent ? parent.depth + 1 : 0;
    const group = depth <= 1 ? id : parent.group;
    tree.set(id, {id, parent, row, glyph, name, summary, depth, group});
    if (parent) parent.hasChildren = true;
  }

  const states = {
    defined: ['circle-check', 'Definido'],
    pending: ['circle-dashed', 'Pendente'],
    skipped: ['circle-minus', 'Dispensado'],
    draft: ['pencil', 'Rascunho']
  };
  const statusIcon = key => `<span class="map-mark map-${key}">${window.icon(states[key][0], 13)}</span>`;
  const control = (action, label, glyph) =>
    `<button type="button" data-map-control="${action}" aria-label="${label}" title="${label}">${window.icon(glyph, 16)}</button>`;

  window.mapView = (selectedId, draftIds = []) => {
    const path = new Set();
    for (let node = tree.get(selectedId); node; node = node.parent) path.add(node);

    const boxes = [];
    const links = [];
    for (const node of tree.values()) {
      const {id, parent, group, name, summary, glyph, hasChildren} = node;
      const draft = draftIds.includes(id);
      const state = id === 'spacing' ? 'pending' : id === 'integration' ? 'skipped' : 'defined';
      const status = states[state][1] + (draft ? ' · Rascunho' : '');
      const title = [parent?.name, name, summary, status].filter(Boolean).join(' · ');
      const classes = `map-${group} ${path.has(node) ? 'map-on-path' : ''}`;
      if (parent) links.push(`<path class="${classes}" data-map-link="${id}"/>`);
      boxes.push(`<button type="button" class="map-node ${classes} ${hasChildren ? 'map-branch' : ''}"
          data-action="topic" data-id="${id}" aria-label="${title}" title="${title}" aria-pressed="${id === selectedId}">
          <span class="map-glyph">${window.icon(glyph, 18)}</span>
          <span class="map-caption"><strong>${name}</strong><small>${summary}</small></span>
          <span class="map-marks">${draft ? statusIcon('draft') : ''}${statusIcon(state)}</span>
        </button>`);
    }
    return `<section class="map-view" aria-label="Mapa de decisões">
      <header class="map-bar">
        ${window.icon('workflow', 16)} <strong>Mapa de decisões</strong>
        <span class="map-count">${tree.size} tópicos</span>
        <div class="map-controls">
          ${control('locate', 'Centralizar o tópico selecionado', 'locate-fixed')}
          ${control('reset', 'Restaurar posições e enquadramento', 'rotate-ccw')}
        </div>
      </header>
      <div class="map-viewport" tabindex="0" aria-label="Arraste o mapa ou os tópicos. Use a roda para ampliar e as setas para navegar.">
        <div class="map-board">
          <svg xmlns="http://www.w3.org/2000/svg" aria-hidden="true" class="map-links">${links.join('')}</svg>
          ${boxes.join('')}
        </div>
      </div>
      <footer class="map-footer">
        <div class="map-controls">
          ${control('out', 'Reduzir', 'minus')}
          <button type="button" data-map-control="actual" title="Tamanho real" aria-label="Tamanho real">100%</button>
          ${control('in', 'Ampliar', 'plus')}
          ${control('fit', 'Enquadrar todos os tópicos', 'scan')}
        </div>
        <div class="map-legend">${Object.entries(states).map(([key, [, text]]) =>
          `<span title="${text}">${statusIcon(key)}<span>${text}</span></span>`).join('')}
        </div>
      </footer>
    </section>`;
  };

  // A seleção reconstrói os painéis da IDE. A posição do mapa pertence à sessão.
  const camera = {x: 0, y: 0, zoom: 1, width: 0, height: 0};
  const offsets = new Map();
  const clamp = (value, min, max) => Math.min(max, Math.max(min, value));

  window.mountMap = () => {
    window.unmountMap?.();
    const root = document.querySelector('.map-view');
    if (!root) return;

    const viewport = root.querySelector('.map-viewport');
    const board = root.querySelector('.map-board');
    const percent = root.querySelector('[data-map-control="actual"]');
    const boxes = new Map([...board.querySelectorAll('.map-node')].map(box => [box.dataset.id, box]));
    const links = new Map([...board.querySelectorAll('[data-map-link]')].map(link => [link.dataset.mapLink, link]));
    const selected = board.querySelector('[aria-pressed="true"]')?.dataset.id;
    const positions = new Map();
    const events = new AbortController();
    const on = (type, handler, options) => root.addEventListener(type, handler, {signal: events.signal, ...options});

    function renderCamera() {
      const {x, y, zoom} = camera;
      board.style.transform = `translate(${x}px, ${y}px) scale(${zoom})`;
      viewport.style.backgroundPosition = `${x}px ${y}px`;
      viewport.style.backgroundSize = `${22 * zoom}px ${22 * zoom}px`;
      percent.textContent = Math.round(zoom * 100) + '%';
    }

    function connect() {
      for (const [id, link] of links) {
        const from = positions.get(tree.get(id).parent.id);
        const to = positions.get(id);
        const x = from.x + from.w;
        const bend = Math.max(30, Math.abs(to.x - x) * 0.55);
        link.setAttribute('d', `M${x} ${from.y} C${x + bend} ${from.y} ${to.x - bend} ${to.y} ${to.x} ${to.y}`);
      }
    }

    function locate(id, onlyIfHidden = false) {
      const p = positions.get(id);
      if (!p) return;
      const {x, y, width, height, zoom} = camera;
      const left = x + p.x * zoom;
      const top = y + (p.y - p.h / 2) * zoom;
      if (onlyIfHidden && left >= 0 && left + p.w * zoom <= width && top >= 0 && top + p.h * zoom <= height) return;
      camera.x = width / 2 - (p.x + p.w / 2) * zoom;
      camera.y = height / 2 - p.y * zoom;
      renderCamera();
    }

    function fit(auto = false) {
      const all = [...positions.values()];
      const left = Math.min(...all.map(p => p.x));
      const top = Math.min(...all.map(p => p.y - p.h / 2));
      const right = Math.max(...all.map(p => p.x + p.w));
      const bottom = Math.max(...all.map(p => p.y + p.h / 2));
      const {width, height} = camera;
      const scale = Math.min((width - 36) / (right - left), (height - 36) / (bottom - top));
      const readable = auto && (width < 700 || height < 420) && !offsets.size;
      camera.zoom = scale >= 1 && scale < 1.05 ? 1 : clamp(scale, readable ? 0.89 : 0.05, 1.15);
      camera.x = (width - (left + right) * camera.zoom) / 2;
      camera.y = (height - (top + bottom) * camera.zoom) / 2;
      if (readable && selected) locate(selected);
      else renderCamera();
    }

    function arrange(reset = false) {
      const width = viewport.clientWidth;
      const height = viewport.clientHeight;
      if (!width || !height) return;
      const resized = width !== camera.width || height !== camera.height;
      Object.assign(camera, {width, height});

      const extra = clamp(width - 890, 0, 345);
      const widths = [164, 178, 194, 184].map(w => w + Math.round(extra / 8));
      const gap = Math.round(40 + extra / 6);
      const h = clamp(height - 40, 492, 780);
      const card = Math.round(clamp(h / 9, 56, 72));
      const step = (h - card) / 6.5;
      for (const {id, depth, row} of tree.values()) {
        const delta = offsets.get(id) || {x: 0, y: 0};
        const w = widths[depth];
        const x = widths.slice(0, depth).reduce((sum, value) => sum + value + gap, 0) + delta.x;
        const y = (row + (row >= 3 ? 0.25 : 0) + (row >= 5 ? 0.25 : 0)) * step + delta.y;
        const nodeHeight = depth ? card : card + 48;
        positions.set(id, {x, y, w, h: nodeHeight});
        Object.assign(boxes.get(id).style, {left: x + 'px', top: y + 'px', width: w + 'px', height: nodeHeight + 'px'});
      }
      connect();
      if (resized || reset) fit(true);
      else renderCamera();
    }

    function zoomTo(zoom, cx = camera.width / 2, cy = camera.height / 2) {
      const next = clamp(zoom, 0.25, 2.5);
      camera.x = cx - (cx - camera.x) * next / camera.zoom;
      camera.y = cy - (cy - camera.y) * next / camera.zoom;
      camera.zoom = next;
      renderCamera();
    }

    let drag;
    let moved = false;
    on('pointerdown', event => {
      if (!viewport.contains(event.target) || !event.isPrimary || event.button > 1) return;
      const box = event.button === 0 ? event.target.closest('.map-node') : null;
      const id = box?.dataset.id;
      const origin = positions.get(id) || camera;
      moved = false;
      drag = {box, id, pointer: event.pointerId, startX: event.clientX, startY: event.clientY,
        x: origin.x, y: origin.y, offset: offsets.get(id) || {x: 0, y: 0}};
      (box || viewport).setPointerCapture(event.pointerId);
    });
    on('pointermove', event => {
      if (drag?.pointer !== event.pointerId) return;
      const dx = event.clientX - drag.startX;
      const dy = event.clientY - drag.startY;
      if (!moved && Math.hypot(dx, dy) < 4) return;
      moved = true;
      if (drag.box) {
        const point = positions.get(drag.id);
        const x = dx / camera.zoom;
        const y = dy / camera.zoom;
        offsets.set(drag.id, {x: drag.offset.x + x, y: drag.offset.y + y});
        point.x = drag.x + x;
        point.y = drag.y + y;
        drag.box.classList.add('map-moving');
        drag.box.style.left = point.x + 'px';
        drag.box.style.top = point.y + 'px';
        connect();
      } else {
        camera.x = drag.x + dx;
        camera.y = drag.y + dy;
        renderCamera();
      }
    });
    on('lostpointercapture', event => {
      if (drag?.pointer !== event.pointerId) return;
      drag.box?.classList.remove('map-moving');
      drag = null;
    });
    on('click', event => {
      if (moved && event.detail && viewport.contains(event.target)) {
        event.stopPropagation();
        return;
      }
      switch (event.target.closest('[data-map-control]')?.dataset.mapControl) {
        case 'in': zoomTo(camera.zoom * 1.2); break;
        case 'out': zoomTo(camera.zoom / 1.2); break;
        case 'actual': zoomTo(1); break;
        case 'fit': fit(); break;
        case 'locate': locate(selected); break;
        case 'reset': offsets.clear(); arrange(true); break;
      }
    }, {capture: true});
    on('wheel', event => {
      if (!viewport.contains(event.target) || event.ctrlKey || !event.deltaY) return;
      event.preventDefault();
      if (drag) return;
      const rect = viewport.getBoundingClientRect();
      const delta = event.deltaMode === 0 ? event.deltaY : event.deltaY * 18;
      zoomTo(camera.zoom * Math.exp(-clamp(delta, -180, 180) / 680), event.clientX - rect.left, event.clientY - rect.top);
    }, {passive: false});
    on('focusin', event => {
      if (!drag && event.target.matches('.map-node:focus-visible')) locate(event.target.dataset.id, true);
    });
    on('keydown', event => {
      if (!viewport.contains(event.target) || event.altKey || event.ctrlKey || event.metaKey) return;
      switch (event.key) {
        case 'ArrowRight': camera.x -= 60; break;
        case 'ArrowLeft': camera.x += 60; break;
        case 'ArrowDown': camera.y -= 60; break;
        case 'ArrowUp': camera.y += 60; break;
        case '+': zoomTo(camera.zoom * 1.2); break;
        case '-': zoomTo(camera.zoom / 1.2); break;
        case '0': fit(); break;
        default: return;
      }
      event.preventDefault();
      renderCamera();
    });

    arrange();
    const observer = new ResizeObserver(() => {
      if (viewport.clientWidth !== camera.width || viewport.clientHeight !== camera.height) arrange();
    });
    observer.observe(viewport);
    window.unmountMap = () => {
      observer.disconnect();
      events.abort();
      delete window.unmountMap;
    };
  };
})();
