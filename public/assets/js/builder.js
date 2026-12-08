/*
 * SasthoBazar visual page builder (Admin → Page Builder → editor).
 *
 * The page is a tree: containers → columns → widgets (a column may also hold one level of inner containers).
 * Left: widgets (drag onto the page, or click to add) and the navigator. Middle: the REAL page in an iframe
 * (?pb_canvas=1, same origin) - click anything to select it. Right: settings of the selected item.
 * Every change: undo step → the draft is saved (POST admin/builder/draft, cleaned on the server) → the page part
 * of the iframe is fetched again and swapped in. Visitors only see it after "Publish".
 */
(() => {
    'use strict';
    const D = JSON.parse(document.getElementById('pbeData').textContent);
    const S = D.schema;
    const T = D.t;
    const $ = (s, r = document) => r.querySelector(s);
    const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
    const copy = (o) => JSON.parse(JSON.stringify(o));
    /** h('div', {class, text, html, onclick, ...attrs}, ...children) */
    const h = (tag, attrs, ...kids) => {
        const el = document.createElement(tag);
        for (const [k, v] of Object.entries(attrs || {})) {
            if (v === null || v === undefined || v === false) continue;
            if (k === 'class') el.className = v;
            else if (k === 'text') el.textContent = v;
            else if (k === 'html') el.innerHTML = v;
            else if (k.startsWith('on') && typeof v === 'function') el.addEventListener(k.slice(2), v);
            else el.setAttribute(k, v === true ? '' : v);
        }
        for (const k of kids.flat(3)) {
            if (k !== null && k !== undefined && k !== false) el.append(k.nodeType ? k : document.createTextNode(String(k)));
        }
        return el;
    };
    const icon = (n) => h('i', { class: 'bi ' + (n || 'bi-square') });
    const imgUrl = (v) => (/^https:\/\//.test(v) ? v : D.base + v);
    const validLink = (l) => l === '' || /^https?:\/\/[^\s<>"]+$/i.test(l) || /^(tel:\+?[0-9]+|mailto:[^\s<>"]+)$/i.test(l)
        || (/^\/?[A-Za-z0-9._~\-/?=&%#+]*$/.test(l) && !l.startsWith('//'));

    let tree = D.tree;
    let sel = null;            // selected node id
    let insertTarget = null;   // column chosen with its "+" (next widget goes there)
    let hist = [];
    let fut = [];
    let lastEdit = { k: '', t: 0 };
    let frame = $('#pbeFrame');
    let fdoc = null;
    let fwin = null;
    let drag = null;           // {kind: 'new'|'container'|'inner'|'move', widget, id}
    let dropAt = null;
    let pendingScroll = null;
    let tab = 'content';
    let live = !!D.live;

    /* ================================================================ tree helpers */
    const uid = () => 'n' + Math.random().toString(36).slice(2, 12).replace(/[^a-z0-9]/g, '0').padEnd(10, '0');
    function walk(list, fn, parent = null) {
        list.forEach((n, i) => { fn(n, list, i, parent); if (n.children) walk(n.children, fn, n); });
    }
    function find(id) {
        let r = null;
        if (id) walk(tree.sections, (n, list, index, parent) => { if (n.id === id) r = { node: n, list, index, parent }; });
        return r;
    }
    /** nodes from the top container down to id */
    function path(id) {
        const out = [];
        const rec = (list, trail) => {
            for (const n of list) {
                const t = trail.concat(n);
                if (n.id === id) { out.push(...t); return true; }
                if (n.children && rec(n.children, t)) return true;
            }
            return false;
        };
        rec(tree.sections, []);
        return out;
    }
    function reId(n) { n.id = uid(); (n.children || []).forEach(reId); return n; }
    const newWidget = (type) => ({ id: uid(), type: 'widget', widget: type, settings: copy(S.widgets[type].defaults) });
    function newColumn(w, wt, wm, kids) {
        const s = copy(S.columnDefaults);
        s.w = String(w); s.wt = String(wt === w ? 0 : wt); s.wm = String(wm);
        return { id: uid(), type: 'column', settings: s, children: kids || [] };
    }
    function newContainer(preset, kids) {
        const ws = S.presets[preset] || [12];
        const n = ws.length;
        return { id: uid(), type: 'container', settings: copy(S.containerDefaults),
            children: ws.map((w, i) => newColumn(w, n >= 3 ? (n === 6 ? 4 : 6) : w, n >= 4 ? 6 : 12, i === 0 && kids ? kids : [])) };
    }
    const isInnerNode = (id) => path(id).length > 2;            // container inside a column
    const isInnerCol = (colId) => path(colId).length > 2;        // column of an inner container
    function nameOf(n) {
        if (!n) return '';
        if (n.type === 'widget') return (S.widgets[n.widget] || {}).label || n.widget;
        if (n.type === 'column') return T.column;
        const l = String(n.settings.label || '').trim();
        return l || (isInnerNode(n.id) ? T.inner : T.container);
    }
    /** does this item hold the page's own content (cart, product list ...)? It cannot be removed, hidden or copied. */
    const holdsFixed = (n) => !!n && ((n.type === 'widget' && !!(S.widgets[n.widget] || {}).fixed) || (n.children || []).some(holdsFixed));
    const iconOf = (n) => (n.type === 'widget' ? (S.widgets[n.widget] || {}).icon : n.type === 'column' ? 'bi-layout-three-columns' : 'bi-layout-split');

    /* ================================================================ history + saving */
    const snap = () => JSON.stringify(tree);
    function push() { hist.push(snap()); if (hist.length > 100) hist.shift(); fut = []; }
    /** a structural change: one undo step */
    function change(fn, opt = {}) { push(); lastEdit = { k: '', t: 0 }; fn(); after(opt); }
    /** typing in a field: quick edits of the same field are one undo step */
    function edit(key, fn, opt = {}) {
        const now = Date.now();
        if (lastEdit.k !== key || now - lastEdit.t > 1200) push();
        lastEdit = { k: key, t: now };
        fn();
        after(Object.assign({ panel: false, delay: 600 }, opt));
    }
    function after(opt) {
        uiHistory();
        renderNav();
        if (opt.panel !== false) renderPanel();
        queue(opt.delay);
    }
    function undo() { if (!hist.length) return; fut.push(snap()); tree = JSON.parse(hist.pop()); if (!find(sel)) sel = null; lastEdit = { k: '', t: 0 }; after({}); }
    function redo() { if (!fut.length) return; hist.push(snap()); tree = JSON.parse(fut.pop()); if (!find(sel)) sel = null; lastEdit = { k: '', t: 0 }; after({}); }
    function uiHistory() {
        $('[data-pbe-undo]').disabled = !hist.length;
        $('[data-pbe-redo]').disabled = !fut.length;
    }

    let timer = null;
    let busy = false;
    let again = false;
    let unsaved = false;
    function queue(delay = 150) {
        unsaved = true;
        status('saving');
        clearTimeout(timer);
        timer = setTimeout(sync, delay);
    }
    async function post(url, body) {
        let res;
        try {
            res = await fetch(url, { method: 'POST', credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': D.csrf }, body: JSON.stringify(body) });
        } catch (e) {
            return { ok: false, error: T.failed };
        }
        let d = {};
        try { d = await res.json(); } catch (e) { d = {}; }
        d.ok = res.ok && d.ok !== false;
        if (!d.ok && !d.error) d.error = T.failed;
        return d;
    }
    async function sync() {
        if (busy) { again = true; return; }
        busy = true;
        again = false;
        const r = await post(D.urls.draft, { page: D.page, tree });
        if (r.ok) {
            unsaved = again;
            state(live, r.changed);
            try { await refreshCanvas(); } catch (e) { /* the iframe reloads next time */ }
            status(again ? 'saving' : 'saved');
        } else {
            status('error', r.error);
        }
        busy = false;
        if (again) sync();
    }
    function status(s, msg) {
        const el = $('[data-pbe-status]');
        el.className = 'pbe-status is-' + s;
        el.innerHTML = '';
        el.append(icon(s === 'saving' ? 'bi-arrow-repeat' : s === 'saved' ? 'bi-cloud-check' : 'bi-exclamation-triangle'), ' ',
            s === 'saving' ? T.saving : s === 'saved' ? T.saved : (msg || T.save_failed));
        if (s === 'error') el.append(' ', h('button', { type: 'button', class: 'btn btn-link btn-sm p-0 text-white', onclick: () => queue(0) }, '↻'));
    }
    function state(isLive, changed) {
        live = isLive;
        const el = $('[data-pbe-state]');
        el.className = 'pbe-state ' + (!isLive ? 'is-old' : changed ? 'is-changed' : 'is-live');
        el.textContent = !isLive ? T.not_live : changed ? T.unpublished : T.live;
        $('[data-pbe-oldnote]').hidden = isLive;
        $('[data-pbe-unpublish]').hidden = !isLive;
    }

    /* ================================================================ canvas (iframe) */
    async function refreshCanvas() {
        if (!fdoc) return;
        const res = await fetch(D.canvasUrl, { credentials: 'same-origin', headers: { 'X-Pb-Canvas': '1' } });
        const html = await res.text();
        const doc = new DOMParser().parseFromString(html, 'text/html');
        const fresh = doc.querySelector('[data-pb-root]');
        const cur = fdoc.querySelector('[data-pb-root]');
        if (!fresh || !cur) { reloadFrame(); return; }
        const node = fdoc.importNode(fresh, true);
        cur.replaceWith(node);
        try { fdoc.dispatchEvent(new fwin.CustomEvent('sb:content', { detail: node })); } catch (e) { /* old page script */ }
        ov.update();
        if (pendingScroll) {
            const el = fdoc.querySelector('[data-pb-id="' + pendingScroll + '"]');
            if (el) el.scrollIntoView({ behavior: 'smooth', block: 'center' });
            pendingScroll = null;
        }
    }
    function reloadFrame() {
        $('#pbeStage').classList.add('is-loading');
        const y = fwin ? fwin.scrollY : 0;
        frame.addEventListener('load', () => { try { fwin.scrollTo(0, y); } catch (e) { /* ignore */ } }, { once: true });
        frame.src = D.canvasUrl + '&_=' + Date.now();
    }
    function onFrameLoad() {
        if (fdoc === frame.contentDocument) return; // already set up
        fwin = frame.contentWindow;
        fdoc = frame.contentDocument;
        $('#pbeStage').classList.remove('is-loading');
        if (!fdoc) return;
        if (!fdoc.querySelector('[data-pb-root]')) toast(T.canvas_old, true);
        bindFrame();
        ov.init();
        ov.update();
    }
    frame.addEventListener('load', onFrameLoad);
    // the page may have finished loading before this script (Bootstrap comes from a CDN first)
    try {
        const d0 = frame.contentDocument;
        if (d0 && d0.readyState === 'complete' && d0.URL !== 'about:blank') onFrameLoad();
    } catch (e) { /* not ready */ }

    function bindFrame() {
        fdoc.addEventListener('click', onFrameClick, true);
        fdoc.addEventListener('submit', (e) => e.preventDefault(), true);
        fdoc.addEventListener('mouseover', (e) => {
            const root = fdoc.querySelector('[data-pb-root]');
            const n = e.target.closest ? e.target.closest('[data-pb-id]') : null;
            ov.hover(n && root && root.contains(n) ? n : null);
        });
        fdoc.addEventListener('mouseleave', () => ov.hover(null));
        fdoc.addEventListener('dragstart', (e) => {
            const g = e.target.closest ? e.target.closest('[data-ov-drag]') : null;
            if (!g) { e.preventDefault(); return; } // no native dragging of pictures / links on the page
            drag = { kind: 'move', id: g.dataset.ovDrag };
            e.dataTransfer.setData('text/plain', 'pbe');
            e.dataTransfer.effectAllowed = 'move';
            const el = fdoc.querySelector('[data-pb-id="' + drag.id + '"]');
            if (el) { try { e.dataTransfer.setDragImage(el, 20, 20); } catch (x) { /* ignore */ } }
            dragging(true);
        });
        fdoc.addEventListener('dragend', endDrag);
        fdoc.addEventListener('dragover', onDragOver);
        fdoc.addEventListener('drop', onDrop);
        fdoc.addEventListener('dragleave', (e) => { if (!e.relatedTarget) ov.line(null); });
        fdoc.addEventListener('keydown', onKey);
        fdoc.addEventListener('load', () => ov.update(), true); // pictures change sizes
        fwin.addEventListener('resize', () => ov.update());
    }

    function onFrameClick(e) {
        const t = e.target;
        const tool = t.closest('[data-ov-act]');
        if (tool) { e.preventDefault(); e.stopPropagation(); act(tool.dataset.ovAct, tool.closest('[data-ov-for]').dataset.ovFor); return; }
        const preset = t.closest('[data-pb-preset]');
        if (preset) { e.preventDefault(); e.stopPropagation(); addContainer(+preset.dataset.pbPreset, tree.sections.length); return; }
        const root = fdoc.querySelector('[data-pb-root]');
        e.preventDefault(); // nothing on the page navigates while editing
        e.stopPropagation();
        if (!root || !root.contains(t)) { select(null); return; }
        const add = t.closest('[data-pb-col-add]');
        if (add) {
            const col = add.closest('[data-pb-type="column"]');
            select(col.dataset.pbId);
            insertTarget = col.dataset.pbId;
            leftTab('widgets');
            flashWidgets();
            return;
        }
        const n = t.closest('[data-pb-id]');
        select(n ? n.dataset.pbId : null);
    }

    /* overlays drawn inside the iframe: hover outline, selected outline + toolbar, drop line */
    const ov = {
        init() {
            const mk = (cls) => { const d = fdoc.createElement('div'); d.className = cls; fdoc.body.appendChild(d); return d; };
            this.hov = mk('pbe-ov pbe-ov-hover');
            this.sel = mk('pbe-ov pbe-ov-sel');
            this.drop = mk('pbe-ov-drop');
            this.hov.hidden = this.sel.hidden = this.drop.hidden = true;
            clearInterval(this.iv);
            this.iv = setInterval(() => this.update(), 700);
        },
        place(box, el) {
            const r = el.getBoundingClientRect();
            box.style.top = (r.top + fwin.scrollY) + 'px';
            box.style.left = (r.left + fwin.scrollX) + 'px';
            box.style.width = r.width + 'px';
            box.style.height = Math.max(r.height, 8) + 'px';
        },
        hover(el) {
            if (!this.hov) return;
            if (!el || el.dataset.pbId === sel) { this.hov.hidden = true; return; }
            this.hov.hidden = false;
            this.hov.dataset.kind = el.dataset.pbType;
            this.hov.innerHTML = '<span class="pbe-ov-tag">' + esc(el.dataset.pbName || '') + '</span>';
            this.place(this.hov, el);
        },
        update() {
            if (!this.sel || !fdoc) return;
            const el = sel ? fdoc.querySelector('[data-pb-id="' + sel + '"]') : null;
            if (!el) { this.sel.hidden = true; return; }
            const f = find(sel);
            if (!f) { this.sel.hidden = true; return; }
            if (this.sel.dataset.ovFor !== sel || this.sel.dataset.ovHidden !== String(!!f.node.hidden)) this.bar(f);
            this.sel.hidden = false;
            this.place(this.sel, el);
        },
        bar(f) {
            const n = f.node;
            const b = (a, ic, title) => '<button type="button" data-ov-act="' + a + '" title="' + esc(title) + '" aria-label="' + esc(title) + '"><i class="bi ' + ic + '"></i></button>';
            let html = '';
            if (n.type !== 'column') html += '<span class="pbe-ov-grip" draggable="true" data-ov-drag="' + n.id + '" title="' + esc(T.drag) + '"><i class="bi bi-arrows-move"></i></span>';
            html += '<span class="pbe-ov-name">' + esc(nameOf(n)) + '</span>';
            if (n.type !== 'container' || isInnerNode(n.id)) html += b('parent', 'bi-arrow-90deg-up', T.select_parent);
            if (n.type === 'column') html += b('add', 'bi-plus-lg', T.add_widget);
            html += b('up', n.type === 'column' ? 'bi-arrow-left' : 'bi-arrow-up', T.move_up) + b('down', n.type === 'column' ? 'bi-arrow-right' : 'bi-arrow-down', T.move_down);
            if (!holdsFixed(n)) {
                html += b('dup', 'bi-copy', T.duplicate);
                if (n.type !== 'column') html += b('hide', n.hidden ? 'bi-eye-slash' : 'bi-eye', n.hidden ? T.show : T.hide);
                html += b('del', 'bi-trash3', T.delete);
            } else html += '<span class="pbe-ov-lock" title="' + esc(T.fixed_part) + '"><i class="bi bi-lock-fill"></i></span>';
            this.sel.dataset.ovFor = n.id;
            this.sel.dataset.ovHidden = String(!!n.hidden);
            this.sel.dataset.kind = n.type;
            this.sel.innerHTML = '<div class="pbe-ov-bar" data-ov-for="' + n.id + '">' + html + '</div>';
        },
        line(l) {
            if (!this.drop) return;
            if (!l) { this.drop.hidden = true; return; }
            this.drop.hidden = false;
            this.drop.style.top = (l.y + fwin.scrollY - 2) + 'px';
            this.drop.style.left = (l.x + fwin.scrollX) + 'px';
            this.drop.style.width = l.w + 'px';
        },
    };
    function esc(s) { return String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c])); }

    /* ================================================================ drag & drop */
    function dragging(on) {
        document.body.classList.toggle('pbe-dragging', on);
        if (fdoc) fdoc.body.classList.toggle('pbe-dragging', on);
    }
    function endDrag() { drag = null; dropAt = null; ov.line(null); dragging(false); }
    function onDragOver(e) {
        if (!drag) return;
        const t = dropTarget(e.clientX, e.clientY);
        dropAt = t;
        if (!t) { ov.line(null); return; }
        e.preventDefault();
        e.dataTransfer.dropEffect = drag.kind === 'move' ? 'move' : 'copy';
        ov.line(t.line);
    }
    function onDrop(e) {
        if (!drag) return;
        e.preventDefault();
        const t = dropAt;
        const d = drag;
        endDrag();
        if (t) applyDrop(d, t);
    }
    /** where a dragged thing would land: {col, index} in a column or {root: index} between page sections */
    function dropTarget(x, y) {
        const root = fdoc.querySelector('[data-pb-root]');
        if (!root) return null;
        const el = fdoc.elementFromPoint(x, y);
        if (!el) return null;
        const moving = drag.kind === 'move' ? find(drag.id) : null;
        if (drag.kind === 'move' && !moving) return null;
        const what = moving ? (moving.node.type === 'container' ? (moving.parent ? 'inner' : 'container') : 'widget') : (drag.kind === 'new' ? 'widget' : drag.kind);
        const between = (items, fallback) => {
            let idx = items.length;
            let ref = null;
            for (let i = 0; i < items.length; i++) {
                const r = items[i].getBoundingClientRect();
                if (y < r.top + r.height / 2) { idx = i; ref = items[i]; break; }
            }
            const box = (ref || items[items.length - 1] || fallback).getBoundingClientRect();
            return { idx, line: { x: box.left, y: ref ? box.top - 2 : (items.length ? box.bottom + 2 : box.top + Math.min(box.height / 2, 30)), w: box.width } };
        };
        const rootLevel = () => {
            const b = between(Array.from(root.children).filter((c) => c.dataset.pbType === 'container'), root);
            return { root: b.idx, line: b.line };
        };
        if (what === 'container') return rootLevel();
        const col = el.closest('[data-pb-type="column"]');
        if (!col || !root.contains(col)) return what === 'widget' || what === 'inner' ? (el.closest('[data-pb-root]') ? rootLevel() : null) : null;
        if (what === 'inner' && col.closest('.pb-inner-sec')) return null; // no containers inside inner containers
        if (moving) {
            const me = fdoc.querySelector('[data-pb-id="' + drag.id + '"]');
            if (me && me.contains(col)) return null; // not into itself
        }
        const inner = col.querySelector(':scope > .pb-col-in');
        const b = between(Array.from(inner.children).filter((c) => c.dataset.pbId), inner);
        return { col: col.dataset.pbId, index: b.idx, line: b.line };
    }
    function applyDrop(d, t) {
        if (d.kind === 'new') { addWidget(d.widget, t.col ? { col: t.col, index: t.index } : { root: t.root }); return; }
        if (d.kind === 'container') { addContainer(0, t.root); return; }
        if (d.kind === 'inner') { addInner(t.col ? { col: t.col, index: t.index } : null); return; }
        const f = find(d.id);
        if (!f) return;
        change(() => {
            const node = f.list.splice(f.index, 1)[0];
            if (t.col) {
                const c = find(t.col).node;
                let i = t.index;
                if (c.children === f.list && f.index < i) i--;
                c.children.splice(i, 0, node);
            } else {
                let i = t.root;
                if (tree.sections === f.list && f.index < i) i--;
                tree.sections.splice(i, 0, node.type === 'widget' ? newContainer(0, [node]) : node);
            }
        });
        select(d.id);
    }

    /* ================================================================ actions */
    function smartTarget() {
        if (insertTarget && find(insertTarget)) { const id = insertTarget; insertTarget = null; return { col: id }; }
        const f = find(sel);
        if (f) {
            if (f.node.type === 'column') return { col: f.node.id };
            if (f.parent && f.parent.type === 'column') return { col: f.parent.id, index: f.index + 1 };
            if (f.node.type === 'container') return { root: f.index + 1 };
        }
        return { root: tree.sections.length };
    }
    function addWidget(type, target) {
        const w = newWidget(type);
        const t = target || smartTarget();
        change(() => {
            if (t.col) { const c = find(t.col).node; c.children.splice(t.index ?? c.children.length, 0, w); }
            else tree.sections.splice(t.root ?? tree.sections.length, 0, newContainer(0, [w]));
        });
        select(w.id, true);
    }
    function addContainer(preset, at) {
        const c = newContainer(preset);
        if (at === undefined || at === null) { const top = sel ? path(sel)[0] : null; at = top ? tree.sections.indexOf(top) + 1 : tree.sections.length; }
        change(() => { tree.sections.splice(at, 0, c); });
        select(c.id, true);
    }
    function addInner(target) {
        const t = target || smartTarget();
        if (!t.col || isInnerCol(t.col)) { toast(T.inner_where, true); return; }
        const c = newContainer(1);
        c.settings.margin = 'none';
        change(() => { const col = find(t.col).node; col.children.splice(t.index ?? col.children.length, 0, c); });
        select(c.id, true);
    }
    function act(a, id) {
        const f = find(id);
        if (!f) return;
        const n = f.node;
        if (['dup', 'del', 'hide'].includes(a) && holdsFixed(n)) { toast(T.fixed_part, true); return; }
        switch (a) {
            case 'up': if (f.index > 0) change(() => f.list.splice(f.index - 1, 0, f.list.splice(f.index, 1)[0])); break;
            case 'down': if (f.index < f.list.length - 1) change(() => f.list.splice(f.index + 1, 0, f.list.splice(f.index, 1)[0])); break;
            case 'dup': {
                if (n.type === 'column' && f.list.length >= 6) { toast(T.last_column, true); break; }
                const c = reId(copy(n));
                change(() => f.list.splice(f.index + 1, 0, c));
                select(c.id, true);
                break;
            }
            case 'del':
                if (n.type === 'column' && f.list.length === 1) { toast(T.last_column, true); break; }
                change(() => f.list.splice(f.index, 1));
                select(null);
                toast(T.deleted, false, { label: T.undo, fn: undo });
                break;
            case 'hide': change(() => { if (n.hidden) delete n.hidden; else n.hidden = true; }); break;
            case 'add': insertTarget = id; leftTab('widgets'); flashWidgets(); break;
            case 'parent': { const p = path(id); if (p.length > 1) select(p[p.length - 2].id, true); break; }
        }
    }
    function select(id, scroll) {
        if (id !== sel) tab = 'content';
        sel = id && find(id) ? id : null;
        if (insertTarget && insertTarget !== sel) insertTarget = null;
        renderPanel();
        markNav();
        if (ov.sel) ov.update();
        if (scroll && sel) {
            pendingScroll = sel;
            const el = fdoc && fdoc.querySelector('[data-pb-id="' + sel + '"]');
            if (el) { el.scrollIntoView({ behavior: 'smooth', block: 'center' }); pendingScroll = null; }
        }
    }
    /* copy / paste (works across pages: kept in this browser) */
    function copyNode(id) {
        const f = find(id);
        if (!f || f.node.type === 'column') return;
        if (holdsFixed(f.node)) { toast(T.fixed_part, true); return; }
        try { localStorage.setItem('pbeClip', JSON.stringify(f.node)); toast(T.copied); } catch (e) { /* private mode */ }
    }
    function pasteNode() {
        let n = null;
        try { n = JSON.parse(localStorage.getItem('pbeClip') || 'null'); } catch (e) { n = null; }
        if (!n || !n.type || holdsFixed(n)) { toast(T.nothing_to_paste, true); return; }
        n = reId(n);
        if (n.type === 'widget') {
            if (!S.widgets[n.widget]) { toast(T.nothing_to_paste, true); return; }
            const t = smartTarget();
            change(() => {
                if (t.col) { const c = find(t.col).node; c.children.splice(t.index ?? c.children.length, 0, n); }
                else tree.sections.splice(t.root, 0, newContainer(0, [n]));
            });
        } else {
            const top = sel ? path(sel)[0] : null;
            change(() => tree.sections.splice(top ? tree.sections.indexOf(top) + 1 : tree.sections.length, 0, n));
        }
        select(n.id, true);
        toast(T.pasted);
    }

    /* ================================================================ left panel */
    function leftTab(name) {
        $$('[data-pbe-ltab]').forEach((b) => b.classList.toggle('on', b.dataset.pbeLtab === name));
        $$('[data-pbe-lpane]').forEach((p) => { p.hidden = p.dataset.pbeLpane !== name; });
    }
    $$('[data-pbe-ltab]').forEach((b) => b.addEventListener('click', () => leftTab(b.dataset.pbeLtab)));
    function flashWidgets() {
        const box = $('[data-pbe-widgets]');
        box.classList.remove('flash');
        void box.offsetWidth;
        box.classList.add('flash');
        toast(T.widgets_where);
    }
    function tile(payload, ic, label, desc) {
        const el = h('button', { type: 'button', class: 'pbe-tile', draggable: 'true', title: desc || label, 'data-search': (label + ' ' + (desc || '')).toLowerCase() },
            icon(ic), h('span', null, label));
        el.addEventListener('dragstart', (e) => {
            drag = Object.assign({}, payload);
            e.dataTransfer.setData('text/plain', 'pbe');
            e.dataTransfer.effectAllowed = 'copy';
            dragging(true);
        });
        el.addEventListener('dragend', endDrag);
        el.addEventListener('click', () => {
            if (payload.kind === 'new') addWidget(payload.widget);
            else if (payload.kind === 'container') addContainer(0);
            else addInner();
        });
        return el;
    }
    function renderWidgets() {
        const box = $('[data-pbe-widgets]');
        box.innerHTML = '';
        for (const [g, label] of S.groups) {
            const tiles = [];
            if (g === 'layout') {
                tiles.push(tile({ kind: 'container' }, 'bi-layout-split', T.container, ''));
                tiles.push(tile({ kind: 'inner' }, 'bi-columns-gap', T.inner, ''));
            }
            for (const [type, w] of Object.entries(S.widgets)) {
                if (w.group === g && !w.fixed) tiles.push(tile({ kind: 'new', widget: type }, w.icon, w.label, w.desc));
            }
            if (!tiles.length) continue;
            box.append(h('div', { class: 'pbe-wgroup' }, h('div', { class: 'pbe-wgroup-title' }, label), h('div', { class: 'pbe-tiles' }, tiles)));
        }
    }
    $('[data-pbe-wsearch]').addEventListener('input', (e) => {
        const q = e.target.value.trim().toLowerCase();
        $$('.pbe-tile').forEach((t) => { t.hidden = q !== '' && !t.dataset.search.includes(q); });
        $$('.pbe-wgroup').forEach((g) => { g.hidden = !$$('.pbe-tile', g).some((t) => !t.hidden); });
    });

    function renderNav() {
        const box = $('#pbeNav');
        box.innerHTML = '';
        if (!tree.sections.length) { box.append(h('p', { class: 'small text-muted p-3 mb-0' }, T.nav_empty)); return; }
        const rec = (list, depth) => h('ul', { class: 'pbe-nav-tree' }, list.map((n) => h('li', null,
            h('div', { class: 'pbe-nav-row' + (n.hidden ? ' is-off' : ''), 'data-id': n.id, style: 'padding-left:' + (8 + depth * 14) + 'px', onclick: () => select(n.id, true) },
                icon(iconOf(n)), h('span', { class: 'pbe-nav-name' }, nameOf(n)),
                n.type !== 'column' ? h('button', { type: 'button', class: 'pbe-nav-eye', title: n.hidden ? T.show : T.hide,
                    onclick: (e) => { e.stopPropagation(); act('hide', n.id); } }, icon(n.hidden ? 'bi-eye-slash' : 'bi-eye')) : null),
            n.children && n.children.length ? rec(n.children, depth + 1) : null)));
        box.append(rec(tree.sections, 0));
        markNav();
    }
    function markNav() { $$('.pbe-nav-row').forEach((r) => r.classList.toggle('is-sel', r.dataset.id === sel)); }

    /* ================================================================ right panel (settings) */
    function renderPanel() {
        const box = $('#pbePanel');
        const top = box.scrollTop;
        box.innerHTML = '';
        const f = find(sel);
        if (!f) {
            box.append(h('div', { class: 'pbe-p-empty' }, icon('bi-hand-index'), h('b', null, T.pick_title), h('p', null, T.pick_hint),
                h('ul', null, T.pick_tips.split('|').map((x) => h('li', null, x)))));
            return;
        }
        const n = f.node;
        const fields = n.type === 'widget' ? S.widgets[n.widget].fields : n.type === 'column' ? S.column : S.container;
        const tabs = ['content', 'style', 'advanced'].filter((t) => fields.some((x) => (x.tab || 'content') === t));
        if (!tabs.includes(tab)) tab = tabs[0];
        const btn = (ic, title, fn, cls = '') => h('button', { type: 'button', class: 'pbe-icon-btn ' + cls, title, 'aria-label': title, onclick: fn }, icon(ic));
        box.append(h('div', { class: 'pbe-p-head' },
            h('div', { class: 'pbe-crumbs' }, path(n.id).map((c, i) => [i ? icon('bi-chevron-right') : null,
                h('button', { type: 'button', class: c.id === n.id ? 'on' : '', onclick: () => select(c.id, true) }, nameOf(c))])),
            h('div', { class: 'pbe-p-title' }, icon(iconOf(n)), h('b', null, nameOf(n)),
                h('span', { class: 'ms-auto d-flex gap-1' },
                    n.type !== 'column' && !holdsFixed(n) ? btn('bi-clipboard', T.copy, () => copyNode(n.id)) : null,
                    holdsFixed(n) ? null : btn('bi-copy', T.duplicate, () => act('dup', n.id)),
                    holdsFixed(n) ? null : btn('bi-trash3', T.delete, () => act('del', n.id), 'is-danger'),
                    btn('bi-x-lg', 'Esc', () => select(null))))));
        if (n.type === 'widget' && S.widgets[n.widget].desc) box.append(h('p', { class: 'pbe-p-desc' }, S.widgets[n.widget].desc));
        if (tabs.length > 1) {
            box.append(h('div', { class: 'pbe-tabs', role: 'tablist' }, tabs.map((t) => h('button', { type: 'button', role: 'tab', class: t === tab ? 'on' : '',
                'aria-selected': t === tab ? 'true' : 'false', onclick: () => { tab = t; renderPanel(); } }, T['tab_' + t]))));
        }
        const body = h('div', { class: 'pbe-p-body' });
        if (n.type === 'container' && tab === 'content') body.append(structure(n));
        renderFields(body, fields.filter((x) => (x.tab || 'content') === tab), n, fields);
        box.append(body);
        box.scrollTop = top;
    }

    /** "Structure": change the columns of a container (widgets move along, extra ones go into the last column) */
    function structure(n) {
        const wrap = h('div', { class: 'pbe-field' }, h('label', { class: 'pbe-label' }, T.structure));
        const row = h('div', { class: 'pbe-presets' });
        S.presets.forEach((ws, i) => {
            const cur = n.children.map((c) => +c.settings.w).join(',') === ws.join(',');
            row.append(h('button', { type: 'button', class: cur ? 'on' : '', title: ws.map((w) => Math.round(w / 12 * 100) + '%').join(' + '),
                onclick: () => change(() => {
                    const old = n.children;
                    const fresh = newContainer(i).children;
                    old.forEach((c, k) => {
                        const to = fresh[Math.min(k, fresh.length - 1)];
                        to.children.push(...c.children);
                        if (k < fresh.length) { to.id = c.id; Object.assign(to.settings, { bg: c.settings.bg, color: c.settings.color, padding: c.settings.padding, card: c.settings.card }); }
                    });
                    n.children = fresh;
                }) }, ws.map((w) => h('i', { style: 'flex:' + w })) ));
        });
        wrap.append(row);
        if (n.children.length < 6) wrap.append(h('button', { type: 'button', class: 'btn btn-sm btn-outline-secondary mt-2', onclick: () => change(() => n.children.push(newColumn(12, 0, 12))) }, icon('bi-plus-lg'), ' ', T.add_column));
        return wrap;
    }

    const visible = (f, s) => !f.when || Object.entries(f.when).every(([k, vals]) => vals.includes(String(s[k])));
    function renderFields(body, list, n, all) {
        let target = body;
        for (const f of list) {
            if (f.kind === 'group') {
                const det = h('details', { class: 'pbe-group' }, h('summary', null, f.label));
                if (!f.closed) det.open = true;
                body.append(det);
                target = det;
                continue;
            }
            if (!visible(f, n.settings)) continue;
            const deps = all.some((x) => x.when && Object.prototype.hasOwnProperty.call(x.when, f.name));
            const el = field(f, n, deps);
            if (el) target.append(el);
        }
    }

    /** one settings field; deps = other fields show / hide by its value (re-draw the panel when it changes) */
    function field(f, n, deps) {
        const s = n.settings;
        const set = (key, val, delay) => edit(n.id + ':' + key, () => { s[key] = val; }, deps ? { panel: true, delay: delay ?? 200 } : { delay });
        const id = 'f_' + n.id + '_' + f.name;
        const wrap = h('div', { class: 'pbe-field pbe-k-' + f.kind });
        const label = (forId) => h('label', { class: 'pbe-label', for: forId }, f.label);
        const help = f.help ? h('div', { class: 'pbe-help' }, f.help) : null;
        switch (f.kind) {
            case 'text_i18n': case 'textarea_i18n': case 'html_i18n': {
                wrap.append(h('div', { class: 'pbe-label' }, f.label));
                for (const l of ['bn', 'en']) {
                    const key = f.name + '_' + l;
                    let input;
                    if (f.kind === 'html_i18n' && n.widget === 'html') input = h('textarea', { class: 'form-control form-control-sm pbe-code', rows: 6, spellcheck: 'false' });
                    else if (f.kind === 'html_i18n') input = rich(s[key] || '', (v) => set(key, v, 800));
                    else input = h(f.kind === 'text_i18n' ? 'input' : 'textarea', { class: 'form-control form-control-sm', rows: 3, maxlength: f.kind === 'text_i18n' ? 300 : 3000 });
                    if (input.tagName === 'INPUT' || input.tagName === 'TEXTAREA') {
                        input.id = id + '_' + l;
                        input.value = s[key] || '';
                        input.addEventListener('input', () => set(key, input.value));
                    }
                    wrap.append(h('div', { class: 'pbe-lang' }, h('label', { class: 'pbe-lang-tag', for: id + '_' + l }, l === 'bn' ? T.bn : T.en), input));
                }
                break;
            }
            case 'text': case 'anchor': case 'textarea': {
                const input = h(f.kind === 'textarea' ? 'textarea' : 'input', { class: 'form-control form-control-sm', id, rows: 3, maxlength: 300 });
                input.value = s[f.name] || '';
                input.addEventListener('input', () => set(f.name, f.kind === 'anchor' ? input.value.toLowerCase().replace(/[^a-z0-9-]/g, '') : input.value));
                wrap.append(label(id), input);
                break;
            }
            case 'link': {
                const input = h('input', { class: 'form-control form-control-sm', id, list: 'pbeLinks', placeholder: 'products / category/... / https://...', maxlength: 500 });
                input.value = s[f.name] || '';
                const bad = h('div', { class: 'pbe-help text-danger', hidden: true }, T.link_bad);
                input.addEventListener('input', () => { const ok = validLink(input.value.trim()); bad.hidden = ok; input.classList.toggle('is-invalid', !ok); set(f.name, input.value.trim()); });
                wrap.append(label(id), input, bad);
                break;
            }
            case 'select': case 'category': case 'brand': case 'store': case 'slider': {
                const opts = f.kind === 'select' ? f.options : [['', '— ' + T.none + ' —']].concat(D.schema.lists[f.kind].map(([v, l]) => [String(v), l]));
                const input = h('select', { class: 'form-select form-select-sm', id }, opts.map(([v, l]) => h('option', { value: v }, l)));
                input.value = String(s[f.name] ?? '');
                input.addEventListener('change', () => edit(n.id + ':' + f.name, () => { s[f.name] = input.value; }, { panel: true, delay: 100 }));
                wrap.append(label(id), input);
                break;
            }
            case 'number': {
                const input = h('input', { type: 'number', class: 'form-control form-control-sm', id, min: f.min, max: f.max });
                input.value = s[f.name] ?? '';
                input.addEventListener('input', () => { if (input.value !== '') set(f.name, Math.max(f.min, Math.min(f.max, parseInt(input.value, 10) || 0)), 700); });
                wrap.append(label(id), input);
                break;
            }
            case 'checkbox': {
                const input = h('input', { type: 'checkbox', class: 'form-check-input', id, role: 'switch' });
                input.checked = !!+s[f.name];
                input.addEventListener('change', () => edit(n.id + ':' + f.name, () => { s[f.name] = input.checked ? 1 : 0; }, { panel: deps, delay: 100 }));
                wrap.className += ' form-check form-switch';
                wrap.append(input, h('label', { class: 'form-check-label', for: id }, f.label));
                break;
            }
            case 'color': {
                const val = s[f.name] || '';
                const input = h('input', { type: 'color', class: 'form-control form-control-color', id, value: val || '#ffffff' });
                const code = h('span', { class: 'pbe-color-code' }, val || T.none);
                input.addEventListener('input', () => { code.textContent = input.value; set(f.name, input.value, 300); });
                wrap.append(label(id), h('div', { class: 'pbe-color' + (val ? '' : ' is-none') }, input, code,
                    h('button', { type: 'button', class: 'btn btn-sm btn-link', onclick: () => change(() => { s[f.name] = ''; }) }, T.clear)));
                break;
            }
            case 'icon': {
                const input = h('input', { class: 'form-control form-control-sm', id, placeholder: 'bi-truck', maxlength: 43 });
                input.value = s[f.name] || '';
                const prev = h('span', { class: 'pbe-icon-prev' }, icon(s[f.name] || 'bi-question'));
                input.addEventListener('input', () => { prev.innerHTML = ''; prev.append(icon(input.value)); set(f.name, input.value.trim()); });
                const pal = h('div', { class: 'pbe-icons' }, D.icons.map((ic) => h('button', { type: 'button', title: ic, class: ic === s[f.name] ? 'on' : '',
                    onclick: () => change(() => { s[f.name] = ic; }) }, icon(ic))));
                wrap.append(label(id), h('div', { class: 'd-flex gap-2 align-items-center' }, prev, input),
                    h('details', { class: 'pbe-icon-pick' }, h('summary', null, T.icons), pal));
                break;
            }
            case 'image': wrap.append(label(id), imageField(s[f.name] || '', (v) => change(() => { s[f.name] = v; }), id)); break;
            case 'date': case 'datetime': {
                const input = h('input', { type: f.kind === 'date' ? 'date' : 'datetime-local', class: 'form-control form-control-sm', id });
                input.value = s[f.name] || '';
                input.addEventListener('change', () => edit(n.id + ':' + f.name, () => { s[f.name] = input.value; }, { delay: 100 }));
                wrap.append(label(id), input);
                break;
            }
            case 'multi_category': case 'multi_brand': case 'multi_store': wrap.append(label(id), multi(f.kind.slice(6), s, f.name, n)); break;
            case 'products': wrap.append(label(id), productPicker(s, f.name, n)); break;
            case 'repeater': wrap.append(h('div', { class: 'pbe-label' }, f.label), repeater(f, s, n)); break;
            case 'design': return designField(f, n);
            case 'css': wrap.append(label(id), ...cssField(f, n, id)); break;
            case 'classes': {
                const input = h('input', { class: 'form-control form-control-sm', id, maxlength: 200, placeholder: 'my-box promo-card' });
                input.value = s[f.name] || '';
                input.addEventListener('input', () => set(f.name, input.value.replace(/[^A-Za-z0-9_\- ]/g, '')));
                wrap.append(label(id), input);
                break;
            }
            default: return null;
        }
        if (help) wrap.append(help);
        return wrap;
    }

    /* ================================================================ Design panel (any CSS property, per device) */
    let dev = 'd';
    const openGroups = new Set(['spacing']);
    /** what people type → a CSS value: Bangla digits, "20 px", "20PX" all work */
    const tidy = (v) => String(v).replace(/[০-৯]/g, (c) => '০১২৩৪৫৬৭৮৯'.indexOf(c)).trim()
        .replace(/^(-?[\d.]+)\s+(px|%|em|rem|vh|vw|vmin|vmax|ch|fr)$/i, '$1$2').replace(/^(-?[\d.]+)(PX|EM|REM|VH|VW|VMIN|VMAX|CH|FR)$/, (m, n, u) => n + u.toLowerCase());
    const LEN_RE = /^(-?\d{1,5}(\.\d{1,3})?(px|%|em|rem|vh|vw|vmin|vmax|ch|fr)?|auto|none|fit-content|max-content|min-content|calc\([0-9a-z%+\-*\/.\s()]{1,80}\))$/i;
    /** is this a value the server keeps? (wrong ones are marked red instead of vanishing silently) */
    const lenOk = (v, neg) => v === '' || (LEN_RE.test(v) && (neg || !v.startsWith('-')));
    const FLEXISH = ['flex', 'inline-flex', 'grid'];
    /** property => which "display" values of the item itself show it (the rest always show) */
    const NEEDS = {
        'flex-direction': ['flex', 'inline-flex'], 'flex-wrap': ['flex', 'inline-flex'], 'justify-content': FLEXISH, 'align-items': FLEXISH,
        'align-content': FLEXISH, gap: FLEXISH, 'row-gap': FLEXISH, 'column-gap': FLEXISH,
        'grid-template-columns': ['grid'], 'grid-template-rows': ['grid'],
    };
    const SIDES = ['top', 'right', 'bottom', 'left'];
    function designField(f, n) {
        const s = n.settings;
        const box = () => { if (!s.design || typeof s.design !== 'object' || Array.isArray(s.design)) s.design = {}; return s.design; };
        const val = (p, d = dev) => (((s.design || {})[d] || {})[p] ?? '');
        const inh = (p) => (dev === 'm' ? (val(p, 't') || val(p, 'd')) : dev === 't' ? val(p, 'd') : '');
        const eff = (p) => val(p) || inh(p);
        const put = (p, v, opt = {}) => edit(n.id + ':d:' + dev + ':' + p, () => {
            const d = box();
            d[dev] = (d[dev] && !Array.isArray(d[dev])) ? d[dev] : {};
            if (v === '' || v === null) delete d[dev][p]; else d[dev][p] = String(v);
            if (!Object.keys(d[dev]).length) delete d[dev];
        }, Object.assign({ delay: 500 }, opt));
        const wrap = h('div', { class: 'pbe-field pbe-design' });
        // device switch (also resizes the canvas so you see what you edit)
        wrap.append(h('div', { class: 'pbe-dev' }, Object.entries(S.design.devices).map(([k, l]) => {
            const used = Object.keys(((s.design || {})[k]) || {}).length;
            return h('button', { type: 'button', class: k === dev ? 'on' : '', title: l, onclick: () => {
                const b = $('[data-pbe-device="' + { d: 'desktop', t: 'tablet', m: 'mobile' }[k] + '"]');
                if (b) b.click(); else { dev = k; renderPanel(); }
            } }, icon({ d: 'bi-laptop', t: 'bi-tablet', m: 'bi-phone' }[k]), ' ', l, used ? h('span', { class: 'pbe-dev-n' }, used) : null);
        })));
        wrap.append(h('div', { class: 'pbe-help mb-2 pbe-dev-note is-' + dev }, icon({ d: 'bi-laptop', t: 'bi-tablet', m: 'bi-phone' }[dev]), ' ', T['d_note_' + dev]));
        for (const g of S.design.groups.slice().sort((a, b) => (b.key === 'spacing') - (a.key === 'spacing'))) {
            const count = g.props.filter((x) => val(x.p) !== '').length;
            const det = h('details', { class: 'pbe-group pbe-dgroup' }, h('summary', null, g.label, count ? h('span', { class: 'pbe-dev-n' }, count) : null,
                count ? h('button', { type: 'button', class: 'pbe-dreset', title: T.d_reset, onclick: (e) => {
                    e.preventDefault();
                    change(() => { const d = box(); if (d[dev]) { g.props.forEach((x) => delete d[dev][x.p]); if (!Object.keys(d[dev]).length) delete d[dev]; } });
                } }, icon('bi-arrow-counterclockwise')) : null));
            det.open = openGroups.has(g.key);
            det.addEventListener('toggle', () => { if (det.open) openGroups.add(g.key); else openGroups.delete(g.key); });
            if (g.key === 'spacing') {
                det.append(spacing('margin', T.d_margin), spacing('padding', T.d_padding));
            } else {
                const disp = eff('display');
                g.props.filter((x) => !NEEDS[x.p] || NEEDS[x.p].includes(disp)).forEach((x) => det.append(prop(x)));
            }
            wrap.append(det);
        }
        return wrap;

        function prop(x) {
            const id = 'd_' + n.id + '_' + x.p;
            const row = h('div', { class: 'pbe-drow' + (val(x.p) !== '' ? ' is-set' : '') }, h('label', { class: 'pbe-dlabel', for: id, title: x.p }, x.label));
            const ph = inh(x.p);
            let input;
            if (x.type === 'sel') {
                input = h('select', { class: 'form-select form-select-sm', id },
                    h('option', { value: '' }, ph ? '↳ ' + ph : '—'), x.options.map((o) => h('option', { value: o }, o)));
                input.value = val(x.p);
                input.addEventListener('change', () => put(x.p, input.value, { panel: true, delay: 100 }));
            } else if (x.type === 'color') {
                const v = val(x.p);
                const pick = h('input', { type: 'color', class: 'form-control form-control-color', value: /^#[0-9a-f]{6}$/i.test(v) ? v : (/^#[0-9a-f]{6}$/i.test(ph) ? ph : '#ffffff') });
                const txt = h('input', { class: 'form-control form-control-sm', id, value: v, placeholder: ph || '#000000', maxlength: 60 });
                pick.addEventListener('input', () => { txt.value = pick.value; put(x.p, pick.value, { delay: 300 }); });
                txt.addEventListener('input', () => put(x.p, txt.value.trim()));
                input = h('div', { class: 'pbe-dcolor' }, pick, txt);
            } else if (x.type === 'img') {
                input = h('div', null, imageField(/^(uploads\/|https:)/.test(val(x.p)) ? val(x.p) : '', (v) => put(x.p, v, { panel: true, delay: 100 }), id));
                const grad = h('input', { class: 'form-control form-control-sm mt-1', placeholder: 'linear-gradient(135deg, #0f766e, #14b8a6)', maxlength: 190,
                    value: /gradient\(/.test(val(x.p)) ? val(x.p) : '' });
                grad.addEventListener('change', () => put(x.p, grad.value.trim(), { panel: true, delay: 100 }));
                input.append(grad);
            } else {
                const listId = x.type === 'font' ? 'pbeFonts' : x.type === 'shadow' ? 'pbeShadows' : null;
                const hint = { len: '16px / 50% / auto', lenn: '16px / -8px / auto', int: '0', num: x.p === 'opacity' ? '0 – 1' : '1',
                    grid: { 'grid-template-columns': '3  /  1fr 2fr', 'grid-column': 'span 2', 'aspect-ratio': '16 / 9', 'border-radius': '12px',
                        transform: 'rotate(-2deg) scale(1.02)', transition: 'all .3s' }[x.p] || '' }[x.type] || '';
                input = h('input', { class: 'form-control form-control-sm', id, value: val(x.p), placeholder: ph ? '↳ ' + ph : hint, list: listId, maxlength: 190,
                    type: x.type === 'int' || x.type === 'num' ? 'number' : 'text', step: x.type === 'num' ? (x.p === 'opacity' ? '0.05' : '0.1') : null });
                input.addEventListener('input', () => {
                    const v = x.type === 'len' || x.type === 'lenn' ? tidy(input.value) : input.value.trim();
                    const ok = !(x.type === 'len' || x.type === 'lenn') || lenOk(v, x.type === 'lenn');
                    input.classList.toggle('is-invalid', !ok);
                    input.title = ok ? '' : T.d_bad_len;
                    if (ok) put(x.p, v, { delay: 700 });
                });
            }
            row.append(input);
            return row;
        }

        /** margin / padding: four boxes (top right bottom left), the chain sets all four */
        function spacing(kind, title) {
            const ins = {};
            const key = 'pbe_link_' + kind;
            let linked = sessionStorage.getItem(key) === '1';
            const chain = h('button', { type: 'button', class: 'pbe-dlink' + (linked ? ' on' : ''), title: T.d_link }, icon(linked ? 'bi-link-45deg' : 'bi-link'));
            chain.addEventListener('click', () => { linked = !linked; sessionStorage.setItem(key, linked ? '1' : '0'); chain.classList.toggle('on', linked); chain.innerHTML = ''; chain.append(icon(linked ? 'bi-link-45deg' : 'bi-link')); });
            const grid = h('div', { class: 'pbe-dbox' });
            SIDES.forEach((side) => {
                const p = kind + '-' + side;
                const inp = h('input', { class: 'form-control form-control-sm' + (val(p) !== '' ? ' is-set' : ''), value: val(p), placeholder: inh(p) || '–', maxlength: 40, title: p, 'aria-label': p });
                ins[side] = inp;
                inp.addEventListener('input', () => {
                    const v = tidy(inp.value);
                    const ok = lenOk(v, kind === 'margin');
                    inp.classList.toggle('is-invalid', !ok);
                    inp.title = ok ? p : T.d_bad_len;
                    if (!ok) return;
                    if (linked) {
                        SIDES.forEach((o) => { if (o !== side) ins[o].value = inp.value; });
                        edit(n.id + ':d:' + dev + ':' + kind, () => {
                            const d = box();
                            d[dev] = (d[dev] && !Array.isArray(d[dev])) ? d[dev] : {};
                            SIDES.forEach((o) => { if (v === '') delete d[dev][kind + '-' + o]; else d[dev][kind + '-' + o] = v; });
                            if (!Object.keys(d[dev]).length) delete d[dev];
                        }, { delay: 700 });
                    } else put(p, v, { delay: 700 });
                });
                grid.append(h('label', { class: 'pbe-dside' }, inp, h('span', null, side[0].toUpperCase())));
            });
            return h('div', { class: 'pbe-drow pbe-dspace' }, h('div', { class: 'pbe-dlabel d-flex align-items-center gap-1' }, title, chain), grid);
        }
    }

    /** custom CSS: "selector" = this item; plain declarations also work */
    function cssField(f, n, id) {
        const s = n.settings;
        const ta = h('textarea', { class: 'form-control form-control-sm pbe-code', id, rows: 8, spellcheck: 'false', maxlength: 5000,
            placeholder: 'selector {\n  border: 2px dashed #e11d48;\n}\nselector:hover {\n  transform: translateY(-3px);\n}\n@media (max-width: 767px) {\n  selector { font-size: 14px; }\n}' });
        ta.value = s[f.name] || '';
        const bad = h('div', { class: 'pbe-help text-danger', hidden: true }, T.css_bad);
        const check = () => {
            let depth = 0;
            for (const c of ta.value) { if (c === '{') depth++; else if (c === '}' && --depth < 0) break; }
            const ok = depth === 0 && !/[<\\]/.test(ta.value);
            bad.hidden = ok;
            ta.classList.toggle('is-invalid', !ok);
            return ok;
        };
        check();
        ta.addEventListener('keydown', (e) => { if (e.key === 'Tab') { e.preventDefault(); document.execCommand('insertText', false, '  '); } });
        ta.addEventListener('input', () => { check(); edit(n.id + ':' + f.name, () => { s[f.name] = ta.value; }, { delay: 900 }); });
        return [ta, bad];
    }

    /** small rich-text editor (the server keeps only safe tags) */
    function rich(val, onInput) {
        const ed = h('div', { class: 'pbe-rte form-control form-control-sm', contenteditable: 'true', html: val });
        const cmd = (c, arg) => (e) => {
            e.preventDefault();
            ed.focus();
            if (c === 'link') {
                // the dialog takes focus, so remember the selection and put it back before making the link
                const sel = window.getSelection();
                const range = sel.rangeCount && ed.contains(sel.anchorNode) ? sel.getRangeAt(0).cloneRange() : null;
                SBDialog.prompt(T.link_prompt, { value: 'https://', icon: 'bi-link-45deg' }).then((u) => {
                    if (!u || u === 'https://') return;
                    ed.focus();
                    if (range) { sel.removeAllRanges(); sel.addRange(range); }
                    document.execCommand('createLink', false, u);
                    onInput(ed.innerHTML);
                });
                return;
            }
            document.execCommand(c, false, arg || null);
            onInput(ed.innerHTML);
        };
        const bar = h('div', { class: 'pbe-rte-bar' },
            [['bold', 'bi-type-bold'], ['italic', 'bi-type-italic'], ['underline', 'bi-type-underline'], ['formatBlock', 'bi-type-h3', 'h3'],
             ['formatBlock', 'bi-paragraph', 'p'], ['insertUnorderedList', 'bi-list-ul'], ['insertOrderedList', 'bi-list-ol'], ['link', 'bi-link-45deg'],
             ['removeFormat', 'bi-eraser']].map(([c, ic, arg]) => h('button', { type: 'button', tabindex: '-1', title: arg || c, onmousedown: cmd(c, arg) }, icon(ic))));
        ed.addEventListener('input', () => onInput(ed.innerHTML));
        ed.addEventListener('paste', (e) => { e.preventDefault(); document.execCommand('insertText', false, (e.clipboardData || window.clipboardData).getData('text/plain')); });
        return h('div', { class: 'pbe-rte-wrap' }, bar, ed);
    }

    function imageField(val, onChange, id) {
        const box = h('div', { class: 'pbe-img' });
        const file = h('input', { type: 'file', accept: 'image/jpeg,image/png,image/webp,image/gif', hidden: true });
        const draw = (v) => {
            box.innerHTML = '';
            const up = h('button', { type: 'button', class: 'btn btn-sm btn-primary', id, onclick: () => file.click() }, icon('bi-upload'), ' ', T.upload);
            const url = h('input', { class: 'form-control form-control-sm', placeholder: T.image_url, value: /^https:/.test(v) ? v : '' });
            url.addEventListener('change', () => { if (url.value === '' || /^https:\/\//.test(url.value)) onChange(url.value.trim()); });
            box.append(h('div', { class: 'pbe-img-thumb' + (v ? '' : ' is-empty'), onclick: () => file.click() }, v ? h('img', { src: imgUrl(v), alt: '' }) : icon('bi-image')),
                h('div', { class: 'd-flex gap-1 mt-1' }, up, v ? h('button', { type: 'button', class: 'btn btn-sm btn-outline-danger', onclick: () => onChange('') }, icon('bi-x-lg'), ' ', T.remove) : null),
                h('details', { class: 'mt-1' }, h('summary', { class: 'small text-muted' }, T.image_url), url), file);
        };
        file.addEventListener('change', async () => {
            if (!file.files[0]) return;
            box.classList.add('is-busy');
            const fd = new FormData();
            fd.append('image', file.files[0]);
            fd.append('_csrf', D.csrf);
            let d = {};
            let ok = false;
            try {
                const r = await fetch(D.urls.upload, { method: 'POST', body: fd, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': D.csrf } });
                d = await r.json();
                ok = r.ok && d.path;
            } catch (e) { d = {}; }
            box.classList.remove('is-busy');
            if (ok) onChange(d.path); else toast(d.error || T.failed, true);
        });
        draw(val);
        return box;
    }

    /** check list with search (categories / brands / stores) */
    function multi(kind, s, name, n) {
        const list = D.schema.lists[kind];
        const chosen = new Set((s[name] || []).map(Number));
        const count = h('span', { class: 'badge text-bg-light border ms-1' }, String(chosen.size));
        const search = h('input', { type: 'search', class: 'form-control form-control-sm mb-1', placeholder: T.search });
        const box = h('div', { class: 'pbe-checks' }, list.map(([v, l]) => {
            const cb = h('input', { type: 'checkbox', class: 'form-check-input', value: v });
            cb.checked = chosen.has(+v);
            cb.addEventListener('change', () => {
                if (cb.checked) chosen.add(+v); else chosen.delete(+v);
                count.textContent = String(chosen.size);
                edit(n.id + ':' + name, () => { s[name] = Array.from(chosen); }, { delay: 300 });
            });
            return h('label', { class: 'form-check', 'data-s': String(l).toLowerCase() }, cb, h('span', { class: 'form-check-label' }, l));
        }));
        search.addEventListener('input', () => { const q = search.value.trim().toLowerCase(); $$('label', box).forEach((x) => { x.hidden = q !== '' && !x.dataset.s.includes(q); }); });
        return h('div', null, search, box, h('div', { class: 'pbe-help' }, T.chosen, count,
            h('button', { type: 'button', class: 'btn btn-link btn-sm p-0 ms-2', onclick: () => change(() => { s[name] = []; }) }, T.clear)));
    }

    const productNames = {};
    function productPicker(s, name, n) {
        const ids = (s[name] || []).map(Number);
        const wrap = h('div', { class: 'pbe-pp' });
        const chosen = h('ol', { class: 'pbe-pp-list' });
        const drawChosen = () => {
            chosen.innerHTML = '';
            ids.forEach((pid, i) => chosen.append(h('li', null, h('span', { class: 'text-truncate' }, productNames[pid] || '#' + pid),
                h('span', { class: 'ms-auto d-flex gap-1' },
                    i > 0 ? h('button', { type: 'button', title: T.move_up, onclick: () => change(() => { const a = s[name]; a.splice(i - 1, 0, a.splice(i, 1)[0]); }) }, icon('bi-arrow-up')) : null,
                    h('button', { type: 'button', title: T.remove, onclick: () => change(() => { s[name] = s[name].filter((x) => +x !== pid); }) }, icon('bi-x-lg'))))));
        };
        const missing = ids.filter((pid) => !productNames[pid]);
        if (missing.length) {
            fetch(D.urls.products + '?ids=' + missing.join(','), { credentials: 'same-origin', headers: { Accept: 'application/json' } })
                .then((r) => r.json()).then((rows) => { rows.forEach((r) => { productNames[r.id] = r.name; }); drawChosen(); }).catch(() => {});
        }
        const q = h('input', { type: 'search', class: 'form-control form-control-sm', placeholder: T.products_search });
        const res = h('div', { class: 'pbe-pp-res' });
        let t = null;
        q.addEventListener('input', () => {
            clearTimeout(t);
            t = setTimeout(async () => {
                res.innerHTML = '';
                if (q.value.trim().length < 2) return;
                let rows = [];
                try { rows = await (await fetch(D.urls.products + '?q=' + encodeURIComponent(q.value.trim()), { credentials: 'same-origin', headers: { Accept: 'application/json' } })).json(); } catch (e) { rows = []; }
                if (!rows.length) { res.append(h('div', { class: 'small text-muted p-2' }, T.products_none)); return; }
                rows.forEach((r) => {
                    productNames[r.id] = r.name;
                    res.append(h('button', { type: 'button', class: 'pbe-pp-hit' + (r.active ? '' : ' is-off'), disabled: ids.includes(r.id) ? 'disabled' : null,
                        onclick: () => change(() => { s[name] = (s[name] || []).concat(r.id); }) }, icon('bi-plus-circle'), ' ', r.name, h('small', { class: 'text-muted ms-1' }, r.sku)));
                });
            }, 300);
        });
        drawChosen();
        wrap.append(chosen, q, res);
        return wrap;
    }

    function repeater(f, s, n) {
        const items = s[f.name] = Array.isArray(s[f.name]) ? s[f.name] : [];
        const box = h('div', { class: 'pbe-rep' });
        items.forEach((it, i) => {
            const first = f.sub.find((x) => x.kind === 'text');
            const title = (first && (it[first.name] || it[first.name.replace(/_bn$/, '_en')])) || T.item + ' ' + (i + 1);
            const body = h('div', { class: 'pbe-rep-body' });
            for (const sub of f.sub) {
                const sid = 'r_' + n.id + '_' + i + '_' + sub.name;
                const row = h('div', { class: 'pbe-field' }, h('label', { class: 'pbe-label', for: sid }, sub.label));
                const setv = (v, delay) => edit(n.id + ':' + f.name + ':' + i + ':' + sub.name, () => { it[sub.name] = v; }, { delay });
                if (sub.kind === 'image') { row.append(imageField(it[sub.name] || '', (v) => change(() => { it[sub.name] = v; }), sid)); }
                else if (sub.kind === 'color') {
                    const col = h('input', { type: 'color', class: 'form-control form-control-color form-control-sm', id: sid, value: it[sub.name] || '#0e7673' });
                    col.addEventListener('input', () => setv(col.value, 150));
                    row.append(col);
                }
                else if (sub.kind === 'rating') {
                    const sel2 = h('select', { class: 'form-select form-select-sm', id: sid }, [5, 4, 3, 2, 1].map((v) => h('option', { value: v }, '★'.repeat(v))));
                    sel2.value = String(it[sub.name] || 5);
                    sel2.addEventListener('change', () => setv(+sel2.value, 100));
                    row.append(sel2);
                } else {
                    const input = h(sub.kind === 'textarea' ? 'textarea' : 'input', { class: 'form-control form-control-sm', id: sid, rows: 2, list: sub.kind === 'link' ? 'pbeLinks' : null });
                    input.value = it[sub.name] || '';
                    input.addEventListener('input', () => setv(input.value));
                    row.append(input);
                }
                body.append(row);
            }
            const det = h('details', { class: 'pbe-rep-item' },
                h('summary', null, h('span', { class: 'text-truncate' }, title), h('span', { class: 'ms-auto d-flex gap-1' },
                    i > 0 ? h('button', { type: 'button', title: T.move_up, onclick: (e) => { e.preventDefault(); change(() => items.splice(i - 1, 0, items.splice(i, 1)[0])); } }, icon('bi-arrow-up')) : null,
                    h('button', { type: 'button', title: T.duplicate, onclick: (e) => { e.preventDefault(); change(() => items.splice(i + 1, 0, copy(it))); } }, icon('bi-copy')),
                    h('button', { type: 'button', title: T.remove, onclick: (e) => { e.preventDefault(); change(() => items.splice(i, 1)); } }, icon('bi-trash3')))),
                body);
            box.append(det);
        });
        box.append(h('button', { type: 'button', class: 'btn btn-sm btn-outline-primary w-100', onclick: () => change(() => {
            const it = {};
            f.sub.forEach((x) => { it[x.name] = x.kind === 'rating' ? 5 : ''; });
            items.push(it);
        }) }, icon('bi-plus-lg'), ' ', T.add_item));
        return box;
    }

    /* ================================================================ top bar */
    $$('[data-pbe-device]').forEach((b) => b.addEventListener('click', () => {
        $$('[data-pbe-device]').forEach((x) => x.classList.toggle('on', x === b));
        $('#pbeFrameWrap').dataset.device = b.dataset.pbeDevice;
        // the Design panel edits the screen size you are looking at (values typed now belong to this size)
        const d = { desktop: 'd', tablet: 't', mobile: 'm' }[b.dataset.pbeDevice] || 'd';
        if (d !== dev) { dev = d; renderPanel(); }
        setTimeout(() => ov.update(), 350);
    }));
    $('[data-pbe-undo]').addEventListener('click', undo);
    $('[data-pbe-redo]').addEventListener('click', redo);
    $('[data-pbe-page]').addEventListener('change', async (e) => {
        const to = e.target.value;
        if (unsaved) {
            e.target.value = D.page;
            if (!(await SBDialog.confirm(T.leave, { warn: true, icon: 'bi-exclamation-circle' }))) return;
            unsaved = false;
            e.target.value = to;
        }
        location.href = D.urls.editor + '?page=' + encodeURIComponent(e.target.value);
    });
    $('[data-pbe-publish]').addEventListener('click', async (e) => {
        const b = e.currentTarget;
        let showPage = false;
        if (!D.pageOn) showPage = await SBDialog.confirm(T.show_page_too, { icon: 'bi-eye' });
        b.disabled = true;
        clearTimeout(timer);
        const r = await post(D.urls.publish, { page: D.page, tree, show_page: showPage });
        b.disabled = false;
        if (r.ok) { unsaved = false; if (showPage) D.pageOn = true; state(true, false); status('saved'); toast(r.message || T.published); }
        else toast(r.error, true);
    });
    $('[data-pbe-unpublish]').addEventListener('click', async () => {
        if (!(await SBDialog.confirm(T.confirm_unpublish, { danger: true, icon: 'bi-eye-slash' }))) return;
        const r = await post(D.urls.unpublish, { page: D.page });
        if (r.ok) { state(false, true); toast(T.unpublished_done); } else toast(r.error, true);
    });
    $$('[data-pbe-template]').forEach((b) => b.addEventListener('click', async () => {
        if (!(await SBDialog.confirm(b.dataset.pbeTemplate === 'home' ? T.confirm_template : T.confirm_legacy, { warn: true, icon: 'bi-layout-text-window' }))) return;
        try {
            const d = await (await fetch(D.urls.template + '?page=' + encodeURIComponent(D.page) + '&name=' + b.dataset.pbeTemplate, { credentials: 'same-origin', headers: { Accept: 'application/json' } })).json();
            if (!d.tree) throw new Error();
            change(() => { tree = d.tree; });
            select(null);
            toast(T.loaded);
        } catch (e) { toast(T.failed, true); }
    }));
    const revModal = new bootstrap.Modal($('#pbeRevModal'));
    $('[data-pbe-revisions]').addEventListener('click', async () => {
        const box = $('[data-pbe-revlist]');
        box.innerHTML = '<div class="text-center py-3"><div class="spinner-border spinner-border-sm"></div></div>';
        revModal.show();
        let rows = [];
        try { rows = await (await fetch(D.urls.revisions + '?page=' + encodeURIComponent(D.page), { credentials: 'same-origin', headers: { Accept: 'application/json' } })).json(); } catch (e) { rows = []; }
        box.innerHTML = '';
        if (!rows.length) { box.append(h('p', { class: 'text-muted small mb-0' }, T.no_revisions)); return; }
        box.append(h('div', { class: 'list-group' }, rows.map((r) => h('div', { class: 'list-group-item d-flex align-items-center gap-2' },
            icon('bi-clock-history'), h('span', null, r.when, r.by ? h('small', { class: 'text-muted ms-1' }, T.by + ' ' + r.by) : null),
            h('button', { type: 'button', class: 'btn btn-sm btn-outline-primary ms-auto', onclick: async () => {
                if (!(await SBDialog.confirm(T.confirm_revision, { warn: true, icon: 'bi-clock-history' }))) return;
                try {
                    const d = await (await fetch(D.urls.revisions + '?page=' + encodeURIComponent(D.page) + '&id=' + r.id, { credentials: 'same-origin', headers: { Accept: 'application/json' } })).json();
                    if (!d.tree) throw new Error();
                    change(() => { tree = d.tree; });
                    select(null);
                    revModal.hide();
                    toast(T.loaded);
                } catch (e) { toast(T.failed, true); }
            } }, T.load)))));
    });
    $('[data-pbe-shortcuts]').addEventListener('click', () => new bootstrap.Modal($('#pbeKeysModal')).show());
    $('[data-pbe-preview]').addEventListener('click', () => { if (unsaved) sync(); });

    /* ================================================================ keyboard + toast */
    function onKey(e) {
        const inField = e.target.closest && e.target.closest('input, textarea, select, [contenteditable="true"]');
        const mod = e.ctrlKey || e.metaKey;
        const k = (e.key || '').toLowerCase();
        if (mod && k === 's') { e.preventDefault(); clearTimeout(timer); sync(); return; }
        if (inField) return;
        if (mod && k === 'z') { e.preventDefault(); if (e.shiftKey) redo(); else undo(); }
        else if (mod && k === 'y') { e.preventDefault(); redo(); }
        else if ((k === 'delete' || k === 'backspace') && sel) { e.preventDefault(); act('del', sel); }
        else if (mod && k === 'd' && sel) { e.preventDefault(); act('dup', sel); }
        else if (mod && k === 'c' && sel) { e.preventDefault(); copyNode(sel); }
        else if (mod && k === 'v') { e.preventDefault(); pasteNode(); }
        else if (k === 'escape') select(null);
    }
    document.addEventListener('keydown', onKey);
    let toastTimer = null;
    function toast(msg, bad, action) {
        const el = $('#pbeToast');
        el.innerHTML = '';
        el.className = 'pbe-toast' + (bad ? ' is-bad' : '');
        el.append(icon(bad ? 'bi-exclamation-circle' : 'bi-check-circle'), ' ', h('span', null, msg));
        if (action) el.append(h('button', { type: 'button', class: 'btn btn-sm btn-light ms-2', onclick: () => { action.fn(); el.hidden = true; } }, action.label));
        el.hidden = false;
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => { el.hidden = true; }, action ? 6000 : 3000);
    }
    window.addEventListener('beforeunload', (e) => { if (unsaved || busy) { e.preventDefault(); e.returnValue = ''; } });

    /* ================================================================ start */
    renderWidgets();
    renderNav();
    renderPanel();
    uiHistory();
    state(live, !!D.changed);
    status('saved');
})();
