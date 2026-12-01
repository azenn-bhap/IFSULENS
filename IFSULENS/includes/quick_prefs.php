<?php
/** Tombol kecil ganti bahasa & tema untuk halaman publik (login / register / katalog). */
$qpBack = $_SERVER['REQUEST_URI'] ?? '/';
$qpDark = app_mode() === 'dark' || app_theme() === 'dark';
?>
<form method="POST" action="<?= e($qpPrefix ?? '') ?>set_pref.php" class="quick-prefs">
    <?= csrf_field() ?>
    <input type="hidden" name="back" value="<?= e($qpBack) ?>">
    <button type="submit" name="language" value="<?= app_lang() === 'id' ? 'en' : 'id' ?>" class="qp-btn" title="Change language" aria-label="Change language">
        🌐 <?= app_lang() === 'id' ? 'ID' : 'EN' ?>
    </button>
    <button type="submit" name="theme" value="<?= $qpDark ? 'light' : 'dark' ?>" class="qp-btn" title="Toggle dark mode" aria-label="Toggle dark mode">
        <?= $qpDark ? '☀️' : '🌙' ?>
    </button>
</form>
