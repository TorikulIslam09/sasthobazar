/*
 * SasthoBazar dialogs - replaces the browser's confirm() / alert() / prompt() with an animated modal.
 *   SBDialog.confirm(message, {danger, ok, cancel, title, icon})  -> Promise<boolean>
 *   SBDialog.alert(message, {title, icon})                        -> Promise<void>
 *   SBDialog.prompt(message, {value, placeholder, required, multiline, ok, danger}) -> Promise<string|null>
 * Works on every page (no Bootstrap needed): Esc / outside click = cancel, Enter = OK, focus stays inside.
 */
(function () {
    'use strict';
    if (window.SBDialog) return;
    var bn = (document.documentElement.lang || '').indexOf('bn') === 0;
    var T = bn ? { ok: 'ঠিক আছে', yes: 'হ্যাঁ, নিশ্চিত', cancel: 'বাতিল', confirm: 'নিশ্চিত করুন', notice: 'জানুন', input: 'লিখুন', required: 'এটি লিখতে হবে' }
               : { ok: 'OK', yes: 'Yes, continue', cancel: 'Cancel', confirm: 'Please confirm', notice: 'Notice', input: 'Please enter', required: 'This is required' };

    var css = '' +
        '.sbd-back{position:fixed;inset:0;z-index:2000;display:flex;align-items:center;justify-content:center;padding:16px;background:rgba(9,30,29,0);' +
        '-webkit-backdrop-filter:blur(0);backdrop-filter:blur(0);transition:background .25s ease,backdrop-filter .25s ease,-webkit-backdrop-filter .25s ease}' +
        '.sbd-back.is-in{background:rgba(9,30,29,.45);-webkit-backdrop-filter:blur(3px);backdrop-filter:blur(3px)}' +
        '.sbd{position:relative;width:100%;max-width:400px;background:#fff;border-radius:18px;box-shadow:0 24px 70px rgba(6,40,38,.32);padding:26px 24px 20px;text-align:center;' +
        'opacity:0;transform:translateY(18px) scale(.9);transition:transform .32s cubic-bezier(.2,1.3,.4,1),opacity .2s ease;font-size:15px;color:#1f2a2a}' +
        '.sbd-back.is-in .sbd{opacity:1;transform:none}' +
        '.sbd-back.is-out{background:rgba(9,30,29,0);-webkit-backdrop-filter:blur(0);backdrop-filter:blur(0)}' +
        '.sbd-back.is-out .sbd{opacity:0;transform:translateY(10px) scale(.95);transition:transform .18s ease-in,opacity .18s ease-in}' +
        '.sbd-icon{width:62px;height:62px;margin:-2px auto 12px;border-radius:50%;display:grid;place-items:center;font-size:30px;transform:scale(.4);opacity:0}' +
        '.sbd-back.is-in .sbd-icon{animation:sbdPop .5s .08s cubic-bezier(.2,1.6,.4,1) forwards}' +
        '.sbd-icon.is-brand{background:#e6f4f2;color:#0e7673}.sbd-icon.is-danger{background:#fdecee;color:#e11d48}.sbd-icon.is-warn{background:#fff4e0;color:#b45309}' +
        '.sbd-icon.is-danger i{animation:sbdShake .5s .45s ease}' +
        '.sbd-title{font-weight:700;font-size:17px;margin:0 0 6px}' +
        '.sbd-msg{margin:0;color:#4b5d66;line-height:1.55;white-space:pre-line;word-break:break-word}' +
        '.sbd-input{width:100%;margin-top:14px;border:1px solid #cfdcdc;border-radius:10px;padding:9px 12px;font:inherit;outline:0;transition:border-color .15s,box-shadow .15s}' +
        '.sbd-input:focus{border-color:#0e7673;box-shadow:0 0 0 3px rgba(14,118,115,.15)}' +
        '.sbd-input.is-bad{border-color:#e11d48;animation:sbdShake .35s ease}' +
        '.sbd-err{color:#e11d48;font-size:13px;margin-top:6px;min-height:0}' +
        '.sbd-btns{display:flex;gap:10px;justify-content:center;margin-top:20px}' +
        '.sbd-btn{flex:1;max-width:170px;border:0;border-radius:11px;padding:10px 14px;font:inherit;font-weight:600;cursor:pointer;transition:transform .12s,box-shadow .15s,background .15s}' +
        '.sbd-btn:active{transform:scale(.96)}' +
        '.sbd-btn:focus-visible{outline:3px solid rgba(14,118,115,.35);outline-offset:2px}' +
        '.sbd-cancel{background:#eef3f3;color:#3d5050}.sbd-cancel:hover{background:#e1eaea}' +
        '.sbd-ok{background:#0e7673;color:#fff;box-shadow:0 6px 16px rgba(14,118,115,.28)}.sbd-ok:hover{background:#0a5a58}' +
        '.sbd-ok.is-danger{background:#e11d48;box-shadow:0 6px 16px rgba(225,29,72,.28)}.sbd-ok.is-danger:hover{background:#be123c}' +
        '@keyframes sbdPop{to{transform:scale(1);opacity:1}}' +
        '@keyframes sbdShake{0%,100%{transform:translateX(0)}20%{transform:translateX(-5px)}40%{transform:translateX(5px)}60%{transform:translateX(-3px)}80%{transform:translateX(3px)}}' +
        '@media (prefers-reduced-motion:reduce){.sbd,.sbd-back,.sbd-icon{transition:none!important;animation:none!important;opacity:1;transform:none}}';
    var style = document.createElement('style');
    style.textContent = css;
    (document.head || document.documentElement).appendChild(style);

    var queue = Promise.resolve();

    function open(kind, message, o) {
        o = o || {};
        // one dialog at a time
        var p = queue.then(function () { return show(kind, message, o); });
        queue = p.catch(function () {});
        return p;
    }

    function el(tag, cls, text) {
        var e = document.createElement(tag);
        if (cls) e.className = cls;
        if (text !== undefined) e.textContent = text;
        return e;
    }

    function show(kind, message, o) {
        return new Promise(function (resolve) {
            var danger = !!o.danger;
            var before = document.activeElement;
            var back = el('div', 'sbd-back');
            var box = el('div', 'sbd');
            box.setAttribute('role', kind === 'alert' ? 'alertdialog' : 'dialog');
            box.setAttribute('aria-modal', 'true');
            var iconCls = o.icon || (kind === 'alert' ? 'bi-info-circle' : kind === 'prompt' ? 'bi-pencil-square' : danger ? 'bi-exclamation-triangle' : 'bi-question-circle');
            var icon = el('div', 'sbd-icon ' + (danger ? 'is-danger' : o.warn ? 'is-warn' : 'is-brand'));
            var i = el('i', 'bi ' + iconCls);
            icon.appendChild(i);
            var title = el('h2', 'sbd-title', o.title || (kind === 'alert' ? T.notice : kind === 'prompt' ? T.input : T.confirm));
            title.id = 'sbd-t-' + Date.now();
            box.setAttribute('aria-labelledby', title.id);
            var msg = el('p', 'sbd-msg', String(message == null ? '' : message));
            box.append(icon, title, msg);

            var input = null, err = null;
            if (kind === 'prompt') {
                input = el(o.multiline ? 'textarea' : 'input', 'sbd-input');
                if (o.multiline) input.rows = 3;
                input.value = o.value || '';
                if (o.placeholder) input.placeholder = o.placeholder;
                input.setAttribute('aria-label', String(message));
                err = el('div', 'sbd-err');
                box.append(input, err);
            }
            var btns = el('div', 'sbd-btns');
            var ok = el('button', 'sbd-btn sbd-ok' + (danger ? ' is-danger' : ''), o.ok || (kind === 'confirm' ? T.yes : T.ok));
            ok.type = 'button';
            var cancel = null;
            if (kind !== 'alert') {
                cancel = el('button', 'sbd-btn sbd-cancel', o.cancel || T.cancel);
                cancel.type = 'button';
                btns.appendChild(cancel);
            }
            btns.appendChild(ok);
            box.appendChild(btns);
            back.appendChild(box);
            document.body.appendChild(back);
            var bodyOverflow = document.body.style.overflow;
            document.body.style.overflow = 'hidden';
            requestAnimationFrame(function () { requestAnimationFrame(function () { back.classList.add('is-in'); }); });
            setTimeout(function () { (input || ok).focus(); if (input && input.select) input.select(); }, 60);

            var done = false;
            function close(value) {
                if (done) return;
                done = true;
                back.classList.add('is-out');
                document.removeEventListener('keydown', onKey, true);
                setTimeout(function () {
                    back.remove();
                    document.body.style.overflow = bodyOverflow;
                    if (before && before.focus) { try { before.focus({ preventScroll: true }); } catch (e) { /* gone */ } }
                    resolve(value);
                }, 190);
            }
            function accept() {
                if (kind === 'prompt') {
                    var v = input.value;
                    if (o.required && !v.trim()) {
                        input.classList.remove('is-bad'); void input.offsetWidth; input.classList.add('is-bad');
                        err.textContent = o.requiredText || T.required;
                        input.focus();
                        return;
                    }
                    close(v);
                } else close(kind === 'confirm' ? true : undefined);
            }
            function reject() { close(kind === 'confirm' ? false : kind === 'prompt' ? null : undefined); }
            function onKey(e) {
                if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); reject(); }
                else if (e.key === 'Enter' && !(input && input.tagName === 'TEXTAREA' && !e.ctrlKey)) {
                    if (document.activeElement === cancel) return;
                    e.preventDefault(); accept();
                } else if (e.key === 'Tab') { // keep focus in the dialog
                    var f = [input, cancel, ok].filter(Boolean);
                    var idx = f.indexOf(document.activeElement);
                    e.preventDefault();
                    f[(idx + (e.shiftKey ? -1 : 1) + f.length) % f.length].focus();
                }
            }
            document.addEventListener('keydown', onKey, true);
            ok.addEventListener('click', accept);
            if (cancel) cancel.addEventListener('click', reject);
            back.addEventListener('mousedown', function (e) { if (e.target === back) reject(); });
            // an open Bootstrap modal underneath would pull focus back to itself - keep focus events to ourselves
            back.addEventListener('focusin', function (e) { e.stopPropagation(); });
        });
    }

    window.SBDialog = {
        confirm: function (m, o) { return open('confirm', m, o); },
        alert: function (m, o) { return open('alert', m, o); },
        prompt: function (m, o) { return open('prompt', m, o); }
    };

    /** Resubmit a form after an async confirm, keeping the button that was clicked (its name=value). */
    window.SBDialog.submit = function (form, submitter, flag) {
        form.dataset[flag || 'confirmed'] = '1';
        if (form.requestSubmit) {
            try { form.requestSubmit(submitter && submitter.form === form ? submitter : undefined); return; } catch (e) { /* old browser */ }
        }
        if (submitter && submitter.name) {
            var h = document.createElement('input');
            h.type = 'hidden'; h.name = submitter.name; h.value = submitter.value;
            form.appendChild(h);
        }
        form.submit();
    };
})();
