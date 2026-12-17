/* Vorschau ohne Server: ahmt api.php im Browser nach (localStorage). Alle Tabs dieses Browsers teilen die Daten,
   so lässt sich gleichzeitiges Arbeiten mit zwei Tabs ausprobieren. */
(() => {
  const BASE = window.__BASE__;
  const K = window.__MOCK_PREFIX__ || 'gtg-sm-preview-';
  const SYS = ['imprint','data-security','whistleblower','terms','cookies','404'];
  const now = () => Date.now();
  const get = (k, d) => { try{ const v = localStorage.getItem(K+k); return v ? JSON.parse(v) : d }catch(e){ return d } };
  const put = (k, v) => localStorage.setItem(K+k, JSON.stringify(v));
  const me = () => sessionStorage.getItem(K+'user') || '';
  const isAdmin = () => me() === 'vogele';
  const edits = () => { const e = get('edits', {}); return {blocks: e.blocks || {}, added: e.added || {}, files: e.files || {}} };
  const hash = s => { let h = 0; for(let i = 0; i < s.length; i++) h = (h * 31 + s.charCodeAt(i)) | 0; return String(h) };
  const stamp = () => hash(localStorage.getItem(K+'edits') || '');
  const baseBlocks = () => { const m = {}; for(const p of BASE) for(const b of p.blocks) m[b.id] = {page: p.id, label: b.label, text: b.text}; return m };
  class Fail extends Error { constructor(code, msg, extra){ super(msg); this.code = code; this.extra = extra } }
  const fail = (c, m, x) => { throw new Fail(c, m, x) };
  const rnd = n => [...crypto.getRandomValues(new Uint8Array(n))].map(b => b.toString(16).padStart(2, '0')).join('');
  const clean = h => {
    h = String(h || '').replace(/\r/g, '').replace(/<(script|style|iframe|object|embed|template)\b[\s\S]*?<\/\1\s*>/gi, '');
    h = h.replace(/<(\/?)([a-z0-9]+)\b[^>]*>/gi, (m, s, t) => /^(p|h2|h3|h6|strong|b|em|i|u|ul|ol|li|br)$/i.test(t) ? `<${s}${t.toLowerCase()}>` : '').trim();
    const d = document.createElement('div'); d.innerHTML = h;
    return d.textContent.trim() ? h : '';
  };
  const log = (action, id, page, label, old, nw, by) => { const h = get('history', []); h.push({at: now(), by, action, id, page, label, old, new: nw}); put('history', h.slice(-2000)) };

  function reconcile(m, e){
    const valid = {}, home = {};
    for(const p of BASE) for(const b of p.blocks){ valid[b.id] = 1; home[b.id] = p.id }
    for(const [id, a] of Object.entries(e.added)){ valid[id] = 1; home[id] = a.page }
    const ids = {}, pages = [];
    for(const p of m.pages){ if(!p.id || ids[p.id]) continue; ids[p.id] = 1; pages.push(p) }
    for(const bp of BASE) if(!ids[bp.id]){ ids[bp.id] = 1; pages.push({id: bp.id, title: bp.title, parent: null, section: 'main', blocks: []}) }
    const seen = {};
    for(const p of pages){
      p.parent = p.parent && ids[p.parent] && p.parent !== p.id ? p.parent : null;
      p.section = p.section === 'footer' ? 'footer' : 'main';
      p.blocks = (p.blocks || []).filter(b => b.id && valid[b.id] && !seen[b.id] && (seen[b.id] = 1));
    }
    const by = Object.fromEntries(pages.map((p, k) => [p.id, k]));
    for(const p of pages){ let c = p.parent, n = 0; while(c && n++ < 200){ if(c === p.id){ p.parent = null; break } c = pages[by[c]].parent } }
    for(const p of pages){ let c = p, n = 0; while(c.parent && n++ < 200) c = pages[by[c.parent]]; p.section = c.section }
    for(const id in valid) if(!seen[id] && pages.length) pages[by[home[id]] ?? 0].blocks.push({id});
    m.pages = pages; m.v = m.v || 0;
    return m;
  }
  function loadMap(e){
    let m = get('map', null);
    if(!m) m = {v: 0, at: 0, by: '', pages: BASE.length ? BASE.map(p => ({id: p.id, title: p.title, parent: p.parent || null, section: SYS.includes(p.id) ? 'footer' : 'main', blocks: p.blocks.map(b => ({id: b.id}))}))
      : [{id: 'home', title: 'Startseite', parent: null, section: 'main', blocks: [], created: true}]};
    m.bg = Object.assign({type: 'room', color: '#3a3d40', image: '', dim: .35, cards: 'light'}, m.bg || {}); m.assets = m.assets || [];
    return reconcile(m, e);
  }
  const pageIdx = (m, id) => { const k = m.pages.findIndex(p => p.id === id); if(k < 0) fail(404, 'Seite nicht gefunden – die Sitemap wurde inzwischen geändert.'); return k };
  const cleanColor = c => /^#[0-9a-f]{6}$/i.test(c || '') ? c.toLowerCase() : '';
  const descendants = (m, id) => [id, ...m.pages.filter(p => p.parent === id).flatMap(p => descendants(m, p.id))];
  function place(m, pg, index){
    const sib = m.pages.map((p, k) => [p, k]).filter(([p]) => p.parent === pg.parent && p.section === pg.section).map(([, k]) => k);
    let at;
    if(index < sib.length) at = sib[Math.max(0, index)];
    else if(sib.length) at = sib[sib.length - 1] + 1;
    else { at = m.pages.length; if(pg.parent) { const k = m.pages.findIndex(p => p.id === pg.parent); if(k >= 0) at = k + 1 } }
    m.pages.splice(at, 0, pg);
  }
  const files = get('files', {});

  function mapOps(m, e, ops, by, res){
    const bb = baseBlocks(), basePages = new Set(Object.values(bb).map(b => b.page));
    const title = id => (m.pages.find(p => p.id === id) || {}).title || id;
    const label = (id, mb = {}) => mb.label || (e.added[id] || {}).label || (bb[id] || {}).label || id;
    for(const op of ops.slice(0, 50)){
      const id = op.id;
      if(op.op === 'page.add'){
        const t = (op.title || '').trim().slice(0, 120) || 'Neue Seite', parent = op.parent || null;
        if(parent) pageIdx(m, parent);
        const nid = (t.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '') || 'seite').slice(0, 40) + '-' + rnd(3);
        const pg = {id: nid, title: t, parent, section: op.section === 'footer' ? 'footer' : 'main', blocks: [], created: true};
        if(parent) pg.section = m.pages[pageIdx(m, parent)].section;
        place(m, pg, op.index ?? 9999); res.page = nid;
        log('map', nid, nid, t, '', `Seite „${t}“ angelegt` + (parent ? ` unter „${title(parent)}“` : ''), by);
      } else if(op.op === 'page.move'){
        const k = pageIdx(m, id), pg = m.pages[k], parent = op.parent || null;
        if(parent && descendants(m, id).includes(parent)) fail(400, 'Eine Seite kann nicht unter sich selbst verschoben werden.');
        if(parent) pageIdx(m, parent);
        const old = pg.parent; m.pages.splice(k, 1); pg.parent = parent;
        pg.section = parent ? m.pages[pageIdx(m, parent)].section : (op.section === 'footer' ? 'footer' : 'main');
        place(m, pg, op.index ?? 9999);
        log('map', id, id, pg.title, old ? `unter „${title(old)}“` : 'oberste Ebene', `Seite „${pg.title}“ verschoben ` + (parent ? `unter „${title(parent)}“` : pg.section === 'footer' ? 'nach „Legal / Rechtliches“' : 'auf die oberste Ebene'), by);
      } else if(op.op === 'page.update'){
        const p = m.pages[pageIdx(m, id)], old = p.title;
        if(op.title != null) p.title = op.title.trim().slice(0, 120) || old;
        if('color' in op) p.color = cleanColor(op.color);
        if(op.title != null && p.title !== old) log('map', id, id, old, old, `Seite umbenannt in „${p.title}“`, by);
      } else if(op.op === 'page.delete'){
        const k = pageIdx(m, id), pg = m.pages[k];
        if(basePages.has(id)) fail(400, 'Diese Seite enthält vorbereitete Texte und kann nicht gelöscht werden. Verschieben geht.');
        if(m.pages.some(p => p.parent === id)) fail(400, 'Bitte zuerst die Unterseiten verschieben oder löschen.');
        for(const b of pg.blocks) if(bb[b.id] || clean((e.added[b.id] || {}).text) || (e.files[b.id] || []).length) fail(400, 'Auf der Seite stehen noch Blöcke mit Text oder Anhängen. Bitte zuerst verschieben oder löschen.');
        for(const b of pg.blocks) delete e.added[b.id];
        m.pages.splice(k, 1); log('map', id, id, pg.title, pg.title, `Seite „${pg.title}“ gelöscht`, by);
      } else if(op.op === 'block.move'){
        const to = pageIdx(m, op.page); let from = -1, mb = null;
        m.pages.forEach((p, k) => { const j = p.blocks.findIndex(b => b.id === id); if(j >= 0 && !mb){ from = k; mb = p.blocks.splice(j, 1)[0] } });
        if(!mb) fail(404, 'Block nicht gefunden – die Sitemap wurde inzwischen geändert.');
        const bl = m.pages[to].blocks; bl.splice(Math.max(0, Math.min(bl.length, op.index ?? 9999)), 0, mb);
        if(e.added[id]) e.added[id].page = m.pages[to].id;
        if(from !== to) log('map', id, m.pages[to].id, label(id, mb), `auf „${m.pages[from].title}“`, `Block verschoben auf „${m.pages[to].title}“`, by);
      } else if(op.op === 'block.update'){
        let hit = false;
        for(const p of m.pages) for(const b of p.blocks) if(b.id === id){
          hit = true; const old = label(id, b);
          if('color' in op) b.color = cleanColor(op.color);
          if(op.label != null){
            const lab = op.label.trim().slice(0, 120) || old;
            if(e.added[id]){ e.added[id].label = lab; delete b.label } else if(lab === (bb[id] || {}).label) delete b.label; else b.label = lab;
            if(lab !== old) log('map', id, p.id, old, old, `Block umbenannt in „${lab}“`, by);
          }
        }
        if(!hit) fail(404, 'Block nicht gefunden – die Sitemap wurde inzwischen geändert.');
      } else if(op.op === 'bg'){
        const bg = m.bg;
        if(['room','light','color','image'].includes(op.type)) bg.type = op.type;
        if(cleanColor(op.color)) bg.color = cleanColor(op.color);
        if(op.dim != null) bg.dim = Math.max(0, Math.min(.9, +op.dim));
        if(['light','dark'].includes(op.cards)) bg.cards = op.cards;
        if(op.image && m.assets.some(a => a.id === op.image)) bg.image = op.image;
      } else fail(400, 'Unbekannte Sitemap-Aktion');
    }
  }
  const readFile = f => new Promise((ok, no) => { const r = new FileReader(); r.onload = () => ok(r.result); r.onerror = no; r.readAsDataURL(f) });

  async function handle(action, method, body, form, params){
    if(action === 'login'){
      const u = String(body.user || '').trim().toLowerCase();
      if(!['vogele','gtg'].includes(u)) fail(401, 'Vorschau: Benutzer „vogele“ (Admin) oder „gtg“, Passwort beliebig.');
      sessionStorage.setItem(K+'user', u); return {ok: true, user: u, admin: u === 'vogele'};
    }
    if(action === 'logout'){ sessionStorage.removeItem(K+'user'); return {ok: true} }
    const user = me(); if(!user) fail(401, 'Bitte anmelden.');
    const admin = isAdmin();
    if(action === 'me') return {user, admin};
    let e = edits();
    if(method === 'GET'){
      if(action === 'state') return {pages: BASE, edits: e, map: loadMap(e), et: stamp(), now: now(), user, admin};
      if(action === 'sync'){
        const tab = String(params.get('tab') || ''), pres = get('presence', {}), t = now();
        for(const k in pres) if(t - pres[k].at > 25000) delete pres[k];
        if(tab) pres[tab] = {tab, view: params.get('view') || '', page: params.get('page') || '', sel: params.get('sel') || '', ed: params.get('ed') || '', user, at: t};
        put('presence', pres);
        const m = loadMap(e), res = {presence: Object.values(pres).filter(p => p.tab !== tab), et: stamp(), now: t, mv: m.v};
        if(+params.get('mv') !== m.v) res.map = m;
        if(params.get('et') !== res.et) res.edits = e;
        return res;
      }
      if(action === 'history'){ if(!admin) fail(403, 'Nur für Admins.'); return {entries: get('history', []).slice(-300).reverse()} }
      fail(400, 'Unbekannte Aktion');
    }
    const by = user, bb = baseBlocks();
    let m = loadMap(e), dirty = false; const res = {};
    if(['map','mapimg'].includes(action) && !admin) fail(403, 'Nur der Admin kann die Sitemap ändern.');
    const id = String((body || {}).id || (form && form.get('id')) || '');
    switch(action){
      case 'save': {
        const text = clean(body.text), prevAt = +body.baseAt || 0;
        if(e.added[id]){
          const cur = e.added[id];
          if(prevAt && cur.at !== prevAt) fail(409, 'conflict', {current: cur});
          const lab = body.label != null ? String(body.label).trim().slice(0, 120) : cur.label;
          e.added[id] = {...cur, text, label: lab || cur.label, at: now(), by}; log('save', id, cur.page, lab, cur.text, text, by); break;
        }
        if(!bb[id]) fail(404, 'Block nicht gefunden');
        const cur = e.blocks[id];
        if(prevAt !== ((cur || {}).at || 0)) fail(409, 'conflict', {current: cur || {text: bb[id].text, at: 0, by: ''}});
        const old = cur ? cur.text : bb[id].text;
        if(text === bb[id].text) delete e.blocks[id]; else e.blocks[id] = {text, at: now(), by};
        log(text === '' ? 'remove' : 'save', id, bb[id].page, bb[id].label, old, text, by); break;
      }
      case 'reset': { if(!bb[id]) fail(404, 'Block nicht gefunden'); const old = (e.blocks[id] || {}).text ?? bb[id].text; delete e.blocks[id]; log('reset', id, bb[id].page, bb[id].label, old, bb[id].text, by); break }
      case 'add': {
        const page = String(body.page || ''); const pi = pageIdx(m, page);
        const lab = String(body.label || '').trim().slice(0, 120) || 'Neuer Block', text = clean(body.text);
        const nid = page + '-new-' + rnd(4);
        e.added[nid] = {page, label: lab, text, at: now(), by, created: now()}; log('add', nid, page, lab, '', text, by);
        const bl = m.pages[pi].blocks; let idx = bl.length;
        const fi = bl.findIndex(b => /^Footer$/i.test(b.label || (bb[b.id] || e.added[b.id] || {}).label || '')); if(fi >= 0) idx = fi;
        bl.splice(idx, 0, {id: nid}); dirty = true; break;
      }
      case 'delete': { const cur = e.added[id]; if(!cur) fail(404, 'Nur selbst hinzugefügte Blöcke können gelöscht werden'); delete e.added[id]; log('delete', id, cur.page, cur.label, cur.text, '', by); for(const p of m.pages) p.blocks = p.blocks.filter(b => b.id !== id); dirty = true; break }
      case 'upload': {
        const f = form.get('file'); const blk = bb[id] || e.added[id]; if(!blk) fail(404, 'Block nicht gefunden');
        if(f.size > 3 * 1048576) fail(400, 'In der Vorschau gehen nur Dateien bis 3 MB (auf dem Server 25 MB).');
        const fid = rnd(12); files[fid] = await readFile(f); try{ put('files', files) }catch(x){ fail(400, 'Browser-Speicher voll') }
        (e.files[id] = e.files[id] || []).push({id: fid, name: f.name, size: f.size, at: now(), by}); log('attach', id, blk.page, blk.label, '', f.name, by); break;
      }
      case 'unattach': {
        const list = e.files[id] || [], gone = list.find(f => f.id === body.file); if(!gone) fail(404, 'Datei nicht gefunden');
        e.files[id] = list.filter(f => f.id !== body.file); if(!e.files[id].length) delete e.files[id];
        const blk = bb[id] || e.added[id] || {page: '', label: id}; log('unattach', id, blk.page, blk.label, gone.name, '', by); break;
      }
      case 'map': mapOps(m, e, body.ops || [], by, res); dirty = true; break;
      case 'mapimg': {
        const f = form.get('file'); if(!/\.(jpe?g|png|webp|gif)$/i.test(f.name)) fail(400, 'Bitte ein Bild wählen (JPG, PNG, WebP, GIF).');
        if(f.size > 3 * 1048576) fail(400, 'In der Vorschau gehen nur Bilder bis 3 MB (auf dem Server 25 MB).');
        const fid = rnd(12); files[fid] = await readFile(f); try{ put('files', files) }catch(x){ fail(400, 'Browser-Speicher voll') }
        m.assets.push({id: fid, name: f.name, size: f.size, at: now(), by}); m.bg = {...m.bg, type: 'image', image: fid};
        log('map', 'sitemap', '', 'Sitemap', '', `Hintergrundbild „${f.name}“`, by); dirty = true; break;
      }
      default: fail(400, 'Unbekannte Aktion');
    }
    put('edits', e);
    if(dirty){ m.v++; m.at = now(); m.by = by; m = reconcile(m, e); put('map', m) }
    return {ok: true, edits: e, map: m, et: stamp(), now: now(), ...res};
  }

  window.__mockFile = id => get('files', {})[id] || '';
  const realFetch = window.fetch.bind(window);
  window.fetch = async (url, opt = {}) => {
    const u = String(url);
    if(!u.startsWith('api.php')) return realFetch(url, opt);
    const params = new URLSearchParams(u.split('?')[1] || ''), action = params.get('action') || 'state';
    const method = opt.method || 'GET';
    const form = opt.body instanceof FormData ? opt.body : null;
    const body = !form && opt.body ? JSON.parse(opt.body) : {};
    let status = 200, data;
    try{ data = await handle(action, method, body, form, params) }
    catch(err){ if(!(err instanceof Fail)) console.error(err); status = err.code || 500; data = err.code === 409 ? {error: 'conflict', ...err.extra} : {error: err.message} }
    return new Response(JSON.stringify(data), {status, headers: {'Content-Type': 'application/json'}});
  };
})();
