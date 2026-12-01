(function () {
    'use strict';

    // ---------- Tabs ----------
    function switchTab(name) {
        document.querySelectorAll('.tab-panel').forEach(p => p.classList.remove('active'));
        document.querySelectorAll('.menu-item').forEach(m => m.classList.remove('active'));
        const panel = document.getElementById('tab-' + name);
        const nav = document.getElementById('nav-' + name);
        if (panel) panel.classList.add('active');
        if (nav) nav.classList.add('active');
        try {
            const url = new URL(window.location.href);
            url.searchParams.set('tab', name);
            window.history.replaceState({}, '', url);
        } catch (e) { /* abaikan */ }
    }
    document.querySelectorAll('.menu-item[data-tab]').forEach(btn => {
        btn.addEventListener('click', () => switchTab(btn.dataset.tab));
    });

    // ---------- Katalog: pencarian + kategori + hanya tersedia ----------
    const cards = Array.from(document.querySelectorAll('.gear-card'));
    const searchInput = document.getElementById('catalogSearch');
    const onlyAvail = document.getElementById('onlyAvailable');
    const pills = Array.from(document.querySelectorAll('.filter-bar .pill'));
    const resultCount = document.getElementById('resultCount');
    const emptyFilter = document.getElementById('emptyFilter');
    const state = { q: '', cat: 'all', onlyAvailable: false };

    function applyFilters() {
        let shown = 0;
        cards.forEach(card => {
            const matchQ = !state.q || card.textContent.toLowerCase().includes(state.q);
            const matchCat = state.cat === 'all' || card.dataset.category === state.cat;
            const matchAvail = !state.onlyAvailable || (card.dataset.blocked !== '1' && !card.classList.contains('conflict'));
            const visible = matchQ && matchCat && matchAvail;
            card.style.display = visible ? 'flex' : 'none';
            if (visible) shown++;
        });
        if (resultCount) resultCount.textContent = cards.length ? T('Showing {shown} of {total} items', { shown: shown, total: cards.length }) : '';
        if (emptyFilter) emptyFilter.hidden = shown !== 0 || cards.length === 0;
    }

    if (searchInput) {
        searchInput.addEventListener('input', () => {
            state.q = searchInput.value.trim().toLowerCase();
            if (!document.getElementById('tab-catalog').classList.contains('active')) switchTab('catalog');
            applyFilters();
        });
    }
    pills.forEach(p => p.addEventListener('click', () => {
        pills.forEach(x => x.classList.remove('active'));
        p.classList.add('active');
        state.cat = p.dataset.cat;
        applyFilters();
    }));
    if (onlyAvail) onlyAvail.addEventListener('change', () => { state.onlyAvailable = onlyAvail.checked; applyFilters(); });

    // ---------- Pilihan alat ----------
    const counter = document.getElementById('selectedCounter');
    const listEl = document.getElementById('selectedList');

    function checkedBoxes() {
        return Array.from(document.querySelectorAll('input[name="equipment_ids[]"]:checked'));
    }
    function updateSelection() {
        const checked = checkedBoxes();
        counter.textContent = T('{n} Equipment Selected', { n: checked.length });
        cards.forEach(c => c.classList.remove('selected'));
        listEl.innerHTML = '';
        checked.forEach(cb => {
            const card = document.getElementById('card-' + cb.value);
            if (card) card.classList.add('selected');
            const li = document.createElement('li');
            const span = document.createElement('span');
            span.textContent = (card ? card.dataset.code + ' · ' + card.dataset.name : 'Item ' + cb.value);
            const rm = document.createElement('button');
            rm.type = 'button';
            rm.setAttribute('aria-label', T('Remove'));
            rm.textContent = '×';
            rm.addEventListener('click', () => { cb.checked = false; updateSelection(); });
            li.append(span, rm);
            listEl.appendChild(li);
        });
    }
    document.querySelectorAll('input[name="equipment_ids[]"]').forEach(cb => cb.addEventListener('change', updateSelection));

    // ---------- Tanggal, durasi, ketersediaan ----------
    const fromEl = document.getElementById('borrow_date');
    const toEl = document.getElementById('return_date');
    const hint = document.getElementById('durationHint');
    const maxDays = hint ? parseInt(hint.dataset.maxDays, 10) : 7;
    const baseHint = hint ? hint.textContent : '';
    let availTimer = null;
    let availSeq = 0;

    function pad(n) { return String(n).padStart(2, '0'); }
    function toLocalValue(d) {
        return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) + 'T' + pad(d.getHours()) + ':' + pad(d.getMinutes());
    }
    function readDates() {
        if (!fromEl.value || !toEl.value) return null;
        const a = new Date(fromEl.value), b = new Date(toEl.value);
        if (isNaN(a) || isNaN(b)) return null;
        return { a, b };
    }
    function updateDuration() {
        const d = readDates();
        hint.classList.remove('bad');
        if (!d) { hint.textContent = baseHint; return; }
        const ms = d.b - d.a;
        if (ms <= 0) { hint.textContent = T('Return time must be after pickup time.'); hint.classList.add('bad'); return; }
        const days = Math.floor(ms / 86400000), hours = Math.floor((ms % 86400000) / 3600000);
        hint.textContent = T('Duration: {d} day(s) {h} h', { d: days, h: hours });
        if (ms > maxDays * 86400000) { hint.textContent += ' ' + T('— exceeds the {n}-day limit.', { n: maxDays }); hint.classList.add('bad'); }
    }

    const reasonText = {
        booked: T('Already booked for your dates'),
        maintenance: T('Under maintenance'),
        overdue: T('Not returned yet')
    };
    function clearConflicts() {
        cards.forEach(card => {
            card.classList.remove('conflict');
            const note = card.querySelector('.gear-conflict');
            if (note) note.hidden = true;
            const cb = card.querySelector('input[type="checkbox"]');
            if (cb) cb.disabled = false;
            const lbl = card.querySelector('.select-label');
            if (lbl) lbl.textContent = T('Select This Gear');
        });
    }
    function checkAvailability() {
        const d = readDates();
        if (!d || d.b <= d.a) { clearConflicts(); applyFilters(); return; }
        const seq = ++availSeq;
        fetch('availability.php?from=' + encodeURIComponent(fromEl.value) + '&to=' + encodeURIComponent(toEl.value), { credentials: 'same-origin' })
            .then(r => r.ok ? r.json() : { unavailable: [] })
            .then(data => {
                if (seq !== availSeq) return; // respons lama diabaikan
                clearConflicts();
                (data.unavailable || []).forEach(u => {
                    const card = document.getElementById('card-' + u.id);
                    if (!card) return;
                    card.classList.add('conflict');
                    const note = card.querySelector('.gear-conflict');
                    if (note) { note.textContent = '⛔ ' + (reasonText[u.reason] || T('Unavailable')); note.hidden = false; }
                    const cb = card.querySelector('input[type="checkbox"]');
                    if (cb) { cb.checked = false; cb.disabled = true; }
                    const lbl = card.querySelector('.select-label');
                    if (lbl) lbl.textContent = T('Unavailable for these dates');
                });
                updateSelection();
                applyFilters();
            })
            .catch(() => { /* server tetap memvalidasi saat submit */ });
    }
    function scheduleAvailability() {
        clearTimeout(availTimer);
        availTimer = setTimeout(checkAvailability, 250);
    }

    if (fromEl && toEl) {
        fromEl.addEventListener('change', () => {
            if (fromEl.value) {
                toEl.min = fromEl.value;
                const a = new Date(fromEl.value);
                if (!toEl.value || new Date(toEl.value) <= a) {
                    const next = new Date(a.getTime() + 86400000); // default: +1 hari
                    toEl.value = toLocalValue(next);
                }
            }
            updateDuration();
            scheduleAvailability();
        });
        toEl.addEventListener('change', () => { updateDuration(); scheduleAvailability(); });
    }

    // ---------- Validasi form sebelum kirim ----------
    const form = document.getElementById('borrowForm');
    const errEl = document.getElementById('formError');
    const submitBtn = document.getElementById('submitBtn');
    const fileEl = document.getElementById('permission_letter');

    function showError(msg) {
        errEl.textContent = msg;
        errEl.hidden = !msg;
    }
    if (fileEl) fileEl.addEventListener('change', () => {
        const f = fileEl.files[0];
        if (f && f.size > parseInt(fileEl.dataset.maxBytes, 10)) {
            showError(T('The permission letter is too large.'));
            fileEl.value = '';
        } else {
            showError('');
        }
    });
    if (form) form.addEventListener('submit', (ev) => {
        const d = readDates();
        let msg = '';
        if (checkedBoxes().length === 0) msg = T('Please select at least 1 equipment.');
        else if (!form.event_name.value.trim() || !form.organization_name.value.trim()) msg = T('Please fill in the event and organization name.');
        else if (!d) msg = T('Please choose pickup and return date & time.');
        else if (d.b <= d.a) msg = T('Return time must be after pickup time.');
        else if (d.b - d.a > maxDays * 86400000) msg = T('Maximum borrowing duration is {n} days.', { n: maxDays });
        else if (d.a < new Date(Date.now() - 5 * 60000)) msg = T('Pickup time cannot be in the past.');
        if (msg) { ev.preventDefault(); showError(msg); errEl.scrollIntoView({ block: 'nearest' }); return; }
        showError('');
        submitBtn.disabled = true;              // cegah kirim ganda
        submitBtn.textContent = T('Submitting…');
    });

    // ---------- Konfirmasi form (mis. batalkan pengajuan) ----------
    document.querySelectorAll('form[data-confirm]').forEach(f => {
        f.addEventListener('submit', ev => { if (!window.confirm(f.dataset.confirm)) ev.preventDefault(); });
    });

    // ---------- Init ----------
    updateSelection();
    updateDuration();
    applyFilters();
    if (fromEl && fromEl.value && toEl && toEl.value) checkAvailability();
})();
