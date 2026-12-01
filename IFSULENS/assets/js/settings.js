(function () {
    'use strict';

    // ---- Pratinjau tema langsung saat memilih (belum disimpan sampai klik Save) ----
    document.querySelectorAll('#prefsForm input[name="theme"]').forEach(function (r) {
        r.addEventListener('change', function () { if (r.checked && window.applyTheme) window.applyTheme(r.value); });
    });

    // ---- Foto profil: pratinjau + cek ukuran ----
    var input = document.getElementById('avatarInput');
    var save = document.getElementById('avatarSave');
    var err = document.getElementById('avatarError');
    if (input) input.addEventListener('change', function () {
        var f = input.files[0];
        err.hidden = true;
        if (!f) { save.hidden = true; return; }
        if (f.size > parseInt(input.dataset.maxBytes, 10)) {
            err.textContent = T('The photo is too large.');
            err.hidden = false; input.value = ''; save.hidden = true; return;
        }
        var circle = document.querySelector('.avatar-xl');
        if (circle) {
            var url = URL.createObjectURL(f);
            circle.classList.add('has-img');
            circle.innerHTML = '';
            var img = document.createElement('img');
            img.src = url; img.alt = '';
            circle.appendChild(img);
        }
        save.hidden = false;
    });

    // ---- Password: tampilkan/sembunyikan + cek cepat ----
    var show = document.getElementById('showPw');
    var fields = ['current_password', 'new_password', 'confirm_password'].map(function (id) { return document.getElementById(id); });
    if (show) show.addEventListener('change', function () {
        fields.forEach(function (f) { if (f) f.type = show.checked ? 'text' : 'password'; });
    });
    var form = document.getElementById('pwForm');
    var pwErr = document.getElementById('pwError');
    if (form) form.addEventListener('submit', function (ev) {
        var msg = '';
        if (fields[1].value.length < fields[1].minLength) msg = T('Password is too short.');
        else if (fields[1].value !== fields[2].value) msg = T('Passwords do not match.');
        if (msg) { ev.preventDefault(); pwErr.textContent = msg; pwErr.hidden = false; }
        else pwErr.hidden = true;
    });

    // ---- Konfirmasi form ----
    document.querySelectorAll('form[data-confirm]').forEach(function (f) {
        f.addEventListener('submit', function (ev) { if (!window.confirm(f.dataset.confirm)) ev.preventDefault(); });
    });
})();
