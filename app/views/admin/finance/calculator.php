<?php
/**
 * Finance → Calculator. Everything is worked out instantly in the browser; nothing is sent or saved
 * (the history list stays in this browser only).
 *  - calculator: type or click; the answer shows while you type. 500 + 10% = 550, Bangla digits work too.
 *  - cash count: notes × count = total cash in hand
 *  - profit & margin, percentage / discount / VAT, investor profit share
 */
$bn = lang() === 'bn';
$notes = [1000, 500, 200, 100, 50, 20, 10, 5, 2, 1];
$in = static fn(string $id, string $label, string $ph = '0') => '<div class="col-6"><label class="form-label small mb-1" for="' . $id . '">' . e($label) . '</label>'
    . '<input class="form-control form-control-sm" id="' . $id . '" data-num inputmode="decimal" autocomplete="off" placeholder="' . e($ph) . '"></div>';
$out = static fn(string $key, string $label, string $cls = '') => '<div class="fcal-out ' . $cls . '"><span>' . e($label) . '</span><b data-out="' . $key . '">—</b></div>';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h4 mb-0"><i class="bi bi-calculator"></i> <?= e(__('fin_calculator')) ?></h1>
        <p class="text-muted small mb-0"><?= e(__('fcal_intro')) ?></p>
    </div>
</div>
<?= View::partial('admin/finance/_nav', ['active' => 'calculator']) ?>

<div class="row g-3 fcal" data-fcal data-bn="<?= $bn ? '1' : '0' ?>">
    <!-- Calculator -->
    <div class="col-lg-5">
        <div class="card border-0 shadow-sm fcal-calc">
            <div class="card-body">
                <div class="fcal-screen">
                    <input class="fcal-expr" data-calc-expr aria-label="<?= e(__('fcal_expression')) ?>" placeholder="<?= e(__('fcal_type_here')) ?>" autocomplete="off" inputmode="decimal" spellcheck="false">
                    <div class="fcal-result"><span data-calc-result>0</span>
                        <button type="button" class="btn btn-sm btn-link p-0 ms-2" data-calc-copy title="<?= e(__('fcal_copy')) ?>" aria-label="<?= e(__('fcal_copy')) ?>"><i class="bi bi-clipboard"></i></button>
                    </div>
                    <div class="fcal-words small text-muted" data-calc-hint>&nbsp;</div>
                </div>
                <div class="fcal-keys" data-calc-keys>
                    <button type="button" class="k fn" data-k="C">C</button>
                    <button type="button" class="k fn" data-k="back" aria-label="<?= e(__('fcal_backspace')) ?>"><i class="bi bi-backspace"></i></button>
                    <button type="button" class="k fn" data-k="%">%</button>
                    <button type="button" class="k op" data-k="/">÷</button>
                    <button type="button" class="k" data-k="7">7</button><button type="button" class="k" data-k="8">8</button><button type="button" class="k" data-k="9">9</button>
                    <button type="button" class="k op" data-k="*">×</button>
                    <button type="button" class="k" data-k="4">4</button><button type="button" class="k" data-k="5">5</button><button type="button" class="k" data-k="6">6</button>
                    <button type="button" class="k op" data-k="-">−</button>
                    <button type="button" class="k" data-k="1">1</button><button type="button" class="k" data-k="2">2</button><button type="button" class="k" data-k="3">3</button>
                    <button type="button" class="k op" data-k="+">+</button>
                    <button type="button" class="k fn" data-k="(">(</button><button type="button" class="k fn" data-k=")">)</button>
                    <button type="button" class="k" data-k="0">0</button><button type="button" class="k" data-k=".">.</button>
                    <button type="button" class="k" data-k="000">000</button>
                    <button type="button" class="k eq" data-k="=">=</button>
                </div>
                <div class="d-flex justify-content-between align-items-center mt-3 mb-1">
                    <span class="small fw-semibold text-muted"><i class="bi bi-clock-history"></i> <?= e(__('fcal_history')) ?></span>
                    <button type="button" class="btn btn-sm btn-link p-0 small" data-calc-clear-history><?= e(__('fcal_clear_history')) ?></button>
                </div>
                <ul class="fcal-history list-unstyled mb-0" data-calc-history></ul>
                <p class="form-text mb-0 mt-2"><i class="bi bi-keyboard"></i> <?= e(__('fcal_keys_help')) ?></p>
            </div>
        </div>
    </div>

    <!-- Quick tools -->
    <div class="col-lg-7">
        <div class="row g-3">
            <div class="col-md-6">
                <div class="card border-0 shadow-sm h-100" data-tool="cash">
                    <div class="card-header bg-white d-flex justify-content-between align-items-center">
                        <span class="fw-semibold"><i class="bi bi-cash-stack"></i> <?= e(__('fcal_cash_count')) ?></span>
                        <button type="button" class="btn btn-sm btn-link p-0" data-tool-reset><?= e(__('fcal_reset')) ?></button>
                    </div>
                    <div class="card-body">
                        <table class="table table-sm align-middle mb-2 fcal-notes">
                            <tbody>
                            <?php foreach ($notes as $n): ?>
                                <tr>
                                    <td class="text-nowrap fw-semibold">৳<?= e(num($n)) ?> ×</td>
                                    <td><input class="form-control form-control-sm" data-num data-note="<?= $n ?>" inputmode="numeric" placeholder="0" aria-label="৳<?= $n ?>"></td>
                                    <td class="text-end text-nowrap" data-note-total="<?= $n ?>">—</td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                        <?= $out('cash_total', __('fcal_total_cash'), 'big') ?>
                        <?= $out('cash_notes', __('fcal_note_count')) ?>
                    </div>
                </div>
            </div>
            <div class="col-md-6 d-flex flex-column gap-3">
                <div class="card border-0 shadow-sm" data-tool="profit">
                    <div class="card-header bg-white d-flex justify-content-between align-items-center">
                        <span class="fw-semibold"><i class="bi bi-graph-up-arrow"></i> <?= e(__('fcal_profit')) ?></span>
                        <button type="button" class="btn btn-sm btn-link p-0" data-tool-reset><?= e(__('fcal_reset')) ?></button>
                    </div>
                    <div class="card-body">
                        <div class="row g-2 mb-2">
                            <?= $in('fpCost', __('fcal_cost')) ?>
                            <?= $in('fpSell', __('fcal_sell')) ?>
                            <?= $in('fpQty', __('fcal_qty'), '1') ?>
                            <?= $in('fpExtra', __('fcal_extra_cost')) ?>
                        </div>
                        <?= $out('p_profit', __('fcal_profit_total'), 'big') ?>
                        <?= $out('p_unit', __('fcal_profit_unit')) ?>
                        <?= $out('p_margin', __('fcal_margin')) ?>
                        <?= $out('p_markup', __('fcal_markup')) ?>
                    </div>
                </div>
                <div class="card border-0 shadow-sm" data-tool="pct">
                    <div class="card-header bg-white d-flex justify-content-between align-items-center">
                        <span class="fw-semibold"><i class="bi bi-percent"></i> <?= e(__('fcal_percent')) ?></span>
                        <button type="button" class="btn btn-sm btn-link p-0" data-tool-reset><?= e(__('fcal_reset')) ?></button>
                    </div>
                    <div class="card-body">
                        <div class="row g-2 mb-2">
                            <?= $in('fcAmt', __('fcal_amount')) ?>
                            <?= $in('fcPct', __('fcal_percent_value'), '%') ?>
                        </div>
                        <?= $out('c_part', __('fcal_pct_of')) ?>
                        <?= $out('c_minus', __('fcal_after_discount')) ?>
                        <?= $out('c_plus', __('fcal_after_add')) ?>
                        <?= $out('c_incl', __('fcal_inside_amount')) ?>
                    </div>
                </div>
            </div>
            <div class="col-12">
                <div class="card border-0 shadow-sm" data-tool="share">
                    <div class="card-header bg-white d-flex justify-content-between align-items-center">
                        <span class="fw-semibold"><i class="bi bi-people"></i> <?= e(__('fcal_share')) ?></span>
                        <button type="button" class="btn btn-sm btn-link p-0" data-tool-reset><?= e(__('fcal_reset')) ?></button>
                    </div>
                    <div class="card-body">
                        <div class="row g-2 mb-2">
                            <div class="col-md-4"><div class="row g-2"><?= str_replace('col-6', 'col-12', $in('fsProfit', __('fcal_total_profit'))) ?></div></div>
                            <div class="col-md-4"><div class="row g-2"><?= str_replace('col-6', 'col-12', $in('fsMine', __('fcal_investor_capital'))) ?></div></div>
                            <div class="col-md-4"><div class="row g-2"><?= str_replace('col-6', 'col-12', $in('fsAll', __('fcal_total_capital'))) ?></div></div>
                        </div>
                        <div class="row g-2">
                            <div class="col-md-4"><?= $out('s_pct', __('fcal_share_pct')) ?></div>
                            <div class="col-md-4"><?= $out('s_amt', __('fcal_share_amount'), 'big') ?></div>
                            <div class="col-md-4"><?= $out('s_rest', __('fcal_share_rest')) ?></div>
                        </div>
                        <p class="form-text mb-0"><?= e(__('fcal_share_help')) ?></p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    var root = document.querySelector('[data-fcal]');
    if (!root) return;
    var BN = root.dataset.bn === '1';
    var BD = '০১২৩৪৫৬৭৮৯';
    var toAscii = function (s) { return String(s).replace(/[০-৯]/g, function (d) { return BD.indexOf(d); }); };
    var toLocal = function (s) { return BN ? String(s).replace(/[0-9]/g, function (d) { return BD[d]; }) : String(s); };
    var fmt = function (n, dec) { // 1,00,000.50 (lakh grouping), Bangla digits in Bangla
        if (!isFinite(n)) return '—';
        var s = new Intl.NumberFormat('en-IN', { maximumFractionDigits: dec === undefined ? 2 : dec }).format(Math.round(n * 1e8) / 1e8);
        return toLocal(s);
    };
    var money = function (n) { return isFinite(n) ? (n < 0 ? '−৳' : '৳') + fmt(Math.abs(n)) : '—'; };
    var num = function (el) { var v = parseFloat(toAscii(el.value).replace(/[,\s৳]/g, '')); return isNaN(v) ? null : v; };

    /* ---------- Calculator: small parser (no eval). "a + b%" = a + a×b/100, "a × b%" = a×b/100 ---------- */
    function evaluate(src) {
        var s = toAscii(src).replace(/[,\s৳]/g, '').replace(/[×xX]/g, '*').replace(/÷/g, '/').replace(/[−–]/g, '-');
        if (s === '') return null;
        if (/[^0-9.+\-*/()%]/.test(s)) throw new Error('bad');
        var i = 0;
        function peek() { return s[i]; }
        function expr() {
            var v = term().v;
            while (peek() === '+' || peek() === '-') {
                var op = s[i++], r = term();
                var rv = r.pct ? v * r.v : r.v; // 200 + 10% → 200 + 20
                v = op === '+' ? v + rv : v - rv;
            }
            return v;
        }
        function term() {
            var f = factor(), v = f.v, pct = f.pct;
            while (peek() === '*' || peek() === '/') {
                var op = s[i++], r = factor();
                v = op === '*' ? v * r.v : v / r.v;
                pct = false;
            }
            return { v: v, pct: pct };
        }
        function factor() {
            var v;
            if (peek() === '-') { i++; var f = factor(); return { v: -f.v, pct: f.pct }; }
            if (peek() === '+') { i++; return factor(); }
            if (peek() === '(') {
                i++; v = expr();
                if (peek() === ')') i++; // a missing ")" at the end is forgiven while typing
            } else {
                var m = /^\d+\.?\d*|^\.\d+/.exec(s.slice(i));
                if (!m) throw new Error('bad');
                i += m[0].length; v = parseFloat(m[0]);
            }
            if (peek() === '%') { i++; return { v: v / 100, pct: true }; }
            return { v: v, pct: false };
        }
        var out = expr();
        if (i < s.length) throw new Error('bad');
        return out;
    }

    var exprIn = root.querySelector('[data-calc-expr]');
    var resEl = root.querySelector('[data-calc-result]');
    var hintEl = root.querySelector('[data-calc-hint]');
    var histEl = root.querySelector('[data-calc-history]');
    var KEY = 'sb_fin_calc_history';
    var last = 0;
    var history = [];
    try { history = JSON.parse(localStorage.getItem(KEY) || '[]') || []; } catch (e) { history = []; }

    function show() {
        var v = null, ok = true;
        try { v = evaluate(exprIn.value.replace(/[+\-*/×÷−(]+$/, '')); } catch (e) { ok = false; }
        root.querySelector('.fcal-screen').classList.toggle('is-bad', !ok);
        if (!ok) { hintEl.textContent = <?= json_encode(__('fcal_check_expr')) ?>; return; }
        last = v === null ? 0 : v;
        resEl.textContent = v === null ? toLocal('0') : (isFinite(v) ? fmt(v, 6) : <?= json_encode(__('fcal_div_zero')) ?>);
        hintEl.innerHTML = '&nbsp;';
    }
    function drawHistory() {
        histEl.innerHTML = '';
        history.slice(0, 12).forEach(function (h) {
            var li = document.createElement('li');
            var b = document.createElement('button');
            b.type = 'button';
            b.className = 'fcal-h';
            b.title = <?= json_encode(__('fcal_use_again')) ?>;
            b.innerHTML = '<span></span><b></b>';
            b.firstChild.textContent = toLocal(h.e) + ' =';
            b.lastChild.textContent = fmt(h.r, 6);
            b.addEventListener('click', function () { exprIn.value = String(h.r); show(); exprIn.focus(); });
            li.appendChild(b);
            histEl.appendChild(li);
        });
        if (!history.length) histEl.innerHTML = '<li class="small text-muted">' + <?= json_encode(__('fcal_no_history')) ?> + '</li>';
    }
    function equals() {
        var e = exprIn.value.trim();
        var v;
        try { v = evaluate(e); } catch (err) { show(); return; }
        if (v === null || !isFinite(v)) return;
        if (/[+\-*/%()×÷−]/.test(e.replace(/^-/, ''))) {
            history.unshift({ e: e, r: v });
            history = history.slice(0, 30);
            try { localStorage.setItem(KEY, JSON.stringify(history)); } catch (err) { /* private mode */ }
            drawHistory();
        }
        exprIn.value = String(Math.round(v * 1e8) / 1e8);
        show();
    }
    function press(k) {
        var v = exprIn.value;
        if (k === 'C') v = '';
        else if (k === 'back') v = v.slice(0, -1);
        else if (k === '=') { equals(); return; }
        else if ('+-*/'.indexOf(k) > -1 && /[+\-*/]$/.test(v)) v = v.slice(0, -1) + k; // change the operator
        else v += k;
        exprIn.value = v;
        show();
    }
    root.querySelector('[data-calc-keys]').addEventListener('click', function (e) {
        var b = e.target.closest('[data-k]');
        if (!b) return;
        press(b.dataset.k);
        b.classList.add('is-hit'); setTimeout(function () { b.classList.remove('is-hit'); }, 120);
    });
    exprIn.addEventListener('input', show);
    exprIn.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' || e.key === '=') { e.preventDefault(); equals(); }
        if (e.key === 'Escape') { e.preventDefault(); press('C'); }
    });
    root.querySelector('[data-calc-copy]').addEventListener('click', function () {
        if (navigator.clipboard) navigator.clipboard.writeText(String(Math.round(last * 1e8) / 1e8));
    });
    root.querySelector('[data-calc-clear-history]').addEventListener('click', function () {
        history = [];
        try { localStorage.removeItem(KEY); } catch (err) { /* ignore */ }
        drawHistory();
    });
    drawHistory();
    show();

    /* ---------- Quick tools: every input re-works the answers at once ---------- */
    var outs = {};
    root.querySelectorAll('[data-out]').forEach(function (el) { outs[el.dataset.out] = el; });
    var set = function (k, txt, sign) {
        outs[k].textContent = txt;
        outs[k].classList.toggle('text-success', sign > 0);
        outs[k].classList.toggle('text-danger', sign < 0);
    };
    var g = function (id) { return num(document.getElementById(id)); };
    var pct = function (n) { return isFinite(n) ? fmt(n) + '%' : '—'; };

    function cash() {
        var total = 0, count = 0;
        root.querySelectorAll('[data-note]').forEach(function (inp) {
            var c = num(inp) || 0, n = +inp.dataset.note;
            total += c * n; count += c;
            root.querySelector('[data-note-total="' + n + '"]').textContent = c ? money(c * n) : '—';
        });
        set('cash_total', money(total), 0);
        set('cash_notes', fmt(count, 0), 0);
    }
    function profit() {
        var cost = g('fpCost'), sell = g('fpSell'), qty = g('fpQty'), extra = g('fpExtra') || 0;
        if (cost === null || sell === null) { ['p_profit', 'p_unit', 'p_margin', 'p_markup'].forEach(function (k) { set(k, '—', 0); }); return; }
        qty = qty === null ? 1 : qty;
        var unit = sell - cost, total = unit * qty - extra;
        set('p_profit', money(total), total);
        set('p_unit', money(unit), unit);
        set('p_margin', sell ? pct(total / (sell * qty) * 100) : '—', total);
        set('p_markup', cost ? pct(unit / cost * 100) : '—', unit);
    }
    function percent() {
        var a = g('fcAmt'), p = g('fcPct');
        if (a === null || p === null) { ['c_part', 'c_minus', 'c_plus', 'c_incl'].forEach(function (k) { set(k, '—', 0); }); return; }
        set('c_part', money(a * p / 100), 0);
        set('c_minus', money(a - a * p / 100), 0);
        set('c_plus', money(a + a * p / 100), 0);
        set('c_incl', money(a - a / (1 + p / 100)), 0); // VAT already inside the amount
    }
    function share() {
        var pr = g('fsProfit'), mine = g('fsMine'), all = g('fsAll');
        if (pr === null || mine === null || !all) { ['s_pct', 's_amt', 's_rest'].forEach(function (k) { set(k, '—', 0); }); return; }
        var sp = mine / all;
        set('s_pct', pct(sp * 100), 0);
        set('s_amt', money(pr * sp), pr);
        set('s_rest', money(pr - pr * sp), 0);
    }
    var tools = { cash: cash, profit: profit, pct: percent, share: share };
    Object.keys(tools).forEach(function (k) {
        var card = root.querySelector('[data-tool="' + k + '"]');
        card.addEventListener('input', tools[k]);
        card.querySelector('[data-tool-reset]').addEventListener('click', function () {
            card.querySelectorAll('input').forEach(function (i) { i.value = ''; });
            tools[k]();
        });
        tools[k]();
    });
})();
</script>
