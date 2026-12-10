/* Website AI chat bubble: open / close, send, poll for staff replies, safe mini-markdown. */
(function () {
    'use strict';
    var root = document.getElementById('sbChat');
    if (!root) { return; }
    var box = root.querySelector('.sb-chat-box');
    var fab0 = root.querySelector('.sb-chat-fab');
    if (root.dataset.bot === '0') { // no bot: the bubble only offers the WhatsApp / Messenger buttons
        var show = function (on) { box.hidden = !on; fab0.setAttribute('aria-expanded', on ? 'true' : 'false'); root.classList.toggle('is-open', on); };
        root.querySelectorAll('[data-chat-toggle]').forEach(function (b) { b.addEventListener('click', function () { show(box.hidden); }); });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !box.hidden) { show(false); fab0.focus(); } });
        return;
    }
    var log = root.querySelector('[data-chat-log]');
    var form = root.querySelector('[data-chat-form]');
    var input = root.querySelector('[data-chat-input]');
    var quick = root.querySelector('[data-chat-quick]');
    var dot = root.querySelector('.sb-chat-dot');
    var fab = root.querySelector('.sb-chat-fab');
    var meta = document.querySelector('meta[name="csrf-token"]');
    var origin = root.dataset.origin || location.origin;
    var lastId = 0, loaded = false, synced = false, busy = false, timer = null, typing = null, audio = null;
    var muteBtn = root.querySelector('[data-chat-mute]');
    function muted() { try { return localStorage.getItem('sbChatMute') === '1'; } catch (e) { return false; } }
    function paintMute() {
        if (!muteBtn) { return; }
        var m = muted();
        muteBtn.innerHTML = '<i class="bi ' + (m ? 'bi-volume-mute' : 'bi-volume-up') + '"></i>';
        muteBtn.setAttribute('aria-pressed', m ? 'true' : 'false');
        muteBtn.title = m ? muteBtn.dataset.on : muteBtn.dataset.off;
    }
    /* Soft two-note "pop" made with Web Audio (no sound file). Browsers only allow it after the visitor has clicked / typed once. */
    function ding() {
        if (muted()) { return; }
        try {
            var AC = window.AudioContext || window.webkitAudioContext;
            if (!AC) { return; }
            audio = audio || new AC();
            if (audio.state === 'suspended') { audio.resume(); }
            var t = audio.currentTime;
            [[660, 0], [990, 0.09]].forEach(function (n) {
                var o = audio.createOscillator(), g = audio.createGain();
                o.type = 'sine';
                o.frequency.setValueAtTime(n[0], t + n[1]);
                g.gain.setValueAtTime(0.0001, t + n[1]);
                g.gain.exponentialRampToValueAtTime(0.18, t + n[1] + 0.015);
                g.gain.exponentialRampToValueAtTime(0.0001, t + n[1] + 0.22);
                o.connect(g); g.connect(audio.destination);
                o.start(t + n[1]); o.stop(t + n[1] + 0.25);
            });
        } catch (e) {}
    }

    function esc(s) {
        return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; });
    }
    /* Only links to this shop become clickable; everything else stays text. */
    function ownUrl(u) {
        try { var x = new URL(u, origin); return (x.origin === new URL(origin).origin) ? x.href : null; } catch (e) { return null; }
    }
    function format(text) {
        var h = esc(text);
        h = h.replace(/\[([^\]]{1,120})\]\((https?:\/\/[^\s)]+|\/[^\s)]*)\)/g, function (m, label, url) {
            var u = ownUrl(url.replace(/&amp;/g, '&'));
            return u ? '<a href="' + esc(u) + '">' + label + '</a>' : label + ' (' + url + ')';
        });
        h = h.replace(/(^|[\s(])(https?:\/\/[^\s<)]+)/g, function (m, pre, url) {
            var u = ownUrl(url.replace(/&amp;/g, '&'));
            return u ? pre + '<a href="' + esc(u) + '">' + url + '</a>' : m;
        });
        h = h.replace(/\*\*([^*\n]{1,200})\*\*/g, '<strong>$1</strong>');
        h = h.replace(/^\s*[-*] /gm, '• ');
        return h.replace(/\n/g, '<br>');
    }
    function add(m) {
        if (m.id && m.id <= lastId) { return false; }
        if (m.id) { lastId = m.id; }
        if (m.from === 'system') { return false; }
        var d = document.createElement('div');
        d.className = 'sb-chat-msg is-' + (m.from === 'customer' ? 'me' : (m.from === 'staff' ? 'staff' : 'bot'));
        d.innerHTML = (m.from === 'staff' ? '<span class="sb-chat-who">' + esc(m.name || root.dataset.staff) + '</span>' : '') + format(m.text);
        if (m.from !== 'customer' && m.id) { d.classList.add('is-new'); }
        log.appendChild(d);
        log.scrollTop = log.scrollHeight;
        return m.from !== 'customer';
    }
    function showTyping(on) {
        if (on && !typing) {
            typing = document.createElement('div');
            typing.className = 'sb-chat-msg is-bot sb-chat-typing';
            typing.innerHTML = '<span></span><span></span><span></span>';
            log.appendChild(typing);
            log.scrollTop = log.scrollHeight;
        } else if (!on && typing) {
            typing.remove();
            typing = null;
        }
    }
    /* Show new messages; returns how many came from the shop (bot / staff). quiet = no sound (history on first load). */
    function apply(r, quiet) {
        var incoming = 0;
        (r.messages || []).forEach(function (m) { if (add(m)) { incoming++; } });
        if (incoming && !quiet) { ding(); }
        quick.hidden = lastId > 0;
        if (typeof r.cart_count === 'number') {
            document.querySelectorAll('[data-cart-count]').forEach(function (c) { c.textContent = String(r.cart_count); c.hidden = !r.cart_count; });
        }
        return incoming;
    }
    function poll() {
        return fetch(root.dataset.poll + '?after=' + lastId, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (r) {
                if (!r) { return; }
                var got = apply(r, !synced);
                if (box.hidden && got && synced) { dot.hidden = false; }
                synced = true;
            })
            .catch(function () {});
    }
    function open(on) {
        box.hidden = !on;
        fab.setAttribute('aria-expanded', on ? 'true' : 'false');
        root.classList.toggle('is-open', on);
        try { sessionStorage.setItem('sbChatOpen', on ? '1' : ''); } catch (e) {}
        if (on) {
            dot.hidden = true;
            if (!loaded) {
                loaded = true;
                add({ from: 'bot', text: root.dataset.welcome });
                poll();
            }
            setTimeout(function () { input.focus(); }, 50);
            clearInterval(timer);
            timer = setInterval(function () { if (!busy && document.visibilityState === 'visible') { poll(); } }, 6000);
        } else {
            clearInterval(timer);
            timer = setInterval(function () { if (lastId && document.visibilityState === 'visible') { poll(); } }, 30000);
        }
    }
    function send(text) {
        text = text.trim();
        if (!text || busy) { return; }
        busy = true;
        quick.hidden = true;
        var mine = document.createElement('div');
        mine.className = 'sb-chat-msg is-me is-pending';
        mine.innerHTML = format(text);
        log.appendChild(mine);
        showTyping(true);
        input.value = '';
        input.style.height = '';
        var fd = new FormData();
        fd.append('text', text);
        fd.append('after', String(lastId));
        fetch(root.dataset.send, {
            method: 'POST', body: fd, credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': meta ? meta.content : '' }
        }).then(function (r) {
            return r.json().catch(function () { return { ok: false }; }).then(function (j) { return { status: r.status, j: j }; });
        }).then(function (res) {
            showTyping(false);
            if (res.j && res.j.ok) {
                mine.remove();
                apply(res.j);
            } else {
                mine.classList.remove('is-pending');
                add({ from: 'bot', text: (res.j && res.j.error) || root.dataset.err });
            }
        }).catch(function () {
            showTyping(false);
            mine.classList.remove('is-pending');
            add({ from: 'bot', text: root.dataset.err });
        }).then(function () { busy = false; });
    }

    root.querySelectorAll('[data-chat-toggle]').forEach(function (b) {
        b.addEventListener('click', function () { open(box.hidden); });
    });
    form.addEventListener('submit', function (e) { e.preventDefault(); send(input.value); });
    input.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); send(input.value); }
    });
    input.addEventListener('input', function () {
        input.style.height = '';
        input.style.height = Math.min(input.scrollHeight, 120) + 'px';
    });
    quick.addEventListener('click', function (e) {
        var b = e.target.closest('[data-chat-say]');
        if (b) { send(b.dataset.chatSay); }
    });
    if (muteBtn) {
        paintMute();
        muteBtn.addEventListener('click', function () {
            try { localStorage.setItem('sbChatMute', muted() ? '' : '1'); } catch (e) {}
            paintMute();
            if (!muted()) { ding(); }
        });
    }
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !box.hidden) { open(false); fab.focus(); } });
    try { if (sessionStorage.getItem('sbChatOpen') === '1') { open(true); } } catch (e) {}
})();
