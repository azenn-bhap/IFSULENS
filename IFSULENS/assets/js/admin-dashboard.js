(function () {
    'use strict';

    // ---------- Tabs ----------
    window.switchTab = function (tabName) {
        document.querySelectorAll('.tab-panel').forEach(p => p.classList.remove('active'));
        document.querySelectorAll('.menu-item').forEach(m => m.classList.remove('active'));
        const panel = document.getElementById('tab-' + tabName);
        if (panel) panel.classList.add('active');
        const navBtn = document.getElementById('nav-' + tabName);
        if (navBtn) navBtn.classList.add('active');
        try {
            const url = new URL(window.location.href);
            url.searchParams.set('tab', tabName);
            window.history.replaceState({}, '', url);
        } catch (e) { /* abaikan */ }
    };

    // ---------- Modal ----------
    function open(id) { document.getElementById(id).classList.add('open'); }
    window.closeModals = function () {
        document.querySelectorAll('.modal').forEach(m => m.classList.remove('open'));
    };
    document.addEventListener('keydown', ev => { if (ev.key === 'Escape') window.closeModals(); });
    document.querySelectorAll('.modal').forEach(m => m.addEventListener('click', ev => { if (ev.target === m) window.closeModals(); }));

    window.openHandoverModal = function (btn) {
        document.getElementById('hoId').value = btn.dataset.id;
        document.getElementById('hoCode').textContent = btn.dataset.code;
        open('handoverModal');
    };

    // Modal pengembalian: satu baris kondisi PER ALAT
    window.openReturnModal = function (btn) {
        document.getElementById('retId').value = btn.dataset.id;
        document.getElementById('retCode').textContent = btn.dataset.code;
        const box = document.getElementById('retItems');
        box.innerHTML = '';
        let items = [];
        try { items = JSON.parse(btn.dataset.items || '[]'); } catch (e) { items = []; }
        items.forEach(it => {
            const row = document.createElement('div');
            row.className = 'return-item';
            const label = document.createElement('span');
            label.textContent = it.code + ' — ' + it.name;
            const sel = document.createElement('select');
            sel.name = 'condition[' + it.detail_id + ']';
            [['good', T('Good & complete')], ['incomplete', T('Incomplete accessories')], ['damaged', T('Damaged (→ Maintenance)')]].forEach(o => {
                const opt = document.createElement('option');
                opt.value = o[0]; opt.textContent = o[1];
                sel.appendChild(opt);
            });
            row.append(label, sel);
            box.appendChild(row);
        });
        open('returnModal');
    };

    window.openEditGearModal = function (btn) {
        let data = {};
        try { data = JSON.parse(btn.dataset.gear || '{}'); } catch (e) { return; }
        document.getElementById('edit_id').value = data.id;
        document.getElementById('edit_category_id').value = data.category_id;
        document.getElementById('edit_item_code').value = data.item_code;
        document.getElementById('edit_name').value = data.name;
        document.getElementById('edit_brand').value = data.brand || '';
        document.getElementById('edit_serial_number').value = data.serial_number || '';
        document.getElementById('edit_included_accessories').value = data.included_accessories || '';
        open('editGearModal');
    };

    window.openResetModal = function (btn) {
        document.getElementById('resId').value = btn.dataset.id;
        document.getElementById('resName').textContent = btn.dataset.name;
        open('resetModal');
    };

    // ---------- Pencarian cepat tabel ----------
    window.filterAllTables = function () {
        const q = document.getElementById('globalSearch').value.toLowerCase();
        document.querySelectorAll('.searchable-table tbody tr').forEach(r => {
            r.style.display = r.textContent.toLowerCase().includes(q) ? '' : 'none';
        });
    };

    // ---------- Grafik (data dibaca dari atribut data-*) ----------
    function readJson(el, attr) {
        try { return JSON.parse(el.getAttribute(attr) || '[]'); } catch (e) { return []; }
    }
    if (window.Chart) {
        const dark = document.documentElement.getAttribute('data-mode') === 'dark';
        const gridColor = dark ? 'rgba(148,163,184,.18)' : '#F1F5F9';
        if (dark) { Chart.defaults.color = '#CBD5E1'; }
        const bar = document.getElementById('topGearChart');
        if (bar) {
            new Chart(bar, {
                type: 'bar',
                data: {
                    labels: readJson(bar, 'data-labels'),
                    datasets: [{
                        label: T('Total Borrowed'),
                        data: readJson(bar, 'data-values'),
                        backgroundColor: ['#2563EB', '#F59E0B', '#10B981', '#3B82F6', '#FBBF24', '#0D9488'],
                        borderRadius: 6,
                        barThickness: 22
                    }]
                },
                options: {
                    responsive: true,
                    plugins: { legend: { display: false } },
                    scales: {
                        y: { beginAtZero: true, ticks: { stepSize: 1 }, grid: { color: gridColor } },
                        x: { grid: { display: false } }
                    }
                }
            });
        }
        const donut = document.getElementById('statusChart');
        if (donut) {
            new Chart(donut, {
                type: 'doughnut',
                data: {
                    labels: [T('Available'), T('Borrowed'), T('Maintenance')],
                    datasets: [{ data: readJson(donut, 'data-values'), backgroundColor: ['#10B981', '#2563EB', '#F59E0B'], borderWidth: 0 }]
                },
                options: { responsive: true, plugins: { legend: { display: false } }, cutout: '68%' }
            });
        }
    }
})();
