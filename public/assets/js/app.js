/* SasthoBazar - base JS */
(function () {
    'use strict';

    // CSRF token for AJAX: use SB.fetch() instead of fetch() for POST requests
    var meta = document.querySelector('meta[name="csrf-token"]');
    window.SB = {
        csrf: meta ? meta.content : '',
        fetch: function (url, opts) {
            opts = opts || {};
            opts.headers = Object.assign({ 'X-CSRF-TOKEN': this.csrf, 'X-Requested-With': 'XMLHttpRequest' }, opts.headers || {});
            opts.credentials = 'same-origin';
            return fetch(url, opts);
        }
    };

    // Animated dialogs (dialog.js); falls back to the browser's own boxes if that file did not load.
    var Dlg = window.SBDialog || {
        confirm: function (m) { return Promise.resolve(window.confirm(m)); },
        alert: function (m) { window.alert(m); return Promise.resolve(); },
        prompt: function (m, o) { return Promise.resolve(window.prompt(m, (o && o.value) || '')); },
        submit: function (f, s, flag) { f.dataset[flag || 'confirmed'] = '1'; if (f.requestSubmit) f.requestSubmit(s && s.form === f ? s : undefined); else f.submit(); }
    };
    window.SBDialog = Dlg;
    // Ask first, then click the same button again (so formaction / name=value / other handlers all still work).
    function confirmClick(e, btn, msg, danger) {
        if (btn.dataset.clickOk === '1') { delete btn.dataset.clickOk; return; }
        e.preventDefault();
        e.stopImmediatePropagation();
        Dlg.confirm(msg, { danger: !!danger }).then(function (ok) {
            if (!ok) return;
            btn.dataset.clickOk = '1';
            btn.click();
        });
    }

    // Buttons with data-reason-prompt="question": ask for a reason, put it in the form's "reason" field (cancel / empty = no submit).
    document.addEventListener('click', function (e) {
        var b = e.target.closest && e.target.closest('[data-reason-prompt]');
        if (!b || !b.form) return;
        e.preventDefault();
        Dlg.prompt(b.getAttribute('data-reason-prompt'), { required: true, multiline: true, danger: true }).then(function (r) {
            if (r === null || !r.trim()) return;
            var field = b.form.querySelector('input[name="reason"], textarea[name="reason"]');
            if (field) field.value = r.trim();
            Dlg.submit(b.form, b); // the reason box was the confirmation
        });
    });

    // Confirm before submitting forms marked with data-confirm="message" (data-confirm-danger="1" = red button).
    document.addEventListener('submit', function (e) {
        var form = e.target;
        var msg = form.getAttribute && form.getAttribute('data-confirm');
        if (!msg) return;
        if (form.dataset.confirmed === '1') { delete form.dataset.confirmed; return; }
        e.preventDefault();
        var sub = e.submitter;
        var danger = form.dataset.confirmDanger === '1' || !!(sub && /danger/.test(sub.className));
        Dlg.confirm(msg, { danger: danger }).then(function (ok) { if (ok) Dlg.submit(form, sub); });
    });

    // Prevent double submits (slow uploads): disable submit buttons once the form really submits
    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (e.defaultPrevented || form.method.toLowerCase() !== 'post') return;
        // after the browser has built the form data (so the clicked button's name/value is still sent)
        setTimeout(function () {
            document.querySelectorAll('button[type="submit"], button:not([type])').forEach(function (b) {
                if (b.form === form && !b.disabled) { b.disabled = true; b.dataset.autoDisabled = '1'; }
            });
        }, 0);
    });
    // Back/forward cache restores the page with disabled buttons - re-enable the ones we disabled
    window.addEventListener('pageshow', function () {
        document.querySelectorAll('button[data-auto-disabled]').forEach(function (b) {
            b.disabled = false;
            delete b.dataset.autoDisabled;
        });
    });

    // Cascading Division > District > Upazila picker
    document.querySelectorAll('#locationPicker, [data-location-picker]').forEach(function (box) {
        var api = box.dataset.api;
        var levels = ['division', 'district', 'upazila'];
        box.addEventListener('change', function (e) {
            var level = e.target.dataset.level;
            var idx = levels.indexOf(level);
            if (idx < 0 || idx === levels.length - 1) return;
            for (var i = idx + 1; i < levels.length; i++) {
                var s = box.querySelector('[data-level="' + levels[i] + '"]');
                s.length = 1; s.disabled = true;
            }
            if (!e.target.value) return;
            var next = box.querySelector('[data-level="' + levels[idx + 1] + '"]');
            fetch(api + '/' + encodeURIComponent(e.target.value), { credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (rows) {
                    rows.forEach(function (row) { next.add(new Option(row.name, row.id)); });
                    next.disabled = false;
                });
        });
    });

    // Role permission matrix: column / row / all toggles + live counter
    var form = document.getElementById('roleForm');
    if (form) {
        var boxes = function (scope) {
            return Array.prototype.slice.call((scope || form).querySelectorAll('input.perm-cb:not(:disabled)'));
        };
        var counter = document.getElementById('permCount');
        var refresh = function () {
            if (counter) counter.textContent = form.querySelectorAll('input.perm-cb:checked').length;
            form.querySelectorAll('[data-row-toggle]').forEach(function (t) {
                var row = form.querySelector('tr[data-row="' + t.dataset.rowToggle + '"]');
                var b = boxes(row);
                t.checked = b.length > 0 && b.every(function (x) { return x.checked; });
            });
            form.querySelectorAll('thead input[data-col]').forEach(function (t) {
                var b = boxes().filter(function (x) { return x.dataset.col === t.dataset.col; });
                t.checked = b.length > 0 && b.every(function (x) { return x.checked; });
            });
        };
        form.addEventListener('change', function (e) {
            var t = e.target;
            if (t.matches('thead input[data-col]')) {
                boxes().forEach(function (x) { if (x.dataset.col === t.dataset.col) x.checked = t.checked; });
            } else if (t.dataset.rowToggle) {
                boxes(form.querySelector('tr[data-row="' + t.dataset.rowToggle + '"]')).forEach(function (x) { x.checked = t.checked; });
            } else if (t.classList.contains('perm-cb') && t.checked && t.dataset.col !== 'view') {
                // granting any action also needs "view" of that module
                var view = t.closest('tr').querySelector('input.perm-cb[data-col="view"]:not(:disabled)');
                if (view) view.checked = true;
            }
            refresh();
        });
        form.querySelectorAll('[data-matrix]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var on = btn.dataset.matrix === 'all';
                boxes().forEach(function (x) { x.checked = on; });
                refresh();
            });
        });
        refresh();
    }

    /* ================= Catalog forms ================= */

    var isBn = document.documentElement.lang === 'bn';
    var t = function (bn, en) { return isBn ? bn : en; };

    // Slug: fill from the name until the user edits the slug field (Bangla letters kept)
    function slugify(s) {
        return s.toLowerCase().trim()
            .replace(/[^\p{L}\p{N}ঀ-৿]+/gu, '-')
            .replace(/^-+|-+$/g, '');
    }
    document.querySelectorAll('[data-slug-source]').forEach(function (src) {
        var target = document.querySelector(src.dataset.slugSource);
        if (!target) return;
        var touched = target.value !== '';
        target.addEventListener('input', function () { touched = target.value !== ''; });
        target.addEventListener('blur', function () { if (target.value) target.value = slugify(target.value); });
        src.addEventListener('input', function () { if (!touched) target.placeholder = slugify(src.value) || target.placeholder; });
    });

    // Character counters: data-counter="70" shows "12 / 70" (recommended length)
    document.querySelectorAll('[data-counter]').forEach(function (el) {
        var rec = parseInt(el.dataset.counter, 10);
        var out = document.createElement('div');
        out.className = 'form-text text-end';
        el.insertAdjacentElement('afterend', out);
        var upd = function () {
            var n = el.value.length;
            out.textContent = n + ' / ' + rec;
            out.classList.toggle('text-warning', n > rec);
        };
        el.addEventListener('input', upd);
        upd();
    });

    // Icon preview (bootstrap icon class)
    var iconInput = document.getElementById('icon');
    var iconPreview = document.querySelector('[data-icon-preview]');
    if (iconInput && iconPreview) {
        iconInput.addEventListener('input', function () {
            iconPreview.className = 'bi ' + (/^bi-[a-z0-9-]+$/.test(iconInput.value) ? iconInput.value : 'bi-folder');
        });
    }

    // Image inputs: client-side type/size/count check + thumbnail preview (server re-validates everything)
    var IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
    document.querySelectorAll('input[type=file][data-image-input]').forEach(function (input) {
        var box = input.parentElement.querySelector('.image-preview');
        var maxMb = parseFloat(input.dataset.maxMb || '5');
        var maxCount = parseInt(input.dataset.maxCount || '1', 10);
        var postMax = parseFloat(input.dataset.postMaxMb || '0');
        var radioName = input.dataset.primaryRadio;
        var feedback = document.createElement('div');
        feedback.className = 'invalid-feedback';
        input.insertAdjacentElement('afterend', feedback);

        input.addEventListener('change', function () {
            var files = Array.prototype.slice.call(input.files || []);
            var errors = [];
            var total = 0;
            if (files.length > maxCount) {
                errors.push(t('সর্বোচ্চ ' + maxCount + 'টি ছবি দেওয়া যাবে।', 'You can add at most ' + maxCount + ' image(s).'));
            }
            files.forEach(function (f) {
                total += f.size;
                if (IMAGE_TYPES.indexOf(f.type) < 0) errors.push(f.name + ': ' + t('শুধু JPG, PNG, WEBP বা GIF।', 'only JPG, PNG, WEBP or GIF.'));
                else if (f.size > maxMb * 1048576) errors.push(f.name + ': ' + t('সর্বোচ্চ ' + maxMb + ' MB।', 'max ' + maxMb + ' MB.'));
            });
            if (!errors.length && postMax && total > postMax * 1048576 * 0.95) {
                errors.push(t('সব ছবি মিলিয়ে ' + postMax + ' MB-এর বেশি — কম ছবি দিন।', 'All images together exceed ' + postMax + ' MB — upload fewer at a time.'));
            }
            if (box) box.innerHTML = '';
            if (errors.length) {
                input.value = '';
                input.classList.add('is-invalid');
                feedback.textContent = errors.join(' ');
                return;
            }
            input.classList.remove('is-invalid');
            feedback.textContent = '';
            if (!box) return;
            files.forEach(function (f, i) {
                var wrap = document.createElement('div');
                wrap.className = 'border rounded p-1 text-center small preview-item';
                var img = document.createElement('img');
                img.alt = '';
                img.src = URL.createObjectURL(f);
                img.onload = function () { URL.revokeObjectURL(img.src); };
                wrap.appendChild(img);
                if (radioName) {
                    var lbl = document.createElement('label');
                    lbl.className = 'd-block mt-1';
                    var r = document.createElement('input');
                    r.type = 'radio'; r.name = radioName; r.value = 'n' + i; r.className = 'form-check-input me-1';
                    lbl.appendChild(r);
                    lbl.appendChild(document.createTextNode(t('প্রধান', 'Primary')));
                    wrap.appendChild(lbl);
                }
                box.appendChild(wrap);
            });
        });
    });

    // Product image gallery editor: saved + new photos in one grid; main image, preview, delete, drag-and-drop order.
    document.querySelectorAll('[data-pg]').forEach(function (pg) {
        var grid = pg.querySelector('[data-pg-grid]');
        var drop = pg.querySelector('[data-pg-drop]');
        var input = pg.querySelector('[data-pg-input]');
        var orderField = pg.querySelector('[data-pg-order]');
        var errBox = pg.querySelector('[data-pg-error]');
        var card = pg.closest('.card');
        var counter = card && card.querySelector('[data-pg-counter]');
        var dialog = document.querySelector('[data-pg-dialog]');
        var max = parseInt(pg.dataset.max || '10', 10);
        var maxMb = parseFloat(pg.dataset.maxMb || '5');
        var maxPx = parseInt(pg.dataset.maxPx || '3000', 10);
        var postMax = parseFloat(pg.dataset.postMaxMb || '0');
        var TYPES = ['image/jpeg', 'image/png', 'image/webp'];
        var dragged = null;

        var items = function () { return Array.prototype.slice.call(grid.querySelectorAll('[data-pg-item]')); };
        var live = function () { return items().filter(function (it) { return !it.classList.contains('is-del'); }); };
        var showError = function (msgs) { errBox.textContent = msgs.join(' '); };

        // keep the file input, radio values, order field, counter and main badge in sync with the grid
        var sync = function () {
            var newItems = items().filter(function (it) { return it.dataset.new === '1'; });
            if (window.DataTransfer) {
                var dt = new DataTransfer();
                newItems.forEach(function (it, i) {
                    dt.items.add(it._file);
                    it.dataset.key = 'n' + i;
                    it.querySelector('input[type=radio]').value = 'n' + i;
                });
                input.files = dt.files;
            }
            // the first photo in the grid is the main one (the shop shows the main photo first)
            var lv = live();
            items().forEach(function (it) {
                var main = lv.length > 0 && it === lv[0];
                it.querySelector('input[type=radio]').checked = main;
                it.classList.toggle('is-main', main);
            });
            orderField.value = lv.map(function (it) { return it.dataset.key; }).join(',');
            if (counter) counter.textContent = lv.length + '/' + max + ' ' + t('ছবি', 'images');
            drop.hidden = lv.length >= max;
        };

        var addFiles = function (list) {
            var errors = [];
            var files = Array.prototype.slice.call(list || []);
            var room = max - live().length;
            if (files.length > room) {
                errors.push(t('আর ' + room + 'টি ছবি দেওয়া যাবে (সর্বোচ্চ ' + max + ')।', 'You can add ' + room + ' more image(s) (max ' + max + ').'));
                files = files.slice(0, Math.max(0, room));
            }
            var total = items().filter(function (it) { return it.dataset.new === '1'; }).reduce(function (s, it) { return s + it._file.size; }, 0);
            var pending = files.length;
            if (!pending) { showError(errors); return; }
            files.forEach(function (f) {
                var fail = function (m) { errors.push(f.name + ': ' + m); done(); };
                var done = function () { if (--pending === 0) { showError(errors); sync(); } };
                if (TYPES.indexOf(f.type) < 0) return fail(t('শুধু JPG, PNG বা WEBP।', 'only JPG, PNG or WEBP.'));
                if (f.size > maxMb * 1048576) return fail(t('সর্বোচ্চ ' + maxMb + ' MB।', 'max ' + maxMb + ' MB.'));
                if (postMax && total + f.size > postMax * 1048576 * 0.95) return fail(t('একবারে এত বড় আপলোড হবে না — আগে সেভ করুন।', 'too much to upload at once — save first.'));
                var url = URL.createObjectURL(f);
                var probe = new Image();
                probe.onload = function () {
                    if (probe.naturalWidth > maxPx || probe.naturalHeight > maxPx) { URL.revokeObjectURL(url); return fail(t('সর্বোচ্চ ' + maxPx + ' px।', 'max ' + maxPx + ' px per side.')); }
                    total += f.size;
                    grid.insertBefore(makeItem(f, url), drop);
                    done();
                };
                probe.onerror = function () { URL.revokeObjectURL(url); fail(t('ছবিটি খোলা যাচ্ছে না।', 'cannot read this image.')); };
                probe.src = url;
            });
        };

        var makeItem = function (file, url) {
            var it = document.createElement('div');
            it.className = 'pg-item is-new';
            it.draggable = true;
            it.dataset.pgItem = '';
            it.dataset.new = '1';
            it._file = file;
            it.innerHTML = '<input class="visually-hidden" type="radio" name="primary_image" value="" tabindex="-1" aria-hidden="true">'
                + '<div class="pg-thumb"><img alt=""><span class="pg-main-badge"><i class="bi bi-star-fill"></i> ' + t('প্রধান ছবি', 'Main image') + '</span>'
                + '<span class="pg-new-badge">' + t('নতুন', 'New') + '</span><span class="pg-grip" aria-hidden="true"><i class="bi bi-grip-vertical"></i></span></div>'
                + '<div class="pg-tools">'
                + '<button type="button" data-pg-main title="' + t('প্রধান ছবি করুন', 'Set as main image') + '"><i class="bi bi-star"></i></button>'
                + '<button type="button" data-pg-view title="' + t('দেখুন', 'Preview') + '"><i class="bi bi-eye"></i></button>'
                + '<button type="button" data-pg-move="-1" title="' + t('বামে সরান', 'Move left') + '"><i class="bi bi-arrow-left"></i></button>'
                + '<button type="button" data-pg-move="1" title="' + t('ডানে সরান', 'Move right') + '"><i class="bi bi-arrow-right"></i></button>'
                + '<button type="button" class="pg-danger" data-pg-remove title="' + t('বাদ দিন', 'Remove') + '"><i class="bi bi-x-lg"></i></button>'
                + '</div><small class="d-block text-truncate text-muted mt-1"></small>';
            it.querySelector('img').src = url;
            it.querySelector('small').textContent = file.name;
            it.querySelectorAll('.pg-tools button').forEach(function (b) { b.setAttribute('aria-label', b.title); });
            return it;
        };

        // buttons (event delegation covers saved and new items)
        grid.addEventListener('click', function (e) {
            var btn = e.target.closest('button');
            var it = btn && btn.closest('[data-pg-item]');
            if (!it) return;
            if (btn.hasAttribute('data-pg-main')) {
                if (it.classList.contains('is-del')) return;
                grid.insertBefore(it, items()[0]); // main photo = first photo
            } else if (btn.hasAttribute('data-pg-view')) {
                if (dialog && dialog.showModal) { dialog.querySelector('img').src = it.querySelector('img').src; dialog.showModal(); }
                else window.open(it.querySelector('img').src, '_blank', 'noopener');
            } else if (btn.hasAttribute('data-pg-move')) {
                var all = items();
                var i = all.indexOf(it) + parseInt(btn.dataset.pgMove, 10);
                if (i < 0 || i >= all.length) return;
                if (btn.dataset.pgMove === '1') grid.insertBefore(all[i], it); else grid.insertBefore(it, all[i]);
                btn.focus();
            } else if (btn.hasAttribute('data-pg-remove')) {
                if (it.dataset.new === '1') {
                    URL.revokeObjectURL(it.querySelector('img').src);
                    it.remove();
                } else { // saved photo: mark for deletion (undo possible until the form is saved)
                    if (it.classList.contains('is-del') && live().length >= max) { showError([t('সর্বোচ্চ ' + max + 'টি ছবি।', 'Maximum ' + max + ' images.')]); return; }
                    var del = it.querySelector('[data-pg-del]');
                    var on = del.value !== '1';
                    del.value = on ? '1' : '0';
                    it.classList.toggle('is-del', on);
                    btn.querySelector('i').className = 'bi ' + (on ? 'bi-arrow-counterclockwise' : 'bi-trash');
                    btn.title = on ? t('ফিরিয়ে আনুন', 'Undo delete') : t('মুছুন', 'Delete');
                }
            }
            sync();
        });

        // drag-and-drop ordering
        grid.addEventListener('dragstart', function (e) {
            dragged = e.target.closest('[data-pg-item]');
            if (!dragged) return;
            dragged.classList.add('is-drag');
            e.dataTransfer.effectAllowed = 'move';
            try { e.dataTransfer.setData('text/plain', dragged.dataset.key || ''); } catch (x) { /* old browsers */ }
        });
        grid.addEventListener('dragover', function (e) {
            if (dragged) {
                e.preventDefault();
                var over = e.target.closest('[data-pg-item]');
                if (!over || over === dragged) return;
                var r = over.getBoundingClientRect();
                grid.insertBefore(dragged, (e.clientX - r.left) > r.width / 2 ? over.nextSibling : over);
            } else if (e.dataTransfer && Array.prototype.indexOf.call(e.dataTransfer.types || [], 'Files') >= 0) {
                e.preventDefault();
                drop.classList.add('is-over');
            }
        });
        grid.addEventListener('dragleave', function (e) { if (e.target === drop) drop.classList.remove('is-over'); });
        grid.addEventListener('drop', function (e) {
            drop.classList.remove('is-over');
            if (dragged) { e.preventDefault(); return; }
            if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length) { e.preventDefault(); addFiles(e.dataTransfer.files); }
        });
        grid.addEventListener('dragend', function () {
            if (dragged) dragged.classList.remove('is-drag');
            dragged = null;
            if (grid.lastElementChild !== drop) grid.appendChild(drop);
            sync();
        });

        input.addEventListener('change', function () {
            if (!window.DataTransfer) return; // very old browser: the chosen files are uploaded as they are
            var fresh = Array.prototype.slice.call(input.files || []);
            sync(); // put the photos already in the grid back into the input
            addFiles(fresh);
        });
        if (dialog) {
            dialog.querySelector('[data-pg-close]').addEventListener('click', function () { dialog.close(); });
            dialog.addEventListener('click', function (e) { if (e.target === dialog) dialog.close(); });
        }
        sync();
    });

    // select[data-autosubmit]: submit its form on change (admin filters, page pickers)
    document.querySelectorAll('select[data-autosubmit]').forEach(function (sel) {
        sel.addEventListener('change', function () { if (sel.form) sel.form.submit(); });
    });

    // Page builder: ask for a template name before saving a section / page as a template
    document.querySelectorAll('form[data-tpl-name]').forEach(function (f) {
        f.addEventListener('submit', function (e) {
            if (f.dataset.tplOk === '1') { delete f.dataset.tplOk; return; }
            e.preventDefault();
            Dlg.prompt(f.dataset.tplName, { icon: 'bi-bookmark-plus' }).then(function (name) {
                if (name === null) return;
                f.querySelector('input[name="name"]').value = name.trim();
                Dlg.submit(f, e.submitter, 'tplOk');
            });
        });
    });
    // Template library: positions follow the chosen page
    document.querySelectorAll('[data-tpl-insert]').forEach(function (f) {
        var page = f.querySelector('[data-tpl-page]'), pos = f.querySelector('[data-tpl-pos]');
        var sync = function () {
            var allowed = (page.selectedOptions[0].dataset.positions || '').split(',');
            Array.prototype.forEach.call(pos.options, function (o) { o.hidden = allowed.indexOf(o.value) < 0; o.disabled = o.hidden; });
            if (pos.selectedOptions[0].disabled) { var first = Array.prototype.find.call(pos.options, function (o) { return !o.disabled; }); if (first) first.selected = true; }
        };
        page.addEventListener('change', sync);
        sync();
    });

    // Page builder: drag a section / built-in block to a new place; the order is saved at once
    document.querySelectorAll('[data-pb-sort]').forEach(function (list) {
        var dragged = null, before = '';
        var order = function () { return Array.prototype.map.call(list.querySelectorAll('[data-id]'), function (li) { return li.dataset.id; }); };
        var tokenEl = document.querySelector('input[name="_csrf"]');
        var toast = function (msg, ok) {
            var t = document.createElement('div');
            t.className = 'pb-toast ' + (ok ? 'ok' : 'err');
            t.setAttribute('role', 'status');
            t.textContent = msg;
            document.body.appendChild(t);
            setTimeout(function () { t.classList.add('out'); }, 1600);
            setTimeout(function () { t.remove(); }, 2200);
        };
        var save = function () {
            var ids = order();
            if (ids.join(',') === before) return;
            var fd = new FormData();
            ids.forEach(function (id) { fd.append('ids[]', id); });
            if (tokenEl) fd.append('_csrf', tokenEl.value);
            list.classList.add('pb-saving');
            fetch(list.dataset.pbSort, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': tokenEl ? tokenEl.value : '' } })
                .then(function (r) { return r.json().then(function (d) { return [r.ok, d]; }); })
                .then(function (res) {
                    toast(res[1].message || '', res[0]);
                    if (!res[0]) location.reload();
                    // arrow buttons: first / last rows cannot move further
                    var lis = list.querySelectorAll('[data-id]');
                    lis.forEach(function (li, i) {
                        var up = li.querySelector('input[value="up"] + button'), down = li.querySelector('input[value="down"] + button');
                        if (up) up.disabled = i === 0;
                        if (down) down.disabled = i === lis.length - 1;
                    });
                })
                .catch(function () { toast(document.documentElement.lang === 'bn' ? 'সংরক্ষণ হয়নি, পেজ রিলোড হচ্ছে…' : 'Not saved, reloading…', false); setTimeout(function () { location.reload(); }, 900); })
                .finally(function () { list.classList.remove('pb-saving'); });
        };
        list.addEventListener('dragstart', function (e) {
            dragged = e.target.closest('[data-id]');
            if (!dragged) return;
            before = order().join(',');
            dragged.classList.add('pb-dragging');
            e.dataTransfer.effectAllowed = 'move';
            try { e.dataTransfer.setData('text/plain', dragged.dataset.id); } catch (x) { /* old browsers */ }
        });
        list.addEventListener('dragover', function (e) {
            if (!dragged) return;
            e.preventDefault();
            var over = e.target.closest('[data-id]');
            if (!over || over === dragged) return;
            var r = over.getBoundingClientRect();
            list.insertBefore(dragged, (e.clientY - r.top) > r.height / 2 ? over.nextSibling : over);
        });
        list.addEventListener('drop', function (e) { if (dragged) e.preventDefault(); });
        list.addEventListener('dragend', function () {
            if (!dragged) return;
            dragged.classList.remove('pb-dragging');
            dragged = null;
            save();
        });
    });

    // Admin → Store sections: reorder rows (drag or arrows), then "Save order"; delete asks first
    document.querySelectorAll('[data-ss-sort]').forEach(function (form) {
        var body = form.querySelector('[data-ss-body]');
        var save = form.querySelector('[data-ss-save]');
        var dragged = null;
        var changed = function () { if (save) save.disabled = false; };
        form.addEventListener('click', function (e) {
            var mv = e.target.closest('[data-ss-move]');
            if (mv) {
                var row = mv.closest('tr');
                if (mv.dataset.ssMove === '-1' && row.previousElementSibling) body.insertBefore(row, row.previousElementSibling);
                if (mv.dataset.ssMove === '1' && row.nextElementSibling) body.insertBefore(row.nextElementSibling, row);
                mv.focus();
                changed();
                return;
            }
            var del = e.target.closest('[data-ss-delete]');
            if (del) confirmClick(e, del, del.dataset.ssDelete, true);
        });
        body.addEventListener('dragstart', function (e) { dragged = e.target.closest('tr'); if (dragged) dragged.classList.add('opacity-50'); });
        body.addEventListener('dragover', function (e) {
            if (!dragged) return;
            e.preventDefault();
            var over = e.target.closest('tr');
            if (!over || over === dragged) return;
            var r = over.getBoundingClientRect();
            body.insertBefore(dragged, (e.clientY - r.top) > r.height / 2 ? over.nextSibling : over);
        });
        body.addEventListener('dragend', function () { if (dragged) dragged.classList.remove('opacity-50'); dragged = null; changed(); });
    });
    document.querySelectorAll('[data-ss-source]').forEach(function (sel) {
        var sync = function () {
            document.querySelectorAll('[data-ss-ref]').forEach(function (box) { box.hidden = box.dataset.ssRef !== sel.value; });
        };
        sel.addEventListener('change', sync);
        sync();
    });

    // Existing product images: dim the card when marked for deletion
    document.querySelectorAll('[data-image-delete]').forEach(function (cb) {
        cb.addEventListener('change', function () { cb.closest('.image-card').classList.toggle('opacity-50', cb.checked); });
    });

    // CSV file input check
    document.querySelectorAll('input[type=file][data-csv-input]').forEach(function (input) {
        var fb = input.parentElement.querySelector('[data-csv-error]');
        input.addEventListener('change', function () {
            var f = input.files && input.files[0];
            var msg = '';
            if (f && !/\.(csv|txt)$/i.test(f.name)) msg = t('শুধু .csv ফাইল দিন।', 'Please choose a .csv file.');
            else if (f && f.size > parseFloat(input.dataset.maxMb) * 1048576) msg = t('ফাইল খুব বড়।', 'File is too large.');
            input.classList.toggle('is-invalid', !!msg);
            if (fb) fb.textContent = msg;
            if (msg) input.value = '';
        });
    });

    var productForm = document.getElementById('productForm');
    if (productForm) {
        // Variants repeater
        var body = productForm.querySelector('[data-variant-body]');
        var tpl = document.getElementById('variantTemplate');
        var table = productForm.querySelector('[data-variant-table]');
        var counter = productForm.querySelector('[data-variant-count]');
        var addBtn = productForm.querySelector('[data-variant-add]');
        var next = body ? body.querySelectorAll('[data-variant-row]').length : 0;
        var refreshVariants = function () {
            var n = body.querySelectorAll('[data-variant-row]').length;
            if (counter) counter.textContent = n;
            table.classList.toggle('d-none', n === 0);
            addBtn.disabled = n >= parseInt(addBtn.dataset.max, 10);
            if (n && !body.querySelector('input[name="variants_default"]:checked')) {
                body.querySelector('input[name="variants_default"]').checked = true;
            }
        };
        if (addBtn && tpl && body) {
            addBtn.addEventListener('click', function () {
                body.insertAdjacentHTML('beforeend', tpl.innerHTML.replace(/__i__/g, 'n' + (next++)));
                refreshVariants();
                var rows = body.querySelectorAll('[data-variant-row]');
                rows[rows.length - 1].querySelector('input[type=text], input:not([type])').focus();
            });
            body.addEventListener('click', function (e) {
                var btn = e.target.closest('[data-variant-remove]');
                if (!btn) return;
                var row = btn.closest('[data-variant-row]');
                var hasId = row.querySelector('input[name$="[id]"]').value !== '';
                var drop = function () { row.remove(); refreshVariants(); };
                if (!hasId) { drop(); return; }
                Dlg.confirm(t('এই ভ্যারিয়েন্ট মুছে ফেলবেন? সেভ করলে কার্যকর হবে।', 'Remove this variant? It is deleted when you save.'), { danger: true }).then(function (ok) { if (ok) drop(); });
            });
        }

        // Variant option groups (Size, Color ...): each variant row picks one value per group; "Generate" adds every combination
        var vbox = productForm.querySelector('[data-vopt]');
        if (vbox && body && tpl) {
            var vin = vbox.querySelector('[data-vopt-input]');
            var vlist = vbox.querySelector('[data-vopt-list]');
            var vAdd = vbox.querySelector('[data-vopt-add]');
            var vGen = vbox.querySelector('[data-vopt-generate]');
            var groups = [];
            try { groups = JSON.parse(vin.value || '[]') || []; } catch (err) { groups = []; }
            var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); };
            var COLORS = { red: '#dc2626', blue: '#2563eb', green: '#16a34a', black: '#111827', white: '#ffffff', yellow: '#facc15', pink: '#ec4899', purple: '#9333ea',
                orange: '#f97316', grey: '#9ca3af', gray: '#9ca3af', brown: '#92400e', navy: '#1e3a8a', silver: '#cbd5e1', gold: '#d4a017', maroon: '#7f1d1d', sky: '#38bdf8' };
            var guessHex = function (name) { var k = String(name).toLowerCase().split(/\s+/).pop(); return COLORS[k] || '#cccccc'; };
            var live = function () { return groups.filter(function (g) { return String(g.name_en || '').trim() !== '' && g.values.length; }); };
            var save = function () { vin.value = live().length ? JSON.stringify(groups) : ''; };
            var labelOf = function (g, en, bn) {
                for (var i = 0; i < g.values.length; i++) if (g.values[i].en === en) return bn && g.values[i].bn ? g.values[i].bn : en;
                return en;
            };
            var autoName = function (lg, arr, bn) { return arr.map(function (v, i) { return labelOf(lg[i], v, bn); }).join(' / '); };
            // value list from "6FR, 8FR, 10FR" (+ Bangla in the same order); colors kept by name
            var setValues = function (g, enText, bnText) {
                var old = {}; g.values.forEach(function (v) { old[v.en.toLowerCase()] = v; });
                var bns = String(bnText || '').split(','), seen = {}, out = [];
                String(enText || '').split(',').forEach(function (raw, i) {
                    var en = raw.trim();
                    if (!en || seen[en.toLowerCase()]) return;
                    seen[en.toLowerCase()] = 1;
                    var o = old[en.toLowerCase()];
                    out.push({ en: en, bn: (bns[i] || '').trim(), hex: o && o.hex ? o.hex : guessHex(en) });
                });
                g.values = out.slice(0, 30);
            };
            var drawGroups = function () {
                vlist.innerHTML = groups.map(function (g, gi) {
                    var hasBn = g.values.some(function (v) { return v.bn; });
                    var sw = g.style === 'color' ? '<div class="col-12 d-flex flex-wrap gap-2">' + g.values.map(function (v, i) {
                        return '<label class="vopt-sw"><input type="color" data-ci="' + i + '" value="' + esc(v.hex || '#cccccc') + '"> ' + esc(v.en) + '</label>';
                    }).join('') + '</div>' : '';
                    return '<div class="vopt-group" data-gi="' + gi + '"><div class="row g-2 align-items-center">' +
                        '<div class="col-sm-4"><input class="form-control form-control-sm" data-k="name_en" maxlength="40" value="' + esc(g.name_en) + '" placeholder="' + esc(t('অপশনের নাম (EN), যেমন Size', 'Option name, e.g. Size')) + '"></div>' +
                        '<div class="col-sm-3"><input class="form-control form-control-sm" data-k="name_bn" maxlength="40" value="' + esc(g.name_bn) + '" placeholder="' + esc(t('বাংলা নাম, যেমন সাইজ', 'Bangla name, e.g. সাইজ')) + '"></div>' +
                        '<div class="col-sm-4"><select class="form-select form-select-sm" data-k="style">' +
                            '<option value="button"' + (g.style !== 'color' ? ' selected' : '') + '>' + esc(t('বাটন (সাইজ, ওজন...)', 'Buttons (size, weight...)')) + '</option>' +
                            '<option value="color"' + (g.style === 'color' ? ' selected' : '') + '>' + esc(t('রঙের গোল চিহ্ন', 'Color swatches')) + '</option></select></div>' +
                        '<div class="col-sm-1 text-end"><button type="button" class="btn btn-sm btn-outline-danger" data-vopt-del title="' + esc(t('মুছুন', 'Remove')) + '"><i class="bi bi-trash"></i></button></div>' +
                        '<div class="col-sm-7"><input class="form-control form-control-sm" data-k="values" value="' + esc(g.values.map(function (v) { return v.en; }).join(', ')) + '" placeholder="' + esc(t('মান, কমা দিয়ে: 6FR, 8FR, 10FR', 'Values, comma separated: 6FR, 8FR, 10FR')) + '"></div>' +
                        '<div class="col-sm-5"><input class="form-control form-control-sm" data-k="values_bn" value="' + esc(hasBn ? g.values.map(function (v) { return v.bn; }).join(', ') : '') + '" placeholder="' + esc(t('বাংলা মান, একই ক্রমে (ঐচ্ছিক)', 'Bangla values, same order (optional)')) + '"></div>' +
                        sw + '</div></div>';
                }).join('');
                vAdd.disabled = groups.length >= (parseInt(vAdd.dataset.max, 10) || 3);
                vGen.disabled = !live().length;
            };
            // every variant row: one dropdown per group; the hidden field holds ["16FR","Red"] once all are chosen
            var drawRows = function () {
                var lg = live();
                body.querySelectorAll('[data-variant-row]').forEach(function (row) {
                    var cell = row.querySelector('[data-vopt-cell]');
                    if (!cell) return;
                    var hidden = cell.querySelector('[data-vopt-value]');
                    var cur = [], sels = cell.querySelectorAll('select');
                    if (sels.length) { // the dropdowns on screen win over the saved value
                        sels.forEach(function (s) { if (s.value) cur.push(s.value); s.remove(); });
                    } else {
                        try { cur = JSON.parse(hidden.value || '[]') || []; } catch (err) { cur = []; }
                    }
                    cell.classList.toggle('d-none', !lg.length);
                    var picked = lg.map(function (g) { // a value of this group found in the row's old choice (survives deleted / moved groups)
                        for (var i = 0; i < cur.length; i++) for (var j = 0; j < g.values.length; j++) if (String(cur[i]).toLowerCase() === g.values[j].en.toLowerCase()) return g.values[j].en;
                        return '';
                    });
                    lg.forEach(function (g, gi) {
                        var s = document.createElement('select');
                        s.className = 'form-select form-select-sm';
                        s.setAttribute('data-vopt-sel', gi);
                        s.setAttribute('aria-label', g.name_en);
                        s.innerHTML = '<option value="">' + esc(g.name_en) + '…</option>' + g.values.map(function (v) {
                            return '<option value="' + esc(v.en) + '"' + (v.en === picked[gi] ? ' selected' : '') + '>' + esc(v.en) + '</option>';
                        }).join('');
                        cell.appendChild(s);
                    });
                    var all = lg.length && picked.every(function (v) { return v !== ''; });
                    hidden.value = all ? JSON.stringify(picked) : '';
                    if (all) {
                        ['name_en', 'name_bn'].forEach(function (f) {
                            var inp = row.querySelector('input[name$="[' + f + ']"]');
                            var nm = autoName(lg, picked, f === 'name_bn');
                            if (inp && (inp.value === '' || inp.value === inp.dataset.auto || (!inp.dataset.auto && inp.value === nm))) { inp.value = nm; inp.dataset.auto = nm; }
                        });
                    }
                });
            };
            var redraw = function () { save(); drawGroups(); drawRows(); };

            vAdd.addEventListener('click', function () {
                groups.push({ name_en: groups.length ? '' : 'Size', name_bn: groups.length ? '' : 'সাইজ', style: 'button', values: [] });
                redraw();
                var ins = vlist.querySelectorAll('[data-k="' + (groups.length === 1 ? 'values' : 'name_en') + '"]');
                if (ins.length) ins[ins.length - 1].focus();
            });
            vlist.addEventListener('input', function (e) {
                var box = e.target.closest('[data-gi]');
                if (!box) return;
                var g = groups[+box.dataset.gi], k = e.target.dataset.k;
                if (e.target.dataset.ci !== undefined) { g.values[+e.target.dataset.ci].hex = e.target.value; save(); return; }
                if (k === 'name_en' || k === 'name_bn') g[k] = e.target.value;
                if (k === 'values' || k === 'values_bn') setValues(g, box.querySelector('[data-k="values"]').value, box.querySelector('[data-k="values_bn"]').value);
                save();
                vGen.disabled = !live().length;
            });
            vlist.addEventListener('change', function (e) { // finished typing / changed style → redraw swatches and row dropdowns
                var box = e.target.closest('[data-gi]');
                if (!box || e.target.type === 'color') return;
                if (e.target.dataset.k === 'style') groups[+box.dataset.gi].style = e.target.value;
                redraw();
            });
            vlist.addEventListener('click', function (e) {
                var b = e.target.closest('[data-vopt-del]');
                if (!b) return;
                groups.splice(+b.closest('[data-gi]').dataset.gi, 1);
                redraw();
            });
            body.addEventListener('change', function (e) {
                if (e.target.matches('[data-vopt-sel]')) drawRows();
                if (e.target.matches('input[name$="[name_en]"], input[name$="[name_bn]"]')) delete e.target.dataset.auto; // typed by hand: keep it
            });
            new MutationObserver(function (m) { if (m.some(function (x) { return x.addedNodes.length; })) drawRows(); }).observe(body, { childList: true });

            vGen.addEventListener('click', function () {
                var lg = live();
                if (!lg.length) return;
                var combos = [[]];
                lg.forEach(function (g) {
                    var nx = [];
                    combos.forEach(function (c) { g.values.forEach(function (v) { nx.push(c.concat([v.en])); }); });
                    combos = nx;
                });
                var have = {};
                body.querySelectorAll('[data-vopt-value]').forEach(function (h) { if (h.value) have[h.value.toLowerCase()] = 1; });
                var add = combos.filter(function (c) { return !have[JSON.stringify(c).toLowerCase()]; });
                var max = parseInt(vGen.dataset.max, 10) || 30;
                var rowsNow = body.querySelectorAll('[data-variant-row]').length;
                if (!add.length) { Dlg.alert(t('সব কম্বিনেশন আগেই আছে।', 'Every combination is already in the list.')); return; }
                if (rowsNow + add.length > max) {
                    Dlg.alert(t('মোট ভ্যারিয়েন্ট ' + max + ' টির বেশি হবে না। কিছু মান কমান বা পুরনো সারি মুছুন।', 'At most ' + max + ' variants. Use fewer values or remove some rows.'));
                    return;
                }
                add.forEach(function (c) {
                    body.insertAdjacentHTML('beforeend', tpl.innerHTML.replace(/__i__/g, 'n' + (next++)));
                    var rows = body.querySelectorAll('[data-variant-row]');
                    rows[rows.length - 1].querySelector('[data-vopt-value]').value = JSON.stringify(c);
                });
                drawRows();
                refreshVariants();
            });

            if (groups.length) { drawGroups(); drawRows(); } else { vGen.disabled = true; }
        }

        // Category requires prescription -> suggest Rx flag (the Rx switch is part of the Medicine fields, so look it up each time)
        var cat = productForm.querySelector('[data-rx-source]');
        var syncRx = function (auto) {
            var rx = document.getElementById('requires_prescription');
            var rxHint = productForm.querySelector('[data-rx-hint]');
            if (!cat || !rx || !rxHint) return;
            var opt = cat.options[cat.selectedIndex];
            var needs = opt && opt.dataset.rx === '1';
            if (needs && auto) rx.checked = true;
            rxHint.classList.toggle('d-none', !(needs && !rx.checked));
        };
        if (cat) {
            cat.addEventListener('change', function () { syncRx(true); });
            productForm.addEventListener('change', function (e) { if (e.target && e.target.id === 'requires_prescription') syncRx(false); });
            productForm.addEventListener('product-type-changed', function () { syncRx(false); });
            syncRx(false);
        }

        // Status "rejected" -> reason field
        var status = productForm.querySelector('[data-status-select]');
        var rej = productForm.querySelector('[data-rejection]');
        if (status && rej) {
            status.addEventListener('change', function () { rej.classList.toggle('d-none', status.value !== 'rejected'); });
        }


        // Pricing hints: discount % and margin
        var mrp = productForm.querySelector('[data-price="mrp"]');
        var sale = productForm.querySelector('[data-price="sale"]');
        var cost = productForm.querySelector('[data-price="cost"]');
        var disc = productForm.querySelector('[data-price-discount]');
        var marg = productForm.querySelector('[data-price-margin]');
        var num = function (el) { var v = parseFloat((el && el.value || '').replace(/,/g, '')); return isNaN(v) ? null : v; };
        var syncPrice = function () {
            var m = num(mrp), s = num(sale), c = num(cost);
            var sell = s !== null ? s : m;
            disc.textContent = '';
            disc.className = 'form-text';
            if (m && s !== null) {
                if (s > m) { disc.textContent = t('বিক্রয় মূল্য MRP-এর বেশি!', 'Sale price is higher than MRP!'); disc.className = 'form-text text-danger'; }
                else disc.textContent = t('ছাড়: ', 'Discount: ') + Math.round((1 - s / m) * 1000) / 10 + '%';
            }
            marg.textContent = '';
            marg.className = 'form-text';
            if (sell && c !== null) {
                var pct = Math.round(((sell - c) / sell) * 1000) / 10;
                marg.textContent = t('মার্জিন: ', 'Margin: ') + '৳' + (sell - c).toFixed(2) + ' (' + pct + '%)';
                if (pct < 0) marg.className = 'form-text text-danger';
            }
        };
        if (mrp && sale && cost && disc && marg) {
            [mrp, sale, cost].forEach(function (el) { el.addEventListener('input', syncPrice); });
            syncPrice();
        }

        // Warn before leaving with unsaved changes
        var dirty = false;
        productForm.addEventListener('input', function () { dirty = true; });
        productForm.addEventListener('change', function () { dirty = true; });
        productForm.addEventListener('submit', function () { dirty = false; });
        window.addEventListener('beforeunload', function (e) {
            if (dirty) { e.preventDefault(); e.returnValue = ''; }
        });
    }

    /* ================= Inventory / purchase orders ================= */

    var money = function (n) {
        return '৳' + (Math.round(n * 100) / 100).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    };

    // Product picker: type 2+ letters -> live search -> pick -> hidden id + variant select.
    // Fires "product:selected" (detail = product) on the picker; bubbles.
    function initPicker(box) {
        if (box.dataset.ready) return;
        box.dataset.ready = '1';
        var input = box.querySelector('[data-picker-input]');
        var hid = box.querySelector('[data-picker-id]');
        var list = box.querySelector('[data-picker-results]');
        var variant = box.querySelector('[data-picker-variant]');
        var meta = box.querySelector('[data-picker-meta]');
        var timer = null, results = [], active = -1, ctrl = null;

        var close = function () { list.classList.add('d-none'); active = -1; };
        var render = function () {
            list.innerHTML = '';
            if (!results.length) {
                var none = document.createElement('div');
                none.className = 'list-group-item small text-muted';
                none.textContent = t('কোনো পণ্য পাওয়া যায়নি', 'No products found');
                list.appendChild(none);
            }
            results.forEach(function (p, i) {
                var b = document.createElement('button');
                b.type = 'button';
                b.className = 'list-group-item list-group-item-action small py-1' + (i === active ? ' active' : '');
                var title = document.createElement('div');
                title.className = 'fw-semibold';
                title.textContent = p.label;
                var sub = document.createElement('div');
                sub.className = i === active ? '' : 'text-muted';
                sub.textContent = (p.sku ? p.sku + ' · ' : '') + t('স্টক ', 'Stock ') + p.stock_qty +
                    (p.variants.length ? ' · ' + p.variants.length + t(' ভ্যারিয়েন্ট', ' variants') : '') +
                    (p.vendor_name ? ' · ' + p.vendor_name : '');
                b.appendChild(title);
                b.appendChild(sub);
                b.addEventListener('mousedown', function (e) { e.preventDefault(); choose(p); });
                list.appendChild(b);
            });
            list.classList.remove('d-none');
        };
        var choose = function (p) {
            hid.value = p.id;
            input.value = p.label;
            input.classList.remove('is-invalid');
            meta.textContent = 'SKU: ' + (p.sku || '—') + ' · ' + t('স্টক', 'Stock') + ': ' + p.stock_qty;
            variant.length = 1;
            p.variants.forEach(function (v) { variant.add(new Option(v.name_en + (v.sku ? ' · ' + v.sku : ''), v.id)); });
            variant.classList.toggle('d-none', !p.variants.length);
            if (p.variants.length === 1) variant.value = p.variants[0].id;
            box._product = p;
            close();
            box.dispatchEvent(new CustomEvent('product:selected', { bubbles: true, detail: p }));
        };
        input.addEventListener('input', function () {
            hid.value = '';
            variant.length = 1;
            variant.classList.add('d-none');
            meta.textContent = '';
            box._product = null;
            clearTimeout(timer);
            var q = input.value.trim();
            if (q.length < 2) { close(); return; }
            timer = setTimeout(function () {
                if (ctrl) ctrl.abort();
                ctrl = window.AbortController ? new AbortController() : null;
                fetch(box.dataset.lookup + '?q=' + encodeURIComponent(q), {
                    credentials: 'same-origin', headers: { 'Accept': 'application/json' }, signal: ctrl ? ctrl.signal : undefined
                }).then(function (r) { return r.json(); }).then(function (rows) {
                    results = Array.isArray(rows) ? rows : [];
                    active = results.length ? 0 : -1;
                    render();
                }).catch(function () { /* aborted or offline */ });
            }, 250);
        });
        input.addEventListener('keydown', function (e) {
            if (list.classList.contains('d-none') || !results.length) return;
            if (e.key === 'ArrowDown') { active = Math.min(results.length - 1, active + 1); render(); e.preventDefault(); }
            else if (e.key === 'ArrowUp') { active = Math.max(0, active - 1); render(); e.preventDefault(); }
            else if (e.key === 'Enter') { if (active >= 0) choose(results[active]); e.preventDefault(); }
            else if (e.key === 'Escape') { close(); }
        });
        input.addEventListener('blur', function () { setTimeout(close, 150); });
        variant.addEventListener('change', function () {
            box.dispatchEvent(new CustomEvent('variant:selected', { bubbles: true, detail: { product: box._product, variantId: variant.value } }));
        });
    }
    document.querySelectorAll('[data-product-picker]').forEach(initPicker);

    // Default unit cost from the product/variant purchase price
    var costFor = function (p, variantId) {
        if (!p) return null;
        var v = (p.variants || []).filter(function (x) { return String(x.id) === String(variantId); })[0];
        return (v && v.cost_price) || p.cost_price || null;
    };

    // Stock-in: suggest the purchase price
    document.querySelectorAll('[data-stock-form]').forEach(function (form) {
        var cost = form.querySelector('[data-cost-input]');
        form.addEventListener('product:selected', function (e) { if (cost) cost.placeholder = e.detail.cost_price || '0.00'; });
    });

    // Stock-out: load the product's batches into the batch select
    document.querySelectorAll('form[data-stock-out]').forEach(function (form) {
        var sel = form.querySelector('[data-batch-select]');
        var load = function () {
            var pid = form.querySelector('[data-picker-id]').value;
            var vid = form.querySelector('[data-picker-variant]').value;
            sel.length = 1;
            if (!pid) return;
            fetch(form.dataset.batchesUrl + '?product_id=' + pid + '&variant_id=' + encodeURIComponent(vid), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
                .then(function (r) { return r.json(); })
                .then(function (rows) {
                    rows.forEach(function (b) {
                        var label = b.batch_no + ' · ' + t('মজুত ', 'available ') + b.quantity_available +
                            (b.expiry_date ? ' · ' + t('মেয়াদ ', 'exp ') + b.expiry_date : '') + (Number(b.is_expired) ? ' · ' + t('মেয়াদোত্তীর্ণ', 'EXPIRED') : '');
                        sel.add(new Option(label, b.id, false, String(b.id) === sel.dataset.selected));
                    });
                });
        };
        form.addEventListener('product:selected', load);
        form.addEventListener('variant:selected', load);
        var syncType = function () {
            var damage = form.querySelector('input[name="type"]:checked').value === 'damage';
            sel.options[0].textContent = damage ? t('— ব্যাচ বাছাই করুন —', '— choose a batch —') : t('স্বয়ংক্রিয় (আগে মেয়াদ শেষ হবে এমন ব্যাচ আগে)', 'Automatic (earliest expiry first)');
        };
        form.querySelectorAll('input[name="type"]').forEach(function (r) { r.addEventListener('change', syncType); });
        syncType();
    });

    // Batch write-off: recall always takes everything left
    document.querySelectorAll('[data-writeoff-type]').forEach(function (sel) {
        var qty = sel.form.querySelector('[data-writeoff-qty]');
        var sync = function () { qty.disabled = sel.value === 'recall'; if (qty.disabled) qty.value = ''; };
        sel.addEventListener('change', sync);
        sync();
    });

    // Purchase order form: line rows, live totals
    var poForm = document.getElementById('poForm');
    if (poForm) {
        var poBody = poForm.querySelector('[data-po-body]');
        var poTpl = document.getElementById('poRowTemplate');
        var poNext = poBody.querySelectorAll('[data-po-row]').length;
        var num2 = function (el) { var v = parseFloat((el && el.value || '').replace(/,/g, '')); return isNaN(v) ? 0 : v; };
        var recalc = function () {
            var sub = 0;
            poBody.querySelectorAll('[data-po-row]').forEach(function (row) {
                var line = num2(row.querySelector('[data-po-qty]')) * num2(row.querySelector('[data-po-cost]'));
                row.querySelector('[data-po-line-total]').textContent = line ? money(line) : '—';
                sub += line;
            });
            var disc = num2(poForm.querySelector('[data-po-discount]'));
            var tax = num2(poForm.querySelector('[data-po-tax]'));
            poForm.querySelector('[data-po-subtotal]').textContent = money(sub);
            poForm.querySelector('[data-po-total]').textContent = money(Math.max(0, sub - disc + tax));
        };
        poForm.addEventListener('input', recalc);
        poForm.querySelector('[data-po-add]').addEventListener('click', function () {
            poBody.insertAdjacentHTML('beforeend', poTpl.innerHTML.replace(/__i__/g, 'n' + (poNext++)));
            var row = poBody.lastElementChild;
            initPicker(row.querySelector('[data-product-picker]'));
            row.querySelector('[data-picker-input]').focus();
        });
        poBody.addEventListener('click', function (e) {
            var btn = e.target.closest('[data-po-remove]');
            if (!btn) return;
            var rows = poBody.querySelectorAll('[data-po-row]');
            var row = btn.closest('[data-po-row]');
            if (rows.length === 1) { // keep one (empty) row
                row.querySelectorAll('input').forEach(function (i) { i.value = ''; });
                row.querySelector('[data-picker-variant]').classList.add('d-none');
            } else {
                row.remove();
            }
            recalc();
        });
        var fillCost = function (e) {
            var row = e.target.closest('[data-po-row]');
            if (!row) return;
            var p = e.detail.product || e.detail;
            var c = costFor(p, row.querySelector('[data-picker-variant]').value);
            var cost = row.querySelector('[data-po-cost]');
            if (c && !cost.value) cost.value = c;
            var qty = row.querySelector('[data-po-qty]');
            if (!qty.value) qty.focus();
            recalc();
        };
        poForm.addEventListener('product:selected', fillCost);
        poForm.addEventListener('variant:selected', fillCost);
        recalc();
    }

    // GRN: "receive everything remaining"
    var grnForm = document.getElementById('grnForm');
    if (grnForm) {
        var fill = grnForm.querySelector('[data-grn-fill]');
        if (fill) fill.addEventListener('click', function () {
            grnForm.querySelectorAll('[data-grn-row]').forEach(function (row) {
                var q = row.querySelector('[data-grn-qty]');
                if (q) q.value = row.dataset.remaining;
            });
        });
    }

    /* ================= Orders (Step 6) ================= */
    // Bulk selection on the order list
    var bulk = document.getElementById('bulkForm');
    if (bulk) {
        var all = bulk.querySelector('[data-check-all]');
        var rows = function () { return Array.prototype.slice.call(bulk.querySelectorAll('[data-row-check]')); };
        var refreshBulk = function () {
            var n = rows().filter(function (c) { return c.checked; }).length;
            var cnt = bulk.querySelector('[data-bulk-count]'); if (cnt) cnt.textContent = n;
            var btn = bulk.querySelector('[data-bulk-submit]'); if (btn) btn.disabled = n === 0;
            if (all) { all.checked = n > 0 && n === rows().length; all.indeterminate = n > 0 && n < rows().length; }
        };
        bulk.addEventListener('change', function (e) {
            if (e.target === all) rows().forEach(function (c) { c.checked = all.checked; });
            refreshBulk();
        });
        refreshBulk();
    }
    // Simple confirm for single buttons (e.g. reject prescription)
    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-confirm-click]');
        if (b) confirmClick(e, b, b.getAttribute('data-confirm-click'), /danger|warning/.test(b.className));
    });
    // Coupon form: show fields for the chosen type / scope
    var ctype = document.querySelector('[data-coupon-type]'), capp = document.querySelector('[data-coupon-applies]');
    if (ctype && capp) {
        var syncCoupon = function () {
            document.querySelectorAll('[data-show-type]').forEach(function (el) {
                el.hidden = el.getAttribute('data-show-type').split(' ').indexOf(ctype.value) < 0;
            });
            document.querySelectorAll('[data-show-applies]').forEach(function (el) {
                var on = el.getAttribute('data-show-applies') === capp.value;
                el.hidden = !on;
                el.querySelectorAll('select, input').forEach(function (i) { i.disabled = !on; });
            });
        };
        ctype.addEventListener('change', syncCoupon);
        capp.addEventListener('change', syncCoupon);
        syncCoupon();
    }
    // Generic: <div data-show-when="field:value1 value2"> is shown while the form field has one of the values
    document.querySelectorAll('form').forEach(function (form) {
        var deps = form.querySelectorAll('[data-show-when]');
        if (!deps.length) { return; }
        var sync = function () {
            deps.forEach(function (el) {
                var rule = el.getAttribute('data-show-when').split(':');
                var f = form.elements[rule[0]];
                var v = !f ? '' : (f.type === 'checkbox' ? (f.checked ? '1' : '0') : f.value);
                el.hidden = rule[1].split(' ').indexOf(v) < 0;
            });
        };
        form.addEventListener('change', sync);
        sync();
    });
    // Countdown: <span data-countdown="ISO date"> with <b data-cd="d|h|m|s">; [data-cd-days] is hidden under one day.
    // The page reloads when it reaches zero (sale over -> regular prices) unless data-no-reload is set.
    var cds = document.querySelectorAll('[data-countdown]');
    if (cds.length) {
        var isBnCd = (document.documentElement.lang || '').indexOf('bn') === 0, BNCD = '০১২৩৪৫৬৭৮৯';
        var dg = function (v) { v = String(v); return isBnCd ? v.replace(/[0-9]/g, function (d) { return BNCD[d]; }) : v; };
        var pad2 = function (n) { return dg(n < 10 ? '0' + n : String(n)); };
        var set = function (c, k, v) { var el = c.querySelector('[data-cd="' + k + '"]'); if (el) { el.textContent = v; } return el; };
        var tickCd = function () {
            cds.forEach(function (c) {
                var left = Math.max(0, Math.floor((new Date(c.getAttribute('data-countdown')).getTime() - Date.now()) / 1000));
                var days = Math.floor(left / 86400), hasDays = !!c.querySelector('[data-cd="d"]');
                set(c, 'd', dg(days));
                var wrap = c.querySelector('[data-cd-days]');
                if (wrap) { wrap.hidden = days < 1; }
                set(c, 'h', pad2(hasDays && days >= 1 ? Math.floor(left % 86400 / 3600) : Math.floor(left / 3600)));
                set(c, 'm', pad2(Math.floor(left % 3600 / 60)));
                set(c, 's', pad2(left % 60));
                if (left === 0 && !c.getAttribute('data-done') && !c.hasAttribute('data-no-reload')) {
                    c.setAttribute('data-done', '1');
                    setTimeout(function () { window.location.reload(); }, 1500);
                }
            });
        };
        tickCd();
        setInterval(tickCd, 1000);
    }
    // CMS editor: wrap the selection in tags, insert links / images, preview (scripts and event handlers stripped)
    document.querySelectorAll('[data-editor]').forEach(function (ed) {
        var ta = ed.querySelector('textarea'), out = ed.querySelector('[data-ed-output]');
        ed.querySelectorAll('[data-ed-open]').forEach(function (b) {
            b.addEventListener('click', function () {
                var open = b.getAttribute('data-ed-open'), close = b.getAttribute('data-ed-close');
                var s0 = ta.selectionStart, s1 = ta.selectionEnd, sel = ta.value.substring(s0, s1);
                var put = function (ins) {
                    ta.setRangeText(ins, s0, s1, 'end');
                    ta.focus();
                    ta.dispatchEvent(new Event('input', { bubbles: true }));
                };
                if (open === 'link' || open === 'image') {
                    Dlg.prompt(open === 'link' ? 'URL (https://... or /page/...)' : 'Image URL', { value: 'https://', icon: open === 'link' ? 'bi-link-45deg' : 'bi-image' }).then(function (u) {
                        if (!u || u === 'https://') return;
                        put(open === 'link'
                            ? '<a href="' + u.replace(/"/g, '&quot;') + '">' + (sel || u) + '</a>'
                            : '<img src="' + u.replace(/"/g, '&quot;') + '" alt="' + sel.replace(/"/g, '') + '">');
                    });
                    return;
                }
                put(open + sel + close);
            });
        });
        var pv = ed.querySelector('[data-ed-preview]');
        if (pv && out) {
            pv.addEventListener('click', function () {
                if (!out.hidden) { out.hidden = true; ta.hidden = false; return; }
                var doc = new DOMParser().parseFromString('<div>' + ta.value + '</div>', 'text/html');
                doc.querySelectorAll('script,style,iframe,object,embed,form').forEach(function (n) { n.remove(); });
                doc.querySelectorAll('*').forEach(function (n) {
                    Array.prototype.slice.call(n.attributes).forEach(function (a) {
                        if (/^on/i.test(a.name) || /^\s*javascript:/i.test(a.value)) { n.removeAttribute(a.name); }
                    });
                });
                out.innerHTML = doc.body.firstChild.innerHTML;
                out.hidden = false;
                ta.hidden = true;
            });
        }
    });
    // Admin notification bell: poll every 30 s (paused while the tab is hidden), update the badge and list,
    // show a toast for each new notification.
    var bell = document.querySelector('[data-notif-poll]');
    if (bell && window.fetch) {
        var lastId = parseInt(bell.getAttribute('data-notif-last') || '0', 10);
        var badge = bell.querySelector('[data-notif-count]'), list = bell.querySelector('[data-notif-list]');
        var readAll = bell.querySelector('[data-notif-readall]'), baseTitle = document.title;
        var isBnN = (document.documentElement.lang || '').indexOf('bn') === 0, BNN = '০১২৩৪৫৬৭৮৯';
        var dgn = function (v) { v = String(v); return isBnN ? v.replace(/[0-9]/g, function (d) { return BNN[d]; }) : v; };
        var esc = function (t) { var d = document.createElement('div'); d.textContent = t == null ? '' : String(t); return d.innerHTML; };
        var setCount = function (n) {
            badge.textContent = n > 99 ? dgn('99') + '+' : dgn(n);
            badge.hidden = n <= 0;
            if (readAll) { readAll.hidden = n <= 0; }
            document.title = (n > 0 ? '(' + dgn(n) + ') ' : '') + baseTitle;
        };
        var render = function (items) {
            if (!items.length) {
                list.innerHTML = '<div class="text-center text-muted small py-4"><i class="bi bi-bell-slash fs-4 d-block mb-1"></i>' + esc(bell.getAttribute('data-notif-empty')) + '</div>';
                return;
            }
            list.innerHTML = items.map(function (n) {
                return '<a class="dropdown-item small py-2 d-flex gap-2 ' + (n.read ? '' : 'fw-semibold bg-light') + '" href="' + esc(n.url) + '">'
                    + '<i class="bi ' + esc(n.icon) + ' text-brand"></i><span class="min-w-0"><span class="d-block text-truncate">' + esc(n.title) + '</span>'
                    + '<span class="d-block text-muted fw-normal" style="font-size:.75rem">' + esc(n.time) + '</span></span></a>';
            }).join('');
        };
        var toast = function (n) {
            var box = document.getElementById('notifToasts');
            if (!box || !window.bootstrap) { return; }
            var el = document.createElement('div');
            el.className = 'toast';
            el.setAttribute('role', 'status');
            el.innerHTML = '<div class="toast-header"><i class="bi ' + esc(n.icon) + ' me-2 text-brand"></i><strong class="me-auto small">' + esc(n.title) + '</strong>'
                + '<button type="button" class="btn-close" data-bs-dismiss="toast" aria-label="Close"></button></div>'
                + (n.text ? '<div class="toast-body small">' + esc(n.text) + '</div>' : '')
                + '<a class="stretched-link" href="' + esc(n.url) + '" aria-label="' + esc(n.title) + '"></a>';
            box.appendChild(el);
            new bootstrap.Toast(el, { delay: 8000 }).show();
            el.addEventListener('hidden.bs.toast', function () { el.remove(); });
        };
        var busy = false;
        var poll = function () {
            if (busy || document.hidden) { return; }
            busy = true;
            fetch(bell.getAttribute('data-notif-poll') + '?since=' + lastId, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }, credentials: 'same-origin' })
                .then(function (r) { if (!r.ok) { throw new Error(r.status); } return r.json(); })
                .then(function (d) {
                    setCount(d.unread || 0);
                    render(d.items || []);
                    (d['new'] || []).forEach(toast);
                    if (d.max_id > lastId) { lastId = d.max_id; }
                })
                .catch(function () { /* offline or logged out: try again next time */ })
                .then(function () { busy = false; });
        };
        setInterval(poll, 30000);
        document.addEventListener('visibilitychange', function () { if (!document.hidden) { poll(); } });
        if (readAll) {
            readAll.addEventListener('click', function (ev) {
                ev.preventDefault();
                var token = document.querySelector('meta[name="csrf-token"]');
                var body = new FormData();
                body.append('_csrf', token ? token.getAttribute('content') : '');
                fetch(bell.getAttribute('data-notif-read'), { method: 'POST', body: body, headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
                    .then(function () { setCount(0); list.querySelectorAll('.fw-semibold').forEach(function (a) { a.classList.remove('fw-semibold', 'bg-light'); }); });
            });
        }
    }
})();

/* ---------------- Vendor sign-up: documents follow the chosen business type ---------------- */
(function () {
    'use strict';
    var form = document.querySelector('[data-vr-form]');
    if (!form) { return; }
    var sync = function () {
        var r = form.querySelector('input[name=vendor_type_id]:checked');
        var req = r ? (r.getAttribute('data-req') || '').split(',') : [];
        var opt = r ? (r.getAttribute('data-opt') || '').split(',') : [];
        var hint = form.querySelector('[data-vr-docs-hint]');
        if (hint) { hint.hidden = !!r; }
        form.querySelectorAll('[data-doc]').forEach(function (box) {
            var key = box.getAttribute('data-doc'), isReq = req.indexOf(key) !== -1, show = isReq || opt.indexOf(key) !== -1;
            box.hidden = !show;
            box.querySelector('[data-doc-req]').hidden = !isReq;
            box.querySelector('[data-doc-opt]').hidden = isReq;
            box.querySelectorAll('input').forEach(function (i) { i.disabled = !show; });
        });
    };
    form.querySelectorAll('input[name=vendor_type_id]').forEach(function (r) { r.addEventListener('change', sync); });
    sync();
    // show / hide password (the storefront has its own copy in shop.js)
    form.querySelectorAll('[data-toggle-password]').forEach(function (b) {
        b.addEventListener('click', function () {
            var f = document.querySelector(b.getAttribute('data-toggle-password'));
            if (!f) { return; }
            var show = f.type === 'password';
            f.type = show ? 'text' : 'password';
            b.querySelector('i').className = 'bi ' + (show ? 'bi-eye-slash' : 'bi-eye');
        });
    });
})();

/* ---------------- Admin sidebar: collapsible groups (remembered) + quick search ---------------- */
(function () {
    'use strict';
    var nav = document.querySelector('[data-side-nav]');
    if (!nav) { return; }
    var KEY = 'sb_side_collapsed', saved = {};
    try { saved = JSON.parse(localStorage.getItem(KEY) || '{}') || {}; } catch (e) { saved = {}; }
    var groups = nav.querySelectorAll('[data-side-group]');
    groups.forEach(function (g) {
        var name = g.getAttribute('data-side-group'), btn = g.querySelector('[data-side-toggle]');
        if (!btn) { return; }
        var collapsed = g.getAttribute('data-active') === '1' ? false : !!saved[name];
        g.classList.toggle('collapsed', collapsed);
        btn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
        btn.addEventListener('click', function () {
            var now = !g.classList.contains('collapsed');
            g.classList.toggle('collapsed', now);
            btn.setAttribute('aria-expanded', now ? 'false' : 'true');
            saved[name] = now;
            try { localStorage.setItem(KEY, JSON.stringify(saved)); } catch (e) { /* private mode */ }
        });
    });
    var filter = nav.querySelector('[data-side-filter]');
    if (filter) {
        filter.addEventListener('input', function () {
            var q = filter.value.trim().toLowerCase();
            groups.forEach(function (g) {
                var any = false;
                g.querySelectorAll('[data-side-item]').forEach(function (a) {
                    var hit = q === '' || a.getAttribute('data-side-item').indexOf(q) !== -1 || a.textContent.toLowerCase().indexOf(q) !== -1;
                    a.style.display = hit ? '' : 'none';
                    if (hit) { any = true; }
                });
                g.style.display = any ? '' : 'none';
                g.classList.toggle('filtering', q !== '');
            });
        });
    }
})();

/* ---------------- Admin / seller sidebar: the menu stays where it was after a click (no jump back to the top) ---------------- */
(function () {
    'use strict';
    var side = document.getElementById('adminSidebar');
    if (!side) { return; }
    var KEY = 'sb_side_pos:' + (document.body.classList.contains('vendor-body') ? 'v' : 'a');
    // the part that scrolls: the sidebar itself on computers, its body inside the slide-in menu on phones
    var scroller = function () {
        var body = side.querySelector('.offcanvas-body');
        return body && body.scrollHeight > body.clientHeight + 1 && getComputedStyle(body).overflowY !== 'visible' ? body : side;
    };
    var offsetOf = function (link, box) { return link.getBoundingClientRect().top - box.getBoundingClientRect().top; };
    var place = function () {
        var box = scroller(), active = side.querySelector('.sidebar-link.active'), saved = null;
        try { saved = JSON.parse(sessionStorage.getItem(KEY) || 'null'); } catch (e) { saved = null; }
        if (active && saved && typeof saved.off === 'number') {
            box.scrollTop += offsetOf(active, box) - saved.off;   // same spot on the screen as when it was clicked
        } else if (saved && typeof saved.top === 'number') {
            box.scrollTop = saved.top;
        }
        if (active) { // never leave the open page's menu item out of sight
            var o = offsetOf(active, box), foot = side.querySelector('.side-foot');
            var room = box.clientHeight - (foot ? foot.offsetHeight : 0) - active.offsetHeight;
            if (o < 0 || o > room) { box.scrollTop += o - Math.max(0, room / 2); }
        }
    };
    place();
    window.addEventListener('load', place); // fonts / badges may change heights a little
    var remember = function (link) {
        var box = scroller();
        try { sessionStorage.setItem(KEY, JSON.stringify(link ? { off: offsetOf(link, box), top: box.scrollTop } : { top: box.scrollTop })); } catch (e) { /* private mode */ }
    };
    side.addEventListener('click', function (ev) {
        var a = ev.target.closest('a.sidebar-link[href]');
        if (a) { remember(a); }
    });
    // any other way of leaving the page (form save, link in the page): keep the menu's scroll position
    window.addEventListener('pagehide', function () {
        var saved = null;
        try { saved = JSON.parse(sessionStorage.getItem(KEY) || 'null'); } catch (e) { saved = null; }
        var box = scroller();
        if (!saved || typeof saved.off !== 'number' || Math.abs((saved.top || 0) - box.scrollTop) > 2) { remember(null); }
    });
})();

/* ---------------- Page builder form: repeaters, page -> positions, source-dependent fields ---------------- */
(function () {
    'use strict';
    // repeater rows: add (copy of the last row, emptied) / remove; indexes renumbered so PHP gets a clean list
    document.querySelectorAll('[data-repeater]').forEach(function (rep) {
        var list = rep.querySelector('[data-repeater-list]');
        var renumber = function () {
            list.querySelectorAll('[data-repeater-item]').forEach(function (item, i) {
                item.querySelectorAll('[name]').forEach(function (f) { f.name = f.name.replace(/\]\[\d+\]\[/, '][' + i + ']['); });
            });
        };
        rep.querySelector('[data-repeater-add]').addEventListener('click', function () {
            var items = list.querySelectorAll('[data-repeater-item]');
            if (items.length >= 30) { return; }
            var copy = items[items.length - 1].cloneNode(true);
            copy.querySelectorAll('input, textarea').forEach(function (f) { f.value = ''; });
            copy.querySelectorAll('select').forEach(function (f) { f.selectedIndex = 0; });
            list.appendChild(copy);
            renumber();
            var first = copy.querySelector('input, textarea');
            if (first) { first.focus(); }
        });
        list.addEventListener('click', function (ev) {
            var btn = ev.target.closest('[data-repeater-remove]');
            if (!btn) { return; }
            var items = list.querySelectorAll('[data-repeater-item]');
            var item = btn.closest('[data-repeater-item]');
            if (items.length > 1) { item.remove(); } else { item.querySelectorAll('input, textarea').forEach(function (f) { f.value = ''; }); }
            renumber();
        });
    });
    // positions available for the chosen page (home has extra positions)
    var pageSel = document.querySelector('[data-pb-page]'), posSel = document.querySelector('[data-pb-position]');
    if (pageSel && posSel) {
        var syncPos = function () {
            var allowed = (pageSel.selectedOptions[0].getAttribute('data-positions') || '').split(',');
            Array.prototype.forEach.call(posSel.options, function (o) { o.hidden = allowed.indexOf(o.value) === -1; o.disabled = o.hidden; });
            if (posSel.selectedOptions[0] && posSel.selectedOptions[0].disabled) { posSel.value = 'bottom'; }
        };
        pageSel.addEventListener('change', syncPos);
        syncPos();
    }
    // products section: category / brand / IDs fields only for that source
    var src = document.querySelector('[data-pb-source]');
    if (src) {
        var syncSrc = function () {
            document.querySelectorAll('[data-pb-when]').forEach(function (box) {
                box.hidden = box.getAttribute('data-pb-when') !== 'source:' + src.value;
            });
        };
        src.addEventListener('change', syncSrc);
        syncSrc();
    }
})();

/* ---------------- Settings → Watermark: live preview ---------------- */
(function () {
    'use strict';
    var form = document.querySelector('[data-wm-form]'), img = document.querySelector('[data-wm-preview]');
    if (!form || !img) { return; }
    var timer = null;
    var refresh = function () {
        form.querySelectorAll('[data-wm-out]').forEach(function () {});
        document.querySelectorAll('[data-wm-out]').forEach(function (b) {
            var f = document.getElementById(b.getAttribute('data-wm-out'));
            if (f) { b.textContent = f.value; }
        });
        clearTimeout(timer);
        timer = setTimeout(function () {
            var type = (form.querySelector('input[name=watermark_type]:checked') || {}).value || 'text';
            var q = new URLSearchParams({
                type: type,
                text: form.querySelector('[name=watermark_text]').value,
                position: form.querySelector('[name=watermark_position]').value,
                opacity: form.querySelector('[name=watermark_opacity]').value,
                size: form.querySelector('[name=watermark_size]').value,
                color: form.querySelector('[name=watermark_color]').value,
                _: Date.now()
            });
            img.src = img.getAttribute('data-src') + '?' + q.toString();
        }, 300);
    };
    form.querySelectorAll('[data-wm]').forEach(function (f) { f.addEventListener('input', refresh); f.addEventListener('change', refresh); });
})();

/* ---------------- Bulk select on admin lists (form[data-bulk] + [data-bulk-item] checkboxes + [data-bulk-bar]) ---------------- */
(function () {
    'use strict';
    var form = document.querySelector('form[data-bulk]');
    var bar = document.querySelector('[data-bulk-bar]');
    if (!form || !bar) return;
    var all = document.querySelector('[data-bulk-all]');
    var items = function () { return Array.prototype.slice.call(document.querySelectorAll('[data-bulk-item]')); };
    var text = bar.querySelector('[data-bulk-count-text]');
    var select = bar.querySelector('select[name="action"]');
    var bn = document.documentElement.lang === 'bn';
    var digits = function (n) { return bn ? String(n).replace(/[0-9]/g, function (d) { return '০১২৩৪৫৬৭৮৯'[d]; }) : String(n); };

    function refresh() {
        var list = items(), on = list.filter(function (c) { return c.checked; }).length;
        list.forEach(function (c) { var tr = c.closest('tr'); if (tr) tr.classList.toggle('bulk-on', c.checked); });
        if (all) { all.checked = on > 0 && on === list.length; all.indeterminate = on > 0 && on < list.length; }
        bar.hidden = on === 0;
        document.body.classList.toggle('has-bulk-bar', on > 0);
        text.textContent = text.dataset.tpl.replace('{n}', digits(on));
    }
    if (all) all.addEventListener('change', function () { items().forEach(function (c) { c.checked = all.checked; }); refresh(); });
    document.addEventListener('change', function (e) { if (e.target.matches('[data-bulk-item]')) refresh(); });
    // shift + click ticks the range since the last ticked box
    var last = null;
    document.addEventListener('click', function (e) {
        var c = e.target.closest('[data-bulk-item]');
        if (!c) return;
        if (e.shiftKey && last && last !== c) {
            var list = items(), a = list.indexOf(last), b = list.indexOf(c);
            list.slice(Math.min(a, b), Math.max(a, b) + 1).forEach(function (x) { x.checked = c.checked; });
            refresh();
        }
        last = c;
    });
    bar.querySelector('[data-bulk-clear]').addEventListener('click', function () { items().forEach(function (c) { c.checked = false; }); refresh(); });
    // "set category / brand / type": show the matching picker next to the action
    var pickers = bar.querySelectorAll('[data-bulk-value]');
    var showPicker = function () {
        pickers.forEach(function (p) { p.hidden = p.getAttribute('data-bulk-value') !== select.value; });
    };
    if (select && pickers.length) select.addEventListener('change', showPicker);

    form.addEventListener('submit', function (e) {
        if (form.dataset.bulkOk === '1') { // confirmed in the dialog
            delete form.dataset.bulkOk;
            setTimeout(function () { bar.querySelectorAll('button').forEach(function (b) { b.disabled = true; }); }, 0);
            return;
        }
        var sub = e.submitter;
        var action = sub && sub.name === 'action' ? sub.value : select.value;
        if (!action) { e.preventDefault(); window.SBDialog.alert(form.dataset.needAction, { warn: true, icon: 'bi-list-check' }).then(function () { select.focus(); }); return; }
        if (sub && sub.name === 'action') select.value = action; // one value only
        var picker = bar.querySelector('[data-bulk-value="' + action + '"]');
        if (picker && picker.value === '') { e.preventDefault(); picker.hidden = false; window.SBDialog.alert(form.dataset.needValue || form.dataset.needAction, { warn: true, icon: 'bi-list-check' }).then(function () { picker.focus(); }); return; }
        var n = digits(items().filter(function (c) { return c.checked; }).length);
        var msg = (action === 'delete' ? form.dataset.confirmDelete : form.dataset.confirmOther)
            .replace(':n', n).replace(':action', select.options[select.selectedIndex].text);
        e.preventDefault();
        window.SBDialog.confirm(msg, { danger: action === 'delete' || action === 'trash', icon: action === 'delete' || action === 'trash' ? 'bi-trash3' : 'bi-check2-square' }).then(function (ok) {
            if (ok) window.SBDialog.submit(form, sub && sub.form === form ? sub : null, 'bulkOk');
        });
    });
    refresh(); // the browser may keep ticks after "back"
})();

/* ---------------- Customers → Send message: subject only for email, {placeholders}, SMS length counter ---------------- */
(function () {
    'use strict';
    var form = document.querySelector('form[data-cmsg]');
    if (!form) return;
    var text = form.querySelector('[data-cmsg-text]');
    var email = form.querySelector('[data-cmsg-email]');
    var subject = form.querySelector('[data-cmsg-subject]');
    var count = form.querySelector('[data-cmsg-count]');
    var bn = document.documentElement.lang === 'bn';
    var digits = function (n) { return bn ? String(n).replace(/[0-9]/g, function (d) { return '০১২৩৪৫৬৭৮৯'[d]; }) : String(n); };
    // Bangla (Unicode) SMS: 70 characters, 67 per part when longer; English: 160 / 153
    var refresh = function () {
        var v = text.value, n = v.length, uni = /[^\x00-\x7F]/.test(v);
        var one = uni ? 70 : 160, part = uni ? 67 : 153;
        var parts = n === 0 ? 0 : (n <= one ? 1 : Math.ceil(n / part));
        count.textContent = count.dataset.tpl.replace('{c}', digits(n)).replace('{s}', digits(parts));
    };
    text.addEventListener('input', refresh);
    refresh();
    email.addEventListener('change', function () { subject.hidden = !email.checked; });
    form.querySelectorAll('[data-cmsg-insert]').forEach(function (b) {
        b.addEventListener('click', function () {
            var ph = b.getAttribute('data-cmsg-insert'), s = text.selectionStart || 0, e = text.selectionEnd || 0;
            text.value = text.value.slice(0, s) + ph + text.value.slice(e);
            text.focus();
            text.setSelectionRange(s + ph.length, s + ph.length);
            refresh();
        });
    });
})();

/* ---------------- Settings → Email templates: insert {placeholders}, preview language ---------------- */
(function () {
    'use strict';
    var form = document.querySelector('form[data-etpl]');
    if (!form) return;
    var last = null; // the subject / text field used last (placeholders go there)
    form.addEventListener('focusin', function (e) { if (e.target.matches('input[name^="subject_"], textarea[name^="body_"]')) last = e.target; });
    form.querySelectorAll('[data-etpl-insert]').forEach(function (b) {
        b.addEventListener('click', function () {
            var f = last && !last.closest('.tab-pane:not(.active)') ? last : form.querySelector('.tab-pane.active textarea');
            if (!f) return;
            var ph = b.getAttribute('data-etpl-insert'), s = f.selectionStart || 0, en = f.selectionEnd || 0;
            f.value = f.value.slice(0, s) + ph + f.value.slice(en);
            f.focus();
            f.setSelectionRange(s + ph.length, s + ph.length);
        });
    });
    var frame = document.querySelector('[data-etpl-frame]');
    var testLang = document.querySelector('[data-etpl-test-lang]');
    document.querySelectorAll('[data-etpl-lang]').forEach(function (b) {
        b.addEventListener('click', function () {
            document.querySelectorAll('[data-etpl-lang]').forEach(function (x) { x.classList.toggle('active', x === b); });
            frame.src = frame.dataset.src + '?lang=' + b.dataset.etplLang;
            if (testLang) testLang.value = b.dataset.etplLang;
        });
    });
})();

/* ---------------- Live preview panel: shows unsaved form changes (page builder sections, products) ---------------- */
(function () {
    'use strict';
    var panel = document.querySelector('[data-lp]');
    if (!panel) return;
    var form = document.querySelector(panel.dataset.form);
    var toggle = document.querySelector('[data-lp-toggle]');
    if (!form || !toggle) return;
    var frame = panel.querySelector('[data-lp-frame]');
    var stage = panel.querySelector('[data-lp-stage]');
    var status = panel.querySelector('[data-lp-status]');
    var openLink = panel.querySelector('[data-lp-open]');
    var extra = {};
    try { extra = JSON.parse(panel.dataset.extra || '{}'); } catch (e) { extra = {}; }
    var single = panel.querySelector('[data-lp-mode-single]');
    var mode = single ? single.dataset.lpModeSingle : (panel.querySelector('[data-lp-mode].active') || {}).dataset.lpMode;
    var device = 1280, urls = null, timer = null, ctrl = null, seq = 0;
    var store = 'lp_open_' + panel.dataset.kind;
    var remember = function (v) { try { localStorage.setItem(store, v ? '1' : '0'); } catch (e) { /* private mode */ } };

    // pictures chosen but not uploaded yet: a small copy (max 900px, JPEG) made in the browser
    var small = function (src) {
        return new Promise(function (resolve) {
            var img = new Image();
            img.onload = function () {
                var k = Math.min(1, 900 / Math.max(img.naturalWidth, img.naturalHeight));
                var c = document.createElement('canvas');
                c.width = Math.max(1, Math.round(img.naturalWidth * k));
                c.height = Math.max(1, Math.round(img.naturalHeight * k));
                var g = c.getContext('2d');
                g.fillStyle = '#fff'; g.fillRect(0, 0, c.width, c.height);
                g.drawImage(img, 0, 0, c.width, c.height);
                resolve(c.toDataURL('image/jpeg', 0.82));
            };
            img.onerror = function () { resolve(null); };
            img.src = src;
        });
    };
    var fileCache = new WeakMap();
    var fromFile = function (f) {
        if (fileCache.has(f)) return Promise.resolve(fileCache.get(f));
        var u = URL.createObjectURL(f);
        return small(u).then(function (d) { URL.revokeObjectURL(u); fileCache.set(f, d); return d; });
    };

    var collect = function () {
        var fd = new FormData();
        new FormData(form).forEach(function (v, k) { if (!(v instanceof File)) fd.append(k, v); });
        Object.keys(extra).forEach(function (k) { fd.set(k, extra[k]); });
        var jobs = [];
        // product gallery: pictures in the order shown, main first, without the ones marked for deletion
        var grid = form.querySelector('[data-pg-grid]');
        if (grid) {
            var items = Array.prototype.slice.call(grid.querySelectorAll('[data-pg-item]')).filter(function (it) { return !it.classList.contains('is-del'); });
            items.sort(function (a, b) { return (b.classList.contains('is-main') ? 1 : 0) - (a.classList.contains('is-main') ? 1 : 0); });
            var list = new Array(items.length);
            items.forEach(function (it, i) {
                var img = it.querySelector('img');
                if (img && img.dataset.path) { list[i] = img.dataset.path; return; }
                if (it._file) jobs.push(fromFile(it._file).then(function (d) { list[i] = d; }));
            });
            jobs.push(Promise.resolve());
            return Promise.all(jobs).then(function () { list.forEach(function (s) { if (s) fd.append('_pv_images[]', s); }); return fd; });
        }
        // page builder: picture fields (img_NAME)
        form.querySelectorAll('input[type="file"][name^="img_"]').forEach(function (inp) {
            if (inp.files && inp.files[0]) {
                jobs.push(fromFile(inp.files[0]).then(function (d) { if (d) fd.set('_pv_img[' + inp.name.slice(4) + ']', d); }));
            }
        });
        return Promise.all(jobs).then(function () { return fd; });
    };

    var show = function () {
        if (!urls || !urls[mode]) {
            var first = Object.keys(urls || {}).filter(function (k) { return urls[k] && k !== 'ok'; })[0];
            if (first) { mode = first; panel.querySelectorAll('[data-lp-mode]').forEach(function (b) { b.classList.toggle('active', b.dataset.lpMode === mode); b.disabled = !urls[b.dataset.lpMode]; }); }
        }
        var u = urls && urls[mode];
        if (!u) return;
        var bust = (u.indexOf('?') < 0 ? '?' : '&') + '_lp=' + Date.now();
        var hash = u.indexOf('#') >= 0 ? u.slice(u.indexOf('#')) : '';
        frame.src = (hash ? u.slice(0, u.indexOf('#')) : u) + bust + hash;
        openLink.href = u;
        panel.querySelectorAll('[data-lp-mode]').forEach(function (b) { b.disabled = !urls[b.dataset.lpMode]; });
    };
    var update = function () {
        if (panel.hidden) return;
        var my = ++seq;
        status.textContent = panel.dataset.tUpdating;
        collect().then(function (fd) {
            if (ctrl) ctrl.abort();
            ctrl = window.AbortController ? new AbortController() : null;
            return fetch(panel.dataset.endpoint, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, signal: ctrl ? ctrl.signal : undefined });
        }).then(function (r) { return r.json(); }).then(function (d) {
            if (my !== seq) return;
            if (!d || !d.ok) throw new Error('bad');
            urls = d;
            show();
            status.textContent = panel.dataset.tUpdated;
        }).catch(function (e) { if (e && e.name === 'AbortError') return; if (my === seq) status.textContent = panel.dataset.tFailed; });
    };
    var later = function () { clearTimeout(timer); timer = setTimeout(update, 700); };

    // fit the chosen device width into the panel
    var fit = function () {
        var w = stage.clientWidth, h = stage.clientHeight, k = Math.min(1, w / device);
        frame.style.width = device + 'px';
        frame.style.height = Math.round(h / k) + 'px';
        frame.style.transform = 'scale(' + k + ')';
    };
    var open = function (v) {
        panel.hidden = !v;
        document.body.classList.toggle('lp-open', v);
        toggle.setAttribute('aria-expanded', v ? 'true' : 'false');
        remember(v);
        if (v) { fit(); update(); }
    };
    toggle.addEventListener('click', function () { open(panel.hidden); });
    panel.querySelector('[data-lp-close]').addEventListener('click', function () { open(false); });
    panel.querySelector('[data-lp-refresh]').addEventListener('click', update);
    panel.querySelectorAll('[data-lp-mode]').forEach(function (b) {
        b.addEventListener('click', function () {
            mode = b.dataset.lpMode;
            panel.querySelectorAll('[data-lp-mode]').forEach(function (x) { x.classList.toggle('active', x === b); });
            show();
        });
    });
    panel.querySelectorAll('[data-lp-device]').forEach(function (b) {
        b.addEventListener('click', function () {
            device = parseInt(b.dataset.lpDevice, 10);
            panel.querySelectorAll('[data-lp-device]').forEach(function (x) { x.classList.toggle('active', x === b); });
            fit();
        });
    });
    window.addEventListener('resize', fit);
    // whole page: bring the section being edited into view (after pictures / lazy rows have moved things)
    frame.addEventListener('load', function () {
        var go = function () {
            try {
                var el = frame.contentDocument && frame.contentDocument.getElementById('pb-draft');
                if (el) el.scrollIntoView({ block: 'start', behavior: 'instant' });
            } catch (e) { /* other origin */ }
        };
        go();
        setTimeout(go, 600);
    });
    form.addEventListener('input', later);
    form.addEventListener('change', later);
    // the product gallery changes by clicks / drag and drop too
    var grid = form.querySelector('[data-pg-grid]');
    if (grid && window.MutationObserver) new MutationObserver(later).observe(grid, { childList: true, subtree: true, attributes: true, attributeFilter: ['class'] });
    var saved = null;
    try { saved = localStorage.getItem(store); } catch (e) { saved = null; }
    if (saved === '1' && window.matchMedia('(min-width: 1200px)').matches) open(true);
})();


/* Photo inputs with data-img-shrink="1200": big phone photos are made smaller in the browser before upload
   (so the server's upload limit is never hit), and the round preview [data-img-preview-for="<input id>"] updates. */
(function () {
    document.addEventListener('change', function (ev) {
        var inp = ev.target;
        if (!inp || !inp.matches || !inp.matches('input[type=file][data-img-shrink]') || !inp.files || !inp.files[0]) return;
        var file = inp.files[0], max = parseInt(inp.getAttribute('data-img-shrink'), 10) || 1200;
        var box = document.querySelector('[data-img-preview-for="' + inp.id + '"]');
        if (!/^image\/(jpeg|png|webp)$/.test(file.type)) return; // the server explains what is allowed
        var url = URL.createObjectURL(file), img = new Image();
        img.onload = function () {
            if (box) box.innerHTML = '<img src="' + url + '" alt="" style="width:100%;height:100%;object-fit:cover">';
            var w = img.naturalWidth, h = img.naturalHeight, k = Math.min(1, max / Math.max(w, h));
            if (k >= 1 && file.size <= 1500000) return; // already small
            if (typeof DataTransfer === 'undefined') return;
            var c = document.createElement('canvas');
            c.width = Math.round(w * k); c.height = Math.round(h * k);
            var g = c.getContext('2d'); g.fillStyle = '#fff'; g.fillRect(0, 0, c.width, c.height); g.drawImage(img, 0, 0, c.width, c.height);
            c.toBlob(function (blob) {
                if (!blob) return;
                try {
                    var dt = new DataTransfer();
                    dt.items.add(new File([blob], file.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }));
                    inp.files = dt.files;
                } catch (e) { /* old browser: the original file is sent */ }
            }, 'image/jpeg', 0.88);
        };
        img.src = url;
    });
})();

/* Product form: the fields of the chosen product type ([data-type-fields], admin + seller forms).
   The chosen type's fields are in [data-type-active]; every type has a <template data-type-tpl>. Changing the type
   swaps in that template and carries over values of fields with the same name. Fields of other types are not posted. */
(function () {
    var box = document.querySelector('[data-type-fields]');
    var form = box && box.closest('form');
    var sel = form && form.querySelector('[data-product-type]');
    if (!box || !sel) return;
    var active = box.querySelector('[data-type-active]');
    var empty = box.querySelector('[data-type-empty]');
    var valueOf = function (el) { return el.type === 'checkbox' ? (el.checked ? '1' : '') : el.value; };
    sel.addEventListener('change', function () {
        var slug = sel.value;
        var keep = {};
        active.querySelectorAll('input[name], textarea[name], select[name]').forEach(function (el) { keep[el.name] = valueOf(el); });
        active.innerHTML = '';
        active.dataset.type = slug;
        var tpl = slug ? box.querySelector('template[data-type-tpl="' + slug + '"]') : null;
        if (tpl) {
            active.appendChild(tpl.content.cloneNode(true));
            active.querySelectorAll('input[name], textarea[name], select[name]').forEach(function (el) {
                if (!(el.name in keep)) return;
                if (el.type === 'checkbox') el.checked = keep[el.name] === '1'; else el.value = keep[el.name];
            });
            active.querySelectorAll('.is-invalid').forEach(function (el) { el.classList.remove('is-invalid'); });
        }
        if (empty) empty.classList.toggle('d-none', !!slug);
        form.dispatchEvent(new CustomEvent('product-type-changed', { detail: { type: slug } }));
    });
})();

/* Product source: show the supplier fields only for "External source". */
(function () {
    var box = document.querySelector('[data-source-box]');
    if (!box) return;
    var ext = box.querySelector('[data-source-external]');
    box.addEventListener('change', function (e) {
        if (e.target && e.target.name === 'source_type') ext.classList.toggle('d-none', e.target.value !== 'external');
    });
})();

/* Admin: add / edit forms open in an animated popup (the page is loaded in an iframe without the sidebar).
   Saving closes the popup and refreshes the page behind it; the saved message is shown as a toast.
   Opt out per link with data-no-modal. Ctrl/middle click still opens a normal page. */
(function () {
    'use strict';
    var body = document.body;
    if (!body || !body.classList.contains('admin-body')) return;
    var bn = document.documentElement.lang === 'bn';
    var inFrame = window.self !== window.top;

    if (inFrame) {
        // fallback when the server could not tell it is inside the popup
        body.classList.add('admin-in-modal');
        return;
    }

    var FORM_PATH = /\/admin\/.+\/(?:\d+\/edit|create)\/?$/;
    // big forms that stay full pages
    var FULL_PAGE = /\/admin\/products\/(?:\d+\/edit|create)\/?$/;
    var FLASH_KEY = 'sbModalFlash';

    var showToast = function (f) {
        var box = document.getElementById('notifToasts');
        if (!box || !window.bootstrap || !f || !f.text) return;
        var el = document.createElement('div');
        el.className = 'toast align-items-center border-0 sb-flash-toast text-bg-' + (f.type === 'danger' ? 'danger' : (f.type === 'warning' ? 'warning' : 'success'));
        el.setAttribute('role', 'status');
        var row = document.createElement('div');
        row.className = 'd-flex';
        var txt = document.createElement('div');
        txt.className = 'toast-body';
        txt.textContent = f.text;
        var x = document.createElement('button');
        x.type = 'button';
        x.className = 'btn-close btn-close-white me-2 m-auto';
        x.setAttribute('data-bs-dismiss', 'toast');
        x.setAttribute('aria-label', bn ? 'বন্ধ' : 'Close');
        row.appendChild(txt);
        row.appendChild(x);
        el.appendChild(row);
        box.appendChild(el);
        new bootstrap.Toast(el, { delay: 5000 }).show();
        el.addEventListener('hidden.bs.toast', function () { el.remove(); });
    };
    try {
        var pending = sessionStorage.getItem(FLASH_KEY);
        if (pending) {
            sessionStorage.removeItem(FLASH_KEY);
            window.addEventListener('load', function () { showToast(JSON.parse(pending)); });
        }
    } catch (e) { /* storage blocked */ }

    var modalEl, frame, titleEl, loader, bsModal, openLink;
    var state = { loads: 0, submitted: false, changed: false, dirty: false, leaving: false };

    var build = function () {
        modalEl = document.createElement('div');
        modalEl.className = 'modal fade sb-edit-modal';
        modalEl.tabIndex = -1;
        modalEl.setAttribute('aria-hidden', 'true');
        modalEl.setAttribute('aria-labelledby', 'sbEditModalTitle');
        modalEl.innerHTML =
            '<div class="modal-dialog modal-xl modal-fullscreen-md-down modal-dialog-centered">'
            + '<div class="modal-content">'
            + '<div class="modal-header py-2">'
            + '<h2 class="modal-title h6 mb-0 text-truncate" id="sbEditModalTitle"></h2>'
            + '<div class="d-flex align-items-center gap-1 ms-auto">'
            + '<a class="btn btn-sm btn-light" data-sb-modal-full target="_top" title="' + (bn ? 'পুরো পেজে খুলুন' : 'Open as full page') + '" aria-label="' + (bn ? 'পুরো পেজে খুলুন' : 'Open as full page') + '"><i class="bi bi-arrows-angle-expand"></i></a>'
            + '<button type="button" class="btn-close ms-1" data-bs-dismiss="modal" aria-label="' + (bn ? 'বন্ধ' : 'Close') + '"></button>'
            + '</div></div>'
            + '<div class="modal-body p-0 position-relative">'
            + '<div class="sb-edit-loader" aria-live="polite"><div class="sb-skel sb-skel-h"></div><div class="sb-skel"></div><div class="sb-skel"></div><div class="sb-skel sb-skel-s"></div>'
            + '<span class="visually-hidden">' + (bn ? 'লোড হচ্ছে…' : 'Loading…') + '</span></div>'
            + '<iframe class="sb-edit-frame" title=""></iframe>'
            + '</div></div></div>';
        body.appendChild(modalEl);
        frame = modalEl.querySelector('iframe');
        titleEl = modalEl.querySelector('.modal-title');
        loader = modalEl.querySelector('.sb-edit-loader');
        openLink = modalEl.querySelector('[data-sb-modal-full]');
        bsModal = new bootstrap.Modal(modalEl, { backdrop: 'static', keyboard: true });

        frame.addEventListener('load', onFrameLoad);
        modalEl.addEventListener('hide.bs.modal', function (e) {
            if (state.leaving || state.closeOk || !state.changed || state.submitted) return;
            e.preventDefault();
            window.SBDialog.confirm(bn ? 'সেভ না করা পরিবর্তন আছে। তবুও বন্ধ করবেন?' : 'You have unsaved changes. Close anyway?', { warn: true, icon: 'bi-exclamation-circle' })
                .then(function (ok) { if (ok) { state.closeOk = true; bsModal.hide(); } });
        });
        modalEl.addEventListener('hidden.bs.modal', function () {
            frame.src = 'about:blank';
            frame.classList.remove('loaded');
            if (state.dirty && !state.leaving) location.reload();
        });
    };

    var pageTitle = function (doc) {
        var h = doc.querySelector('main h1, main h2, main .h4, main .h5');
        var t = h ? h.textContent : doc.title.split(' | ')[0];
        return (t || '').replace(/\s+/g, ' ').trim();
    };

    var onFrameLoad = function () {
        if (!frame.src || frame.src === 'about:blank') return;
        var w = frame.contentWindow, doc;
        try { doc = w.document; if (!doc || !doc.body) return; } catch (e) { return; }
        state.loads++;
        if (state.loads > 1) state.dirty = true;
        var path = w.location.pathname;

        // Saved (or left the form): close and refresh the page behind, carrying the message along.
        var hasErrors = !!doc.querySelector('main .is-invalid, main .alert-danger');
        if (state.loads > 1 && !FORM_PATH.test(path) && !hasErrors) {
            if (state.submitted) {
                var al = doc.querySelector('main .alert');
                if (al) {
                    var type = (al.className.match(/alert-(success|danger|warning|info)/) || [])[1] || 'success';
                    try { sessionStorage.setItem(FLASH_KEY, JSON.stringify({ type: type, text: al.textContent.replace(/\s+/g, ' ').trim() })); } catch (e) { /* ignore */ }
                }
            }
            state.leaving = true;
            bsModal.hide();
            // same page behind (list / detail): reload it so its filters and page number are kept
            if (w.location.pathname === location.pathname) location.reload();
            else location.href = w.location.href;
            return;
        }

        state.submitted = false;
        state.changed = false;
        titleEl.textContent = pageTitle(doc);
        frame.title = titleEl.textContent;
        openLink.href = w.location.href.replace(/([?&])modal=1&?/, '$1').replace(/[?&]$/, '');
        doc.body.classList.add('admin-in-modal');
        doc.addEventListener('submit', function (e) {
            if (e.defaultPrevented) return;
            var f = e.target;
            if (f && f.target && f.target !== '_self') return;
            state.submitted = true;
            frame.classList.remove('loaded');
            loader.classList.remove('d-none');
        });
        doc.addEventListener('input', function () { state.changed = true; }, true);
        doc.addEventListener('change', function () { state.changed = true; }, true);
        // links meant for the whole window (e.g. view on store) leave the popup
        doc.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !doc.querySelector('.modal.show')) bsModal.hide(); });

        loader.classList.add('d-none');
        frame.classList.add('loaded');
        var first = doc.querySelector('main input:not([type=hidden]):not([disabled]), main select, main textarea');
        if (first && state.loads === 1 && window.matchMedia('(min-width: 768px)').matches) { try { first.focus({ preventScroll: true }); } catch (e) { /* ignore */ } }
    };

    var open = function (href, label) {
        if (!window.bootstrap) { location.href = href; return; }
        if (!modalEl) build();
        state = { loads: 0, submitted: false, changed: false, dirty: false, leaving: false };
        titleEl.textContent = label || '';
        openLink.href = href;
        loader.classList.remove('d-none');
        frame.classList.remove('loaded');
        var u = new URL(href, location.href);
        u.searchParams.set('modal', '1');
        frame.src = u.href;
        bsModal.show();
    };

    document.addEventListener('click', function (e) {
        if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        var a = e.target.closest ? e.target.closest('a[href]') : null;
        if (!a || (a.target && a.target !== '_self') || a.hasAttribute('download') || a.closest('[data-no-modal]') || a.closest('.sb-edit-modal')) return;
        var u;
        try { u = new URL(a.href, location.href); } catch (err) { return; }
        if (u.origin !== location.origin || !FORM_PATH.test(u.pathname) || FULL_PAGE.test(u.pathname)) return;
        e.preventDefault();
        open(u.href, (a.getAttribute('title') || a.textContent || '').replace(/\s+/g, ' ').trim());
    });
})();

/* Settings → Remove demo data: tick the groups a choice depends on, enable the button once "DELETE" is typed. */
(function () {
    'use strict';
    var form = document.querySelector('form[data-demo-wipe]');
    if (!form) return;
    var btn = form.querySelector('[data-demo-wipe-btn]');
    var typed = form.querySelector('#ddConfirm');
    var group = function (g) { return form.querySelector('input[name="groups[]"][value="' + g + '"]'); };
    var sync = function () {
        var forced = {};
        var add = function (list) {
            (list || '').split(',').filter(Boolean).forEach(function (g) {
                if (forced[g]) return;
                forced[g] = true;
                var el = group(g);
                if (el) add(el.getAttribute('data-needs'));
            });
        };
        form.querySelectorAll('input[data-needs]').forEach(function (el) {
            if (el.checked && !el.disabled) add(el.getAttribute('data-needs'));
            var note = el.closest('.card') && el.closest('.card').querySelector('[data-needs-note]');
            if (note) note.hidden = !el.checked;
        });
        form.querySelectorAll('input[name="groups[]"]').forEach(function (el) {
            var must = !!forced[el.value];
            if (must) el.checked = true;
            el.closest('.dd-card').classList.toggle('dd-forced', must);
            el.closest('.dd-card').classList.toggle('dd-on', el.checked);
            // a forced box is posted too, but cannot be unticked while something needs it
            el.onclick = must ? function (e) { e.preventDefault(); } : null;
        });
        var any = !!form.querySelector('input[name="groups[]"]:checked, input[name="sellers[]"]:checked');
        btn.disabled = !(any && typed.value.trim() === 'DELETE');
    };
    form.addEventListener('change', sync);
    typed.addEventListener('input', sync);
    // quick picks: everything except products (sellers own products, so they stay too) / nothing
    form.querySelectorAll('[data-dd-preset]').forEach(function (b) {
        b.addEventListener('click', function () {
            var keep = b.getAttribute('data-dd-preset') === 'keep_products';
            form.querySelectorAll('input[name="sellers[]"]').forEach(function (el) { el.checked = false; });
            form.querySelectorAll('input[name="groups[]"]').forEach(function (el) { el.checked = false; });
            sync(); // drops the "forced" locks first
            form.querySelectorAll('input[name="groups[]"]').forEach(function (el) { el.checked = keep && el.value !== 'products'; });
            sync();
        });
    });
    sync();
})();

/* Copy a field's value: <button data-copy="#fieldId"> */
document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-copy]');
    if (!b) { return; }
    var f = document.querySelector(b.dataset.copy);
    if (!f) { return; }
    f.select();
    (navigator.clipboard ? navigator.clipboard.writeText(f.value) : Promise.reject()).catch(function () { document.execCommand('copy'); });
    var i = b.querySelector('i');
    if (i) { i.className = 'bi bi-check2'; setTimeout(function () { i.className = 'bi bi-clipboard'; }, 1500); }
});

/* AI chat thread (admin): keep at the bottom, fetch new messages every 5 s */
(function () {
    var t = document.querySelector('[data-aic-thread]');
    if (!t) { return; }
    t.scrollTop = t.scrollHeight;
    var last = parseInt(t.dataset.aicLast || '0', 10);
    var label = { customer: 'Customer', bot: 'AI', system: '' };
    function esc(s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    setInterval(function () {
        if (document.visibilityState !== 'visible') { return; }
        fetch(t.dataset.aicPoll + '?after=' + last, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (r) {
                if (!r || !r.messages || !r.messages.length) { return; }
                var atBottom = t.scrollHeight - t.scrollTop - t.clientHeight < 60, fromCustomer = false;
                r.messages.forEach(function (m) {
                    if (m.id <= last) { return; }
                    last = m.id;
                    if (m.from === 'customer') { fromCustomer = true; }
                    var d = document.createElement('div');
                    d.className = 'aic-msg aic-' + m.from;
                    d.innerHTML = '<div class="aic-bubble">' + esc(m.text).replace(/\n/g, '<br>') + '</div><div class="aic-meta">' + esc(m.from === 'staff' ? (m.name || 'Staff') : label[m.from] || '') + ' · ' + esc(m.at) + '</div>';
                    t.appendChild(d);
                });
                if (atBottom) { t.scrollTop = t.scrollHeight; }
                if (fromCustomer) { ding(); }
            }).catch(function () {});
    }, 5000);
    /* soft two-note sound for a new customer message (works after the staff member has clicked the page once) */
    var audio = null;
    function ding() {
        try {
            var AC = window.AudioContext || window.webkitAudioContext;
            if (!AC) { return; }
            audio = audio || new AC();
            if (audio.state === 'suspended') { audio.resume(); }
            var t0 = audio.currentTime;
            [[660, 0], [990, 0.09]].forEach(function (n) {
                var o = audio.createOscillator(), g = audio.createGain();
                o.frequency.setValueAtTime(n[0], t0 + n[1]);
                g.gain.setValueAtTime(0.0001, t0 + n[1]);
                g.gain.exponentialRampToValueAtTime(0.18, t0 + n[1] + 0.015);
                g.gain.exponentialRampToValueAtTime(0.0001, t0 + n[1] + 0.22);
                o.connect(g); g.connect(audio.destination);
                o.start(t0 + n[1]); o.stop(t0 + n[1] + 0.25);
            });
        } catch (e) {}
    }
})();

/* Dashboard: numbers on the stat cards count up once (keeps ৳ / Bangla digits / commas / decimals as shown) */
(function () {
    if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) { return; }
    var els = document.querySelectorAll('.stat-card .fs-5');
    if (!els.length || !window.requestAnimationFrame) { return; }
    var BN = '০১২৩৪৫৬৭৮৯';
    els.forEach(function (el) {
        var txt = el.textContent.trim();
        var bn = /[০-৯]/.test(txt);
        var en = txt.replace(/[০-৯]/g, function (d) { return String(BN.indexOf(d)); });
        var m = en.match(/^(\D*?)(\d[\d,]*)(\.\d+)?(\D*)$/);
        if (!m) { return; }
        var target = parseFloat(m[2].replace(/,/g, '') + (m[3] || ''));
        if (!isFinite(target) || target === 0) { return; }
        var dec = m[3] ? m[3].length - 1 : 0, comma = m[2].indexOf(',') >= 0;
        var fmt = function (v) {
            var s = comma ? v.toLocaleString('en-IN', { minimumFractionDigits: dec, maximumFractionDigits: dec }) : v.toFixed(dec);
            s = m[1] + s + m[4];
            return bn ? s.replace(/[0-9]/g, function (d) { return BN[d]; }) : s;
        };
        var t0 = null, dur = 900;
        el.textContent = fmt(0);
        var step = function (t) {
            if (t0 === null) { t0 = t; }
            var p = Math.min(1, (t - t0) / dur);
            var e = 1 - Math.pow(1 - p, 3);
            el.textContent = p < 1 ? fmt(target * e) : txt;
            if (p < 1) { requestAnimationFrame(step); }
        };
        requestAnimationFrame(step);
    });
})();

/* Settings menu on phones (a horizontal row): bring the current page's item into view */
(function () {
    var nav = document.querySelector('.set-nav'), on = nav && nav.querySelector('.set-nav-link.active');
    if (on && nav.scrollWidth > nav.clientWidth) { nav.scrollLeft = on.offsetLeft - (nav.clientWidth - on.offsetWidth) / 2; }
})();

/* Admin top bar v2 + sidebar: live counts (every 60 s), quick search (Ctrl+K or "/"), icons-only sidebar, full screen */
(function () {
    var bar = document.querySelector('[data-tb-pulse]');
    if (!bar) { return; }
    var esc = function (t) { var d = document.createElement('div'); d.textContent = t == null ? '' : String(t); return d.innerHTML; };
    var store = { get: function (k) { try { return localStorage.getItem(k); } catch (e) { return null; } },
                  set: function (k, v) { try { localStorage.setItem(k, v); } catch (e) { /* private mode */ } } };

    // ---- live counts: sidebar badges, top-bar pills, today's sales ----
    var bump = function (el) { el.classList.remove('tb-bump'); void el.offsetWidth; el.classList.add('tb-bump'); };
    var applyPulse = function (d) {
        var b = d.badges || {};
        document.querySelectorAll('[data-side-badge]').forEach(function (el) {
            var m = el.getAttribute('data-side-badge'), x = b[m];
            var txt = x ? x.label : '';
            if (txt !== el.textContent || el.hidden !== !x) {
                if (x && !el.hidden && txt !== el.textContent) { bump(el); }
                el.textContent = txt;
                el.hidden = !x;
                if (x) { el.className = el.className.replace(/side-badge-\w+/, 'side-badge-' + x.c); }
            }
        });
        document.querySelectorAll('[data-side-group]').forEach(function (g) {
            g.classList.toggle('has-badge', !!g.querySelector('[data-side-badge]:not([hidden])'));
        });
        document.querySelectorAll('[data-tb-badge]').forEach(function (el) {
            var x = b[el.getAttribute('data-tb-badge')], n = el.querySelector('[data-tb-n]');
            if (x && n.textContent !== x.label && !el.hidden) { bump(el); }
            if (x) { n.textContent = x.label; }
            el.hidden = !x;
        });
        if (d.today) {
            var t = bar.querySelector('[data-tb-total]'), o = bar.querySelector('[data-tb-orders]');
            if (t && t.textContent !== d.today.total) { t.textContent = d.today.total; bump(t); }
            if (o) { o.textContent = d.today.orders; }
        }
    };
    var pulsing = false;
    var pulse = function () {
        if (pulsing || document.hidden || !window.fetch) { return; }
        pulsing = true;
        fetch(bar.getAttribute('data-tb-pulse'), { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { if (!r.ok) { throw new Error(r.status); } return r.json(); })
            .then(applyPulse)
            .catch(function () { /* try again next minute */ })
            .then(function () { pulsing = false; });
    };
    setInterval(pulse, 60000);
    document.addEventListener('visibilitychange', function () { if (!document.hidden) { pulse(); } });

    // ---- icons-only sidebar (desktop) ----
    var mini = document.querySelector('[data-side-mini]');
    var setMini = function (on) {
        document.body.classList.toggle('side-mini', on);
        store.set('sb_side_mini', on ? '1' : '0');
        if (mini) { mini.querySelector('i').className = 'bi ' + (on ? 'bi-layout-sidebar' : 'bi-layout-sidebar-inset'); }
    };
    if (mini) {
        if (document.body.classList.contains('side-mini')) { setMini(true); }
        mini.addEventListener('click', function () { setMini(!document.body.classList.contains('side-mini')); });
    }
    // tooltip with the page name (and count) when the sidebar shows icons only
    var tip = document.createElement('div');
    tip.className = 'side-tip';
    document.body.appendChild(tip);
    document.querySelectorAll('.admin-sidebar .sidebar-link, .admin-sidebar .side-foot-btn').forEach(function (a) {
        a.addEventListener('mouseenter', function () {
            if (!document.body.classList.contains('side-mini') || window.innerWidth < 992) { return; }
            var r = a.getBoundingClientRect(), badge = a.querySelector('[data-side-badge]:not([hidden])');
            tip.innerHTML = esc(a.getAttribute('title') || a.textContent.trim()) + (badge ? '<b>' + esc(badge.textContent) + '</b>' : '');
            tip.style.left = (r.right + 10) + 'px';
            tip.style.top = (r.top + r.height / 2) + 'px';
            tip.classList.add('show');
        });
        a.addEventListener('mouseleave', function () { tip.classList.remove('show'); });
    });

    // ---- full screen ----
    var fs = document.querySelector('[data-fullscreen]');
    if (fs) {
        if (!document.documentElement.requestFullscreen) { fs.hidden = true; }
        fs.addEventListener('click', function () {
            if (document.fullscreenElement) { document.exitFullscreen(); } else { document.documentElement.requestFullscreen().catch(function () {}); }
        });
        document.addEventListener('fullscreenchange', function () {
            fs.querySelector('i').className = 'bi ' + (document.fullscreenElement ? 'bi-fullscreen-exit' : 'bi-arrows-fullscreen');
        });
    }

    // ---- quick search palette ----
    var modalEl = document.getElementById('qsModal');
    if (!modalEl || !window.bootstrap) { return; }
    var modal = bootstrap.Modal.getOrCreateInstance(modalEl);
    var input = modalEl.querySelector('[data-qs-input]'), out = modalEl.querySelector('[data-qs-results]');
    var hint = out.innerHTML, active = -1, timer = null, seq = 0, lastQ = '';
    // every page in the sidebar is searchable too (Bangla + English names)
    var pages = Array.prototype.map.call(document.querySelectorAll('.admin-sidebar a.sidebar-link[data-side-item]'), function (a) {
        return { title: a.getAttribute('title') || a.textContent.trim(), key: a.getAttribute('data-side-item'), url: a.href,
                 icon: (a.querySelector('i.bi') || { className: 'bi bi-grid' }).className.replace(/^bi\s+/, '') };
    });
    var hl = function (text, q) {
        var t = esc(text), i = String(text).toLowerCase().indexOf(q.toLowerCase());
        if (!q || i < 0) { return t; }
        return esc(text.slice(0, i)) + '<mark>' + esc(text.slice(i, i + q.length)) + '</mark>' + esc(text.slice(i + q.length));
    };
    var items = function () { return out.querySelectorAll('.qs-item'); };
    var setActive = function (i) {
        var list = items();
        if (!list.length) { active = -1; return; }
        active = (i + list.length) % list.length;
        list.forEach(function (el, k) { el.classList.toggle('is-active', k === active); });
        list[active].scrollIntoView({ block: 'nearest' });
    };
    var render = function (q, server) {
        var ql = q.toLowerCase(), html = '', groups = {};
        var pg = pages.filter(function (p) { return p.key.indexOf(ql) >= 0 || p.title.toLowerCase().indexOf(ql) >= 0; }).slice(0, 6);
        if (pg.length) {
            groups[modalEl.getAttribute('data-qs-pages')] = pg.map(function (p) { return { icon: p.icon, title: p.title, sub: '', url: p.url }; });
        }
        (server || []).forEach(function (r) { (groups[r.group] = groups[r.group] || []).push(r); });
        Object.keys(groups).forEach(function (g) {
            html += '<div class="qs-group">' + esc(g) + '</div>';
            groups[g].forEach(function (r) {
                html += '<a class="qs-item" href="' + esc(r.url) + '"><i class="bi ' + esc(r.icon) + '"></i><span class="min-w-0 d-flex flex-column">'
                    + '<span class="qs-t">' + hl(r.title, q) + '</span>' + (r.sub ? '<span class="qs-s">' + hl(r.sub, q) + '</span>' : '') + '</span>'
                    + '<i class="bi bi-arrow-return-left qs-go"></i></a>';
            });
        });
        out.innerHTML = html || (server ? '<div class="qs-empty"><i class="bi bi-search fs-3 d-block mb-1"></i>' + esc(modalEl.getAttribute('data-qs-none')) + '</div>' : '');
        setActive(0);
    };
    var search = function () {
        var q = input.value.trim();
        if (q === lastQ) { return; }
        lastQ = q;
        clearTimeout(timer);
        if (!q) { out.innerHTML = hint; active = -1; return; }
        render(q, null); // pages at once, the rest when the server answers
        if (q.length < 2) { return; }
        var my = ++seq;
        timer = setTimeout(function () {
            fetch(modalEl.getAttribute('data-qs-url') + '?q=' + encodeURIComponent(q), { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (d) { if (my === seq) { render(q, d.results || []); } })
                .catch(function () { if (my === seq) { render(q, []); } });
        }, 180);
    };
    input.addEventListener('input', search);
    input.addEventListener('keydown', function (e) {
        if (e.key === 'ArrowDown') { e.preventDefault(); setActive(active + 1); }
        else if (e.key === 'ArrowUp') { e.preventDefault(); setActive(active - 1); }
        else if (e.key === 'Enter') {
            var list = items();
            if (active >= 0 && list[active]) { e.preventDefault(); window.location.href = list[active].href; }
        }
    });
    out.addEventListener('mousemove', function (e) {
        var it = e.target.closest('.qs-item');
        if (it) { setActive(Array.prototype.indexOf.call(items(), it)); }
    });
    var open = function () {
        var side = document.getElementById('adminSidebar'), oc = side && bootstrap.Offcanvas.getInstance(side);
        if (oc) { oc.hide(); }
        modal.show();
    };
    document.querySelectorAll('[data-qs-open]').forEach(function (b) { b.addEventListener('click', open); });
    modalEl.addEventListener('shown.bs.modal', function () { input.focus(); input.select(); });
    document.addEventListener('keydown', function (e) {
        if ((e.ctrlKey || e.metaKey) && (e.key === 'k' || e.key === 'K')) { e.preventDefault(); open(); return; }
        var t = e.target, typing = t && (t.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName));
        if (e.key === '/' && !typing && !e.ctrlKey && !e.metaKey && !e.altKey) { e.preventDefault(); open(); }
    });
})();

/* Named slider page: change the order of slides by dragging or with the arrows; saved at once */
(function () {
    var list = document.querySelector('[data-sl-list]');
    if (!list || !window.fetch) { return; }
    var saved = document.querySelector('[data-sl-saved]'), dragged = null, timer = null;
    var isBn = (document.documentElement.lang || '').indexOf('bn') === 0, BN = '০১২৩৪৫৬৭৮৯';
    var dg = function (v) { v = String(v); return isBn ? v.replace(/[0-9]/g, function (d) { return BN[d]; }) : v; };
    var renumber = function () { list.querySelectorAll('[data-sl-no]').forEach(function (el, i) { el.textContent = dg(i + 1); }); };
    var save = function () {
        renumber();
        clearTimeout(timer);
        timer = setTimeout(function () {
            var body = new FormData(), token = document.querySelector('meta[name="csrf-token"]');
            body.append('_csrf', token ? token.getAttribute('content') : '');
            list.querySelectorAll('[data-sl-id]').forEach(function (el) { body.append('ids[]', el.getAttribute('data-sl-id')); });
            fetch(list.getAttribute('data-sl-list'), { method: 'POST', body: body, headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    if (saved && d.ok) { saved.hidden = false; clearTimeout(saved._t); saved._t = setTimeout(function () { saved.hidden = true; }, 2500); }
                })
                .catch(function () { window.location.reload(); });
        }, 250);
    };
    list.addEventListener('click', function (e) {
        var mv = e.target.closest('[data-sl-move]');
        if (!mv) { return; }
        var item = mv.closest('[data-sl-id]');
        if (mv.getAttribute('data-sl-move') === '-1' && item.previousElementSibling) { list.insertBefore(item, item.previousElementSibling); }
        else if (mv.getAttribute('data-sl-move') === '1' && item.nextElementSibling) { list.insertBefore(item.nextElementSibling, item); }
        else { return; }
        mv.focus();
        save();
    });
    list.addEventListener('dragstart', function (e) {
        dragged = e.target.closest && e.target.closest('[data-sl-id]');
        if (!dragged) { return; }
        dragged.classList.add('is-dragging');
        if (e.dataTransfer) { e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', ''); }
    });
    list.addEventListener('dragover', function (e) {
        if (!dragged) { return; }
        e.preventDefault();
        var over = e.target.closest('[data-sl-id]');
        if (!over || over === dragged) { return; }
        var r = over.getBoundingClientRect();
        list.insertBefore(dragged, (e.clientY - r.top) > r.height / 2 ? over.nextSibling : over);
    });
    list.addEventListener('dragend', function () {
        if (!dragged) { return; }
        dragged.classList.remove('is-dragging');
        dragged = null;
        save();
    });
})();

/* Offer form: product table - search by name / SKU / barcode / id, add one by one, remove, live "price after offer" */
(function () {
    'use strict';
    document.querySelectorAll('[data-offer-picker]').forEach(function (box) {
        var form = box.closest('form');
        var input = box.querySelector('[data-op-input]'), body = box.querySelector('[data-op-body]'), empty = box.querySelector('[data-op-empty]');
        var count = box.querySelector('[data-op-count]'), search = box.querySelector('[data-op-search]'), list = box.querySelector('[data-op-results]');
        var cur = box.getAttribute('data-currency') || '৳0.00';
        var bn = /[০-৯]/.test(cur), BN = '০১২৩৪৫৬৭৮৯';
        var digits = function (s) { s = String(s); return bn ? s.replace(/[0-9]/g, function (d) { return BN[d]; }) : s; };
        var sym = cur.replace(/[0-9০-৯.,\s]/g, '') || '৳';
        var money = function (n) { return sym + digits(Number(n).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })); };
        var field = function (n) { var f = form && form.elements[n]; return f ? String(f.value || '').trim() : ''; };
        var esc = function (s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; };

        var ids = function () { return Array.prototype.map.call(body.querySelectorAll('[data-op-row]'), function (tr) { return tr.getAttribute('data-op-row'); }); };
        var sync = function () {
            var list = ids();
            input.value = list.join(', ');
            count.textContent = digits(list.length);
            empty.hidden = list.length > 0;
            preview();
        };
        // price after the offer, same maths as Promo::unitSaving() (percent capped by max discount)
        var preview = function () {
            var kind = field('kind') || 'price', type = field('type'), val = parseFloat(field('value')) || 0, cap = parseFloat(field('max_discount')) || 0;
            body.querySelectorAll('[data-op-row]').forEach(function (tr) {
                var cell = tr.querySelector('[data-op-after]'), base = parseFloat(tr.getAttribute('data-price')) || 0, mrp = parseFloat(tr.getAttribute('data-mrp')) || base;
                if (kind === 'free_shipping') { cell.innerHTML = '<span class="op-after-off"><i class="bi bi-truck"></i> ' + esc(box.getAttribute('data-txt-ship')) + '</span>'; return; }
                if (kind === 'bogo') { cell.innerHTML = '<span class="op-after-off"><i class="bi bi-gift"></i> ' + esc((box.getAttribute('data-txt-bogo') || '').replace(':buy', digits(field('buy_qty') || '?')).replace(':get', digits(field('get_qty') || '?'))) + '</span>'; return; }
                if (kind !== 'price' || !val) { cell.textContent = '—'; return; }
                var off = type === 'percent' ? base * val / 100 : val;
                if (type === 'percent' && cap > 0) { off = Math.min(off, cap); }
                off = Math.max(0, Math.min(off, base));
                var after = Math.round((base - off) * 100) / 100, pct = mrp > 0 ? Math.floor(Math.round((mrp - after) / mrp * 10000) / 100) : 0;
                cell.innerHTML = '<b>' + esc(money(after)) + '</b>' + (pct > 0 ? '<div class="op-after-off">' + esc((box.getAttribute('data-txt-off') || '{n}%').replace('{n}', digits(pct))) + '</div>' : '');
            });
        };
        var addRow = function (p) {
            if (ids().indexOf(String(p.id)) >= 0) { return; }
            var tr = document.createElement('tr');
            tr.setAttribute('data-op-row', p.id); tr.setAttribute('data-price', p.price); tr.setAttribute('data-mrp', p.mrp);
            tr.className = 'op-row-new';
            tr.innerHTML = '<td><div class="d-flex align-items-center gap-2">'
                + (p.image ? '<img src="' + esc(p.image) + '" alt="" class="op-thumb">' : '<span class="op-thumb op-thumb-ph"><i class="bi bi-box"></i></span>')
                + '<div class="min-w-0"><div class="fw-semibold text-truncate">' + esc(p.name) + '</div><div class="small text-muted">' + esc(p.sku || ('#' + p.id)) + '</div></div></div></td>'
                + '<td class="text-end text-nowrap">' + esc(p.mrp_text) + (p.price < p.mrp ? '<div class="small text-muted">' + esc(p.price_text) + '</div>' : '') + '</td>'
                + '<td class="text-nowrap" data-op-after>—</td>'
                + '<td class="text-end"><button type="button" class="btn btn-sm btn-outline-danger" data-op-remove><i class="bi bi-trash"></i></button></td>';
            body.insertBefore(tr, empty);
            sync();
        };
        body.addEventListener('click', function (e) {
            var b = e.target.closest('[data-op-remove]');
            if (b) { b.closest('tr').remove(); sync(); }
        });

        var timer = null, seq = 0, results = [], hint = 0;
        var close = function () { list.hidden = true; list.innerHTML = ''; results = []; };
        var render = function () {
            var have = ids();
            if (!results.length) { list.innerHTML = '<div class="list-group-item text-muted small">' + esc(box.getAttribute('data-txt-none')) + '</div>'; list.hidden = false; return; }
            list.innerHTML = results.map(function (p, i) {
                var added = have.indexOf(String(p.id)) >= 0;
                return '<button type="button" class="list-group-item list-group-item-action' + (i === hint ? ' active-hint' : '') + '" data-i="' + i + '"' + (added ? ' disabled' : '') + '>'
                    + (p.image ? '<img src="' + esc(p.image) + '" alt="" class="op-thumb">' : '<span class="op-thumb op-thumb-ph"><i class="bi bi-box"></i></span>')
                    + '<span class="text-start min-w-0"><span class="d-block fw-semibold text-truncate">' + esc(p.name) + '</span><span class="small text-muted">' + esc(p.sku || ('#' + p.id))
                    + (added ? ' · ' + esc(box.getAttribute('data-txt-added')) : '') + '</span></span>'
                    + '<span class="op-res-price">' + esc(p.price_text) + '</span></button>';
            }).join('');
            list.hidden = false;
        };
        var pick = function (i) {
            var p = results[i];
            if (!p) { return; }
            addRow(p);
            search.value = ''; close(); search.focus();
        };
        search.addEventListener('input', function () {
            clearTimeout(timer);
            var q = search.value.trim();
            if (q.length < 2 && !/^\d+$/.test(q)) { close(); return; }
            timer = setTimeout(function () {
                var my = ++seq;
                fetch(box.getAttribute('data-lookup') + '?q=' + encodeURIComponent(q), { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
                    .then(function (r) { return r.ok ? r.json() : []; })
                    .then(function (rows) { if (my !== seq) { return; } results = Array.isArray(rows) ? rows : []; hint = 0; render(); })
                    .catch(function () { if (my === seq) { results = []; render(); } });
            }, 250);
        });
        search.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') { e.preventDefault(); if (!list.hidden && results.length) { pick(hint); } return; } // never submits the form
            if (e.key === 'Escape') { close(); return; }
            if ((e.key === 'ArrowDown' || e.key === 'ArrowUp') && results.length) {
                e.preventDefault();
                hint = (hint + (e.key === 'ArrowDown' ? 1 : -1) + results.length) % results.length;
                render();
            }
        });
        list.addEventListener('click', function (e) { var b = e.target.closest('[data-i]'); if (b && !b.disabled) { pick(+b.getAttribute('data-i')); } });
        document.addEventListener('click', function (e) { if (!box.contains(e.target)) { close(); } });
        if (form) { form.addEventListener('input', function (e) { if (e.target !== search) { preview(); } }); form.addEventListener('change', preview); }
        sync();
    });
})();
