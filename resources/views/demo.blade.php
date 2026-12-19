<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Ledgerly - invoicing and billing API</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Instrument+Serif&family=Inter+Tight:wght@400;500;600&display=swap" rel="stylesheet">
<style>
    :root { --cream: #f1eee8; --ink: #0b0b0b; --teal: #0e4f4a; --coral: #ff6f5e; --line: #dcd6cb; --muted: #66625b; --card: #fbfaf7; }
    * { box-sizing: border-box; }
    body { margin: 0; background: var(--cream); color: var(--ink); font: 15px/1.5 "Inter Tight", system-ui, sans-serif; }
    h1, h2, h3 { font-family: "Instrument Serif", Georgia, serif; font-weight: 400; margin: 0; }
    a { color: var(--teal); }
    .wrap { max-width: 1240px; margin: 0 auto; padding: 32px 28px 64px; }
    header { display: flex; justify-content: space-between; align-items: flex-end; gap: 24px; border-bottom: 1px solid var(--line); padding-bottom: 20px; }
    header h1 { font-size: 44px; line-height: 1; }
    header h1 span { color: var(--coral); }
    .tagline { color: var(--muted); margin-top: 6px; }
    .who { text-align: right; font-size: 13px; color: var(--muted); }
    .who strong { color: var(--ink); font-weight: 500; }
    .who a { margin-left: 12px; }
    .cards { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 16px; margin: 28px 0; }
    .card { background: var(--card); border: 1px solid var(--line); border-radius: 10px; padding: 18px 20px; }
    .card .k { font-size: 12px; text-transform: uppercase; letter-spacing: .08em; color: var(--muted); }
    .card .v { font-family: "Instrument Serif", serif; font-size: 36px; line-height: 1.15; margin-top: 4px; }
    .card .s { font-size: 13px; color: var(--muted); }
    .card.alert .v { color: var(--coral); }
    .row { display: grid; grid-template-columns: minmax(0, 1.3fr) minmax(0, 1fr); gap: 16px; }
    .panel { background: var(--card); border: 1px solid var(--line); border-radius: 10px; padding: 20px; }
    .panel h2 { font-size: 26px; margin-bottom: 12px; }
    .aged-bar { display: flex; height: 26px; border-radius: 6px; overflow: hidden; background: #e7e2d9; }
    .aged-bar div { height: 100%; transition: width .4s; }
    .legend { display: grid; grid-template-columns: repeat(5, 1fr); gap: 8px; margin-top: 12px; font-size: 13px; }
    .legend i { display: inline-block; width: 10px; height: 10px; border-radius: 2px; margin-right: 6px; }
    .legend b { display: block; font-weight: 500; font-size: 14px; }
    .rev { display: flex; align-items: flex-end; gap: 6px; height: 120px; margin-top: 8px; }
    .rev div { flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: flex-end; height: 100%; font-size: 11px; color: var(--muted); }
    .rev span.bar { display: block; width: 100%; background: var(--teal); border-radius: 3px 3px 0 0; min-height: 2px; }
    .main { display: grid; grid-template-columns: minmax(0, 1.1fr) minmax(0, 1fr); gap: 16px; margin-top: 16px; align-items: start; }
    .filters { display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 10px; }
    .filters button { font: inherit; font-size: 13px; border: 1px solid var(--line); background: transparent; border-radius: 999px; padding: 3px 12px; cursor: pointer; }
    .filters button.on { background: var(--ink); color: var(--cream); border-color: var(--ink); }
    table { width: 100%; border-collapse: collapse; font-size: 14px; }
    th { text-align: left; font-weight: 500; font-size: 12px; text-transform: uppercase; letter-spacing: .06em; color: var(--muted); border-bottom: 1px solid var(--line); padding: 6px 6px; }
    td { padding: 8px 6px; border-bottom: 1px solid #ebe6dd; }
    td.nw { white-space: nowrap; }
    .timeline code { word-break: break-all; }
    tr.inv { cursor: pointer; }
    tr.inv:hover td, tr.inv.sel td { background: #f3efe7; }
    .num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
    .pill { display: inline-block; font-size: 12px; padding: 1px 10px; border-radius: 999px; white-space: nowrap; border: 1px solid transparent; }
    .pill.draft { background: #e4dfd5; color: var(--muted); }
    .pill.sent { border-color: var(--teal); color: var(--teal); }
    .pill.partially_paid { background: #d5e5e2; color: var(--teal); }
    .pill.paid { background: var(--teal); color: var(--cream); }
    .pill.void { background: #e4dfd5; color: var(--muted); text-decoration: line-through; }
    .pill.overdue { background: var(--coral); color: var(--ink); }
    .detail h3 { font-size: 30px; }
    .detail .meta { display: flex; gap: 24px; color: var(--muted); font-size: 13px; margin: 4px 0 14px; flex-wrap: wrap; }
    .totals { width: 60%; margin-left: 40%; margin-top: 10px; }
    .totals td { border: 0; padding: 3px 6px; }
    .totals tr.grand td { border-top: 1px solid var(--ink); font-weight: 600; }
    .btn { display: inline-block; background: var(--teal); color: var(--cream); text-decoration: none; padding: 7px 16px; border-radius: 6px; font-size: 14px; }
    .btn:hover { background: #0b3f3b; }
    .sub { font-family: "Instrument Serif", serif; font-size: 21px; margin: 20px 0 6px; }
    .timeline { list-style: none; margin: 0; padding: 0 0 0 14px; border-left: 2px solid var(--line); }
    .timeline li { position: relative; padding: 0 0 12px 12px; font-size: 13px; }
    .timeline li::before { content: ""; position: absolute; left: -21px; top: 5px; width: 10px; height: 10px; border-radius: 50%; background: var(--teal); border: 2px solid var(--card); }
    .timeline li.status_changed::before { background: var(--coral); }
    .timeline .when { color: var(--muted); font-size: 12px; }
    .timeline code { font-size: 12px; background: #eee9df; padding: 0 4px; border-radius: 3px; }
    .empty { color: var(--muted); padding: 24px 0; text-align: center; }
    footer { margin-top: 40px; color: var(--muted); font-size: 13px; display: flex; justify-content: space-between; }
    @media (max-width: 980px) { .cards { grid-template-columns: repeat(2, minmax(0, 1fr)); } .row, .main { grid-template-columns: minmax(0, 1fr); } }
</style>
</head>
<body>
<div class="wrap">
    <header>
        <div>
            <h1>Ledgerly<span>.</span></h1>
            <div class="tagline">An invoicing and billing API with exact money maths, PDF invoices, roles and a full audit trail.</div>
        </div>
        <div class="who">
            @if ($user)
                Signed in as <strong>{{ $user->name }}</strong> ({{ $user->role->value }}, read-only) &middot; <strong>{{ $user->organisation->name }}</strong>
            @else
                Not signed in
            @endif
            <a href="/docs/api">API docs</a>
        </div>
    </header>

    @if (! $user)
        <div class="panel" style="margin-top: 28px">
            <h2>No demo data yet</h2>
            <p>Run <code>php artisan migrate:fresh --seed</code> and make sure <code>LEDGERLY_DEMO=true</code> in <code>.env</code>, then reload.</p>
        </div>
    @else
        <section class="cards">
            <div class="card"><div class="k">Outstanding</div><div class="v" id="c-out">-</div><div class="s" id="c-out-s">&nbsp;</div></div>
            <div class="card alert"><div class="k">Overdue</div><div class="v" id="c-over">-</div><div class="s" id="c-over-s">&nbsp;</div></div>
            <div class="card"><div class="k">Paid this month</div><div class="v" id="c-paid">-</div><div class="s" id="c-paid-s">&nbsp;</div></div>
            <div class="card"><div class="k">Drafts</div><div class="v" id="c-draft">-</div><div class="s">not yet numbered</div></div>
        </section>

        <section class="row">
            <div class="panel">
                <h2>Aged receivables</h2>
                <div class="aged-bar" id="aged-bar"></div>
                <div class="legend" id="aged-legend"></div>
            </div>
            <div class="panel">
                <h2>Cash received by month</h2>
                <div class="rev" id="rev"></div>
            </div>
        </section>

        <section class="main">
            <div class="panel">
                <h2>Invoices</h2>
                <div class="filters" id="filters"></div>
                <table>
                    <thead><tr><th>Number</th><th>Customer</th><th>Due</th><th class="num">Total</th><th class="num">Balance</th><th>Status</th></tr></thead>
                    <tbody id="list"><tr><td colspan="6" class="empty">Loading...</td></tr></tbody>
                </table>
            </div>
            <div class="panel detail" id="detail"><div class="empty">Select an invoice to see its lines, payments and history.</div></div>
        </section>
    @endif

    <footer>
        <span>Data is live from the API: <code>/api/reports/*</code>, <code>/api/invoices</code>, <code>/api/invoices/{id}/audit</code>.</span>
        <span>Hamza Shafqat &middot; <a href="https://hamza-shafqat.pages.dev">hamza-shafqat.pages.dev</a></span>
    </footer>
</div>

@if ($user)
<script>
(() => {
    const currency = @json($user->organisation->default_currency);
    const $ = (id) => document.getElementById(id);
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const api = (path) => fetch('/api' + path, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
        .then((r) => r.ok ? r.json() : r.json().then((p) => Promise.reject(p)));
    // Reports return integer minor units; format for display only.
    const fmt = (minor, cur = currency) => new Intl.NumberFormat('en-GB', { style: 'currency', currency: cur }).format(minor / 100);
    const pill = (s) => `<span class="pill ${s}">${s.replace('_', ' ')}</span>`;
    const date = (d) => d ? new Date(d.length === 10 ? d + 'T00:00:00' : d).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' }) : '-';

    api('/reports/summary').then(({ data }) => {
        const row = data.find((r) => r.currency === currency) || data[0];
        if (!row) return;
        $('c-out').textContent = fmt(row.outstanding, row.currency);
        $('c-over').textContent = fmt(row.overdue, row.currency);
        $('c-over-s').textContent = `${row.overdue_count} invoice${row.overdue_count === 1 ? '' : 's'} past due`;
        $('c-paid').textContent = fmt(row.paid_this_month, row.currency);
        $('c-draft').textContent = row.draft_count;
        const others = data.filter((r) => r !== row).map((r) => fmt(r.outstanding, r.currency));
        $('c-out-s').textContent = others.length ? `plus ${others.join(', ')} (not converted)` : `in ${row.currency}`;
        $('c-paid-s').textContent = 'payments received';
    });

    const buckets = [['current', 'Not yet due', '#0e4f4a'], ['0_30', '1-30 days', '#4f8b84'], ['31_60', '31-60 days', '#c9b48f'], ['61_90', '61-90 days', '#ff9d90'], ['90_plus', '90+ days', '#ff6f5e']];
    api('/reports/aged-receivables').then(({ data }) => {
        const row = data.find((r) => r.currency === currency) || { buckets: {}, total: 0 };
        $('aged-bar').innerHTML = buckets.map(([k, , c]) => `<div title="${k}" style="width:${row.total ? (row.buckets[k] || 0) / row.total * 100 : 0}%;background:${c}"></div>`).join('');
        $('aged-legend').innerHTML = buckets.map(([k, label, c]) => `<div><i style="background:${c}"></i>${label}<b>${fmt(row.buckets[k] || 0)}</b></div>`).join('');
    });

    api('/reports/revenue').then(({ data }) => {
        const row = data.find((r) => r.currency === currency);
        const months = row ? Object.entries(row.months) : [];
        const max = Math.max(1, ...months.map(([, v]) => v));
        $('rev').innerHTML = months.map(([m, v]) => `<div title="${fmt(v)}"><span class="bar" style="height:${v / max * 100}%"></span>${'JFMAMJJASOND'[Number(m.slice(5)) - 1]}</div>`).join('');
    });

    const filters = ['all', 'draft', 'sent', 'partially_paid', 'overdue', 'paid', 'void'];
    let current = 'all', selected = null;
    $('filters').innerHTML = filters.map((f) => `<button data-f="${f}" class="${f === current ? 'on' : ''}">${f.replace('_', ' ')}</button>`).join('');
    $('filters').addEventListener('click', (e) => {
        const f = e.target.dataset.f; if (!f) return;
        current = f;
        document.querySelectorAll('#filters button').forEach((b) => b.classList.toggle('on', b.dataset.f === f));
        loadList();
    });

    function loadList() {
        api('/invoices?per_page=100' + (current === 'all' ? '' : '&status=' + current)).then(({ data }) => {
            $('list').innerHTML = data.length ? data.map((i) => `
                <tr class="inv ${i.id === selected ? 'sel' : ''}" data-id="${i.id}">
                    <td class="nw">${esc(i.number || (i.status === 'void' ? 'Voided draft' : 'Draft') + ' #' + i.id)}</td>
                    <td>${esc(i.customer.name)}</td>
                    <td class="nw">${date(i.due_date)}</td>
                    <td class="num">${i.total.formatted}</td>
                    <td class="num">${i.balance_due.formatted}</td>
                    <td>${pill(i.display_status)}</td>
                </tr>`).join('') : '<tr><td colspan="6" class="empty">No invoices.</td></tr>';
            if (selected === null && data.length) show((data.find((i) => i.status === 'partially_paid') || data[0]).id);
        });
    }
    $('list').addEventListener('click', (e) => { const tr = e.target.closest('tr.inv'); if (tr) show(Number(tr.dataset.id)); });

    function describe(entry) {
        const keys = Object.keys(entry.after || entry.before || {});
        switch (entry.event) {
            case 'status_changed': return `Status <code>${esc(entry.before.status)}</code> &rarr; <code>${esc(entry.after.status)}</code>` + (entry.after.number ? `, numbered <code>${esc(entry.after.number)}</code>` : '');
            case 'payment_recorded': return `Payment recorded: <strong>${fmt(entry.after.amount, entry.after.currency)}</strong> by ${esc(entry.after.method.replace('_', ' '))}`;
            case 'credit_note_issued': return `Credit note <code>${esc(entry.after.number)}</code>: ${fmt(entry.after.amount, entry.after.currency)} (${esc(entry.after.reason)})`;
            case 'line_added': return `Line added: ${esc(entry.after.description)}`;
            case 'created': return 'Draft created';
            case 'updated': if (entry.after.total !== undefined) return `Totals calculated: <strong>${fmt(entry.after.total, entry.after.currency || currency)}</strong>`;
            default: return `${esc(entry.event)}: ${keys.map((k) => `<code>${esc(k)}</code>`).join(' ')}`;
        }
    }

    function show(id) {
        selected = id;
        document.querySelectorAll('tr.inv').forEach((tr) => tr.classList.toggle('sel', Number(tr.dataset.id) === id));
        Promise.all([api('/invoices/' + id), api('/invoices/' + id + '/audit')]).then(([{ data: inv }, { data: log }]) => {
            const t = (label, money, cls = '') => `<tr class="${cls}"><td>${label}</td><td class="num">${money}</td></tr>`;
            $('detail').innerHTML = `
                <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px">
                    <div><h3>${esc(inv.number || 'Draft #' + inv.id)}</h3>${pill(inv.display_status)}</div>
                    <a class="btn" href="${inv.links.pdf}" target="_blank" rel="noopener">Download PDF</a>
                </div>
                <div class="meta"><span>${esc(inv.customer.name)}</span><span>Issued ${date(inv.issue_date)}</span><span>Due ${date(inv.due_date)}</span><span>${inv.currency}</span>${inv.days_overdue ? `<span style="color:var(--coral)">${inv.days_overdue} days overdue</span>` : ''}</div>
                <table>
                    <thead><tr><th>Description</th><th class="num">Qty</th><th class="num">Unit</th><th class="num">Disc.</th><th class="num">Tax</th><th class="num">Net</th></tr></thead>
                    <tbody>${inv.lines.map((l) => `<tr><td>${esc(l.description)}</td><td class="num">${Number(l.quantity)}</td><td class="num">${l.unit_price.formatted}</td><td class="num">${l.discount_bp ? l.discount_bp / 100 + '%' : '-'}</td><td class="num">${l.tax_rate_bp / 100}%</td><td class="num">${l.net.formatted}</td></tr>`).join('')}</tbody>
                </table>
                <table class="totals">
                    ${t('Subtotal', inv.subtotal.formatted)}${t('Tax', inv.tax_total.formatted)}${t('Total', inv.total.formatted, 'grand')}
                    ${inv.amount_paid.amount ? t('Paid', '-' + inv.amount_paid.formatted) : ''}
                    ${inv.amount_credited.amount ? t('Credited', '-' + inv.amount_credited.formatted) : ''}
                    ${t('<strong>Balance due</strong>', '<strong>' + inv.balance_due.formatted + '</strong>')}
                </table>
                ${inv.payments.length || inv.credit_notes.length ? `<div class="sub">Payments &amp; credits</div><table>${inv.payments.map((p) => `<tr><td>${date(p.paid_on)}</td><td>${esc(p.method.replace('_', ' '))} ${esc(p.reference || '')}</td><td class="num">${p.amount.formatted}</td></tr>`).join('')}${inv.credit_notes.map((c) => `<tr><td>${date(c.issued_on)}</td><td>Credit ${esc(c.number)}: ${esc(c.reason)}</td><td class="num">${c.amount.formatted}</td></tr>`).join('')}</table>` : ''}
                <div class="sub">Audit trail</div>
                <ul class="timeline">${log.map((e) => `<li class="${e.event}">${describe(e)}<div class="when">${new Date(e.created_at).toLocaleString('en-GB')} &middot; ${esc(e.user ? e.user.name + ' (' + e.user.role + ')' : 'system')}${e.ip_address ? ' &middot; ' + esc(e.ip_address) : ''}</div></li>`).join('')}</ul>`;
        });
    }

    loadList();
})();
</script>
@endif
</body>
</html>
