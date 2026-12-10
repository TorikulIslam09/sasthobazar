/* SasthoBazar storefront JS (customer side). Needs app.js (window.SB) loaded first. */
(function () {
    'use strict';

    var body = document.body;
    var isBn = (body.dataset.lang || document.documentElement.lang) === 'bn';
    var BN = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];
    function digits(s) { s = String(s); return isBn ? s.replace(/[0-9]/g, function (d) { return BN[d]; }) : s; }
    function el(tag, cls, text) {
        var e = document.createElement(tag);
        if (cls) e.className = cls;
        if (text != null) e.textContent = text;
        return e;
    }

    /* ---------------- Toast ---------------- */
    var toastEl = document.getElementById('sbToast');
    function toast(msg) {
        if (!toastEl || !msg) return;
        toastEl.textContent = msg;
        toastEl.classList.add('show');
        clearTimeout(toastEl._t);
        toastEl._t = setTimeout(function () { toastEl.classList.remove('show'); }, 2400);
    }
    window.SB = window.SB || {};
    window.SB.toast = toast;

    /* ---------------- Banner slider ---------------- */
    // home / store banners ([data-slider]) and page builder sliders ([data-pb-slider], data-interval ms, 0 = no autoplay)
    var initSlider = function (box) {
        if (box.dataset.sliderOn) return;
        box.dataset.sliderOn = '1';
        var slides = box.querySelectorAll('.sb-slide, .pbw-slide');
        if (slides.length < 2) return;
        var every = box.hasAttribute('data-interval') ? (parseInt(box.dataset.interval, 10) || 0) : 5000;
        var cur = 0, timer = null;
        var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        function go(i) {
            i = (i + slides.length) % slides.length;
            slides[cur].classList.remove('show');
            cur = i;
            slides[cur].classList.add('show');
            markCtl();
        }
        function start() { if (!reduce && every > 0) { stop(); timer = setInterval(function () { if (!box.isConnected) { stop(); return; } go(cur + 1); }, every); } }
        function stop() { if (timer) clearInterval(timer); timer = null; }
        // same controls as the product sliders, under the banner: ‹ ● ● ›
        var bn = document.documentElement.lang === 'bn';
        var ctl = document.createElement('div');
        ctl.className = 'sb-slider-ctl sb-hero-ctl';
        ctl.innerHTML = '<button type="button" class="sb-sl-btn" data-sl="-1" aria-label="' + (bn ? 'আগের ব্যানার' : 'Previous banner') + '"><i class="bi bi-chevron-left"></i></button>'
            + '<div class="sb-sl-dots" role="tablist"></div>'
            + '<button type="button" class="sb-sl-btn" data-sl="1" aria-label="' + (bn ? 'পরের ব্যানার' : 'Next banner') + '"><i class="bi bi-chevron-right"></i></button>';
        var ctlDots = ctl.querySelector('.sb-sl-dots');
        function markCtl() { ctlDots.querySelectorAll('.sb-sl-dot').forEach(function (d, i) { d.classList.toggle('on', i === cur); d.setAttribute('aria-selected', i === cur ? 'true' : 'false'); }); }
        Array.prototype.forEach.call(slides, function (_, i) {
            var d = document.createElement('button');
            d.type = 'button';
            d.className = 'sb-sl-dot' + (i === 0 ? ' on' : '');
            d.setAttribute('role', 'tab');
            d.setAttribute('aria-label', (bn ? 'ব্যানার ' : 'Banner ') + (i + 1));
            d.addEventListener('click', function () { go(i); start(); });
            ctlDots.appendChild(d);
        });
        ctl.querySelector('[data-sl="-1"]').addEventListener('click', function () { go(cur - 1); start(); });
        ctl.querySelector('[data-sl="1"]').addEventListener('click', function () { go(cur + 1); start(); });
        box.insertAdjacentElement('afterend', ctl);
        box.classList.add('has-ctl');
        box.addEventListener('mouseenter', stop);
        box.addEventListener('mouseleave', start);
        // swipe on touch screens
        var x0 = null;
        box.addEventListener('touchstart', function (e) { x0 = e.touches[0].clientX; stop(); }, { passive: true });
        box.addEventListener('touchend', function (e) {
            if (x0 === null) return;
            var dx = e.changedTouches[0].clientX - x0;
            if (Math.abs(dx) > 40) go(cur + (dx < 0 ? 1 : -1));
            x0 = null; start();
        });
        document.addEventListener('visibilitychange', function () { document.hidden ? stop() : start(); });
        start();
    };
    document.querySelectorAll('[data-slider], [data-pb-slider]').forEach(initSlider);
    document.addEventListener('sb:content', function (e) { if (e.detail && e.detail.querySelectorAll) e.detail.querySelectorAll('[data-slider], [data-pb-slider]').forEach(initSlider); });

    /* ---------------- Live search suggestions ---------------- */
    var form = document.querySelector('.sb-search[data-suggest-url]');
    if (form) {
        var input = form.querySelector('input[name="q"]');
        var box = form.querySelector('.sb-suggest');
        var api = form.dataset.suggestUrl;
        var debounce = null, ctrl = null, lastQ = null, cache = {};
        var labels = isBn
            ? { products: 'পণ্য', cats: 'ক্যাটাগরি', brands: 'ব্র্যান্ড', all: 'সব ফলাফল দেখুন', none: 'কিছু পাওয়া যায়নি', out: 'স্টক নেই' }
            : { products: 'Products', cats: 'Categories', brands: 'Brands', all: 'See all results', none: 'No matches found', out: 'Out of stock' };

        function close() { box.hidden = true; input.setAttribute('aria-expanded', 'false'); }
        function items() { return Array.prototype.slice.call(box.querySelectorAll('a')); }
        function setActive(i) {
            var list = items();
            list.forEach(function (a) { a.classList.remove('active'); a.removeAttribute('aria-selected'); });
            if (i >= 0 && list[i]) { list[i].classList.add('active'); list[i].setAttribute('aria-selected', 'true'); list[i].scrollIntoView({ block: 'nearest' }); }
            box._active = i;
        }
        function render(data) {
            box.textContent = '';
            box._active = -1;
            if (data.categories.length || data.brands.length) {
                if (data.categories.length) {
                    box.appendChild(el('div', 'sb-sg-head', labels.cats));
                    data.categories.forEach(function (c) { var a = el('a', 'sb-sg-chip', c.name); a.href = c.url; a.setAttribute('role', 'option'); box.appendChild(a); });
                }
                if (data.brands.length) {
                    box.appendChild(el('div', 'sb-sg-head', labels.brands));
                    data.brands.forEach(function (b) { var a = el('a', 'sb-sg-chip', b.name); a.href = b.url; a.setAttribute('role', 'option'); box.appendChild(a); });
                }
            }
            if (data.products.length) {
                box.appendChild(el('div', 'sb-sg-head', labels.products));
                data.products.forEach(function (p) {
                    var a = el('a', 'sb-sg-item');
                    a.href = p.url;
                    a.setAttribute('role', 'option');
                    var img = el('span', 'sb-sg-img');
                    if (p.image) { var im = el('img'); im.src = p.image; im.alt = ''; im.loading = 'lazy'; img.appendChild(im); }
                    else img.appendChild(el('i', 'bi bi-capsule'));
                    var mid = el('span', 'sb-sg-body');
                    mid.appendChild(el('span', 'sb-sg-name', p.name));
                    var sub = [p.sub, p.brand].filter(Boolean).join(' · ');
                    if (p.out) sub = labels.out + (sub ? ' · ' + sub : '');
                    if (sub) mid.appendChild(el('span', 'sb-sg-sub', sub));
                    var price = el('span', 'sb-sg-price');
                    price.appendChild(el('b', null, p.price));
                    if (p.mrp) price.appendChild(el('s', null, p.mrp));
                    a.appendChild(img); a.appendChild(mid); a.appendChild(price);
                    box.appendChild(a);
                });
            }
            if (!data.products.length && !data.categories.length && !data.brands.length) {
                box.appendChild(el('div', 'sb-sg-empty', labels.none));
            } else {
                var all = el('a', 'sb-sg-all', labels.all + ' →');
                all.href = data.all_url;
                box.appendChild(all);
            }
            box.hidden = false;
            input.setAttribute('aria-expanded', 'true');
        }
        function lookup(q) {
            if (cache[q]) { render(cache[q]); return; }
            if (ctrl) ctrl.abort();
            ctrl = window.AbortController ? new AbortController() : null;
            fetch(api + '?q=' + encodeURIComponent(q), { credentials: 'same-origin', headers: { 'Accept': 'application/json' }, signal: ctrl ? ctrl.signal : undefined })
                .then(function (r) { return r.ok ? r.json() : null; })
                .then(function (data) {
                    if (!data || input.value.trim() !== q) return;
                    cache[q] = data;
                    render(data);
                })
                .catch(function () { /* aborted or offline */ });
        }
        input.addEventListener('input', function () {
            var q = input.value.trim();
            clearTimeout(debounce);
            if (q.length < 2) { close(); lastQ = null; return; }
            if (q === lastQ) return;
            debounce = setTimeout(function () { lastQ = q; lookup(q); }, 220);
        });
        input.addEventListener('focus', function () { if (box.childNodes.length && input.value.trim().length >= 2) { box.hidden = false; input.setAttribute('aria-expanded', 'true'); } });
        input.addEventListener('keydown', function (e) {
            if (box.hidden) return;
            var n = items().length, i = box._active == null ? -1 : box._active;
            if (e.key === 'ArrowDown') { e.preventDefault(); setActive(n ? (i + 1) % n : -1); }
            else if (e.key === 'ArrowUp') { e.preventDefault(); setActive(n ? (i - 1 + n) % n : -1); }
            else if (e.key === 'Enter' && i >= 0 && items()[i]) { e.preventDefault(); window.location.href = items()[i].href; }
            else if (e.key === 'Escape') { close(); }
        });
        document.addEventListener('click', function (e) { if (!form.contains(e.target)) close(); });
        form.addEventListener('submit', function (e) { if (!input.value.trim()) { e.preventDefault(); input.focus(); } });
    }

    /* ---------------- Wishlist (heart buttons) ---------------- */
    var wishUrl = body.dataset.wishUrl, loginUrl = body.dataset.loginUrl;
    function setCount(n) {
        document.querySelectorAll('[data-wish-count]').forEach(function (c) { c.textContent = digits(n); c.hidden = !n; });
    }
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-wish]');
        if (!btn || !wishUrl) return;
        e.preventDefault();
        if (btn.classList.contains('busy')) return;
        btn.classList.add('busy');
        var fd = new FormData();
        fd.append('product_id', btn.dataset.wish);
        SB.fetch(wishUrl, { method: 'POST', body: fd, headers: { 'Accept': 'application/json' } })
            .then(function (r) {
                if (r.status === 401) { window.location.href = loginUrl; return null; }
                return r.json().then(function (d) { return { ok: r.ok, d: d }; });
            })
            .then(function (res) {
                if (!res) return;
                if (!res.ok) { toast(res.d.message || res.d.error); return; }
                var on = !!res.d.in_wishlist;
                document.querySelectorAll('[data-wish="' + btn.dataset.wish + '"]').forEach(function (b) {
                    b.classList.toggle('on', on);
                    b.setAttribute('aria-pressed', on ? 'true' : 'false');
                    var i = b.querySelector('i');
                    if (i) i.className = 'bi ' + (on ? 'bi-heart-fill' : 'bi-heart');
                });
                setCount(res.d.count);
                toast(res.d.message);
                // on the wishlist page, removing a product removes its card
                var page = document.querySelector('[data-wishlist-page]');
                if (page && !on) {
                    var card = btn.closest('.sb-card');
                    if (card) card.remove();
                    if (!page.querySelector('.sb-card')) {
                        var empty = page.querySelector('[data-wishlist-empty]');
                        if (empty) empty.hidden = false;
                    }
                }
            })
            .catch(function () { toast(isBn ? 'নেটওয়ার্ক সমস্যা, আবার চেষ্টা করুন' : 'Network problem, please try again'); })
            .then(function () { btn.classList.remove('busy'); });
    });

    /* ---------------- Product gallery ---------------- */
    // thumbnails, arrows, swipe, hover zoom (desktop) and a full-screen view with swipe (phones)
    var mainImg = document.getElementById('pdMainImg');
    var thumbs = Array.prototype.slice.call(document.querySelectorAll('[data-gallery-thumb]'));
    var lightbox = document.querySelector('[data-lightbox]');
    var lbImg = lightbox && lightbox.querySelector('[data-lightbox-img]');
    var countEl = document.querySelector('[data-gallery-count]');
    var bnDigits = document.documentElement.lang === 'bn';
    var digits = function (n) { return bnDigits ? String(n).replace(/\d/g, function (d) { return '০১২৩৪৫৬৭৮৯'[d]; }) : String(n); };
    var gIndex = 0;
    var showImage = function (i) {
        if (!mainImg || !thumbs.length) return;
        gIndex = (i + thumbs.length) % thumbs.length;
        var t = thumbs[gIndex];
        mainImg.src = t.dataset.galleryThumb;
        mainImg.alt = t.dataset.alt || '';
        if (lbImg) { lbImg.src = t.dataset.galleryThumb; lbImg.alt = t.dataset.alt || ''; }
        thumbs.forEach(function (x, k) { x.classList.toggle('active', k === gIndex); if (k === gIndex) x.setAttribute('aria-current', 'true'); else x.removeAttribute('aria-current'); });
        t.scrollIntoView({ block: 'nearest', inline: 'nearest' });
        if (countEl) countEl.textContent = digits(gIndex + 1) + '/' + digits(thumbs.length);
    };
    thumbs.forEach(function (t, i) { t.addEventListener('click', function () { showImage(i); }); });
    document.querySelectorAll('[data-gallery-step]').forEach(function (b) {
        b.addEventListener('click', function (e) { e.stopPropagation(); showImage(gIndex + parseInt(b.dataset.galleryStep, 10)); });
    });
    var swipe = function (el) {
        var x0 = null, y0 = null;
        el.addEventListener('touchstart', function (e) { x0 = e.touches[0].clientX; y0 = e.touches[0].clientY; }, { passive: true });
        el.addEventListener('touchend', function (e) {
            if (x0 === null) return;
            var dx = e.changedTouches[0].clientX - x0, dy = e.changedTouches[0].clientY - y0;
            if (Math.abs(dx) > 40 && Math.abs(dx) > Math.abs(dy)) showImage(gIndex + (dx < 0 ? 1 : -1));
            x0 = null;
        });
    };
    var zoomBox = document.querySelector('[data-zoom]');
    if (zoomBox && mainImg) {
        if (thumbs.length > 1) swipe(zoomBox);
        var canHover = window.matchMedia && window.matchMedia('(hover: hover) and (pointer: fine)').matches;
        if (canHover) {
            zoomBox.addEventListener('mousemove', function (e) {
                var r = zoomBox.getBoundingClientRect();
                mainImg.style.transformOrigin = ((e.clientX - r.left) / r.width * 100) + '% ' + ((e.clientY - r.top) / r.height * 100) + '%';
                zoomBox.classList.add('is-zoom');
            });
            zoomBox.addEventListener('mouseleave', function () { zoomBox.classList.remove('is-zoom'); });
        }
        var openLb = function () {
            if (!lightbox || !lightbox.showModal) { window.open(mainImg.src, '_blank', 'noopener'); return; }
            lbImg.src = mainImg.src; lbImg.alt = mainImg.alt;
            lightbox.showModal();
        };
        zoomBox.addEventListener('click', openLb);
        var fullBtn = document.querySelector('[data-gallery-open]');
        if (fullBtn) fullBtn.addEventListener('click', openLb);
    }
    if (lightbox) {
        if (thumbs.length > 1) swipe(lightbox);
        lightbox.querySelector('[data-lightbox-close]').addEventListener('click', function () { lightbox.close(); });
        lightbox.addEventListener('click', function (e) { if (e.target === lightbox) lightbox.close(); });
        lightbox.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowRight') showImage(gIndex + 1);
            if (e.key === 'ArrowLeft') showImage(gIndex - 1);
        });
    }

    /* ---------------- Filter panel: apply at once, search inside long lists, price range vs min/max ---------------- */
    var filterForm = document.getElementById('filterForm');
    if (filterForm) {
        document.documentElement.classList.add('js');
        var submitFilters = function () {
            // drop empty fields so the URL stays short and shareable
            Array.prototype.forEach.call(filterForm.elements, function (el) {
                if (el.name && (el.type === 'number' || el.type === 'search') && el.value === '') el.disabled = true;
                if (el.type === 'search') el.disabled = true;
            });
            filterForm.submit();
        };
        filterForm.addEventListener('change', function (e) {
            var el = e.target;
            if (!el.matches('[data-f-auto]')) return;
            if (el.matches('[data-f-price]')) { // a price range replaces the typed min / max
                filterForm.querySelectorAll('[data-f-minmax]').forEach(function (i) { i.value = ''; });
            }
            submitFilters();
        });
        filterForm.querySelectorAll('[data-f-minmax]').forEach(function (i) {
            i.addEventListener('input', function () {
                filterForm.querySelectorAll('[data-f-price]').forEach(function (r) { r.checked = false; });
            });
        });
        filterForm.addEventListener('submit', function (e) {
            e.preventDefault();
            filterForm.querySelectorAll('[data-f-price]').forEach(function (r) { if (!r.checked) r.disabled = true; });
            submitFilters();
        });
        filterForm.querySelectorAll('[data-f-search]').forEach(function (box) {
            box.addEventListener('input', function () {
                var q = box.value.trim().toLowerCase();
                box.closest('[data-f-searchable]').querySelectorAll('[data-f-item]').forEach(function (it) {
                    it.hidden = q !== '' && it.dataset.fItem.indexOf(q) < 0 && !it.querySelector('input').checked;
                });
            });
            box.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
        });
    }

    /* ---------------- Category tree (listing sidebar): expand / collapse each level ---------------- */
    document.querySelectorAll('[data-ct-more]').forEach(function (b) {
        b.addEventListener('click', function () {
            var box = b.closest('.sb-ct');
            var on = !box.classList.contains('show-all');
            box.classList.toggle('show-all', on);
            b.setAttribute('aria-expanded', on ? 'true' : 'false');
            b.querySelectorAll('span').forEach(function (sp, i) { sp.hidden = on ? i === 0 : i === 1; });
        });
    });

    document.querySelectorAll('[data-ct-toggle]').forEach(function (b) {
        b.addEventListener('click', function () {
            var node = b.closest('.sb-ct-node');
            var open = !node.classList.contains('open');
            node.classList.toggle('open', open);
            b.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
    });

    /* ---------------- All brands page: filter as you type ---------------- */
    var brandFilter = document.querySelector('[data-brand-filter]');
    if (brandFilter) {
        brandFilter.addEventListener('input', function () {
            var q = brandFilter.value.trim().toLowerCase(), shown = 0;
            document.querySelectorAll('[data-brand-name]').forEach(function (a) {
                var hit = !q || a.dataset.brandName.indexOf(q) >= 0;
                a.hidden = !hit;
                if (hit) shown++;
            });
            var empty = document.querySelector('[data-brand-empty]');
            if (empty) empty.hidden = shown > 0;
        });
    }

    /* ---------------- Store page: sections below the fold load when they come into view ---------------- */
    /*
     * Product sliders: every horizontal product row (.sb-row) gets the same controls under it -
     * a round "previous" button, one dot per page (the current page is a long pill) and a round "next" button.
     * Pages follow the visible width, so phones get more dots than computers. Hidden when everything fits.
     */
    var bnNum = function (n) { return document.documentElement.lang === 'bn' ? String(n).replace(/\d/g, function (d) { return '০১২৩৪৫৬৭৮৯'[d]; }) : String(n); };
    var setupSlider = function (track) {
        if (!track || track.dataset.slider === '1' || track.closest('.pbx-bar')) return;
        track.dataset.slider = '1';
        var lbl = document.documentElement.lang === 'bn' ? ['আগের পণ্য', 'পরের পণ্য', 'পৃষ্ঠা '] : ['Previous products', 'Next products', 'Page '];
        var ctl = document.createElement('div');
        ctl.className = 'sb-slider-ctl';
        ctl.innerHTML = '<button type="button" class="sb-sl-btn" data-sl="-1" aria-label="' + lbl[0] + '"><i class="bi bi-chevron-left"></i></button>'
            + '<div class="sb-sl-dots" role="tablist"></div>'
            + '<button type="button" class="sb-sl-btn" data-sl="1" aria-label="' + lbl[1] + '"><i class="bi bi-chevron-right"></i></button>';
        track.insertAdjacentElement('afterend', ctl);
        var dotsBox = ctl.querySelector('.sb-sl-dots');
        var prev = ctl.querySelector('[data-sl="-1"]'), next = ctl.querySelector('[data-sl="1"]');
        var pages = 0;
        var pageCount = function () { return Math.max(1, Math.ceil((track.scrollWidth - 4) / Math.max(1, track.clientWidth))); };
        var current = function () {
            var max = track.scrollWidth - track.clientWidth;
            if (track.scrollLeft >= max - 4) return pages - 1;
            return Math.min(pages - 1, Math.round(track.scrollLeft / Math.max(1, track.clientWidth)));
        };
        var go = function (i) {
            var max = track.scrollWidth - track.clientWidth;
            track.scrollTo({ left: Math.max(0, Math.min(max, i * track.clientWidth)), behavior: 'smooth' });
        };
        var build = function () {
            var n = pageCount();
            ctl.hidden = n < 2;
            if (n === pages) return;
            pages = n;
            dotsBox.innerHTML = '';
            for (var i = 0; i < n; i++) {
                var d = document.createElement('button');
                d.type = 'button';
                d.className = 'sb-sl-dot';
                d.setAttribute('role', 'tab');
                d.setAttribute('aria-label', lbl[2] + bnNum(i + 1));
                d.dataset.i = i;
                dotsBox.appendChild(d);
            }
        };
        var mark = function () {
            var c = current();
            dotsBox.querySelectorAll('.sb-sl-dot').forEach(function (d, i) {
                d.classList.toggle('on', i === c);
                d.setAttribute('aria-selected', i === c ? 'true' : 'false');
            });
            prev.disabled = c <= 0;
            next.disabled = c >= pages - 1;
        };
        var refresh = function () { build(); mark(); };
        prev.addEventListener('click', function () { go(current() - 1); });
        next.addEventListener('click', function () { go(current() + 1); });
        dotsBox.addEventListener('click', function (e) { var d = e.target.closest('.sb-sl-dot'); if (d) go(parseInt(d.dataset.i, 10)); });
        var tick = null;
        track.addEventListener('scroll', function () { if (tick) cancelAnimationFrame(tick); tick = requestAnimationFrame(mark); }, { passive: true });
        if (window.ResizeObserver) new ResizeObserver(refresh).observe(track); else window.addEventListener('resize', refresh);
        track.querySelectorAll('img').forEach(function (img) { if (!img.complete) img.addEventListener('load', refresh, { once: true }); });
        refresh();
    };
    var initRow = function (wrap) { setupSlider(wrap.querySelector('.sb-row')); };
    var SLIDERS = '.sb-row, .sb-tm-wrap:not(.is-grid) > .sb-tm-track, .pbw-track'; // product rows + customer reviews + page builder carousels
    document.querySelectorAll(SLIDERS).forEach(setupSlider);
    document.addEventListener('sb:content', function (e) { if (e.detail && e.detail.querySelectorAll) e.detail.querySelectorAll(SLIDERS).forEach(setupSlider); });

    var loadSection = function (box) {
        if (box.dataset.loading) return;
        box.dataset.loading = '1';
        fetch(box.dataset.lazySection, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
            .then(function (d) {
                if (!d.html) { box.remove(); return; } // no products: the section is not shown
                var tmp = document.createElement('div');
                tmp.innerHTML = d.html;
                var sec = tmp.firstElementChild;
                box.replaceWith(sec);
                sec.querySelectorAll('.sb-srow-wrap').forEach(initRow);
                document.dispatchEvent(new CustomEvent('sb:content', { detail: sec }));
            })
            .catch(function () {
                box.removeAttribute('aria-busy');
                var row = box.querySelector('.sb-skel-row');
                if (row) row.outerHTML = '<p class="text-muted small mb-0">' + (document.documentElement.lang === 'bn' ? 'লোড করা যায়নি। ' : 'Could not load. ')
                    + '<button type="button" class="btn btn-link btn-sm p-0 align-baseline" data-retry>' + (document.documentElement.lang === 'bn' ? 'আবার চেষ্টা করুন' : 'Try again') + '</button></p>';
                var retry = box.querySelector('[data-retry]');
                if (retry) retry.addEventListener('click', function () {
                    retry.closest('p').outerHTML = '<div class="sb-skel-row"><span class="sb-skel"><i></i><b></b><b></b></span></div>';
                    delete box.dataset.loading;
                    loadSection(box);
                });
            });
    };
    var lazyBoxes = document.querySelectorAll('[data-lazy-section]');
    if (lazyBoxes.length) {
        if ('IntersectionObserver' in window) {
            var io = new IntersectionObserver(function (entries) {
                entries.forEach(function (en) { if (en.isIntersecting) { io.unobserve(en.target); loadSection(en.target); } });
            }, { rootMargin: '400px 0px' });
            lazyBoxes.forEach(function (b) { io.observe(b); });
        } else {
            lazyBoxes.forEach(loadSection);
        }
    }

    /* ---------------- Store page: product rows get the ‹ ● ● › slider controls ---------------- */
    document.querySelectorAll('.sb-srow-wrap').forEach(initRow);

    /* ---------------- Variant chips: Size / Color ... groups → the matching variant's price, discount and stock ---------------- */
    document.querySelectorAll('[data-vopts]').forEach(function (box) {
        var data = [];
        try { data = JSON.parse(box.querySelector('[data-vopts-data]').textContent || '[]'); } catch (err) { return; }
        var chips = Array.prototype.slice.call(box.querySelectorAll('[data-vg]'));
        var cur = [];
        chips.forEach(function (c) { if (c.classList.contains('is-on')) cur[+c.dataset.vg] = c.dataset.vv; });
        var find = function (sel) {
            for (var i = 0; i < data.length; i++) {
                if (data[i].o.every(function (x, g) { return x === sel[g]; })) return data[i];
            }
            return null;
        };
        var q = function (s) { return document.querySelector(s); };
        var apply = function (v) {
            var price = q('[data-pd-price]'), mrp = q('[data-pd-mrp]'), save = q('[data-pd-save]'), badge = q('[data-pd-offbadge]'), stock = q('[data-pd-stock]');
            if (price && price.textContent !== v.price) { price.textContent = v.price; price.classList.remove('is-changed'); void price.offsetWidth; price.classList.add('is-changed'); } // small tick when the price changes
            if (mrp) { mrp.textContent = v.mrp; mrp.hidden = !v.off; }
            if (save) { save.textContent = v.save; save.hidden = !v.save; }
            if (badge) { badge.textContent = v.off; badge.hidden = !v.off; }
            if (stock) {
                stock.className = 'sb-stock sb-stock-' + v.stock;
                stock.querySelector('i').className = 'bi ' + (v.stock === 'out' ? 'bi-x-circle' : v.stock === 'low' ? 'bi-exclamation-triangle' : 'bi-check-circle');
                stock.querySelector('span').textContent = v.stockText;
            }
            var vi = q('[data-variant-input]');
            if (vi) vi.value = v.id;
            document.querySelectorAll('[data-buy-btn]').forEach(function (b) { b.disabled = v.stock === 'out'; });
            if (window.history && history.replaceState) {
                var u = new URL(window.location.href);
                u.searchParams.set('variant', v.id);
                history.replaceState(null, '', u.toString());
            }
            // (the price gets its small "tick" above; the class sb-pop belongs to the popups and must not be put on it)
        };
        // chips that do not make a variant with the other chosen values are dashed; sold-out ones are crossed out
        var paint = function () {
            chips.forEach(function (c) {
                var g = +c.dataset.vg, on = cur[g] === c.dataset.vv;
                var test = cur.slice(); test[g] = c.dataset.vv;
                var m = find(test);
                c.classList.toggle('is-on', on);
                c.setAttribute('aria-checked', on ? 'true' : 'false');
                c.classList.toggle('is-na', !m);
                c.classList.toggle('is-out', !!m && m.stock === 'out');
                if (on) { var lb = box.querySelector('[data-vgroup-current="' + g + '"]'); if (lb) lb.textContent = c.dataset.vl; }
            });
        };
        box.addEventListener('click', function (e) {
            var c = e.target.closest('[data-vg]');
            if (!c) return;
            var g = +c.dataset.vg, val = c.dataset.vv;
            var test = cur.slice(); test[g] = val;
            var m = find(test);
            if (!m) { // no variant with this mix: take the closest one that has the clicked value (in stock first)
                var best = -1;
                data.forEach(function (v) {
                    if (v.o[g] !== val) return;
                    var score = (v.stock !== 'out' ? 100 : 0) + v.o.filter(function (x, i) { return x === cur[i]; }).length;
                    if (score > best) { best = score; m = v; }
                });
            }
            if (!m) return;
            cur = m.o.slice();
            apply(m);
            paint();
        });
        paint();
    });

    /* ---------------- Quantity +/- ---------------- */
    document.querySelectorAll('[data-qty]').forEach(function (box) {
        var input = box.querySelector('input');
        function clamp(v) {
            var min = +input.min || 1, max = +input.max || 99;
            v = parseInt(v, 10);
            return isNaN(v) ? min : Math.max(min, Math.min(max, v));
        }
        box.addEventListener('click', function (e) {
            var b = e.target.closest('[data-qty-step]');
            if (!b) return;
            var v = clamp(+input.value + +b.dataset.qtyStep);
            if (String(v) !== String(input.value)) { input.value = v; input.dispatchEvent(new Event('change', { bubbles: true })); }
        });
        input.addEventListener('change', function () { input.value = clamp(input.value); });
    });

    /* Countdown (flash sale): see app.js */

    /* ---------------- Auth gate: Guest checkout / Login tabs, guest contact form ---------------- */
    var authBox = document.querySelector('[data-auth-tabs]');
    if (authBox) {
        var showTab = function (name) {
            var panel = authBox.querySelector('[data-auth-panel="' + name + '"]');
            if (!panel) { return false; }
            authBox.querySelectorAll('[data-auth-panel]').forEach(function (p) { p.hidden = p !== panel; });
            authBox.querySelectorAll('[data-auth-tab]').forEach(function (t) {
                var on = t.getAttribute('data-auth-tab') === name;
                t.classList.toggle('on', on);
                t.setAttribute('aria-selected', on ? 'true' : 'false');
            });
            if (window.history && history.replaceState) { history.replaceState(null, '', '?tab=' + name); }
            var first = panel.querySelector('input:not([type=hidden]):not([type=radio]):not([disabled])');
            if (first) { first.focus(); }
            return true;
        };
        authBox.addEventListener('click', function (ev) {
            var t = ev.target.closest('[data-auth-tab], [data-auth-switch]');
            if (t && showTab(t.getAttribute('data-auth-tab') || t.getAttribute('data-auth-switch'))) { ev.preventDefault(); }
        });
        var gForm = authBox.querySelector('[data-guest-form]');
        if (gForm) {
            var phoneRe = /^01[3-9]\d{8}$/, emailRe = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;
            var bnToEn = function (v) { return v.replace(/[০-৯]/g, function (d) { return String('০১২৩৪৫৬৭৮৯'.indexOf(d)); }); };
            var setType = function (type) {
                gForm.querySelectorAll('[data-guest-field]').forEach(function (box) {
                    var on = box.getAttribute('data-guest-field') === type, input = box.querySelector('input');
                    box.hidden = !on;
                    input.disabled = !on;
                    input.required = on;
                    if (!on) { input.value = ''; input.classList.remove('is-invalid'); box.querySelector('.invalid-feedback').classList.remove('d-block'); }
                });
            };
            gForm.querySelectorAll('input[name=contact_type]').forEach(function (r) {
                r.addEventListener('change', function () { setType(r.value); var i = gForm.querySelector('[data-guest-field="' + r.value + '"] input'); if (i) { i.focus(); } });
            });
            gForm.addEventListener('submit', function (ev) {
                var type = (gForm.querySelector('input[name=contact_type]:checked') || {}).value || 'phone';
                var input = gForm.querySelector('[data-guest-field="' + type + '"] input');
                var v = bnToEn(input.value.trim()).replace(/[\s-]/g, '');
                if (type === 'phone') { v = v.replace(/^\+?88/, ''); }
                var ok = type === 'phone' ? phoneRe.test(v) : emailRe.test(v);
                input.classList.toggle('is-invalid', !ok);
                gForm.querySelector('[data-guest-error="' + type + '"]').classList.toggle('d-block', !ok);
                if (!ok) { ev.preventDefault(); input.focus(); return; }
                input.value = v;
            });
        }
    }

    /* ---------------- Guest checkout: verify mobile / email by OTP ---------------- */
    var otp = document.querySelector('[data-otp-box]');
    if (otp) {
        var oMeta = document.querySelector('meta[name="csrf-token"]');
        var oSend = otp.querySelector('[data-otp-send]'), oLabel = otp.querySelector('[data-otp-send-label]');
        var oCode = otp.querySelector('[data-otp-code]'), oVerify = otp.querySelector('[data-otp-verify]');
        var oMsg = otp.querySelector('[data-otp-msg]'), oTimer = null, oSendText = oLabel ? oLabel.textContent : '';
        var oPost = function (url, data) {
            var body = new URLSearchParams(data || {});
            return fetch(url, {
                method: 'POST', credentials: 'same-origin', body: body,
                headers: { 'X-CSRF-TOKEN': oMeta ? oMeta.content : '', 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
            }).then(function (r) { return r.json().catch(function () { return { ok: false, error: 'Error ' + r.status }; }); });
        };
        var oSay = function (text, bad) { oMsg.textContent = text || ''; oMsg.className = 'small mt-2 ' + (bad ? 'text-danger' : 'text-success'); };
        var oDone = function (text) {
            otp.classList.add('ok');
            otp.querySelector('[data-otp-todo]').hidden = true;
            otp.querySelector('[data-otp-done]').hidden = false;
            var fb = otp.querySelector('.invalid-feedback'); if (fb) { fb.remove(); }
            if (text) { oSay(text, false); }
        };
        var oCountdown = function (sec) {
            clearInterval(oTimer);
            oSend.disabled = true;
            var left = sec;
            var tick = function () {
                if (left <= 0) { clearInterval(oTimer); oSend.disabled = false; oLabel.textContent = oSendText; return; }
                oLabel.textContent = oSendText + ' (' + left + ')';
                left--;
            };
            tick(); oTimer = setInterval(tick, 1000);
        };
        oSend.addEventListener('click', function () {
            oSend.disabled = true;
            oPost(otp.getAttribute('data-send-url')).then(function (r) {
                if (r.verified) { oDone(r.message); return; }
                if (!r.ok) { oSay(r.error, true); oCountdown(r.wait || 5); return; }
                var t = r.message || '';
                if (r.dev_code) { t += ' [TEST CODE: ' + r.dev_code + ']'; }
                oSay(t, false);
                oCode.hidden = false; oVerify.hidden = false; oCode.focus();
                oCountdown(r.wait || 60);
            }).catch(function () { oSend.disabled = false; });
        });
        var oCheck = function () {
            var code = oCode.value.replace(/[০-৯]/g, function (d) { return String('০১২৩৪৫৬৭৮৯'.indexOf(d)); }).replace(/\D/g, '');
            if (code.length !== 6) { oCode.classList.add('is-invalid'); oCode.focus(); return; }
            oCode.classList.remove('is-invalid');
            oVerify.disabled = true;
            oPost(otp.getAttribute('data-verify-url'), { code: code }).then(function (r) {
                oVerify.disabled = false;
                if (r.ok) { oDone(r.message); } else { oSay(r.error, true); oCode.select(); }
            }).catch(function () { oVerify.disabled = false; });
        };
        oVerify.addEventListener('click', oCheck);
        oCode.addEventListener('keydown', function (ev) { if (ev.key === 'Enter') { ev.preventDefault(); oCheck(); } });
        oCode.addEventListener('input', function () { if (oCode.value.replace(/\D/g, '').length === 6 && /^\d+$/.test(oCode.value)) { oCheck(); } });
    }

    /* ---------------- Order by prescription: file picker preview + drag & drop ---------------- */
    var rxForm = document.querySelector('[data-rx-form]');
    if (rxForm) {
        var rxInput = rxForm.querySelector('[data-rx-input]'), rxList = rxForm.querySelector('[data-rx-list]'), rxDrop = rxForm.querySelector('[data-rx-drop]');
        var rxMax = parseInt(rxInput.getAttribute('data-max'), 10) || 5;
        var rxShow = function () {
            rxList.innerHTML = '';
            Array.prototype.forEach.call(rxInput.files, function (f, i) {
                var li = document.createElement('li'), th = document.createElement('span'), nm = document.createElement('span');
                th.className = 'thumb'; nm.className = 'nm'; nm.textContent = f.name;
                if (/^image\//.test(f.type)) { th.style.backgroundImage = 'url(' + URL.createObjectURL(f) + ')'; }
                else { th.innerHTML = '<i class="bi bi-file-earmark-pdf"></i>'; }
                if (i >= rxMax || !/^(image\/(jpeg|png|webp)|application\/pdf)$/.test(f.type)) { li.className = 'bad'; }
                li.appendChild(th); li.appendChild(nm); rxList.appendChild(li);
            });
            rxDrop.classList.toggle('is-invalid', rxInput.files.length > rxMax);
        };
        rxInput.addEventListener('change', rxShow);
        ['dragenter', 'dragover'].forEach(function (t) { rxDrop.addEventListener(t, function (ev) { ev.preventDefault(); rxDrop.classList.add('drag'); }); });
        ['dragleave', 'drop'].forEach(function (t) { rxDrop.addEventListener(t, function () { rxDrop.classList.remove('drag'); }); });
        rxDrop.addEventListener('drop', function (ev) {
            ev.preventDefault();
            if (ev.dataTransfer && ev.dataTransfer.files.length) { rxInput.files = ev.dataTransfer.files; rxShow(); }
        });
        rxForm.addEventListener('submit', function (ev) {
            if (!rxInput.files.length || rxInput.files.length > rxMax) { ev.preventDefault(); rxDrop.classList.add('is-invalid'); rxDrop.scrollIntoView({ block: 'center' }); }
        });
    }

    /* ---------------- Reviews section: "read more" (the row gets the ‹ ● ● › slider controls) ---------------- */
    document.addEventListener('click', function (ev) {
        var more = ev.target.closest('[data-rv-more]');
        if (!more) { return; }
        var text = more.previousElementSibling;
        var open = text.classList.toggle('clamp') === false;
        more.textContent = open ? (document.body.getAttribute('data-lang') === 'bn' ? 'কম দেখুন' : 'Show less') : (document.body.getAttribute('data-lang') === 'bn' ? 'আরও পড়ুন' : 'Read more');
    });

    /* ---------------- Popups (Admin → Popups): age verification + promotional popup ---------------- */
    (function () {
        var agePop = document.getElementById('sbAgePop'), promo = document.getElementById('sbPromoPop');
        if (!agePop && !promo) { return; }
        var root = document.documentElement;
        var store = function (kind, key, val) {
            try { var s = kind === 'session' ? sessionStorage : localStorage; if (val === undefined) { return s.getItem(key); } s.setItem(key, val); } catch (e) { /* private mode */ }
            return null;
        };
        var lock = function (on) { root.classList.toggle('sb-pop-lock', on); };
        var openPop = function (el) {
            el.hidden = false;
            void el.offsetWidth; // start the transition
            el.classList.add('is-open');
        };
        var closePop = function (el, done) {
            el.classList.remove('is-open');
            el.classList.add('is-closing');
            setTimeout(function () { el.hidden = true; el.classList.remove('is-closing'); if (done) { done(); } }, 320);
        };

        /* promotional popup */
        var startPromo = function () {
            if (!promo) { return; }
            var key = promo.getAttribute('data-pop-key'), freq = promo.getAttribute('data-pop-freq'), preview = promo.getAttribute('data-preview') === '1';
            var device = promo.getAttribute('data-pop-device'), small = window.matchMedia('(max-width: 767.98px)').matches;
            if (!preview) {
                if ((device === 'mobile' && !small) || (device === 'desktop' && small)) { return; }
                var seen = freq === 'session' ? store('session', key) : (freq === 'always' ? null : store('local', key));
                var keep = { day: 86400000, week: 604800000 }[freq];
                if (seen && (!keep || Date.now() - parseInt(seen, 10) < keep)) { return; }
            }
            var modal = promo.classList.contains('lay-center'), shown = false;
            var remember = function () {
                if (preview || freq === 'always') { return; }
                store(freq === 'session' ? 'session' : 'local', key, String(Date.now()));
            };
            var onEsc = function (ev) { if (ev.key === 'Escape') { hide(); } };
            var hide = function () {
                document.removeEventListener('keydown', onEsc);
                remember();
                closePop(promo, function () { if (modal) { lock(false); } });
            };
            var show = function () {
                if (shown) { return; }
                shown = true;
                if (modal) { lock(true); }
                openPop(promo);
                document.addEventListener('keydown', onEsc);
                var x = promo.querySelector('[data-pop-close]');
                if (x && modal) { x.focus({ preventScroll: true }); }
            };
            promo.addEventListener('click', function (ev) {
                if (ev.target.closest('[data-pop-go]')) { remember(); return; }
                if ((modal && ev.target === promo) || ev.target.closest('[data-pop-close]')) { hide(); }
            });
            var trigger = preview ? 'delay' : promo.getAttribute('data-pop-trigger'), val = preview ? 0 : parseInt(promo.getAttribute('data-pop-value') || '0', 10);
            if (trigger === 'scroll') {
                var onScroll = function () {
                    var max = root.scrollHeight - window.innerHeight;
                    if (max <= 0 || (window.scrollY / max) * 100 >= val) { window.removeEventListener('scroll', onScroll); show(); }
                };
                window.addEventListener('scroll', onScroll, { passive: true });
                if (root.scrollHeight - window.innerHeight <= 0) { setTimeout(show, 3000); }
            } else if (trigger === 'exit' && !small && window.matchMedia('(hover: hover)').matches) {
                var armed = false;
                setTimeout(function () { armed = true; }, 2000);
                document.addEventListener('mouseout', function (ev) { if (armed && !ev.relatedTarget && ev.clientY <= 0) { show(); } });
            } else {
                // "about to leave" cannot be seen on a phone: there it opens after a while instead
                setTimeout(show, (trigger === 'exit' ? 20 : Math.max(0, val)) * 1000 + 300);
            }
        };

        /* age verification: covers the page until confirmed; the answer is kept in a cookie */
        if (agePop) {
            var aKey = agePop.getAttribute('data-age-key'), aPreview = agePop.getAttribute('data-preview') === '1';
            if (!aPreview && document.cookie.split('; ').some(function (c) { return c.indexOf(aKey + '=') === 0; })) {
                agePop.hidden = true; // confirmed earlier (page came from a cache)
                agePop.classList.remove('is-open');
                startPromo();
            } else {
                lock(true);
                var ask = agePop.querySelector('[data-age-ask]'), denied = agePop.querySelector('[data-age-denied]');
                agePop.addEventListener('click', function (ev) {
                    if (ev.target.closest('[data-age-yes]')) {
                        if (!aPreview) {
                            var days = parseInt(agePop.getAttribute('data-age-days') || '0', 10);
                            document.cookie = aKey + '=1; path=/; SameSite=Lax' + (days > 0 ? '; max-age=' + (days * 86400) : '') + (location.protocol === 'https:' ? '; Secure' : '');
                        }
                        closePop(agePop, function () { lock(false); startPromo(); });
                    } else if (ev.target.closest('[data-age-no]')) {
                        ask.hidden = true; denied.hidden = false;
                    } else if (ev.target.closest('[data-age-back]')) {
                        denied.hidden = true; ask.hidden = false;
                    }
                });
                var yes = agePop.querySelector('[data-age-yes]');
                if (yes) { yes.focus({ preventScroll: true }); }
            }
        } else {
            startPromo();
        }
    })();

    /* ---------------- Cart ---------------- */
    var cartUrl = body.dataset.cartUrl;
    // Facebook Pixel / GA4 / Tag Manager "add to cart" (only sent when a tracker is set up in Settings)
    function trackAddToCart(t) {
        var value = Math.round(t.price * t.qty * 100) / 100;
        try {
            if (window.fbq) fbq('track', 'AddToCart', { content_ids: [String(t.id)], content_type: 'product', content_name: t.name, value: value, currency: 'BDT' });
            window.dataLayer = window.dataLayer || [];
            dataLayer.push({ ecommerce: null });
            var ga = { currency: 'BDT', value: value, items: [{ item_id: String(t.id), item_name: t.name, price: t.price, quantity: t.qty }] };
            dataLayer.push({ event: 'add_to_cart', ecommerce: ga });
            if (window.sbGtag && window.gtag) gtag('event', 'add_to_cart', ga); // GA4 without Tag Manager
        } catch (e) { /* a tracker must never break the shop */ }
    }
    function setCartCount(n) {
        document.querySelectorAll('[data-cart-count]').forEach(function (c) { c.textContent = digits(n); c.hidden = !n; });
    }
    // Product cards of this product (it may be on the page more than once): selected look, ribbon, "✓ Added" → "In cart (n)"
    function markInCart(pid, n) {
        document.querySelectorAll('.sb-pc[data-product="' + pid + '"]').forEach(function (card) {
            card.classList.add('in-cart');
            card.classList.remove('cart-pop'); void card.offsetWidth; card.classList.add('cart-pop');
            var nEl = card.querySelector('[data-incart-n]');
            if (nEl) nEl.textContent = n > 1 ? ' × ' + digits(n) : '';
            var b = card.querySelector('[data-add-cart]');
            if (!b) return;
            b.innerHTML = '<i class="bi bi-check-circle-fill"></i> ' + (b.dataset.txtAdded || '');
            b.classList.add('just-added');
            clearTimeout(b._sbT);
            b._sbT = setTimeout(function () {
                b.classList.remove('just-added');
                b.innerHTML = '<i class="bi bi-cart-check-fill"></i> ' + String(b.dataset.txtIn || '').replace(':n', digits(n));
            }, 1400);
        });
    }
    /** The cart icon the visitor can see right now (top bar on computers, bottom bar on phones). */
    function visibleCart() {
        var best = null;
        document.querySelectorAll('[data-cart-count]').forEach(function (c) {
            var a = c.closest('a') || c.parentNode, r = a.getBoundingClientRect();
            if (!best && r.width > 0 && r.height > 0 && r.bottom > 0 && r.top < window.innerHeight) best = a;
        });
        return best;
    }
    /** A copy of the product picture flies from the product to the cart icon, then the cart gives a small bounce. */
    function flyToCart(btn) {
        try {
            var cart = visibleCart();
            if (!btn || !cart || !document.body.animate || (window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches)) return;
            var card = btn.closest('.sb-pc');
            var src = card ? (card.querySelector('.sb-pc-img img') || card.querySelector('.sb-pc-img'))
                : (document.getElementById('pdMainImg') || document.querySelector('.sb-gallery-main'));
            if (!src) src = btn;
            var from = src.getBoundingClientRect(), to = cart.getBoundingClientRect();
            if (!from.width || !from.height) { from = btn.getBoundingClientRect(); }
            var size = Math.max(56, Math.min(from.width, from.height, 150));
            var ghost = document.createElement('div');
            ghost.className = 'sb-fly';
            if (src.tagName === 'IMG' && (src.currentSrc || src.src)) {
                var im = document.createElement('img'); im.src = src.currentSrc || src.src; im.alt = ''; ghost.appendChild(im);
            } else { ghost.innerHTML = '<i class="bi bi-bag-plus-fill"></i>'; }
            var sx = from.left + from.width / 2 - size / 2, sy = from.top + from.height / 2 - size / 2;
            ghost.style.cssText = 'left:' + sx + 'px;top:' + sy + 'px;width:' + size + 'px;height:' + size + 'px';
            document.body.appendChild(ghost);
            var dx = to.left + to.width / 2 - (sx + size / 2), dy = to.top + to.height / 2 - (sy + size / 2);
            var lift = Math.min(90, Math.abs(dx) * .25 + 30) * (dy < 0 ? -1 : -1); // a little arc upwards first
            var anim = ghost.animate([
                { transform: 'translate(0,0) scale(1)', opacity: 1 },
                { transform: 'translate(' + dx * .45 + 'px,' + (dy * .3 + lift) + 'px) scale(.75)', opacity: 1, offset: .45 },
                { transform: 'translate(' + dx + 'px,' + dy + 'px) scale(.16)', opacity: .35 }
            ], { duration: 750, easing: 'cubic-bezier(.45,.05,.3,1)' });
            anim.onfinish = anim.oncancel = function () {
                ghost.remove();
                cart.classList.remove('sb-cart-bump'); void cart.offsetWidth; cart.classList.add('sb-cart-bump');
            };
        } catch (e) { /* decoration only */ }
    }
    function addToCart(fd, btn) {
        if (btn) btn.disabled = true;
        return SB.fetch(cartUrl, { method: 'POST', body: fd, headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, d: d }; }); })
            .then(function (res) {
                toast(res.d.message || res.d.error);
                if (res.ok) { flyToCart(btn); setTimeout(function () { setCartCount(res.d.count); }, btn ? 700 : 0); }
                if (res.ok && res.d.product_id) markInCart(res.d.product_id, res.d.in_cart || 1);
                if (res.ok && res.d.track) trackAddToCart(res.d.track);
            })
            .catch(function () { toast(isBn ? 'নেটওয়ার্ক সমস্যা, আবার চেষ্টা করুন' : 'Network problem, please try again'); })
            .then(function () { if (btn) btn.disabled = false; });
    }
    // "Add to cart" on product cards
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-add-cart]');
        if (!btn || !cartUrl) return;
        e.preventDefault();
        var fd = new FormData();
        fd.append('product_id', btn.dataset.addCart);
        fd.append('qty', '1');
        addToCart(fd, btn);
    });
    // Product page form: AJAX for "Add to cart", normal submit for "Buy now"
    document.querySelectorAll('[data-add-form]').forEach(function (f) {
        f.addEventListener('submit', function (e) {
            var submitter = e.submitter || document.activeElement;
            if (submitter && submitter.name === 'buy_now') return; // full page: goes to checkout
            e.preventDefault();
            addToCart(new FormData(f), submitter && submitter.tagName === 'BUTTON' ? submitter : null);
        });
    });
    // Cart page: quantity change saves the line
    document.querySelectorAll('[data-cart-qty]').forEach(function (f) {
        var t = null;
        f.addEventListener('change', function () {
            clearTimeout(t);
            t = setTimeout(function () { f.submit(); }, 450);
        });
    });

    /* ---------------- Checkout ---------------- */
    var co = document.getElementById('checkoutForm');
    if (co) {
        var newBox = co.querySelector('[data-new-address]');
        var quoteUrl = co.dataset.quoteUrl;
        var qTimer = null;
        function checked(name) { var r = co.querySelector('input[name="' + name + '"]:checked'); return r ? r.value : ''; }
        function quote() {
            clearTimeout(qTimer);
            qTimer = setTimeout(function () {
                var addr = checked('address_id') || 'new';
                var params = new URLSearchParams({ payment_method: checked('payment_method'), delivery_option: checked('delivery_option') || 'standard' });
                if (addr === 'new') params.set('district_id', (co.querySelector('[name="district_id"]') || {}).value || '');
                else params.set('address_id', addr);
                fetch(quoteUrl + '?' + params.toString(), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
                    .then(function (r) { return r.ok ? r.json() : null; })
                    .then(function (d) {
                        if (!d) return;
                        ['subtotal', 'shipping', 'grand_total', 'eta'].forEach(function (k) {
                            var el = co.querySelector('[data-sum="' + k + '"]'); if (el) el.textContent = d[k] || '';
                        });
                        var hint = co.querySelector('[data-sum="free_hint"]'); if (hint) hint.textContent = d.free_hint || '';
                        var codRow = co.querySelector('[data-row="cod"]');
                        if (codRow) { codRow.hidden = !d.cod_charge; codRow.querySelector('[data-sum="cod_charge"]').textContent = d.cod_charge || ''; }
                        var disRow = co.querySelector('[data-row="discount"]');
                        if (disRow) { disRow.hidden = !d.discount; disRow.querySelector('[data-sum="discount"]').textContent = d.discount || ''; }
                        co.querySelectorAll('[data-pay-amount]').forEach(function (el) { el.textContent = d.grand_total; });
                        // per-seller shipments + which delivery options are possible here
                        var list = co.querySelector('[data-ship-groups]');
                        if (list) {
                            list.textContent = '';
                            (d.groups || []).forEach(function (g) {
                                var li = document.createElement('li');
                                var a = document.createElement('span'); a.textContent = g.seller + ' ';
                                var z = document.createElement('small'); z.className = 'text-muted'; z.textContent = g.zone; a.appendChild(z);
                                var b = document.createElement('span'); b.textContent = g.fee;
                                li.appendChild(a); li.appendChild(b); list.appendChild(li);
                            });
                            list.hidden = !(d.ok && d.groups && d.groups.length > 1);
                        }
                        var hint = co.querySelector('[data-sum="free_hint"]');
                        if (hint) hint.textContent = (d.groups || []).map(function (g) { return g.hint; }).filter(Boolean).join(' · ');
                        Object.keys(d.available || {}).forEach(function (op) {
                            var lab = co.querySelector('[data-option="' + op + '"]');
                            if (!lab) return;
                            var inp = lab.querySelector('input');
                            lab.classList.toggle('is-off', !d.available[op]);
                            inp.disabled = !d.available[op] && !inp.checked;
                        });
                    })
                    .catch(function () {});
            }, 200);
        }
        function syncAddress() {
            var addr = checked('address_id');
            if (newBox && addr) newBox.hidden = addr !== 'new';
            var pickup = checked('delivery_option') === 'pickup';
            var sec = co.querySelector('[data-address-section]'); if (sec) sec.hidden = pickup;
            var pn = co.querySelector('[data-pickup-note]'); if (pn) pn.hidden = !pickup;
        }
        function syncPayment() {
            var m = checked('payment_method');
            co.querySelectorAll('[data-manual]').forEach(function (box) {
                var on = box.dataset.manual === m;
                box.hidden = !on;
                box.querySelectorAll('input').forEach(function (i) { i.disabled = !on; });
            });
        }
        var rxSel = co.querySelector('#rxExisting'), rxUp = co.querySelector('[data-rx-upload]');
        function syncRx() { if (rxSel && rxUp) rxUp.hidden = rxSel.value !== ''; }
        co.addEventListener('change', function (e) {
            var n = e.target.name;
            if (n === 'address_id' || n === 'delivery_option') { syncAddress(); quote(); }
            else if (n === 'payment_method') { syncPayment(); quote(); }
            else if (n === 'district_id') { quote(); }
            else if (e.target === rxSel) { syncRx(); }
        });
        syncAddress(); syncPayment(); syncRx();
        var trx = co.querySelectorAll('input[name="trx_id"]');
        trx.forEach(function (i) { i.addEventListener('input', function () { i.value = i.value.toUpperCase().replace(/\s+/g, ''); }); });
    }

    /* ---------------- Misc ---------------- */
    // Auto-submit selects (sort)
    document.querySelectorAll('select[data-autosubmit]').forEach(function (s) {
        s.addEventListener('change', function () { s.form.submit(); });
    });
    // Show / hide password
    document.querySelectorAll('[data-toggle-password]').forEach(function (b) {
        b.addEventListener('click', function () {
            var f = document.querySelector(b.dataset.togglePassword);
            if (!f) return;
            var show = f.type === 'password';
            f.type = show ? 'text' : 'password';
            b.querySelector('i').className = 'bi ' + (show ? 'bi-eye-slash' : 'bi-eye');
        });
    });
})();

/* ---------------- Drawer menu (phones): Menu / Categories tabs, sub-category accordion ---------------- */
(function () {
    'use strict';
    var dw = document.getElementById('sbCatMenu');
    if (!dw || !dw.classList.contains('sb-drawer')) return;
    var tabs = dw.querySelectorAll('[data-dw-tab]');

    function show(name, focus) {
        tabs.forEach(function (t) {
            var on = t.dataset.dwTab === name;
            t.classList.toggle('on', on);
            t.setAttribute('aria-selected', on ? 'true' : 'false');
            t.tabIndex = on ? 0 : -1;
            document.getElementById(t.getAttribute('aria-controls')).hidden = !on;
            if (on && focus) t.focus();
        });
        dw.querySelector('.sb-dw-body').scrollTop = 0;
    }
    tabs.forEach(function (t, i) {
        t.addEventListener('click', function () { show(t.dataset.dwTab); });
        t.addEventListener('keydown', function (e) { // arrow keys move between the two tabs
            if (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight') return;
            e.preventDefault();
            show(tabs[(i + 1) % tabs.length].dataset.dwTab, true);
        });
    });
    // ☰ opens "Menu", the bottom bar's "Categories" opens "Categories"
    dw.addEventListener('show.bs.offcanvas', function (e) {
        var t = e.relatedTarget && e.relatedTarget.closest('[data-sb-tab]');
        show(t ? t.dataset.sbTab : 'menu');
        document.querySelectorAll('[data-sb-tab]').forEach(function (b) { b.setAttribute('aria-expanded', b === t ? 'true' : 'false'); });
    });
    dw.addEventListener('hidden.bs.offcanvas', function () {
        document.querySelectorAll('[data-sb-tab]').forEach(function (b) { b.setAttribute('aria-expanded', 'false'); });
    });
    // sub-categories open / close (one open at a time)
    dw.addEventListener('click', function (e) {
        var b = e.target.closest('[data-dw-cat]');
        if (!b) return;
        var open = b.getAttribute('aria-expanded') !== 'true';
        dw.querySelectorAll('[data-dw-cat][aria-expanded="true"]').forEach(function (o) {
            if (o === b) return;
            o.setAttribute('aria-expanded', 'false');
            document.getElementById(o.getAttribute('aria-controls')).hidden = true;
            o.closest('.sb-dw-cat').classList.remove('open');
        });
        b.setAttribute('aria-expanded', open ? 'true' : 'false');
        document.getElementById(b.getAttribute('aria-controls')).hidden = !open;
        b.closest('.sb-dw-cat').classList.toggle('open', open);
    });
    // a link inside the drawer closes it (so "back" never returns to an open drawer)
    dw.addEventListener('click', function (e) {
        var a = e.target.closest('a[href]');
        if (a && a.getAttribute('href').charAt(0) !== '#' && window.bootstrap) {
            var oc = bootstrap.Offcanvas.getInstance(dw);
            if (oc) oc.hide();
        }
    });
    // switched to a big screen while open → close it
    var mq = window.matchMedia('(min-width: 992px)');
    var onMq = function () { if (mq.matches && window.bootstrap) { var oc = bootstrap.Offcanvas.getInstance(dw); if (oc) oc.hide(); } };
    if (mq.addEventListener) mq.addEventListener('change', onMq);
})();

/* ---------------- Live page editing (admins, edit mode): drag sections, hide / show, copy, delete ---------------- */
(function () {
    var bar = document.getElementById('pbxBar');
    if (!bar) return;
    var base = bar.dataset.pbxBase, csrf = bar.dataset.pbxCsrf;
    document.body.classList.add('pbx-on');
    var toast = function (msg, ok) {
        var t = document.createElement('div');
        t.className = 'pbx-toast ' + (ok ? 'ok' : 'err');
        t.setAttribute('role', 'status');
        t.textContent = msg;
        document.body.appendChild(t);
        setTimeout(function () { t.classList.add('out'); }, 1500);
        setTimeout(function () { t.remove(); }, 2100);
    };
    var post = function (url, data) {
        var fd = new FormData();
        fd.append('_csrf', csrf);
        Object.keys(data || {}).forEach(function (k) { [].concat(data[k]).forEach(function (v) { fd.append(k, v); }); });
        return fetch(url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf } });
    };

    // toolbar buttons
    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-pbx-act]');
        if (!b) return;
        e.preventDefault();
        var item = b.closest('[data-pbx-id]'), id = item.dataset.pbxId, act = b.dataset.pbxAct;
        var go = function () {
            item.classList.add('pbx-busy');
            post(base + '/' + id + '/' + act, {}).then(function (r) {
                if (!r.ok) throw new Error(r.status);
                location.reload();
            }).catch(function () { item.classList.remove('pbx-busy'); toast(bar.dataset.pbxFailed, false); });
        };
        if (act !== 'delete') { go(); return; }
        (window.SBDialog ? SBDialog.confirm(bar.dataset.pbxConfirm, { danger: true, icon: 'bi-trash3' }) : Promise.resolve(window.confirm(bar.dataset.pbxConfirm)))
            .then(function (ok) { if (ok) go(); });
    });

    // drag and drop inside a zone (page + position); the grip starts the drag
    var dragged = null, zone = null, before = '';
    var ids = function (z) { return Array.prototype.map.call(z.querySelectorAll(':scope > [data-pbx-id]'), function (x) { return x.dataset.pbxId; }); };
    document.addEventListener('mousedown', function (e) {
        var grip = e.target.closest('.pbx-grip');
        var item = grip && grip.closest('[data-pbx-id]');
        if (item) item.setAttribute('draggable', 'true');
    });
    document.addEventListener('dragstart', function (e) {
        var item = e.target.closest && e.target.closest('[data-pbx-id][draggable="true"]');
        if (!item) return;
        dragged = item;
        zone = item.parentElement;
        before = ids(zone).join(',');
        item.classList.add('pbx-dragging');
        zone.classList.add('pbx-zone-active');
        e.dataTransfer.effectAllowed = 'move';
        try { e.dataTransfer.setData('text/plain', item.dataset.pbxId); } catch (x) { /* old browsers */ }
    });
    document.addEventListener('dragover', function (e) {
        if (!dragged) return;
        var over = e.target.closest && e.target.closest('[data-pbx-id]');
        if (!over || over === dragged || over.parentElement !== zone) return; // only inside its own zone
        e.preventDefault();
        var r = over.getBoundingClientRect();
        zone.insertBefore(dragged, (e.clientY - r.top) > r.height / 2 ? over.nextSibling : over);
    });
    document.addEventListener('drop', function (e) { if (dragged) e.preventDefault(); });
    document.addEventListener('dragend', function () {
        if (!dragged) return;
        dragged.classList.remove('pbx-dragging');
        dragged.setAttribute('draggable', 'false');
        zone.classList.remove('pbx-zone-active');
        var now = ids(zone), z = zone;
        dragged = null;
        if (now.join(',') === before) return;
        post(base + '/reorder', { 'ids[]': now })
            .then(function (r) { return r.json().then(function (d) { return [r.ok, d]; }); })
            .then(function (res) { toast(res[1].message || bar.dataset.pbxSaved, res[0]); if (!res[0]) location.reload(); })
            .catch(function () { toast(bar.dataset.pbxFailed, false); setTimeout(function () { location.reload(); }, 900); });
        z.classList.add('pbx-saved');
        setTimeout(function () { z.classList.remove('pbx-saved'); }, 800);
    });

    // back from an edit: scroll to the section that was edited
    if (location.hash.indexOf('#pbx-') === 0) {
        var el = document.querySelector('[data-pbx-id="' + location.hash.slice(5) + '"]');
        if (el) { el.scrollIntoView({ block: 'center' }); el.classList.add('pbx-flash'); }
    }
})();

/* Page builder carousels ([data-pbc]): image slider, text slider, 3D card slider, promo slider.
   data-pbc = slide (N per view) | fade | cover (3D coverflow); data-interval ms (0 = no autoplay);
   data-per / data-per-m = cards per view on desktop / phone; data-arrows / data-dots = 1 to show them. */
(function () {
    'use strict';
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var bn = document.documentElement.lang === 'bn';
    var init = function (box) {
        if (box.dataset.pbcOn) { return; }
        box.dataset.pbcOn = '1';
        var mode = box.getAttribute('data-pbc') || 'slide';
        var track = box.querySelector('.pbc-track');
        var items = Array.prototype.slice.call(track.children);
        var n = items.length;
        var every = parseInt(box.getAttribute('data-interval') || '0', 10) || 0;
        var cur = Math.min(n - 1, parseInt(box.getAttribute('data-start') || '0', 10) || 0);
        var timer = null, dotsBox = null;
        var per = function () {
            if (mode !== 'slide') { return 1; }
            var p = parseInt(box.getAttribute(window.innerWidth < 768 ? 'data-per-m' : 'data-per') || '1', 10) || 1;
            return Math.max(1, Math.min(p, n));
        };
        var last = function () { return mode === 'slide' ? n - per() : n - 1; };

        var layout = function () {
            if (mode === 'slide') {
                var x = items[cur] ? items[cur].offsetLeft : 0;
                track.style.transform = 'translate3d(' + (-x) + 'px,0,0)';
                items.forEach(function (it, i) {
                    var vis = i >= cur && i < cur + per();
                    it.classList.toggle('is-active', i === cur);
                    it.setAttribute('aria-hidden', vis ? 'false' : 'true');
                    it.querySelectorAll('a, button').forEach(function (a) { a.tabIndex = vis ? 0 : -1; });
                });
            } else if (mode === 'fade') {
                items.forEach(function (it, i) { it.classList.toggle('is-active', i === cur); it.setAttribute('aria-hidden', i === cur ? 'false' : 'true'); });
            } else if (mode === 'cube' || mode === 'flip') { // banner 3D: faces of a turning cube / cards flipping over
                box.style.setProperty('--cw', box.clientWidth + 'px');
                items.forEach(function (it, i) {
                    var d = i - cur;
                    if (d > n / 2) { d -= n; } else if (d < -n / 2) { d += n; }
                    if (n === 2 && d !== 0) { d = -dir; }
                    var a = Math.abs(d), s = d < 0 ? -1 : 1;
                    it.style.transform = a === 0 ? 'rotateY(0deg)' : 'rotateY(' + (s * (mode === 'cube' ? 90 : 180)) + 'deg)';
                    it.style.opacity = a > 1 ? '0' : '1';
                    it.style.visibility = a > 1 ? 'hidden' : '';
                    it.style.zIndex = a === 0 ? '2' : '1';
                    it.classList.toggle('is-active', a === 0);
                    it.setAttribute('aria-hidden', a === 0 ? 'false' : 'true');
                    it.querySelectorAll('a, button').forEach(function (b) { b.tabIndex = a === 0 ? 0 : -1; });
                });
            } else { // cover: cards fan out to both sides in 3D
                var narrow = box.clientWidth < 576;
                items.forEach(function (it, i) {
                    var d = i - cur;
                    if (d > n / 2) { d -= n; } else if (d < -n / 2) { d += n; }
                    var a = Math.abs(d), s = d < 0 ? -1 : 1;
                    var shift = narrow ? 58 : 62;
                    it.style.transform = a === 0 ? 'translate(-50%, 0) translateZ(0) rotateY(0) scale(1)'
                        : 'translate(-50%, 0) translateX(' + (s * (shift + (a - 1) * (narrow ? 30 : 38))) + '%) translateZ(' + (-a * 120) + 'px) rotateY(' + (-s * 38) + 'deg) scale(' + Math.max(.6, 1 - a * .1) + ')';
                    it.style.zIndex = String(50 - a);
                    it.style.opacity = a > (narrow ? 1 : 2) ? '0' : String(1 - a * .18);
                    it.style.pointerEvents = a > (narrow ? 1 : 2) ? 'none' : '';
                    it.classList.toggle('is-active', a === 0);
                    it.setAttribute('aria-hidden', a === 0 ? 'false' : 'true');
                });
            }
            items.forEach(function (it) {
                var on = it.classList.contains('is-active');
                it.querySelectorAll('[data-pbv]').forEach(function (v) {
                    if (v.tagName === 'VIDEO') {
                        if (on) { v.preload = 'auto'; var p = v.play(); if (p && p.catch) { p.catch(function () {}); } } else { v.pause(); }
                    } else if (on && !reduce) {
                        if (v.getAttribute('src') !== v.getAttribute('data-src')) { v.setAttribute('src', v.getAttribute('data-src')); }
                    } else if (v.hasAttribute('src')) {
                        v.removeAttribute('src'); v.src = 'about:blank';
                    }
                });
            });
            if (dotsBox) {
                Array.prototype.forEach.call(dotsBox.children, function (d, i) {
                    d.classList.toggle('on', i === cur);
                    d.setAttribute('aria-selected', i === cur ? 'true' : 'false');
                });
            }
        };
        var dir = 1;
        var go = function (i) {
            var max = last();
            dir = i < cur ? -1 : 1;
            if (mode === 'cover' || mode === 'cube' || mode === 'flip') { cur = (i + n) % n; }
            else { cur = i > max ? 0 : (i < 0 ? max : i); }
            layout();
        };
        var stop = function () { if (timer) { clearInterval(timer); } timer = null; };
        var start = function () {
            stop();
            if (!reduce && every > 0 && n > 1) {
                timer = setInterval(function () { if (!box.isConnected) { stop(); return; } go(cur + 1); }, every);
            }
        };

        if (n > 1) {
            if (box.getAttribute('data-arrows') === '1') {
                [-1, 1].forEach(function (dir) {
                    var b = document.createElement('button');
                    b.type = 'button';
                    b.className = 'pbc-arrow ' + (dir < 0 ? 'pbc-prev' : 'pbc-next');
                    b.setAttribute('aria-label', dir < 0 ? (bn ? 'আগেরটি' : 'Previous') : (bn ? 'পরেরটি' : 'Next'));
                    b.innerHTML = '<i class="bi bi-chevron-' + (dir < 0 ? 'left' : 'right') + '"></i>';
                    b.addEventListener('click', function () { go(cur + dir); start(); });
                    box.appendChild(b);
                });
            }
            if (box.getAttribute('data-dots') === '1') {
                dotsBox = document.createElement('div');
                dotsBox.className = 'pbc-dots';
                dotsBox.setAttribute('role', 'tablist');
                box.appendChild(dotsBox);
                var buildDots = function () {
                    var count = last() + 1;
                    if (dotsBox.children.length === count) { return; }
                    dotsBox.innerHTML = '';
                    for (var i = 0; i < count; i++) {
                        (function (k) {
                            var d = document.createElement('button');
                            d.type = 'button';
                            d.className = 'pbc-dot';
                            d.setAttribute('role', 'tab');
                            d.setAttribute('aria-label', (bn ? 'স্লাইড ' : 'Slide ') + (k + 1));
                            d.addEventListener('click', function () { go(k); start(); });
                            dotsBox.appendChild(d);
                        })(i);
                    }
                    dotsBox.hidden = count < 2;
                };
                buildDots();
                window.addEventListener('resize', buildDots);
            }
            // 3D: clicking a side card brings it to the front (the front card follows its link)
            if (mode === 'cover') {
                items.forEach(function (it, i) {
                    it.addEventListener('click', function (e) {
                        if (i !== cur) { e.preventDefault(); go(i); start(); }
                    });
                });
            }
            box.addEventListener('mouseenter', stop);
            box.addEventListener('mouseleave', start);
            box.addEventListener('focusin', stop);
            box.addEventListener('focusout', start);
            box.setAttribute('tabindex', box.getAttribute('tabindex') || '0');
            box.addEventListener('keydown', function (e) {
                if (e.target !== box) { return; }
                if (e.key === 'ArrowLeft') { e.preventDefault(); go(cur - 1); }
                if (e.key === 'ArrowRight') { e.preventDefault(); go(cur + 1); }
            });
            var x0 = null, y0 = null;
            box.addEventListener('touchstart', function (e) { x0 = e.touches[0].clientX; y0 = e.touches[0].clientY; stop(); }, { passive: true });
            box.addEventListener('touchend', function (e) {
                if (x0 === null) { return; }
                var dx = e.changedTouches[0].clientX - x0, dy = e.changedTouches[0].clientY - y0;
                if (Math.abs(dx) > 40 && Math.abs(dx) > Math.abs(dy)) { go(cur + (dx < 0 ? 1 : -1)); }
                x0 = null;
                start();
            });
            document.addEventListener('visibilitychange', function () { if (document.hidden) { stop(); } else { start(); } });
        }
        var rt = null;
        window.addEventListener('resize', function () { clearTimeout(rt); rt = setTimeout(function () { if (cur > last()) { cur = last(); } layout(); }, 120); });
        box.classList.add('is-ready');
        layout();
        start();
    };
    var scan = function (root) { (root || document).querySelectorAll('[data-pbc]').forEach(init); };
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', function () { scan(); }); } else { scan(); }
    document.addEventListener('sb:content', function (e) { if (e.detail && e.detail.querySelectorAll) { scan(e.detail); } });
    window.addEventListener('load', function () { scan(); window.dispatchEvent(new Event('resize')); }); // pictures loaded: widths are final now

    // promo coupon codes: tap to copy
    document.addEventListener('click', function (e) {
        var b = e.target.closest && e.target.closest('[data-pb-copy]');
        if (!b) { return; }
        e.preventDefault();
        var code = b.getAttribute('data-pb-copy'), span = b.querySelector('span');
        var done = function () {
            if (!span) { return; }
            var old = span.textContent;
            span.textContent = b.getAttribute('data-copied') || 'Copied';
            b.classList.add('is-copied');
            setTimeout(function () { span.textContent = old; b.classList.remove('is-copied'); }, 1600);
        };
        if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(code).then(done, done); }
        else {
            var ta = document.createElement('textarea');
            ta.value = code; ta.style.position = 'fixed'; ta.style.opacity = '0';
            document.body.appendChild(ta); ta.select();
            try { document.execCommand('copy'); } catch (err) { /* ignore */ }
            ta.remove(); done();
        }
    });
})();
