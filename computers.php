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
    <title>Bilgisayar Envanteri</title>
    <link rel="stylesheet" href="assets/css/styles.css">
</head>
<body data-role="<?= htmlspecialchars($role) ?>">
    <?php include __DIR__ . '/partials/navbar.php'; ?>

    <main class="inventory-page">
        <section class="inventory-panel">
            <div class="panel-header">
                <h2>Bilgisayar Envanteri Ekle</h2>
            </div>
            <form id="computerForm" class="inventory-form">
                <div class="form-grid two-column">
                    <div class="form-control">
                        <label for="inventoryInput">Envanter No</label>
                        <input type="text" id="inventoryInput" placeholder="INV-XXXX" required>
                    </div>
                    <div class="form-control">
                        <label for="serialInput">Seri No (Opsiyonel)</label>
                        <input type="text" id="serialInput" placeholder="SN-XXXX">
                    </div>
                    <div class="form-control">
                        <label for="brandInput">Marka</label>
                        <input type="text" id="brandInput" required>
                    </div>
                    <div class="form-control">
                        <label for="modelInput">Model</label>
                        <input type="text" id="modelInput" required>
                    </div>
                    <div class="form-control">
                        <label for="cpuInput">CPU</label>
                        <input type="text" id="cpuInput" required>
                    </div>
                    <div class="form-control">
                        <label for="ramInput">RAM</label>
                        <input type="text" id="ramInput" required>
                    </div>
                    <div class="form-control">
                        <label for="diskInput">Disk</label>
                        <input type="text" id="diskInput" required>
                    </div>
                    <div class="form-control">
                        <label for="osInput">Isletim Sistemi</label>
                        <input type="text" id="osInput" required>
                    </div>
                </div>
                <div class="form-actions">
                    <button type="submit" class="primary-btn">Envanteri Kaydet</button>
                    <button type="button" id="resetFormBtn" class="ghost-btn">Temizle</button>
                </div>
            </form>
        </section>

        <section class="template-panel">
            <div class="panel-header">
                <h2>Bilgisayar Sablonlari</h2>
                <button type="button" id="manageTemplatesBtn" class="ghost-btn">Sablonlari Duzenle</button>
            </div>
            <p class="muted small-note">Sablonlar marka/model bilgisini doldurur. Envanter ve seri numaralarini her kayitta ayrica yazin.</p>
            <div id="templateList" class="template-list"></div>
        </section>
    </main>

    <section class="list-panel">
        <div class="panel-header">
            <h2>Kayitli Envanter</h2>
        </div>
        <div class="table-wrapper">
            <table class="inventory-table">
                <thead>
                    <tr>
                        <th>Envanter</th>
                        <th>Seri</th>
                        <th>Marka</th>
                        <th>Model</th>
                        <th>CPU</th>
                        <th>RAM</th>
                        <th>Disk</th>
                        <th>OS</th>
                    </tr>
                </thead>
                <tbody id="computerTableBody">
                    <tr>
                        <td colspan="8" class="muted center">Veri yukleniyor...</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>

    <div id="templateModalOverlay" class="modal-overlay" hidden>
        <div class="modal modal-wide" role="dialog" aria-modal="true" aria-labelledby="templateModalTitle">
            <div class="modal-header">
                <h3 id="templateModalTitle">Bilgisayar Sablonlari</h3>
                <button type="button" class="ghost-btn square-btn" data-modal-close aria-label="Kapat">&times;</button>
            </div>
            <div class="modal-body">
                <p class="muted small-note">Sablonlar DB'ye yazilmaz. `data/computer_templates.json` dosyasinda tutulur.</p>

                <div class="template-manage-layout">
                    <div class="template-manage-form">
                        <h4 id="tplFormTitle">Yeni Sablon</h4>
                        <form id="templateCreateForm" class="inventory-form" autocomplete="off">
                            <input type="hidden" id="tplEditIndexInput" value="">
                            <div class="form-grid two-column">
                                <div class="form-control span-all">
                                    <label for="tplNameInput">Sablon Adi</label>
                                    <input type="text" id="tplNameInput" maxlength="80" required>
                                </div>
                                <div class="form-control">
                                    <label for="tplBrandInput">Marka</label>
                                    <input type="text" id="tplBrandInput" required>
                                </div>
                                <div class="form-control">
                                    <label for="tplModelInput">Model</label>
                                    <input type="text" id="tplModelInput" required>
                                </div>
                                <div class="form-control">
                                    <label for="tplCpuInput">CPU</label>
                                    <input type="text" id="tplCpuInput" required>
                                </div>
                                <div class="form-control">
                                    <label for="tplRamInput">RAM</label>
                                    <input type="text" id="tplRamInput" required>
                                </div>
                                <div class="form-control">
                                    <label for="tplDiskInput">Disk</label>
                                    <input type="text" id="tplDiskInput" required>
                                </div>
                                <div class="form-control">
                                    <label for="tplOsInput">Isletim Sistemi</label>
                                    <input type="text" id="tplOsInput" required>
                                </div>
                            </div>
                            <div class="form-actions">
                                <button type="button" id="tplCancelEditBtn" class="ghost-btn" hidden>Iptal</button>
                                <button type="button" id="tplResetBtn" class="ghost-btn">Temizle</button>
                                <button type="submit" id="tplSubmitBtn" class="primary-btn">Ekle</button>
                            </div>
                        </form>
                    </div>

                    <div class="template-manage-list">
                        <h4>Mevcut Sablonlar</h4>
                        <div id="templateManageList" class="template-list"></div>
                    </div>
                </div>

                <div class="modal-actions">
                    <button type="button" class="ghost-btn" data-modal-cancel>Kapat</button>
                </div>
            </div>
        </div>
    </div>

    <script src="assets/js/computers.js"></script>
</body>
</html>
