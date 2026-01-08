<?php
require_once __DIR__ . '/../lib/Auth.php';
Auth::start();

$user = Auth::user();
$role = Auth::role();
$current = basename($_SERVER['PHP_SELF']);
?>
<header class="app-header">
    <div class="brand">
        <a href="index.php" class="brand-logo-link" aria-label="DESKMAP">
            <img class="brand-logo" src="assets/uploads/DESKMAP400200.png" alt="DESKMAP Logo">
        </a>
        <div class="brand-text">
            <div class="brand-subtitle">Fiziksel ofisin dijital haritasi.</div>
        </div>
    </div>
    <nav class="main-nav">
        <a href="index.php" class="<?= $current === 'index.php' ? 'active' : '' ?>">Masa Paneli</a>
        <?php if ($role === 'admin'): ?>
            <a href="computers.php" class="<?= $current === 'computers.php' ? 'active' : '' ?>">Bilgisayar Envanteri</a>
            <a href="settings.php" class="<?= $current === 'settings.php' ? 'active' : '' ?>">Ayarlar</a>
        <?php endif; ?>
    </nav>
    <div class="user-menu">
        <div class="user-meta">
            <div class="user-name"><?= htmlspecialchars($user['username'] ?? '-') ?></div>
            <div class="user-role muted"><?= $role === 'admin' ? 'IT (Admin)' : 'Yonetici' ?></div>
        </div>
        <a href="logout.php" class="ghost-btn">Cikis</a>
    </div>
</header>
