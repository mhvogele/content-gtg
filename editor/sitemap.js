/*
 * Sitemap-Ansicht für den GTG-Texteditor (VOGELE)
 * Zeigt alle Seiten als Baum mit ihren Blöcken. Admins ordnen per Drag & Drop um, legen Seiten und Blöcke an,
 * vergeben Farben und wählen den Hintergrund. Alle anderen sehen die Sitemap und können Texte zu den Blöcken
 * hinterlegen. Die Struktur liegt in data/sitemap.php und gilt auch für die Seitenleiste und den Export des Editors.
 */
window.Sitemap = (() => {
  const G = () => window.GTG;
  const $ = s => document.querySelector(s);
  const W = 264, GX = 44, GY = 84;
  // Palette „SB 2026“ (Adobe Color), 6 von 10 Tönen, dazu „Standard“ (Graphit)
  const PAL = [['Nachtblau','#2d3f54'],['Dunkelblau','#004c94'],['Hellblau','#3c93fa'],['Petrol','#028183'],['Smaragd','#1dbd8e'],['Hellgrün','#73cc80']];
  // Hintergrund: sechs Töne von dunkel bis hell
  const BGPAL = [['Anthrazit','#232526'],['Nachtblau','#2d3f54'],['Schiefer','#52647a'],['Dunkelblau','#004c94'],['Papier','#f1efe9'],['Weiß','#ffffff']];
  const TFKEY = 'gtg-sm-view', CMPKEY = 'gtg-sm-compact';
  let tf = null, sel = {page:null, block:null}, lastRoute = null, pendingCenter = null;
  let drag = null, pan = null, popOpen = false, bounds = {w:0, h:0}, pos = {}, suppressClick = 0, built = false;
  let compact = false; try{ compact = localStorage.getItem(CMPKEY) === '1' }catch(e){}
  try{ tf = JSON.parse(sessionStorage.getItem(TFKEY)) }catch(e){}

  const hex2rgb = h => [1,3,5].map(i => parseInt(h.slice(i, i+2), 16) / 255);
  const lum = h => { const [r,g,b] = hex2rgb(h).map(c => c <= .03928 ? c/12.92 : ((c+.055)/1.055) ** 2.4); return .2126*r + .7152*g + .0722*b };
  const inkOn = h => lum(h) > .32 ? '#1d1e1e' : '#ffffff';
  const defColor = () => '#3d4043';
  const esc = s => G().esc(s);
  const isAdmin = () => G().admin;

  /* ---------- Gerüst ---------- */
  function build(){
    const root = $('#map');
    root.innerHTML = `<div class="smvp" id="smvp"><div class="smworld" id="smworld"><svg class="smedges" id="smedges" aria-hidden="true"></svg><div id="smcards"></div><div class="smind" id="smind" hidden></div></div></div>
      <div class="smbar" id="smbar" role="toolbar" aria-label="Sitemap"></div><div class="smpop" id="smpop" hidden></div>
      <aside class="smside" id="smside" hidden aria-label="Details"></aside><input type="file" id="smFile" hidden accept=".jpg,.jpeg,.png,.webp,.gif">`;
    const vp = $('#smvp');
    vp.addEventListener('pointerdown', down);
    vp.addEventListener('wheel', wheel, {passive:false});
    vp.addEventListener('dblclick', e => {
      const bk = e.target.closest('.bk'), pc = e.target.closest('.pc');
      if(bk) location.hash = '#' + bk.dataset.page + '/' + bk.dataset.blk;
      else if(pc) location.hash = '#' + pc.dataset.page;
    });
    window.addEventListener('pointermove', move);
    window.addEventListener('pointerup', up);
    window.addEventListener('pointercancel', () => { endDrag(); pan = null });
    root.addEventListener('click', click);
    root.addEventListener('change', change);
    root.addEventListener('input', e => { if(e.target.id === 'bgDim'){ clearTimeout(change.t); root.style.setProperty('--dim', e.target.value); change.t = setTimeout(() => op([{op:'bg', dim:+e.target.value}]), 400) } });
    root.addEventListener('keydown', e => {
      if(e.key === 'Enter' && /^(smTitle|smLabel)$/.test(e.target.id)) e.target.blur();
    });
    $('#smFile').addEventListener('change', async e => {
      const f = e.target.files[0]; if(!f) return;
      const fd = new FormData(); fd.append('file', f);
      G().status('Lädt Hintergrundbild …');
      try{ G().applyData(await G().api('mapimg', null, fd)); G().toast('Hintergrundbild gesetzt'); G().view() }
      catch(err){ G().toast(err.message) }
      e.target.value = '';
    });
    document.addEventListener('keydown', e => {
      if(G().route()[0] !== 'sitemap') return;
      if(e.key === 'Escape'){ if(drag){ endDrag(); return } if(popOpen){ popOpen = false; drawPop(); return } if(!G().editing && sel.page && !e.target.closest('input')) select(null) }
    });
    window.addEventListener('resize', () => { if(G().route()[0] === 'sitemap') placeRoot() });
    if(document.fonts) document.fonts.ready.then(() => { if(G().route()[0] === 'sitemap' && !busy()) drawWorld() });
    built = true;
  }
  const placeRoot = () => { const t = document.querySelector('.top'); $('#map').style.top = (t ? t.offsetHeight : 66) + 'px' };

  /* ---------- Darstellung ---------- */
  function render(){
    if(!built) build();
    placeRoot();
    readRoute();
    applyBg();
    drawWorld();
    drawSide();
    drawBar();
    drawPop();
  }
  function readRoute(){
    const r = G().route(), key = r.join('/');
    if(key === lastRoute) return;
    lastRoute = key;
    const p = r[1] && G().byId[r[1]] ? r[1] : null;
    sel = {page: p, block: p && r[2] ? r[2] : null};
    if(p) pendingCenter = p;
  }
  function applyBg(){
    const root = $('#map'), bg = (G().MAP || {}).bg || {};
    root.dataset.bg = bg.type || 'room'; root.dataset.cards = bg.cards || 'light';
    root.classList.toggle('compact', compact);
    root.classList.toggle('canedit', isAdmin());
    root.style.setProperty('--smcolor', bg.color || '#3a3d40');
    root.style.setProperty('--dim', bg.dim ?? .35);
    root.style.setProperty('--smimg', bg.image ? `url("${G().fileUrl({id:bg.image})}")` : 'none');
    let line = '#ffffff55';
    if(bg.type === 'light' || (bg.type === 'color' && lum(bg.color || '#000') > .35)) line = '#00000059';
    root.style.setProperty('--line', line);
    root.style.setProperty('--bandink', line === '#00000059' ? '#1d1e1e' : '#ffffffcc');
  }

  const visualRoot = pages => { const roots = pages.filter(p => p.section === 'main' && !p.parent); return roots.find(p => p.id === 'home') || roots[0] };
  function childrenOf(p, pages, home){
    const kids = pages.filter(x => x.parent === p.id);
    return p === home ? [...pages.filter(x => x.section === 'main' && !x.parent && x !== home), ...kids] : kids;
  }
  function matches(){
    const q = (G().query || '').trim().toLowerCase(); if(!q) return null;
    const hit = new Set();
    for(const p of G().PAGES){
      if(p.title.toLowerCase().includes(q)) hit.add(p.id);
      for(const b of G().blocksOf(p)) if((b.label + ' ' + G().textOf(b.text)).toLowerCase().includes(q)){ hit.add(b.id); hit.add(p.id) }
    }
    return hit;
  }
  function presenceOn(fn){ const seen = new Set(); return G().presence.filter(x => fn(x) && !seen.has(x.user) && seen.add(x.user)) }
  const chips = list => list.length ? `<span class="pres">${list.map(x => `<b style="background:${G().userColor(x.user)}" title="${esc(x.user)}${x.ed ? ' schreibt hier gerade' : ' ist hier'}">${esc(x.user.slice(0,2))}</b>`).join('')}</span>` : '';

  function blockChip(b, p, hits){
    const gone = !b.text && !b.added;
    const c = b.color || defColor(b), open = b.text && G().isOpen(b.text);
    const ex = G().textOf(b.text).replace(/\s+/g, ' ').slice(0, 180);
    const typing = presenceOn(x => x.ed === b.id);
    return `<div class="bk${gone ? ' gone' : ''}${sel.block === b.id ? ' sel' : ''}${hits && hits.has(b.id) ? ' hit' : ''}" data-blk="${esc(b.id)}" data-page="${esc(p.id)}" style="--bc:${c};--bt:${inkOn(c)}" title="${esc(b.label)}${ex ? ' – ' + esc(ex) + (ex.length >= 180 ? ' …' : '') : ' – noch kein Text'}" tabindex="0" role="button">
      <span class="bl">${esc(b.label)}</span>${open ? '<i class="q" title="Offene Fragen">!</i>' : ''}${b.ed && !b.added && !gone ? '<i class="m" title="Text geändert">●</i>' : ''}${!b.text && b.added ? '<i class="e">leer</i>' : ''}${b.files.length ? `<i class="f" title="${b.files.length} Anhang/Anhänge">⎘${b.files.length}</i>` : ''}${typing.length ? `<i class="ty">✎</i>${chips(typing)}` : ''}</div>`;
  }
  function cardHTML(p, hits){
    const bl = G().blocksOf(p), n = G().openCount(p);
    const here = presenceOn(x => x.page === p.id);
    const style = `width:${W}px` + (p.color ? `;--pc:${p.color};--pct:${inkOn(p.color)}` : '');
    return `<div class="pc${p.color ? ' tinted' : ''}${sel.page === p.id && !sel.block ? ' sel' : ''}${hits && hits.has(p.id) ? ' hit' : ''}" data-page="${esc(p.id)}" style="${style}">
      <div class="pch" title="${isAdmin() ? 'Ziehen zum Verschieben · ' : ''}Doppelklick öffnet die Texte"><span class="pdots">•••</span><span class="pt">${esc(p.title)}</span>${n ? '<span class="n" title="Offene Fragen">!</span>' : ''}${chips(here)}</div>
      <div class="pcb">${bl.map(b => blockChip(b, p, hits)).join('') || '<div class="empty">Noch keine Blöcke</div>'}</div>
      ${isAdmin() ? `<button class="addb" data-smaddblock="${esc(p.id)}" title="Block auf dieser Seite anlegen">+ Block</button>
      <button class="smh smh-b" data-smaddchild="${esc(p.id)}" title="Unterseite anlegen" aria-label="Unterseite anlegen">+</button>
      ${p === visualRoot(G().PAGES) ? '' : `<button class="smh smh-r" data-smaddsib="${esc(p.id)}" title="Seite daneben anlegen" aria-label="Seite daneben anlegen">+</button>`}` : ''}</div>`;
  }

  function drawWorld(){
    const g = G(), pages = g.PAGES, hits = matches();
    if(!pages.length) return;
    const cards = $('#smcards');
    $('#smworld').classList.toggle('searching', !!hits);
    const foot = pages.filter(p => p.section === 'footer');
    cards.innerHTML = pages.map(p => cardHTML(p, hits)).join('')
      + `<div class="smband" id="smband"><span>Legal / Rechtliches</span>${isAdmin() ? '<button data-smaddpage="" data-section="footer">+ Rechtliche Seite</button>' : ''}</div>`;
    const H = {};
    for(const el of cards.querySelectorAll('.pc')) H[el.dataset.page] = el.offsetHeight;
    // Baum-Layout: Kinder mittig unter dem Elternteil, Home als Wurzel der Hauptnavigation
    const home = visualRoot(pages), widths = new Map(), parentOf = {};
    pos = {};
    const width = (p, d = 0) => {
      if(widths.has(p.id)) return widths.get(p.id);
      const c = d > 60 ? [] : childrenOf(p, pages, home);
      const w = Math.max(W, c.reduce((a, x) => a + width(x, d+1), 0) + GX * Math.max(0, c.length - 1));
      widths.set(p.id, w); return w;
    };
    const place = (p, left, top, d = 0) => {
      const w = width(p); pos[p.id] = {x: left + (w - W) / 2, y: top, h: H[p.id] || 60};
      const c = d > 60 ? [] : childrenOf(p, pages, home);
      const cw = c.reduce((a, x) => a + width(x), 0) + GX * Math.max(0, c.length - 1);
      let cx = left + (w - cw) / 2;
      for(const x of c){ parentOf[x.id] = p.id; place(x, cx, top + pos[p.id].h + GY, d+1); cx += width(x) + GX }
    };
    let mainW = 0;
    if(home){ mainW = width(home); place(home, 0, 0) }
    // Seiten, die keinen Platz im Baum gefunden haben (sollte nicht vorkommen), rechts daneben
    let maxY = 0; for(const id in pos) maxY = Math.max(maxY, pos[id].y + pos[id].h);
    const footRoots = foot.filter(p => !p.parent);
    const fw = footRoots.reduce((a, x) => a + width(x), 0) + GX * Math.max(0, footRoots.length - 1);
    const bandY = maxY + 90, fy = bandY + 56;
    let fx = Math.max(0, (mainW - fw) / 2);
    for(const p of footRoots){ place(p, fx, fy); fx += width(p) + GX }
    let maxX = Math.max(mainW, fx), endY = 0;
    for(const p of pages) if(!pos[p.id]){ pos[p.id] = {x: maxX + GX, y: 0, h: H[p.id] || 60}; maxX += W + GX }
    for(const id in pos) { endY = Math.max(endY, pos[id].y + pos[id].h); maxX = Math.max(maxX, pos[id].x + W) }
    bounds = {w: maxX, h: endY};
    for(const el of cards.querySelectorAll('.pc')){ const q = pos[el.dataset.page]; el.style.left = q.x + 'px'; el.style.top = q.y + 'px' }
    const band = $('#smband'); band.style.top = bandY + 'px'; band.style.width = maxX + 'px';
    // Verbindungslinien
    const paths = Object.entries(parentOf).map(([id, pid]) => {
      const a = pos[pid], b = pos[id], x1 = a.x + W/2, y1 = a.y + a.h, x2 = b.x + W/2, y2 = b.y, my = y1 + GY/2;
      return `<path d="M${x1} ${y1}V${my}H${x2}V${y2}"/>`;
    }).join('');
    const svg = $('#smedges'); svg.setAttribute('width', maxX); svg.setAttribute('height', endY); svg.innerHTML = paths;
    if(!tf) fit(); else applyTf();
    if(pendingCenter && pos[pendingCenter]){ centerOn(pendingCenter); pendingCenter = null }
  }
  const presence = () => { if(!busy()) drawWorld() };

  /* ---------- Zoom & Verschieben ---------- */
  const vpSize = () => { const r = $('#smvp').getBoundingClientRect(); return {w: r.width - ($('#smside').hidden ? 0 : $('#smside').offsetWidth), h: r.height} };
  function applyTf(){
    $('#smworld').style.transform = `translate(${Math.round(tf.x)}px,${Math.round(tf.y)}px) scale(${tf.k})`;
    const z = $('#smZoom'); if(z) z.textContent = Math.round(tf.k * 100) + ' %';
    clearTimeout(applyTf.t); applyTf.t = setTimeout(() => { try{ sessionStorage.setItem(TFKEY, JSON.stringify(tf)) }catch(e){} }, 300);
  }
  function fit(){
    const v = vpSize(), pad = 60;
    const k = Math.max(.15, Math.min(1, (v.w - pad*2) / Math.max(1, bounds.w), (v.h - pad*2 - 60) / Math.max(1, bounds.h)));
    tf = {k, x: (v.w - bounds.w * k) / 2, y: pad};
    applyTf();
  }
  function centerOn(id){
    const p = pos[id]; if(!p) return;
    const v = vpSize(), k = Math.max(tf ? tf.k : .8, .5);
    tf = {k, x: v.w/2 - (p.x + W/2) * k, y: Math.min(v.h * .3, v.h/2 - p.h*k/2) - p.y * k};
    applyTf();
  }
  function zoomAt(f, cx, cy){
    const k = Math.max(.12, Math.min(2.5, tf.k * f));
    tf = {k, x: cx - (cx - tf.x) * (k / tf.k), y: cy - (cy - tf.y) * (k / tf.k)};
    applyTf();
  }
  function wheel(e){
    e.preventDefault();
    const r = $('#smvp').getBoundingClientRect();
    if(e.ctrlKey || e.metaKey) zoomAt(Math.exp(-e.deltaY * .0025), e.clientX - r.left, e.clientY - r.top);
    else { tf = {...tf, x: tf.x - (e.shiftKey ? e.deltaY : e.deltaX), y: tf.y - (e.shiftKey ? 0 : e.deltaY)}; applyTf() }
  }

  /* ---------- Ziehen (nur Admin) und Verschieben der Ansicht ---------- */
  function down(e){
    if(e.button !== 0 || e.target.closest('button,input,a,textarea,select')) return;
    const bk = e.target.closest('.bk'), pch = e.target.closest('.pch'), pc = e.target.closest('.pc');
    if(isAdmin() && (bk || pch)){
      drag = {type: bk ? 'block' : 'page', id: bk ? bk.dataset.blk : pc.dataset.page, el: bk || pc, sx: e.clientX, sy: e.clientY, started: false};
      return;
    }
    if(pc) return;
    pan = {sx: e.clientX, sy: e.clientY, ox: tf.x, oy: tf.y, moved: false};
    $('#smvp').classList.add('panning');
  }
  function move(e){
    if(pan){
      const dx = e.clientX - pan.sx, dy = e.clientY - pan.sy;
      if(Math.abs(dx) + Math.abs(dy) > 4) pan.moved = true;
      tf = {...tf, x: pan.ox + dx, y: pan.oy + dy}; applyTf(); return;
    }
    if(!drag) return;
    if(!drag.started){
      if(Math.hypot(e.clientX - drag.sx, e.clientY - drag.sy) < 6) return;
      drag.started = true;
      const r = drag.el.getBoundingClientRect();
      const gh = drag.el.cloneNode(true); gh.className += ' smghost'; gh.removeAttribute('id');
      gh.style.cssText = `width:${drag.el.offsetWidth}px;left:0;top:0;transform:scale(${tf.k});` + (drag.type === 'block' ? `--bc:${drag.el.style.getPropertyValue('--bc')};--bt:${drag.el.style.getPropertyValue('--bt')}` : '');
      $('#map').appendChild(gh);
      drag.ghost = gh; drag.ox = e.clientX - r.left; drag.oy = e.clientY - r.top;
      drag.el.classList.add('dragsrc');
      $('#map').classList.add('dragging');
    }
    const mr = $('#map').getBoundingClientRect();
    drag.ghost.style.left = (e.clientX - mr.left - drag.ox) + 'px'; drag.ghost.style.top = (e.clientY - mr.top - drag.oy) + 'px';
    drag.target = target(e);
    showIndicator(drag.target);
    // Am Rand automatisch mitscrollen
    const v = $('#smvp').getBoundingClientRect(), edge = 40;
    const ax = e.clientX < v.left + edge ? 14 : e.clientX > v.right - edge ? -14 : 0, ay = e.clientY < v.top + edge ? 14 : e.clientY > v.bottom - edge ? -14 : 0;
    if(ax || ay){ tf = {...tf, x: tf.x + ax, y: tf.y + ay}; applyTf() }
  }
  function up(e){
    if(pan){ const moved = pan.moved; pan = null; $('#smvp').classList.remove('panning'); if(!moved && !e.target.closest('.pc,.smbar,.smside,.smpop,.smband')) { if(sel.page) select(null) } return }
    if(!drag) return;
    const d = drag; endDrag();
    if(!d.started) return;
    suppressClick = Date.now();
    if(d.target) drop(d, d.target);
  }
  function endDrag(){
    if(!drag) return;
    if(drag.ghost) drag.ghost.remove();
    drag.el.classList.remove('dragsrc');
    document.querySelectorAll('.dropin').forEach(x => x.classList.remove('dropin'));
    $('#smind').hidden = true; $('#map').classList.remove('dragging');
    drag = null;
  }
  const descendants = id => { const out = [id]; for(const p of G().PAGES) if(p.parent === id) out.push(...descendants(p.id)); return out };
  function target(e){
    const el = document.elementFromPoint(e.clientX, e.clientY); if(!el) return null;
    const g = G(), pages = g.PAGES;
    if(drag.type === 'page'){
      if(el.closest('.smband')) return {parent: null, section: 'footer', index: 9999, band: true};
      const pc = el.closest('.pc'); if(!pc) return null;
      const tp = g.byId[pc.dataset.page];
      if(!tp || descendants(drag.id).includes(tp.id)) return null;
      const r = pc.getBoundingClientRect(), fx = (e.clientX - r.left) / r.width;
      if(tp === visualRoot(pages)) return {parent: null, section: 'main', index: 9999, into: tp.id};
      const sib = pages.filter(p => p.parent === tp.parent && p.section === tp.section && p.id !== drag.id);
      const i = sib.indexOf(tp);
      if(fx < .25) return {parent: tp.parent, section: tp.section, index: i, side: 'before', at: tp.id};
      if(fx > .75) return {parent: tp.parent, section: tp.section, index: i + 1, side: 'after', at: tp.id};
      return {parent: tp.id, section: tp.section, index: 9999, into: tp.id};
    }
    const bk = el.closest('.bk'), pc = el.closest('.pc');
    if(!pc) return null;
    const page = pc.dataset.page, list = g.blocksOf(g.byId[page]).filter(b => b.id !== drag.id);
    if(bk && bk.dataset.blk !== drag.id){
      const r = bk.getBoundingClientRect(), before = e.clientY < r.top + r.height / 2;
      return {page, index: list.findIndex(b => b.id === bk.dataset.blk) + (before ? 0 : 1), at: bk.dataset.blk, side: before ? 'before' : 'after'};
    }
    if(bk) return null;
    return {page, index: list.length, into: page};
  }
  function showIndicator(t){
    document.querySelectorAll('.dropin').forEach(x => x.classList.remove('dropin'));
    const ind = $('#smind'); ind.hidden = true;
    if(!t) return;
    if(t.band){ $('#smband').classList.add('dropin'); return }
    if(t.into && !t.at){ const pc = document.querySelector(`.pc[data-page="${CSS.escape(t.into)}"]`); if(pc) pc.classList.add('dropin'); return }
    if(drag.type === 'page'){
      const p = pos[t.at]; if(!p) return;
      Object.assign(ind.style, {left: (t.side === 'before' ? p.x - GX/2 - 2 : p.x + W + GX/2 - 2) + 'px', top: p.y + 'px', width: '4px', height: p.h + 'px'}); ind.hidden = false;
    } else {
      const bk = document.querySelector(`.bk[data-blk="${CSS.escape(t.at)}"]`); if(!bk) return;
      const pc = bk.closest('.pc'), p = pos[pc.dataset.page];
      const y = p.y + bk.offsetTop + (t.side === 'before' ? -3 : bk.offsetHeight + 1);
      Object.assign(ind.style, {left: (p.x + 6) + 'px', top: y + 'px', width: (W - 12) + 'px', height: '3px'}); ind.hidden = false;
    }
  }
  function drop(d, t){
    const g = G();
    if(d.type === 'page'){
      const p = g.byId[d.id];
      const sib = g.PAGES.filter(x => x.parent === t.parent && x.section === t.section && x.id !== d.id);
      const idx = Math.min(t.index, sib.length);
      const same = p.parent === t.parent && p.section === t.section && g.PAGES.filter(x => x.parent === p.parent && x.section === p.section).indexOf(p) === idx;
      if(same) return;
      op([{op:'page.move', id: d.id, parent: t.parent, section: t.section, index: idx}], `„${p.title}“ verschoben`);
    } else {
      const cur = g.findBlock(d.id);
      if(cur && cur.page.id === t.page && g.blocksOf(cur.page).findIndex(b => b.id === d.id) === t.index) return;
      sel = {page: t.page, block: d.id}; setRoute();
      op([{op:'block.move', id: d.id, page: t.page, index: t.index}], 'Block verschoben');
    }
  }

  /* ---------- Speichern ---------- */
  async function op(ops, msg){
    const g = G();
    g.status('Speichert …');
    try{ const d = await g.api('map', {ops}); g.applyData(d); g.status('Gespeichert'); if(msg) g.toast(msg); g.view(); return d }
    catch(e){ g.toast(e.message); g.status('Nicht gespeichert'); if(e.status === 401) location.reload(); else { await g.sync(); g.view() } return null }
  }

  /* ---------- Auswahl & Seitenleiste ---------- */
  function setRoute(){
    const h = '#sitemap' + (sel.page ? '/' + sel.page + (sel.block ? '/' + sel.block : '') : '');
    history.replaceState(null, '', h); lastRoute = h.slice(1);
  }
  function select(page, block){
    const g = G();
    if(g.editing && g.editing !== block){ if(!confirm('Der Text wird gerade bearbeitet. Ungespeicherte Änderungen verwerfen?')) return; g.editing = null }
    sel = {page: page || null, block: block || null}; setRoute();
    const wasHidden = $('#smside').hidden;
    drawWorld(); drawSide();
    if(page && wasHidden !== $('#smside').hidden){ const p = pos[page], v = vpSize(); if(p && (p.x * tf.k + tf.x + W * tf.k > v.w)) centerOn(page) }
    g.sync();
  }
  const swatches = (attr, cur, list = PAL, none = 'Standard') =>
    `<div class="sw">${none ? `<button ${attr}="" class="none${!cur ? ' on' : ''}" title="${none}" aria-label="${none}">∅</button>` : ''}${list.map(([n, c]) => `<button ${attr}="${c}" style="background:${c}" class="${cur === c ? 'on' : ''}" title="${n}" aria-label="${n}"></button>`).join('')}</div>`;
  function drawSide(){
    const g = G(), side = $('#smside'), p = g.byId[sel.page];
    $('#map').classList.toggle('withside', !!p);
    if(!p){ side.hidden = true; side.innerHTML = ''; return }
    side.hidden = false;
    const chain = []; let c = p; while(c.parent && g.byId[c.parent]){ c = g.byId[c.parent]; chain.unshift(c) }
    const crumb = `<div class="crumb">${p.section === 'footer' ? 'Legal · ' : ''}${chain.map(x => `<a href="#sitemap/${esc(x.id)}">${esc(x.title)}</a> › `).join('')}${esc(p.title)}</div>`;
    const bl = g.blocksOf(p);
    const b = sel.block ? bl.find(x => x.id === sel.block) : null;
    if(sel.block && !b){ sel.block = null; setRoute() }
    let h = `<button class="x" data-smclose aria-label="Schließen" title="Schließen (Esc)">×</button>`;
    if(b){
      h += `<div class="crumb"><a href="#sitemap/${esc(p.id)}" data-smselpage="${esc(p.id)}">${esc(p.title)}</a> › Block</div>`;
      h += isAdmin() ? `<label class="l" for="smLabel">Name des Blocks</label><input class="fld" id="smLabel" value="${esc(b.label)}">${!b.added && b.origLabel && b.origLabel !== b.label ? `<p class="hint">Ursprünglich „${esc(b.origLabel)}“</p>` : ''}
        <label class="l">Farbe</label>${swatches('data-smbcolor', b.color)}` : `<h2>${esc(b.label)}</h2>`;
      h += `<p class="acts"><a class="btn" href="#${esc(p.id)}/${esc(b.id)}">Im Texteditor zeigen →</a></p>`;
      h += `<div class="smblk">${g.blockHTML({...b, page: p}, false)}</div>`;
      if(!isAdmin()) h += `<p class="hint">Struktur, Farben und Reihenfolge legt VOGELE fest. Texte und Anhänge können Sie hier direkt hinterlegen.</p>`;
    } else {
      const n = g.openCount(p);
      h += crumb;
      h += isAdmin() ? `<label class="l" for="smTitle">Seitentitel</label><input class="fld" id="smTitle" value="${esc(p.title)}">
        <label class="l">Farbe der Kopfzeile</label>${swatches('data-smpcolor', p.color)}` : `<h2>${esc(p.title)}</h2>`;
      h += `<p class="meta2">${bl.length} Blöcke · ${n ? n + ' mit offenen Fragen' : 'keine offenen Fragen'}</p>`;
      h += `<p class="acts"><a class="btn y2" href="#${esc(p.id)}">Seite bearbeiten →</a></p>`;
      h += `<div class="sl">${bl.map(x => `<button class="sli" data-smselblock="${esc(x.id)}"><span class="dot" style="background:${x.color || defColor(x)}"></span><span>${esc(x.label)}</span>${x.text && g.isOpen(x.text) ? '<i>!</i>' : ''}${!x.text ? '<small>leer</small>' : ''}</button>`).join('')}</div>`;
      if(isAdmin()) h += `<p class="acts"><button class="btn" data-smaddblock="${esc(p.id)}">+ Block</button><button class="btn" data-smaddpage="${esc(p.id)}">+ Unterseite</button>${p.created ? `<button class="btn" data-smdelpage="${esc(p.id)}">Seite löschen</button>` : ''}</p>
        <p class="hint">Ziehen Sie Seiten an der Kopfzeile: auf eine Seite = darunter einhängen, an den linken oder rechten Rand = daneben einreihen. Blöcke lassen sich innerhalb einer Seite und zwischen Seiten verschieben.</p>`;
    }
    side.innerHTML = h;
    if(g.editing && b && g.editing === b.id) g.setupEditor();
  }
  function drawBar(){
    $('#smbar').innerHTML = `<button data-smzoom="-1" title="Verkleinern (Strg + Mausrad)" aria-label="Verkleinern">−</button><span id="smZoom" class="z">${Math.round((tf ? tf.k : 1) * 100)} %</span><button data-smzoom="1" title="Vergrößern" aria-label="Vergrößern">+</button>
      <button data-smfit title="Ganze Sitemap zeigen">Einpassen</button><span class="sep"></span>
      <button data-smcompact class="${compact ? 'on' : ''}" title="Nur Seiten zeigen, Blöcke ausblenden">Nur Seiten</button>
      ${isAdmin() ? '<button data-smaddpage="" data-section="main" title="Seite auf oberster Ebene anlegen">+ Seite</button><button data-smbg class="' + (popOpen ? 'on' : '') + '" title="Hintergrund und Karten für diese Sitemap">Hintergrund</button>' : ''}
      <span class="sep"></span><button data-smshare title="Link auf diese Ansicht kopieren">Ansicht teilen</button>`;
  }
  function drawPop(){
    const pop = $('#smpop');
    if(!popOpen || !isAdmin()){ pop.hidden = true; return }
    const bg = G().MAP.bg, assets = G().MAP.assets || [];
    const t = bg.type || 'room';
    pop.hidden = false;
    pop.innerHTML = `<button class="x" data-smbg aria-label="Schließen">×</button><b>Hintergrund</b><span class="hint">gilt für alle, die diese Sitemap sehen</span>
      <div class="seg2">${[['room','Raum (dunkel)'],['light','Hell'],['color','Farbe'],['image','Bild']].map(([k, n]) => `<button data-smbgtype="${k}" class="${t === k ? 'on' : ''}">${n}</button>`).join('')}</div>
      ${t === 'color' ? `${swatches('data-smbgcolor', bg.color, BGPAL, '')}<label class="pick">Eigene Farbe <input type="color" id="bgPick" value="${esc(bg.color || '#3a3d40')}"></label>` : ''}
      ${t === 'image' ? `<div class="imgs">${assets.map(a => `<button data-smbgimg="${esc(a.id)}" class="${bg.image === a.id ? 'on' : ''}" title="${esc(a.name)}" style="background-image:url('${G().fileUrl(a)}')"></button>`).join('')}<button class="upl" data-smbgupload>+ Bild hochladen</button></div>
        <label class="pick">Abdunkeln <input type="range" id="bgDim" min="0" max="0.85" step="0.05" value="${bg.dim ?? .35}"></label>` : ''}
      <b>Karten</b><div class="seg2">${[['light','Hell'],['dark','Dunkel']].map(([k, n]) => `<button data-smcards="${k}" class="${(bg.cards || 'light') === k ? 'on' : ''}">${n}</button>`).join('')}</div>`;
  }

  async function addPage(parent, section, index){
    const o = {op:'page.add', parent: parent || null, section: section || 'main', title: 'Neue Seite'};
    if(index !== undefined) o.index = index;
    const d = await op([o], 'Seite angelegt');
    if(d && d.page){ sel = {page: d.page, block: null}; setRoute(); pendingCenter = d.page; G().view(); const i = $('#smTitle'); if(i){ i.focus(); i.select() } }
  }
  async function addBlock(page){
    const g = G(), before = Object.keys(g.edits.added || {});
    g.status('Speichert …');
    try{
      const d = await g.api('add', {page, label: 'Neuer Block', text: ''});
      g.applyData(d); g.status('Gespeichert');
      const id = Object.keys(g.edits.added || {}).find(k => !before.includes(k));
      if(id){ sel = {page, block: id}; setRoute() }
      g.view(); const i = $('#smLabel'); if(i){ i.focus(); i.select() }
      g.toast('Block angelegt – Name und Text eintragen');
    }catch(e){ g.toast(e.message) }
  }

  function click(e){
    if(Date.now() - suppressClick < 300) return;
    const g = G(), t = e.target.closest('button,[data-blk],.pc,a'); if(!t) return;
    const d = t.dataset;
    if('smclose' in d) return select(null);
    if(d.smselpage){ e.preventDefault(); return select(d.smselpage) }
    if(d.smselblock) return select(sel.page, d.smselblock);
    if(d.smaddblock !== undefined && isAdmin()) return addBlock(d.smaddblock);
    if(d.smaddpage !== undefined && isAdmin()) return addPage(d.smaddpage || null, d.section);
    if(d.smaddchild && isAdmin()){ const p = g.byId[d.smaddchild]; return addPage(p === visualRoot(g.PAGES) ? null : p.id, p.section) }
    if(d.smaddsib && isAdmin()){
      const p = g.byId[d.smaddsib], sib = g.PAGES.filter(x => x.parent === p.parent && x.section === p.section);
      return addPage(p.parent, p.section, sib.indexOf(p) + 1);
    }
    if(d.smdelpage){ const p = g.byId[d.smdelpage]; if(confirm(`Seite „${p.title}“ löschen?`)){ sel = {page: p.parent, block: null}; setRoute(); op([{op:'page.delete', id: p.id}], 'Seite gelöscht') } return }
    if(d.smpcolor !== undefined) return op([{op:'page.update', id: sel.page, color: d.smpcolor}]);
    if(d.smbcolor !== undefined) return op([{op:'block.update', id: sel.block, color: d.smbcolor}]);
    if(d.smzoom){ const v = vpSize(); return zoomAt(+d.smzoom > 0 ? 1.25 : .8, v.w/2, v.h/2) }
    if('smfit' in d) return fit();
    if('smcompact' in d){ compact = !compact; try{ localStorage.setItem(CMPKEY, compact ? '1' : '0') }catch(x){} applyBg(); drawWorld(); drawBar(); return }
    if('smbg' in d){ popOpen = !popOpen; drawBar(); drawPop(); return }
    if(d.smbgtype){ if(d.smbgtype === 'image' && !(g.MAP.assets || []).length){ $('#smFile').click(); return } return op([{op:'bg', type: d.smbgtype}]) }
    if(d.smbgcolor) return op([{op:'bg', type:'color', color: d.smbgcolor}]);
    if(d.smbgimg) return op([{op:'bg', type:'image', image: d.smbgimg}]);
    if('smbgupload' in d) return $('#smFile').click();
    if(d.smcards) return op([{op:'bg', cards: d.smcards}]);
    if('smshare' in d) return share();
    if(t.classList.contains('bk')) return select(d.page, d.blk);
    if(t.classList.contains('pc') && !e.target.closest('.smside')) return select(d.page);
  }
  function change(e){
    const g = G(), v = e.target.value.trim();
    if(e.target.id === 'smTitle' && sel.page && v && v !== g.byId[sel.page].title) op([{op:'page.update', id: sel.page, title: v}], 'Seitentitel gespeichert');
    if(e.target.id === 'smLabel' && sel.block && v){ const b = g.findBlock(sel.block); if(b && v !== b.label) op([{op:'block.update', id: sel.block, label: v}], 'Blockname gespeichert') }
    if(e.target.id === 'bgPick') op([{op:'bg', type:'color', color: e.target.value}]);
  }
  async function share(){
    const url = location.href, g = G();
    try{ await navigator.clipboard.writeText(url); g.toast('Link kopiert. Wer ihn öffnet, landet nach der Anmeldung genau hier.') }
    catch(e){ prompt('Link auf diese Ansicht:', url) }
  }
  document.addEventListener('keydown', e => {
    const bk = e.target.closest && e.target.closest('.bk');
    if(bk && (e.key === 'Enter' || e.key === ' ')){ e.preventDefault(); select(bk.dataset.page, bk.dataset.blk) }
  });

  const busy = () => !!((drag && drag.started) || pan || (document.activeElement && document.activeElement.closest && document.activeElement.closest('#smside input, #smpop input')));
  return {render, busy, presence, sel: () => ({...sel}), selPage: () => sel.page};
})();
