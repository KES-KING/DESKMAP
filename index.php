<?php

require_once __DIR__ . '/lib/Auth.php';

Auth::requireLogin();
$role = Auth::role();
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Departman Masa ve Envanter Takip Sistemi</title>
    <link rel="stylesheet" href="assets/css/styles.css">
</head>
<body data-role="<?= htmlspecialchars($role) ?>">
    <?php include __DIR__ . '/partials/navbar.php'; ?>

    <main class="dashboard detail-collapsed">
        <section class="layout-panel" id="layoutPanel">
            <div class="panel-header">
                <h2>Masa Yerlesim Editoru</h2>
            </div>
            <nav class="editor-toolbar" aria-label="Editor arac cubugu">
                <div class="toolbar-group toolbar-group-nav">
                    <div class="toolbar-label">Gezinme</div>
                    <div class="toolbar-controls">
                        <div class="zoom-controls" aria-label="Yakinlastirma">
                            <button type="button" id="zoomOutBtn" class="ghost-btn zoom-btn zoom-out" title="Uzaklastir" aria-label="Uzaklastir">
                                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                                    <path d="M5 12h14"/>
                                </svg>
                            </button>
                            <button type="button" id="zoomInBtn" class="ghost-btn zoom-btn zoom-in" title="Yakinlastir" aria-label="Yakinlastir">
                                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                                    <path d="M12 5v14M5 12h14"/>
                                </svg>
                            </button>
                            <button type="button" id="zoomResetBtn" class="ghost-btn zoom-btn zoom-reset" title="Sifirla" aria-label="Sifirla">
                                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                                    <path d="M20 12a8 8 0 1 1-2.34-5.66"/>
                                    <path d="M20 4v6h-6"/>
                                </svg>
                            </button>
                        </div>
                        <button type="button" id="fullscreenBtn" class="ghost-btn toolbar-btn toolbar-btn-nav">Tam Ekran</button>
                    </div>
                </div>
                <div class="toolbar-group toolbar-group-edit">
                    <div class="toolbar-label">Duzen</div>
                    <div class="toolbar-controls">
                        <button type="button" id="editModeBtn" class="ghost-btn toolbar-btn toolbar-btn-edit" <?= $role !== 'admin' ? 'disabled' : '' ?>>Edit</button>
                    </div>
                </div>
                <div class="toolbar-group toolbar-group-create">
                    <div class="toolbar-label">Olustur</div>
                    <div class="toolbar-controls">
                        <button id="addDeskBtn" class="ghost-btn toolbar-btn toolbar-btn-create" <?= $role !== 'admin' ? 'disabled' : '' ?>>Yeni Masa</button>
                        <button id="addGroupBtn" class="ghost-btn toolbar-btn toolbar-btn-create" <?= $role !== 'admin' ? 'disabled' : '' ?>>Yeni Grup</button>
                        <button type="button" id="editGroupsBtn" class="ghost-btn toolbar-btn toolbar-btn-create" <?= $role !== 'admin' ? 'disabled' : '' ?>>Gruplari Duzenle</button>
                    </div>
                </div>
                <div class="toolbar-group toolbar-group-export">
                    <div class="toolbar-label">Cikti</div>
                    <div class="toolbar-controls">
                        <button type="button" id="exportExcelBtn" class="ghost-btn toolbar-btn toolbar-btn-export">Excel</button>
                        <button type="button" id="exportPngA4Btn" class="ghost-btn toolbar-btn toolbar-btn-export">PNG A4</button>
                        <button type="button" id="exportPngA3Btn" class="ghost-btn toolbar-btn toolbar-btn-export">PNG A3</button>
                    </div>
                </div>
            </nav>
            <div class="group-legend" id="groupLegend"></div>
            <div class="grid-viewport" id="gridViewport">
                <div class="grid-canvas" id="gridCanvas">
                    <div id="deskGrid" class="desk-grid" aria-live="polite"></div>
                </div>
                <div id="editLockIndicator" class="edit-lock-indicator" title="Duzenleme kapali" aria-hidden="true">
                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                        <path d="M7 11V7a5 5 0 0 1 10 0v4" />
                        <path d="M6 11h12v10H6z" />
                        <path d="M12 15v3" />
                    </svg>
                </div>
            </div>
        </section>
        <section class="detail-panel" id="detailPanel" hidden>
            <div class="panel-header">
                <h2>Masa Detaylari</h2>
            </div>
            <div id="deskDetails" class="detail-content">
                <p class="muted">Bir masa secin.</p>
            </div>
        </section>
    </main>

    <template id="deskCardTemplate">
        <article class="desk-card" draggable="false">
            <div class="desk-name"></div>
            <div class="desk-meta"></div>
        </article>
    </template>

    <div id="deskModalOverlay" class="modal-overlay" hidden>
        <div class="modal" role="dialog" aria-modal="true" aria-labelledby="deskModalTitle">
            <div class="modal-header">
                <h3 id="deskModalTitle">Yeni Masa</h3>
                <button type="button" class="ghost-btn square-btn" data-modal-close aria-label="Kapat">&times;</button>
            </div>
            <form id="deskCreateForm" class="modal-body">
                <div class="form-control">
                    <label for="deskNameInput">Masa Adi</label>
                    <input type="text" id="deskNameInput" required maxlength="100" autocomplete="off">
                </div>
                <div class="form-grid">
                    <div class="form-control span-all">
                        <label for="deskGroupSelect">Grup</label>
                        <select id="deskGroupSelect">
                            <option value="">Grupsuz</option>
                        </select>
                    </div>
                    <div class="form-control">
                        <label for="deskWidthInput">Genislik</label>
                        <input type="number" id="deskWidthInput" min="1" max="3" value="1" required>
                    </div>
                    <div class="form-control">
                        <label for="deskHeightInput">Yukseklik</label>
                        <input type="number" id="deskHeightInput" min="1" max="3" value="1" required>
                    </div>
                </div>
                <div class="modal-actions">
                    <button type="button" class="ghost-btn" data-modal-cancel>Vazgec</button>
                    <button type="submit" class="primary-btn">Olustur</button>
                </div>
            </form>
        </div>
    </div>

    <div id="groupModalOverlay" class="modal-overlay" hidden>
        <div class="modal" role="dialog" aria-modal="true" aria-labelledby="groupModalTitle">
            <div class="modal-header">
                <h3 id="groupModalTitle">Yeni Grup</h3>
                <button type="button" class="ghost-btn square-btn" data-modal-close aria-label="Kapat">&times;</button>
            </div>
            <form id="groupCreateForm" class="modal-body">
                <div class="form-control">
                    <label for="groupNameInput">Grup Adi</label>
                    <input type="text" id="groupNameInput" required maxlength="80" autocomplete="off">
                </div>
                <div class="form-grid two-column">
                    <div class="form-control">
                        <label for="groupColorInput">Renk</label>
                        <input type="color" id="groupColorInput" value="#3b6ea8">
                    </div>
                    <div class="form-control">
                        <label for="groupColorHexInput">Renk Kodu</label>
                        <input type="text" id="groupColorHexInput" value="#3b6ea8" pattern="#[0-9a-fA-F]{6}" maxlength="7">
                        <small class="muted">Format: #RRGGBB</small>
                    </div>
                </div>
                <div class="modal-actions">
                    <button type="button" class="ghost-btn" data-modal-cancel>Vazgec</button>
                    <button type="submit" class="primary-btn">Kaydet</button>
                </div>
            </form>
        </div>
    </div>

    <div id="groupEditModalOverlay" class="modal-overlay" hidden>
        <div class="modal modal-wide" role="dialog" aria-modal="true" aria-labelledby="groupEditModalTitle">
            <div class="modal-header">
                <h3 id="groupEditModalTitle">Gruplari Duzenle</h3>
                <button type="button" class="ghost-btn square-btn" data-modal-close aria-label="Kapat">&times;</button>
            </div>
            <div class="modal-body">
                <p class="muted small-note">Not: Bir gruba atanmis masa varsa grup silinemez. Once masalari gruptan cikarin.</p>
                <div id="groupEditList" class="group-edit-list"></div>
                <div class="modal-actions">
                    <button type="button" class="ghost-btn" data-modal-cancel>Kapat</button>
                </div>
            </div>
        </div>
    </div>

    <div id="deskEditModalOverlay" class="modal-overlay" hidden>
        <div class="modal modal-wide" role="dialog" aria-modal="true" aria-labelledby="deskEditModalTitle">
            <div class="modal-header">
                <h3 id="deskEditModalTitle">Masa Duzenle</h3>
                <button type="button" class="ghost-btn square-btn" data-modal-close aria-label="Kapat">&times;</button>
            </div>
            <form id="deskEditForm" class="modal-body">
                <input type="hidden" id="deskEditIdInput">
                <div class="form-control">
                    <label for="deskEditNameInput">Masa Adi</label>
                    <input type="text" id="deskEditNameInput" required maxlength="100" autocomplete="off">
                </div>
                <div class="form-grid">
                    <div class="form-control span-all">
                        <label for="deskEditGroupSelect">Grup</label>
                        <select id="deskEditGroupSelect">
                            <option value="">Grupsuz</option>
                        </select>
                    </div>
                    <div class="form-control">
                        <label for="deskEditGridXInput">Grid X</label>
                        <input type="number" id="deskEditGridXInput" min="1" required>
                    </div>
                    <div class="form-control">
                        <label for="deskEditGridYInput">Grid Y</label>
                        <input type="number" id="deskEditGridYInput" min="1" required>
                    </div>
                    <div class="form-control">
                        <label for="deskEditWidthInput">Genislik</label>
                        <input type="number" id="deskEditWidthInput" min="1" max="3" required>
                    </div>
                    <div class="form-control">
                        <label for="deskEditHeightInput">Yukseklik</label>
                        <input type="number" id="deskEditHeightInput" min="1" max="3" required>
                    </div>
                </div>
                <div class="form-control">
                    <label for="deskEditEmployeesSelect">Calisanlar</label>
                    <select id="deskEditEmployeesSelect" multiple size="8"></select>
                    <small class="muted">CTRL ile birden fazla secim yapin.</small>
                </div>
                <div class="form-control">
                    <label for="deskEditComputerSelect">Bilgisayar</label>
                    <select id="deskEditComputerSelect">
                        <option value="">Seciniz</option>
                    </select>
                </div>
                <div class="modal-actions modal-actions-split">
                    <div class="modal-actions-left">
                        <button type="button" class="danger-btn" id="deskVacateBtn">Bosalt</button>
                        <button type="button" class="danger-btn" id="deskDeleteBtn">Sil</button>
                    </div>
                    <div class="modal-actions-right">
                        <button type="button" class="ghost-btn" data-modal-cancel>Vazgec</button>
                        <button type="submit" class="primary-btn" id="deskEditSaveBtn">Kaydet</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <script src="assets/js/app.js"></script>
</body>
</html>
