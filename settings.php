<?php

require_once __DIR__ . '/lib/Auth.php';

Auth::requireRole('admin', 'index.php');
$role = Auth::role();
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ayarlar</title>
    <link rel="stylesheet" href="assets/css/styles.css">
</head>
<body data-role="<?= htmlspecialchars($role) ?>">
    <?php include __DIR__ . '/partials/navbar.php'; ?>

    <main class="settings-page">
        <section class="settings-panel">
            <div class="panel-header">
                <h2>Kullanicilar</h2>
            </div>
            <form id="userCreateForm" class="settings-form" autocomplete="off">
                <div class="form-grid two-column">
                    <div class="form-control">
                        <label for="userNameInput">Kullanici Adi</label>
                        <input type="text" id="userNameInput" maxlength="60" required>
                    </div>
                    <div class="form-control">
                        <label for="userPassInput">Sifre</label>
                        <input type="password" id="userPassInput" minlength="6" required>
                    </div>
                    <div class="form-control span-all">
                        <label for="userRoleSelect">Yetki</label>
                        <select id="userRoleSelect">
                            <option value="viewer">Yonetici (Goruntuleme)</option>
                            <option value="admin">IT (Admin)</option>
                        </select>
                    </div>
                </div>
                <div class="form-actions">
                    <button type="submit" class="primary-btn">Kullanici Ekle</button>
                    <button type="button" id="userFormResetBtn" class="ghost-btn">Temizle</button>
                </div>
                <p class="muted small-note">Not: Sifre en az 6 karakter olmali.</p>
            </form>
        </section>

        <section class="settings-panel">
            <div class="panel-header">
                <h2>Grid Ayarlari</h2>
            </div>
            <form id="gridSettingsForm" class="settings-form" autocomplete="off">
                <div class="form-grid two-column">
                    <div class="form-control">
                        <label for="gridColsInput">Kolon</label>
                        <input type="number" id="gridColsInput" min="30" max="200" required>
                    </div>
                    <div class="form-control">
                        <label for="gridRowsInput">Satir</label>
                        <input type="number" id="gridRowsInput" min="30" max="200" required>
                    </div>
                </div>
                <div class="form-actions">
                    <button type="submit" class="primary-btn">Grid Kaydet</button>
                    <button type="button" id="gridReloadBtn" class="ghost-btn">Yenile</button>
                </div>
                <p class="muted small-note">Minimum 30. Grid degeri masalarin mevcut boyut/konumuna gore azaltilemez.</p>
            </form>
        </section>
    </main>

    <section class="list-panel">
        <div class="panel-header">
            <h2>Kullanici Listesi</h2>
        </div>
        <div class="table-wrapper">
            <table class="inventory-table users-table">
                <thead>
                    <tr>
                        <th>Kullanici</th>
                        <th>Rol</th>
                        <th>Olusturma</th>
                        <th>Yeni Sifre</th>
                        <th class="center">Islem</th>
                    </tr>
                </thead>
                <tbody id="usersTableBody">
                    <tr>
                        <td colspan="5" class="muted center">Veri yukleniyor...</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>

    <script src="assets/js/settings.js"></script>
</body>
</html>

