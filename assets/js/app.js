let GRID_CONFIG = { cols: 30, rows: 30 };
const rootStyles = getComputedStyle(document.documentElement);
const GRID_CELL_SIZE = parseFloat(rootStyles.getPropertyValue('--grid-cell')) || 72;
const GRID_GAP = parseFloat(rootStyles.getPropertyValue('--grid-gap')) || 10;
const GRID_PADDING = parseFloat(rootStyles.getPropertyValue('--grid-padding')) || 48;
let GRID_PIXEL_WIDTH = 0;
let GRID_PIXEL_HEIGHT = 0;

function clampNumber(value, min, max) {
    return Math.min(max, Math.max(min, value));
}

function toInt(value, fallback) {
    const parsed = Number.parseInt(String(value ?? '').trim(), 10);
    return Number.isFinite(parsed) ? parsed : fallback;
}

function recomputeGridPixelSize() {
    GRID_PIXEL_WIDTH =
        GRID_CELL_SIZE * GRID_CONFIG.cols +
        GRID_GAP * (GRID_CONFIG.cols - 1) +
        GRID_PADDING * 2;
    GRID_PIXEL_HEIGHT =
        GRID_CELL_SIZE * GRID_CONFIG.rows +
        GRID_GAP * (GRID_CONFIG.rows - 1) +
        GRID_PADDING * 2;
}

function applyGridConfig(cols, rows) {
    const normalizedCols = clampNumber(toInt(cols, 30), 30, 200);
    const normalizedRows = clampNumber(toInt(rows, 30), 30, 200);
    GRID_CONFIG = { cols: normalizedCols, rows: normalizedRows };

    document.documentElement.style.setProperty('--grid-cols', String(normalizedCols));
    document.documentElement.style.setProperty('--grid-rows', String(normalizedRows));

    recomputeGridPixelSize();
}

applyGridConfig(
    rootStyles.getPropertyValue('--grid-cols') || 30,
    rootStyles.getPropertyValue('--grid-rows') || 30
);

const initialRole = document.body && document.body.dataset && document.body.dataset.role
    ? String(document.body.dataset.role).toLowerCase()
    : 'viewer';
const resolvedRole = initialRole === 'admin' ? 'admin' : 'viewer';

const state = {
    role: resolvedRole,
    desks: [],
    employees: [],
    computers: [],
    groups: [],
    selectedDeskId: null,
    editMode: false
};

const elements = {
    dashboard: document.querySelector('.dashboard'),
    grid: document.getElementById('deskGrid'),
    template: document.getElementById('deskCardTemplate'),
    detailPanel: document.getElementById('detailPanel'),
    detail: document.getElementById('deskDetails'),
    addDeskBtn: document.getElementById('addDeskBtn'),
    addGroupBtn: document.getElementById('addGroupBtn'),
    viewport: document.getElementById('gridViewport'),
    canvas: document.getElementById('gridCanvas'),
    zoomInBtn: document.getElementById('zoomInBtn'),
    zoomOutBtn: document.getElementById('zoomOutBtn'),
    zoomResetBtn: document.getElementById('zoomResetBtn'),
    groupLegend: document.getElementById('groupLegend'),
    deskModalOverlay: document.getElementById('deskModalOverlay'),
    groupModalOverlay: document.getElementById('groupModalOverlay'),
    deskCreateForm: document.getElementById('deskCreateForm'),
    deskNameInput: document.getElementById('deskNameInput'),
    deskGroupSelect: document.getElementById('deskGroupSelect'),
    groupCreateForm: document.getElementById('groupCreateForm'),
    groupNameInput: document.getElementById('groupNameInput'),
    groupColorInput: document.getElementById('groupColorInput'),
    groupColorHexInput: document.getElementById('groupColorHexInput'),
    editGroupsBtn: document.getElementById('editGroupsBtn'),
    groupEditModalOverlay: document.getElementById('groupEditModalOverlay'),
    groupEditList: document.getElementById('groupEditList'),
    exportExcelBtn: document.getElementById('exportExcelBtn'),
    exportPngA4Btn: document.getElementById('exportPngA4Btn'),
    exportPngA3Btn: document.getElementById('exportPngA3Btn'),
    editModeBtn: document.getElementById('editModeBtn'),
    fullscreenBtn: document.getElementById('fullscreenBtn'),
    layoutPanel: document.getElementById('layoutPanel'),
    editLockIndicator: document.getElementById('editLockIndicator'),
    deskWidthInput: document.getElementById('deskWidthInput'),
    deskHeightInput: document.getElementById('deskHeightInput'),
    deskEditModalOverlay: document.getElementById('deskEditModalOverlay'),
    deskEditForm: document.getElementById('deskEditForm'),
    deskEditIdInput: document.getElementById('deskEditIdInput'),
    deskEditNameInput: document.getElementById('deskEditNameInput'),
    deskEditGroupSelect: document.getElementById('deskEditGroupSelect'),
    deskEditGridXInput: document.getElementById('deskEditGridXInput'),
    deskEditGridYInput: document.getElementById('deskEditGridYInput'),
    deskEditWidthInput: document.getElementById('deskEditWidthInput'),
    deskEditHeightInput: document.getElementById('deskEditHeightInput'),
    deskEditEmployeesSelect: document.getElementById('deskEditEmployeesSelect'),
    deskEditComputerSelect: document.getElementById('deskEditComputerSelect'),
    deskEditSaveBtn: document.getElementById('deskEditSaveBtn'),
    deskVacateBtn: document.getElementById('deskVacateBtn'),
    deskDeleteBtn: document.getElementById('deskDeleteBtn')
};

const dragState = {
    active: false,
    deskId: null,
    pointerId: null,
    card: null,
    initialCoords: null,
    pendingCoords: null,
    moved: false,
    startPointer: null,
    started: false
};

const viewportState = {
    scale: 0.6,
    minScale: 0.25,
    maxScale: 2.5,
    offsetX: 0,
    offsetY: 0,
    isPanning: false,
    pointerId: null,
    panStart: null
};

function clampViewportOffsets() {
    if (!elements.viewport) return;
    const viewportRect = elements.viewport.getBoundingClientRect();
    const scaledWidth = GRID_PIXEL_WIDTH * viewportState.scale;
    const scaledHeight = GRID_PIXEL_HEIGHT * viewportState.scale;

    const overscrollX = Math.min(viewportRect.width * 0.5, GRID_CELL_SIZE * 10);
    const overscrollY = Math.min(viewportRect.height * 0.5, GRID_CELL_SIZE * 10);

    const centerX = (viewportRect.width - scaledWidth) / 2;
    const halfRangeX = Math.max(0, (scaledWidth - viewportRect.width) / 2) + overscrollX;
    const minX = centerX - halfRangeX;
    const maxX = centerX + halfRangeX;

    const centerY = (viewportRect.height - scaledHeight) / 2;
    const halfRangeY = Math.max(0, (scaledHeight - viewportRect.height) / 2) + overscrollY;
    const minY = centerY - halfRangeY;
    const maxY = centerY + halfRangeY;

    viewportState.offsetX = Math.min(maxX, Math.max(minX, viewportState.offsetX));
    viewportState.offsetY = Math.min(maxY, Math.max(minY, viewportState.offsetY));
}

function applyViewportTransform() {
    if (elements.canvas) {
        elements.canvas.style.transform = `translate(${viewportState.offsetX}px, ${viewportState.offsetY}px)`;
    }
    if (elements.grid) {
        elements.grid.style.transform = `scale(${viewportState.scale})`;
    }
}

function centerViewport() {
    if (!elements.viewport) return;
    const viewportRect = elements.viewport.getBoundingClientRect();
    const scaledWidth = GRID_PIXEL_WIDTH * viewportState.scale;
    const scaledHeight = GRID_PIXEL_HEIGHT * viewportState.scale;
    viewportState.offsetX = (viewportRect.width - scaledWidth) / 2;
    viewportState.offsetY = (viewportRect.height - scaledHeight) / 2;
    clampViewportOffsets();
    applyViewportTransform();
}

function centerViewportOnContent() {
    if (!elements.viewport) return;

    const desks = Array.isArray(state.desks) ? state.desks : [];
    const cropCells = computeDeskCropCells(desks, 2);

    const step = GRID_CELL_SIZE + GRID_GAP;
    const left = GRID_PADDING + (cropCells.minX - 1) * step;
    const top = GRID_PADDING + (cropCells.minY - 1) * step;
    const width = cropCells.width * GRID_CELL_SIZE + (cropCells.width - 1) * GRID_GAP;
    const height = cropCells.height * GRID_CELL_SIZE + (cropCells.height - 1) * GRID_GAP;

    const centerX = left + width / 2;
    const centerY = top + height / 2;

    const viewportRect = elements.viewport.getBoundingClientRect();
    viewportState.offsetX = viewportRect.width / 2 - centerX * viewportState.scale;
    viewportState.offsetY = viewportRect.height / 2 - centerY * viewportState.scale;
    clampViewportOffsets();
    applyViewportTransform();
}

function adjustZoom(delta, focus) {
    const target = Math.min(
        viewportState.maxScale,
        Math.max(viewportState.minScale, viewportState.scale + delta)
    );
    if (target === viewportState.scale || !elements.viewport) {
        viewportState.scale = target;
        clampViewportOffsets();
        applyViewportTransform();
        return;
    }
    const viewportRect = elements.viewport.getBoundingClientRect();
    const focusX = focus ? focus.x - viewportRect.left : viewportRect.width / 2;
    const focusY = focus ? focus.y - viewportRect.top : viewportRect.height / 2;
    const relX = (focusX - viewportState.offsetX) / viewportState.scale;
    const relY = (focusY - viewportState.offsetY) / viewportState.scale;
    viewportState.scale = target;
    viewportState.offsetX = focusX - relX * viewportState.scale;
    viewportState.offsetY = focusY - relY * viewportState.scale;
    clampViewportOffsets();
    applyViewportTransform();
}

function resetZoom() {
    viewportState.scale = 0.6;
    centerViewportOnContent();
}

function startPan(event) {
    if (!elements.viewport || event.button !== 0 || dragState.active) {
        return;
    }
    event.preventDefault();
    viewportState.isPanning = true;
    viewportState.pointerId = event.pointerId ?? null;
    viewportState.panStart = {
        x: event.clientX,
        y: event.clientY,
        offsetX: viewportState.offsetX,
        offsetY: viewportState.offsetY
    };
    elements.viewport.classList.add('grabbing');
    if (
        viewportState.pointerId !== null &&
        typeof elements.viewport.setPointerCapture === 'function'
    ) {
        elements.viewport.setPointerCapture(viewportState.pointerId);
    }
    window.addEventListener('pointermove', handlePanMove);
    window.addEventListener('pointerup', endPan);
}

function handlePanMove(event) {
    if (!viewportState.isPanning) return;
    const dx = event.clientX - viewportState.panStart.x;
    const dy = event.clientY - viewportState.panStart.y;
    viewportState.offsetX = viewportState.panStart.offsetX + dx;
    viewportState.offsetY = viewportState.panStart.offsetY + dy;
    clampViewportOffsets();
    applyViewportTransform();
}

function endPan(event) {
    if (!viewportState.isPanning) return;
    if (
        viewportState.pointerId !== null &&
        elements.viewport &&
        typeof elements.viewport.releasePointerCapture === 'function' &&
        typeof elements.viewport.hasPointerCapture === 'function' &&
        elements.viewport.hasPointerCapture(viewportState.pointerId)
    ) {
        elements.viewport.releasePointerCapture(viewportState.pointerId);
    }
    viewportState.isPanning = false;
    viewportState.pointerId = null;
    viewportState.panStart = null;
    elements.viewport?.classList.remove('grabbing');
    window.removeEventListener('pointermove', handlePanMove);
    window.removeEventListener('pointerup', endPan);
}

function handleWheelZoom(event) {
    if (!elements.viewport || !elements.viewport.contains(event.target)) return;
    event.preventDefault();
    const direction = event.deltaY < 0 ? 0.1 : -0.1;
    adjustZoom(direction, { x: event.clientX, y: event.clientY });
}

async function request(path, options = {}) {
    const headers = new Headers(options.headers || {});
    if (options.body && !headers.has('Content-Type')) {
        headers.set('Content-Type', 'application/json');
    }

    const response = await fetch(path, { ...options, headers, credentials: 'same-origin' });
    if (!response.ok) {
        if (response.status === 401) {
            window.location.href =
                'login.php?redirect=' +
                encodeURIComponent(window.location.pathname + window.location.search);
        }
        let payload = {};
        try {
            payload = await response.json();
        } catch (_) {
            // ignore
        }
        throw new Error(payload.error || 'Sunucu hatasi');
    }

    const text = await response.text();
    return text ? JSON.parse(text) : null;
}

function escapeHtml(value) {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function openModal(overlay, focusEl) {
    if (!overlay) return;
    overlay.hidden = false;
    if (focusEl && typeof focusEl.focus === 'function') {
        focusEl.focus();
    }
}

function closeModal(overlay) {
    if (!overlay) return;
    overlay.hidden = true;
}

function wireModalOverlay(overlay) {
    if (!overlay) return;

    overlay.addEventListener('click', (event) => {
        if (event.target === overlay) {
            closeModal(overlay);
        }
    });

    overlay.querySelectorAll('[data-modal-close], [data-modal-cancel]').forEach((button) => {
        button.addEventListener('click', () => closeModal(overlay));
    });
}

function setDetailPanelOpen(open) {
    const shouldOpen = Boolean(open);
    if (elements.dashboard) {
        elements.dashboard.classList.toggle('detail-collapsed', !shouldOpen);
    }
    if (elements.detailPanel) {
        elements.detailPanel.hidden = !shouldOpen;
    }
}

function fillGroupSelect(selectEl, selectedId) {
    if (!selectEl) return;
    selectEl.innerHTML = '';

    const emptyOption = document.createElement('option');
    emptyOption.value = '';
    emptyOption.textContent = 'Grupsuz';
    selectEl.appendChild(emptyOption);

    state.groups.forEach((group) => {
        const option = document.createElement('option');
        option.value = String(group.id);
        option.textContent = group.name;
        selectEl.appendChild(option);
    });

    if (selectedId) {
        selectEl.value = String(selectedId);
    } else {
        selectEl.value = '';
    }
}

function findFirstFreeCell(width = 1, height = 1) {
    const w = Math.max(1, Number(width) || 1);
    const h = Math.max(1, Number(height) || 1);
    for (let y = 1; y <= GRID_CONFIG.rows; y += 1) {
        for (let x = 1; x <= GRID_CONFIG.cols; x += 1) {
            if (canPlaceDesk(null, x, y, w, h)) {
                return { x, y };
            }
        }
    }
    return { x: 1, y: 1 };
}

function rectsOverlap(a, b) {
    return !(
        a.x + a.width - 1 < b.x ||
        b.x + b.width - 1 < a.x ||
        a.y + a.height - 1 < b.y ||
        b.y + b.height - 1 < a.y
    );
}

function canPlaceDesk(deskId, x, y, width, height) {
    const candidate = {
        x,
        y,
        width,
        height
    };

    if (candidate.x < 1 || candidate.y < 1) return false;
    if (candidate.width < 1 || candidate.height < 1) return false;
    if (candidate.x + candidate.width - 1 > GRID_CONFIG.cols) return false;
    if (candidate.y + candidate.height - 1 > GRID_CONFIG.rows) return false;

    return !state.desks.some((desk) => {
        if (deskId !== null && desk.id === deskId) return false;
        const other = {
            x: Number(desk.grid_x) || 1,
            y: Number(desk.grid_y) || 1,
            width: Number(desk.width) || 1,
            height: Number(desk.height) || 1
        };
        return rectsOverlap(candidate, other);
    });
}

async function loadInitialData() {
    try {
        const settings = await request('api/settings/index.php');
        if (settings && typeof settings === 'object') {
            applyGridConfig(settings.grid_cols, settings.grid_rows);
        }

        const [desks, employees, computers, groups] = await Promise.all([
            request('api/desks/index.php'),
            request('api/employees/index.php'),
            request('api/computers/index.php'),
            request('api/groups/index.php')
        ]);
        state.desks = desks;
        state.employees = employees;
        state.computers = computers;
        state.groups = groups;
        renderGroupLegend();
        renderDesks();
        renderDeskDetails(null);
        requestAnimationFrame(centerViewportOnContent);
    } catch (error) {
        console.error(error);
        alert('Veri yuklenemedi: ' + error.message);
    }
}

function renderGroupLegend() {
    if (!elements.groupLegend) return;
    if (!state.groups.length) {
        elements.groupLegend.innerHTML = '';
        const empty = document.createElement('span');
        empty.className = 'muted';
        empty.textContent = 'Tanimli grup yok.';
        elements.groupLegend.appendChild(empty);
        return;
    }

    elements.groupLegend.innerHTML = '';
    const fragment = document.createDocumentFragment();
    state.groups.forEach((group) => {
        const chip = document.createElement('span');
        chip.className = 'group-chip';

        const swatch = document.createElement('span');
        swatch.className = 'swatch';
        swatch.style.background = group.color_hex;

        chip.appendChild(swatch);
        chip.appendChild(document.createTextNode(group.name));
        fragment.appendChild(chip);
    });
    elements.groupLegend.appendChild(fragment);
}

function updateGroupInState(updatedGroup) {
    if (!updatedGroup) return;
    const index = state.groups.findIndex((group) => group.id === updatedGroup.id);
    if (index >= 0) {
        state.groups[index] = updatedGroup;
    } else {
        state.groups.push(updatedGroup);
    }
    state.groups.sort((a, b) => String(a.name).localeCompare(String(b.name), 'tr'));

    state.desks.forEach((desk) => {
        if (desk.group && desk.group.id === updatedGroup.id) {
            desk.group = {
                id: updatedGroup.id,
                name: updatedGroup.name,
                color_hex: updatedGroup.color_hex
            };
        }
    });
}

function removeGroupFromState(groupId) {
    state.groups = state.groups.filter((group) => group.id !== groupId);
    state.desks.forEach((desk) => {
        if (desk.group && desk.group.id === groupId) {
            desk.group = null;
        }
    });
}

function countDesksInGroup(groupId) {
    return state.desks.reduce((count, desk) => {
        if (desk.group && desk.group.id === groupId) return count + 1;
        return count;
    }, 0);
}

function renderGroupEditModal() {
    if (!elements.groupEditList) return;
    elements.groupEditList.innerHTML = '';

    if (!state.groups.length) {
        const empty = document.createElement('p');
        empty.className = 'muted';
        empty.textContent = 'Tanimli grup yok.';
        elements.groupEditList.appendChild(empty);
        return;
    }

    const fragment = document.createDocumentFragment();

    state.groups.forEach((group) => {
        const row = document.createElement('div');
        row.className = 'group-edit-row';
        row.dataset.id = String(group.id);

        const nameControl = document.createElement('div');
        nameControl.className = 'form-control';
        const nameLabel = document.createElement('label');
        nameLabel.textContent = 'Grup Adi';
        const nameInput = document.createElement('input');
        nameInput.type = 'text';
        nameInput.value = group.name;
        nameInput.maxLength = 80;
        nameInput.autocomplete = 'off';
        nameControl.appendChild(nameLabel);
        nameControl.appendChild(nameInput);

        const colorControl = document.createElement('div');
        colorControl.className = 'form-control';
        const colorLabel = document.createElement('label');
        colorLabel.textContent = 'Renk';
        const colorInput = document.createElement('input');
        colorInput.type = 'color';
        colorInput.value = group.color_hex;
        colorControl.appendChild(colorLabel);
        colorControl.appendChild(colorInput);

        const hexControl = document.createElement('div');
        hexControl.className = 'form-control';
        const hexLabel = document.createElement('label');
        hexLabel.textContent = 'Kod';
        const hexInput = document.createElement('input');
        hexInput.type = 'text';
        hexInput.value = group.color_hex;
        hexInput.maxLength = 7;
        hexInput.autocomplete = 'off';
        hexControl.appendChild(hexLabel);
        hexControl.appendChild(hexInput);

        colorInput.addEventListener('input', () => {
            hexInput.value = colorInput.value.toLowerCase();
        });
        hexInput.addEventListener('input', () => {
            const value = hexInput.value.trim();
            if (/^#[0-9a-fA-F]{6}$/.test(value)) {
                hexInput.value = value.toLowerCase();
                colorInput.value = value;
            }
        });

        const actions = document.createElement('div');
        actions.className = 'group-edit-actions';

        const usedCount = countDesksInGroup(group.id);
        const usage = document.createElement('span');
        usage.className = 'muted small-note';
        usage.textContent = `${usedCount} masa`;

        const saveBtn = document.createElement('button');
        saveBtn.type = 'button';
        saveBtn.className = 'primary-btn';
        saveBtn.textContent = 'Kaydet';

        const deleteBtn = document.createElement('button');
        deleteBtn.type = 'button';
        deleteBtn.className = 'danger-btn';
        deleteBtn.textContent = 'Sil';
        if (usedCount > 0) {
            deleteBtn.disabled = true;
            deleteBtn.title = 'Bu gruba atanmis masa var.';
        }

        saveBtn.addEventListener('click', async () => {
            if (state.role !== 'admin') return;
            const name = nameInput.value.trim();
            const colorHex = hexInput.value.trim().toLowerCase();

            if (!name) {
                alert('Grup adi zorunlu.');
                return;
            }
            if (!/^#[0-9a-f]{6}$/.test(colorHex)) {
                alert('Renk kodu gecersiz (#RRGGBB).');
                return;
            }

            saveBtn.disabled = true;
            try {
                const updated = await request(`api/groups/index.php?id=${group.id}`, {
                    method: 'PUT',
                    body: JSON.stringify({ name, color_hex: colorHex })
                });
                updateGroupInState(updated);
                renderGroupLegend();
                renderDesks();
                const selected = state.desks.find((desk) => desk.id === state.selectedDeskId);
                renderDeskDetails(selected || null);
                if (elements.groupEditModalOverlay && !elements.groupEditModalOverlay.hidden) {
                    renderGroupEditModal();
                }
            } catch (error) {
                alert(error.message);
            } finally {
                saveBtn.disabled = false;
            }
        });

        deleteBtn.addEventListener('click', async () => {
            if (state.role !== 'admin') return;
            if (!confirm('Bu grubu silmek istiyor musunuz?')) return;
            deleteBtn.disabled = true;
            saveBtn.disabled = true;
            try {
                await request(`api/groups/index.php?id=${group.id}`, { method: 'DELETE' });
                removeGroupFromState(group.id);
                renderGroupLegend();
                renderDesks();
                const selected = state.desks.find((desk) => desk.id === state.selectedDeskId);
                renderDeskDetails(selected || null);
                if (elements.groupEditModalOverlay && !elements.groupEditModalOverlay.hidden) {
                    renderGroupEditModal();
                }
            } catch (error) {
                deleteBtn.disabled = false;
                saveBtn.disabled = false;
                alert(error.message);
            }
        });

        actions.appendChild(usage);
        actions.appendChild(saveBtn);
        actions.appendChild(deleteBtn);

        row.appendChild(nameControl);
        row.appendChild(colorControl);
        row.appendChild(hexControl);
        row.appendChild(actions);

        fragment.appendChild(row);
    });

    elements.groupEditList.appendChild(fragment);
}

function renderDesks() {
    elements.grid.innerHTML = '';
    const fragment = document.createDocumentFragment();
    state.desks.forEach((desk) => {
        const card = elements.template.content.firstElementChild.cloneNode(true);
        card.dataset.id = desk.id;
        card.dataset.width = desk.width;
        card.dataset.height = desk.height;
        card.style.gridColumn = `${desk.grid_x} / span ${desk.width}`;
        card.style.gridRow = `${desk.grid_y} / span ${desk.height}`;
        card.querySelector('.desk-name').textContent = desk.name;
        card.title = desk.group ? `${desk.name} - ${desk.group.name}` : desk.name;
        const employees = Array.isArray(desk.assignment.employees) ? desk.assignment.employees : [];
        const occupantCount = employees.length;
        let meta = 'Bos';
        if (occupantCount === 1) {
            meta = employees[0].full_name;
        } else if (occupantCount > 1) {
            meta = `${employees[0].full_name} +${occupantCount - 1}`;
        } else if (desk.assignment.computer) {
            meta = desk.assignment.computer.inventory_number;
        }
        card.querySelector('.desk-meta').textContent = meta;
        if (desk.group && desk.group.color_hex) {
            card.style.background = `linear-gradient(135deg, ${desk.group.color_hex}, ${desk.group.color_hex})`;
            card.style.borderColor = 'rgba(0,0,0,0.4)';
            card.style.color = '#111';
        } else {
            card.style.background = 'linear-gradient(135deg, #b07d45, #8b5e2a)';
            card.style.color = '#14110c';
        }
        if (desk.id === state.selectedDeskId) {
            card.classList.add('active');
        }
        card.addEventListener('click', () => selectDesk(desk.id));
        card.addEventListener('contextmenu', (event) => {
            if (state.role !== 'admin' || !state.editMode) return;
            event.preventDefault();
            event.stopPropagation();
            selectDesk(desk.id);
            openDeskEditModal(desk.id);
        });
        card.addEventListener('pointerdown', (event) => {
            event.stopPropagation();
            startDrag(event, desk.id, card);
        });
        fragment.appendChild(card);
    });
    elements.grid.appendChild(fragment);
    if (elements.addDeskBtn) {
        elements.addDeskBtn.disabled = state.role !== 'admin';
    }
    if (elements.addGroupBtn) {
        elements.addGroupBtn.disabled = state.role !== 'admin';
    }
    if (elements.editModeBtn) {
        elements.editModeBtn.disabled = state.role !== 'admin';
    }
}

function selectDesk(id) {
    state.selectedDeskId = id;
    renderDesks();
    const desk = state.desks.find((d) => d.id === id);
    renderDeskDetails(desk || null);
}

function renderDeskDetails(desk) {
    if (!desk) {
        setDetailPanelOpen(false);
        elements.detail.innerHTML = '<p class="muted">Bir masa secin.</p>';
        return;
    }

    setDetailPanelOpen(true);

    const employees = Array.isArray(desk.assignment.employees) ? desk.assignment.employees : [];
    const employeeListMarkup = employees.length
        ? `<ul class="detail-list">
                ${employees
                    .map((emp) => `<li><span>${escapeHtml(emp.title)}</span><strong>${escapeHtml(emp.full_name)}</strong></li>`)
                    .join('')}
           </ul>`
        : '<p class="muted">Atanmis calisan yok.</p>';

    const groupName = desk.group ? desk.group.name : 'Grupsuz';
    const inventoryNumber = desk.assignment.computer ? desk.assignment.computer.inventory_number : 'Yok';
    const computer = desk.assignment.computer || null;
    const computerDetailsMarkup = computer
        ? `<ul class="detail-list">
                <li><span>Envanter No</span><strong>${escapeHtml(computer.inventory_number)}</strong></li>
                <li><span>Marka / Model</span><strong>${escapeHtml(computer.brand)} ${escapeHtml(computer.model)}</strong></li>
                <li><span>CPU</span><strong>${escapeHtml(computer.cpu)}</strong></li>
                <li><span>RAM</span><strong>${escapeHtml(computer.ram)}</strong></li>
                <li><span>Disk</span><strong>${escapeHtml(computer.disk)}</strong></li>
                <li><span>OS</span><strong>${escapeHtml(computer.os)}</strong></li>
                <li><span>Seri No</span><strong>${computer.serial_number ? escapeHtml(computer.serial_number) : '-'}</strong></li>
           </ul>`
        : '<p class="muted">Atanmis bilgisayar yok.</p>';

    const adminHint = state.role === 'admin'
        ? `<p class="muted small-note">${state.editMode ? 'Duzenlemek icin masaya sag tiklayin.' : 'Duzenlemek icin Edit modunu acin.'}</p>`
        : '';

    elements.detail.innerHTML = `
        <div class="detail-card">
            <h3>Masa Ozeti</h3>
            <ul class="detail-list">
                <li><span>Masa</span><strong>${escapeHtml(desk.name)}</strong></li>
                <li><span>Grup</span><strong>${escapeHtml(groupName)}</strong></li>
                <li><span>Konum</span><strong>X: ${Number(desk.grid_x)}, Y: ${Number(desk.grid_y)}</strong></li>
                <li><span>Boyut</span><strong>${Number(desk.width)} x ${Number(desk.height)}</strong></li>
                <li><span>Envanter</span><strong>${escapeHtml(inventoryNumber)}</strong></li>
            </ul>
            ${adminHint}
        </div>
        <div class="detail-card">
            <h3>Oturanlar</h3>
            ${employeeListMarkup}
        </div>
        <div class="detail-card">
            <h3>Bilgisayar</h3>
            ${computerDetailsMarkup}
        </div>
    `;
}

function deselectDesk() {
    state.selectedDeskId = null;
    renderDesks();
    renderDeskDetails(null);
}

function openDeskEditModal(deskId) {
    if (state.role !== 'admin' || !state.editMode) return;
    if (!elements.deskEditModalOverlay || !elements.deskEditForm) return;

    const desk = state.desks.find((d) => d.id === deskId);
    if (!desk) return;

    if (elements.deskEditIdInput) {
        elements.deskEditIdInput.value = String(desk.id);
    }
    if (elements.deskEditNameInput) {
        elements.deskEditNameInput.value = desk.name || '';
    }

    fillGroupSelect(elements.deskEditGroupSelect, desk.group ? desk.group.id : null);

    if (elements.deskEditGridXInput) {
        elements.deskEditGridXInput.max = String(GRID_CONFIG.cols);
        elements.deskEditGridXInput.value = String(Number(desk.grid_x) || 1);
    }
    if (elements.deskEditGridYInput) {
        elements.deskEditGridYInput.max = String(GRID_CONFIG.rows);
        elements.deskEditGridYInput.value = String(Number(desk.grid_y) || 1);
    }
    if (elements.deskEditWidthInput) {
        elements.deskEditWidthInput.value = String(Number(desk.width) || 1);
    }
    if (elements.deskEditHeightInput) {
        elements.deskEditHeightInput.value = String(Number(desk.height) || 1);
    }

    if (elements.deskEditEmployeesSelect) {
        elements.deskEditEmployeesSelect.innerHTML = '';
        const selected = new Set(
            (Array.isArray(desk.assignment.employees) ? desk.assignment.employees : []).map((emp) => String(emp.id))
        );
        state.employees.forEach((emp) => {
            const option = document.createElement('option');
            option.value = String(emp.id);
            option.textContent = `${emp.full_name} - ${emp.title}`;
            option.selected = selected.has(option.value);
            elements.deskEditEmployeesSelect.appendChild(option);
        });
    }

    if (elements.deskEditComputerSelect) {
        elements.deskEditComputerSelect.innerHTML = '';
        const emptyOption = document.createElement('option');
        emptyOption.value = '';
        emptyOption.textContent = 'Seciniz';
        elements.deskEditComputerSelect.appendChild(emptyOption);

        const availabilityMap = new Map();
        state.desks.forEach((deskItem) => {
            if (deskItem.assignment && deskItem.assignment.computer) {
                availabilityMap.set(deskItem.assignment.computer.id, deskItem.name);
            }
        });

        state.computers.forEach((pc) => {
            const option = document.createElement('option');
            option.value = String(pc.id);
            const assignedDesk = availabilityMap.get(pc.id);
            if (assignedDesk) {
                option.classList.add('assigned');
            }
            const labelSuffix = assignedDesk ? ` (Masa: ${assignedDesk})` : '';
            option.textContent = `${pc.inventory_number} - ${pc.brand} ${pc.model}${labelSuffix}`;
            elements.deskEditComputerSelect.appendChild(option);
        });

        const selectedComputerId = desk.assignment.computer ? desk.assignment.computer.id : null;
        elements.deskEditComputerSelect.value = selectedComputerId ? String(selectedComputerId) : '';
    }

    openModal(elements.deskEditModalOverlay, elements.deskEditNameInput);
}

async function saveAssignmentUpdate(payload) {
    if (state.role !== 'admin') return;
    try {
        payload.action = 'assignment';
        const updated = await request(`api/desks/index.php?id=${payload.desk_id}`, {
            method: 'PUT',
            body: JSON.stringify(payload)
        });
        updateDeskState(updated);
    } catch (error) {
        alert(error.message);
    }
}

async function vacateDesk(deskId) {
    if (state.role !== 'admin') return;
    try {
        const updated = await request(`api/desks/index.php?id=${deskId}&action=vacate`, {
            method: 'DELETE'
        });
        updateDeskState(updated);
    } catch (error) {
        alert(error.message);
    }
}

async function updateLayout(deskId, payload) {
    if (state.role !== 'admin' || !state.editMode) return;
    try {
        const updated = await request(`api/desks/index.php?id=${deskId}`, {
            method: 'PUT',
            body: JSON.stringify(payload)
        });
        updateDeskState(updated);
    } catch (error) {
        alert(error.message);
    }
}

async function startDrag(event, deskId, card) {
    if (state.role !== 'admin' || !state.editMode || event.button !== 0) {
        return;
    }
    event.preventDefault();
    const desk = state.desks.find((d) => d.id === deskId);
    dragState.active = true;
    dragState.deskId = deskId;
    dragState.card = card;
    dragState.pointerId = event.pointerId ?? null;
    dragState.initialCoords = desk ? { x: desk.grid_x, y: desk.grid_y } : null;
    dragState.pendingCoords = desk ? { x: desk.grid_x, y: desk.grid_y } : null;
    dragState.moved = false;
    dragState.startPointer = { x: event.clientX, y: event.clientY };
    dragState.started = false;
    card.classList.remove('blocked');
    if (dragState.pointerId !== null && typeof card.setPointerCapture === 'function') {
        card.setPointerCapture(dragState.pointerId);
    }
    window.addEventListener('pointermove', handleDrag);
    window.addEventListener('pointerup', endDrag);
}

function handleDrag(event) {
    if (!dragState.active || !dragState.card) return;

    const width = Number(dragState.card.dataset.width) || 1;
    const height = Number(dragState.card.dataset.height) || 1;

    const threshold = 6;
    if (!dragState.started && dragState.startPointer) {
        const dx = event.clientX - dragState.startPointer.x;
        const dy = event.clientY - dragState.startPointer.y;
        if (Math.hypot(dx, dy) < threshold) {
            return;
        }
        dragState.started = true;
        dragState.card.classList.add('dragging');
    }

    if (!dragState.started) {
        return;
    }

    const coords = calculateGridPosition(event, width, height);
    if (!coords) return;

    if (!canPlaceDesk(dragState.deskId, coords.x, coords.y, width, height)) {
        dragState.card.classList.add('blocked');
        return;
    }

    dragState.card.classList.remove('blocked');
    if (!dragState.pendingCoords || coords.x !== dragState.pendingCoords.x || coords.y !== dragState.pendingCoords.y) {
        dragState.pendingCoords = coords;
        dragState.moved = true;
        dragState.card.style.gridColumn = `${coords.x} / span ${width}`;
        dragState.card.style.gridRow = `${coords.y} / span ${height}`;
    }
}

async function endDrag(event) {
    if (!dragState.active) return;
    window.removeEventListener('pointermove', handleDrag);
    window.removeEventListener('pointerup', endDrag);
    const card = dragState.card;
    const pointerId = dragState.pointerId;
    const wasMoved = dragState.moved;
    const wasStarted = dragState.started;
    if (card) {
        if (
            pointerId !== null &&
            typeof card.releasePointerCapture === 'function' &&
            typeof card.hasPointerCapture === 'function' &&
            card.hasPointerCapture(pointerId)
        ) {
            card.releasePointerCapture(pointerId);
        }
        card.classList.remove('dragging');
        card.classList.remove('blocked');
    }

    const coords = dragState.pendingCoords;
    const initial = dragState.initialCoords;
    const desk = state.desks.find((d) => d.id === dragState.deskId);

    dragState.active = false;
    dragState.card = null;
    dragState.pointerId = null;
    dragState.initialCoords = null;
    dragState.pendingCoords = null;
    dragState.startPointer = null;
    dragState.started = false;

    if (!coords || !initial || !desk) {
        renderDesks();
        return;
    }
    if (!wasStarted || !wasMoved || (coords.x === initial.x && coords.y === initial.y)) {
        selectDesk(desk.id);
        return;
    }

    try {
        const updated = await request(`api/desks/index.php?id=${desk.id}`, {
            method: 'PUT',
            body: JSON.stringify({ grid_x: coords.x, grid_y: coords.y })
        });
        updateDeskState(updated);
    } catch (error) {
        alert(error.message);
        renderDesks();
    }
}

function calculateGridPosition(event, deskWidth = 1, deskHeight = 1) {
    if (!elements.grid) return null;
    const rect = elements.grid.getBoundingClientRect();
    const clamp = (value, min, max) => Math.min(Math.max(value, min), max);

    const scale = viewportState.scale || 1;
    const localX = (event.clientX - rect.left) / scale;
    const localY = (event.clientY - rect.top) / scale;

    const step = GRID_CELL_SIZE + GRID_GAP;
    const contentX = localX - GRID_PADDING;
    const contentY = localY - GRID_PADDING;

    const rawCol = Math.floor(contentX / step) + 1;
    const rawRow = Math.floor(contentY / step) + 1;

    const maxX = GRID_CONFIG.cols - Math.max(1, deskWidth) + 1;
    const maxY = GRID_CONFIG.rows - Math.max(1, deskHeight) + 1;

    const x = clamp(rawCol, 1, maxX);
    const y = clamp(rawRow, 1, maxY);
    return { x, y };
}

function updateDeskState(updatedDesk) {
    if (!updatedDesk) return;
    const index = state.desks.findIndex((d) => d.id === updatedDesk.id);
    if (index > -1) {
        state.desks[index] = updatedDesk;
    } else {
        state.desks.push(updatedDesk);
    }
    state.desks.sort((a, b) => (a.grid_y - b.grid_y) || (a.grid_x - b.grid_x));
    renderDesks();
    if (state.selectedDeskId === updatedDesk.id) {
        renderDeskDetails(updatedDesk);
    }
}

function syncEditModeUi() {
    document.body.classList.toggle('edit-mode', state.editMode);
    if (elements.editModeBtn) {
        elements.editModeBtn.classList.toggle('active', state.editMode);
        elements.editModeBtn.textContent = state.editMode ? 'Edit: Acik' : 'Edit';
    }
    if (elements.editLockIndicator) {
        elements.editLockIndicator.hidden = Boolean(state.editMode);
        elements.editLockIndicator.title =
            state.role === 'admin' ? 'Duzenleme kapali' : 'Yonetici rolunde duzenleme kilitli';
    }
}

function setEditMode(enabled) {
    if (state.role !== 'admin') {
        state.editMode = false;
    } else {
        state.editMode = Boolean(enabled);
    }
    syncEditModeUi();
    if (!state.editMode && elements.deskEditModalOverlay && !elements.deskEditModalOverlay.hidden) {
        closeModal(elements.deskEditModalOverlay);
    }

    const selected = state.desks.find((d) => d.id === state.selectedDeskId);
    renderDeskDetails(selected || null);
}

function isFullscreenActive() {
    return Boolean(document.fullscreenElement);
}

async function toggleFullscreen() {
    if (!elements.layoutPanel) return;

    try {
        if (!isFullscreenActive()) {
            if (typeof elements.layoutPanel.requestFullscreen === 'function') {
                await elements.layoutPanel.requestFullscreen();
            }
        } else if (typeof document.exitFullscreen === 'function') {
            await document.exitFullscreen();
        }
    } catch (_) {
        // ignore
    }
}

function syncFullscreenUi() {
    if (!elements.fullscreenBtn) return;
    const active = isFullscreenActive();
    elements.fullscreenBtn.textContent = active ? 'Tam Ekran Cik' : 'Tam Ekran';
    elements.fullscreenBtn.classList.toggle('active', active);
}

wireModalOverlay(elements.deskModalOverlay);
wireModalOverlay(elements.groupModalOverlay);
wireModalOverlay(elements.groupEditModalOverlay);
wireModalOverlay(elements.deskEditModalOverlay);

window.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape') return;
    if (elements.deskModalOverlay && !elements.deskModalOverlay.hidden) {
        closeModal(elements.deskModalOverlay);
    }
    if (elements.groupModalOverlay && !elements.groupModalOverlay.hidden) {
        closeModal(elements.groupModalOverlay);
    }
    if (elements.groupEditModalOverlay && !elements.groupEditModalOverlay.hidden) {
        closeModal(elements.groupEditModalOverlay);
    }
    if (elements.deskEditModalOverlay && !elements.deskEditModalOverlay.hidden) {
        closeModal(elements.deskEditModalOverlay);
    }
});

elements.editModeBtn?.addEventListener('click', () => {
    if (state.role !== 'admin') return;
    setEditMode(!state.editMode);
});

elements.fullscreenBtn?.addEventListener('click', () => {
    toggleFullscreen();
});

document.addEventListener('fullscreenchange', syncFullscreenUi);
syncFullscreenUi();
syncEditModeUi();

elements.grid?.addEventListener('click', (event) => {
    if (event.target !== elements.grid) return;
    deselectDesk();
});

elements.addDeskBtn?.addEventListener('click', () => {
    if (state.role !== 'admin') return;
    fillGroupSelect(elements.deskGroupSelect);
    if (elements.deskNameInput) {
        elements.deskNameInput.value = '';
    }
    if (elements.deskWidthInput) {
        elements.deskWidthInput.value = '1';
    }
    if (elements.deskHeightInput) {
        elements.deskHeightInput.value = '1';
    }
    openModal(elements.deskModalOverlay, elements.deskNameInput);
});

elements.addGroupBtn?.addEventListener('click', () => {
    if (state.role !== 'admin') return;
    if (elements.groupNameInput) {
        elements.groupNameInput.value = '';
    }
    openModal(elements.groupModalOverlay, elements.groupNameInput);
});

elements.editGroupsBtn?.addEventListener('click', () => {
    if (state.role !== 'admin') return;
    renderGroupEditModal();
    openModal(elements.groupEditModalOverlay);
});

elements.groupColorInput?.addEventListener('input', () => {
    if (!elements.groupColorHexInput || !elements.groupColorInput) return;
    elements.groupColorHexInput.value = elements.groupColorInput.value.toLowerCase();
});

elements.groupColorHexInput?.addEventListener('input', () => {
    if (!elements.groupColorHexInput || !elements.groupColorInput) return;
    const value = elements.groupColorHexInput.value.trim();
    if (/^#[0-9a-fA-F]{6}$/.test(value)) {
        elements.groupColorHexInput.value = value.toLowerCase();
        elements.groupColorInput.value = value;
    }
});

elements.deskCreateForm?.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (state.role !== 'admin') return;

    const name = elements.deskNameInput ? elements.deskNameInput.value.trim() : '';
    if (!name) return;

    const widthValue = elements.deskWidthInput ? Number(elements.deskWidthInput.value) : 1;
    const heightValue = elements.deskHeightInput ? Number(elements.deskHeightInput.value) : 1;
    const width = Number.isFinite(widthValue) ? widthValue : 1;
    const height = Number.isFinite(heightValue) ? heightValue : 1;

    if (width < 1 || width > 3 || height < 1 || height > 3) {
        alert('Masa boyutu 1-3 araliginda olmali.');
        return;
    }

    const coords = findFirstFreeCell(width, height);
    const groupIdValue = elements.deskGroupSelect ? elements.deskGroupSelect.value : '';
    const groupId = groupIdValue ? Number(groupIdValue) : null;

    try {
        const desk = await request('api/desks/index.php', {
            method: 'POST',
            body: JSON.stringify({
                name,
                grid_x: coords.x,
                grid_y: coords.y,
                width,
                height,
                group_id: groupId
            })
        });
        closeModal(elements.deskModalOverlay);
        elements.deskCreateForm.reset();
        fillGroupSelect(elements.deskGroupSelect);
        updateDeskState(desk);
        selectDesk(desk.id);
    } catch (error) {
        alert(error.message);
    }
});

elements.groupCreateForm?.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (state.role !== 'admin') return;

    const name = elements.groupNameInput ? elements.groupNameInput.value.trim() : '';
    const colorHex = elements.groupColorHexInput
        ? elements.groupColorHexInput.value.trim().toLowerCase()
        : elements.groupColorInput
          ? elements.groupColorInput.value.trim().toLowerCase()
          : '';

    if (!name) return;
    if (!/^#[0-9a-f]{6}$/.test(colorHex)) {
        alert('Renk kodu gecersiz (#RRGGBB).');
        return;
    }

    try {
        const group = await request('api/groups/index.php', {
            method: 'POST',
            body: JSON.stringify({ name, color_hex: colorHex })
        });
        state.groups.push(group);
        state.groups.sort((a, b) => String(a.name).localeCompare(String(b.name)));
        renderGroupLegend();
        if (elements.groupEditModalOverlay && !elements.groupEditModalOverlay.hidden) {
            renderGroupEditModal();
        }

        const selected = state.desks.find((d) => d.id === state.selectedDeskId);
        if (selected) {
            renderDeskDetails(selected);
        }

        closeModal(elements.groupModalOverlay);
        elements.groupCreateForm.reset();
        if (elements.groupColorInput) {
            elements.groupColorInput.value = '#3b6ea8';
        }
        if (elements.groupColorHexInput) {
            elements.groupColorHexInput.value = '#3b6ea8';
        }
        fillGroupSelect(elements.deskGroupSelect, group.id);
    } catch (error) {
        alert(error.message);
    }
});

function setEquals(a, b) {
    if (a.size !== b.size) return false;
    for (const value of a) {
        if (!b.has(value)) return false;
    }
    return true;
}

elements.deskEditForm?.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (state.role !== 'admin') return;

    if (!state.editMode) {
        alert('Duzenleme modu kapali. Edit butonunu acin.');
        return;
    }

    const deskId = elements.deskEditIdInput ? Number(elements.deskEditIdInput.value) : 0;
    if (!deskId) return;

    const currentDesk = state.desks.find((desk) => desk.id === deskId);
    if (!currentDesk) {
        alert('Masa bulunamadi.');
        return;
    }

    const name = elements.deskEditNameInput ? elements.deskEditNameInput.value.trim() : '';
    if (!name) {
        alert('Masa adi zorunlu.');
        return;
    }

    const gridX = elements.deskEditGridXInput ? Number(elements.deskEditGridXInput.value) : Number(currentDesk.grid_x);
    const gridY = elements.deskEditGridYInput ? Number(elements.deskEditGridYInput.value) : Number(currentDesk.grid_y);
    const width = elements.deskEditWidthInput ? Number(elements.deskEditWidthInput.value) : Number(currentDesk.width);
    const height = elements.deskEditHeightInput ? Number(elements.deskEditHeightInput.value) : Number(currentDesk.height);

    if (!Number.isFinite(gridX) || !Number.isFinite(gridY) || !Number.isFinite(width) || !Number.isFinite(height)) {
        alert('Grid/boyut degerleri gecersiz.');
        return;
    }

    if (!canPlaceDesk(deskId, gridX, gridY, width, height)) {
        alert('Bu konumda baska bir masa var veya sinir disi.');
        return;
    }

    const groupValue = elements.deskEditGroupSelect ? elements.deskEditGroupSelect.value : '';
    const groupId = groupValue ? Number(groupValue) : null;

    const selectedEmployeeIds = elements.deskEditEmployeesSelect
        ? Array.from(elements.deskEditEmployeesSelect.selectedOptions).map((option) => Number(option.value))
        : [];

    const computerValue = elements.deskEditComputerSelect ? elements.deskEditComputerSelect.value : '';
    const computerId = computerValue ? Number(computerValue) : null;

    const currentEmployeeIds = new Set(
        (Array.isArray(currentDesk.assignment.employees) ? currentDesk.assignment.employees : []).map((emp) =>
            String(emp.id)
        )
    );
    const nextEmployeeIds = new Set(selectedEmployeeIds.filter((id) => Number.isFinite(id) && id > 0).map(String));

    const currentComputerId = currentDesk.assignment.computer ? Number(currentDesk.assignment.computer.id) : null;
    const currentGroupId = currentDesk.group ? Number(currentDesk.group.id) : null;

    const deskFieldsChanged =
        String(currentDesk.name) !== name ||
        Number(currentDesk.grid_x) !== gridX ||
        Number(currentDesk.grid_y) !== gridY ||
        Number(currentDesk.width) !== width ||
        Number(currentDesk.height) !== height ||
        (Number.isFinite(currentGroupId) ? currentGroupId : null) !== (Number.isFinite(groupId) ? groupId : null);

    const employeesChanged = !setEquals(currentEmployeeIds, nextEmployeeIds);
    const computerChanged = (Number.isFinite(currentComputerId) ? currentComputerId : null) !== (Number.isFinite(computerId) ? computerId : null);

    const disable = (value) => {
        if (elements.deskEditSaveBtn) elements.deskEditSaveBtn.disabled = value;
        if (elements.deskVacateBtn) elements.deskVacateBtn.disabled = value;
        if (elements.deskDeleteBtn) elements.deskDeleteBtn.disabled = value;
    };

    disable(true);
    try {
        if (deskFieldsChanged) {
            const updated = await request(`api/desks/index.php?id=${deskId}`, {
                method: 'PUT',
                body: JSON.stringify({
                    name,
                    grid_x: gridX,
                    grid_y: gridY,
                    width,
                    height,
                    group_id: groupId
                })
            });
            updateDeskState(updated);
        }

        if (employeesChanged) {
            const updated = await request(`api/desks/index.php?id=${deskId}`, {
                method: 'PUT',
                body: JSON.stringify({
                    action: 'assignment',
                    desk_id: deskId,
                    employee_ids: Array.from(nextEmployeeIds).map((id) => Number(id))
                })
            });
            updateDeskState(updated);
        }

        if (computerChanged) {
            const updated = await request(`api/desks/index.php?id=${deskId}`, {
                method: 'PUT',
                body: JSON.stringify({
                    action: 'assignment',
                    desk_id: deskId,
                    computer_id: computerId
                })
            });
            updateDeskState(updated);
        }

        closeModal(elements.deskEditModalOverlay);
        selectDesk(deskId);
    } catch (error) {
        alert(error.message);
    } finally {
        disable(false);
    }
});

elements.deskVacateBtn?.addEventListener('click', async () => {
    if (state.role !== 'admin') return;
    const deskId = elements.deskEditIdInput ? Number(elements.deskEditIdInput.value) : 0;
    if (!deskId) return;
    if (!confirm('Masayi bosaltmak istiyor musunuz?')) return;

    if (elements.deskVacateBtn) elements.deskVacateBtn.disabled = true;
    try {
        const updated = await request(`api/desks/index.php?id=${deskId}&action=vacate`, { method: 'DELETE' });
        updateDeskState(updated);
        closeModal(elements.deskEditModalOverlay);
        selectDesk(deskId);
    } catch (error) {
        alert(error.message);
    } finally {
        if (elements.deskVacateBtn) elements.deskVacateBtn.disabled = false;
    }
});

elements.deskDeleteBtn?.addEventListener('click', async () => {
    if (state.role !== 'admin') return;
    const deskId = elements.deskEditIdInput ? Number(elements.deskEditIdInput.value) : 0;
    if (!deskId) return;
    if (!confirm('Masayi silmek istiyor musunuz?')) return;

    if (elements.deskDeleteBtn) elements.deskDeleteBtn.disabled = true;
    try {
        await request(`api/desks/index.php?id=${deskId}`, { method: 'DELETE' });
        state.desks = state.desks.filter((desk) => desk.id !== deskId);
        closeModal(elements.deskEditModalOverlay);
        if (state.selectedDeskId === deskId) {
            deselectDesk();
        } else {
            renderDesks();
        }
    } catch (error) {
        alert(error.message);
    } finally {
        if (elements.deskDeleteBtn) elements.deskDeleteBtn.disabled = false;
    }
});

function pad2(value) {
    return String(value).padStart(2, '0');
}

function formatDateTime(value) {
    const date = value instanceof Date ? value : new Date(value);
    return `${pad2(date.getDate())}.${pad2(date.getMonth() + 1)}.${date.getFullYear()} ${pad2(date.getHours())}:${pad2(date.getMinutes())}`;
}

function formatTimestamp(value) {
    const date = value instanceof Date ? value : new Date(value);
    return `${date.getFullYear()}${pad2(date.getMonth() + 1)}${pad2(date.getDate())}_${pad2(date.getHours())}${pad2(date.getMinutes())}${pad2(date.getSeconds())}`;
}

function mmToPx(mm, dpi) {
    return (mm / 25.4) * dpi;
}

function normalizeHexColor(value, fallback = '#000000') {
    if (typeof value !== 'string') return fallback;
    const trimmed = value.trim();
    if (/^#[0-9a-fA-F]{6}$/.test(trimmed)) return trimmed.toLowerCase();
    if (/^[0-9a-fA-F]{6}$/.test(trimmed)) return `#${trimmed}`.toLowerCase();
    return fallback;
}

function pickTextColor(backgroundHex) {
    const hex = normalizeHexColor(backgroundHex, '#000000').slice(1);
    const r = parseInt(hex.slice(0, 2), 16) / 255;
    const g = parseInt(hex.slice(2, 4), 16) / 255;
    const b = parseInt(hex.slice(4, 6), 16) / 255;
    const srgb = [r, g, b].map((v) => (v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4)));
    const luminance = 0.2126 * srgb[0] + 0.7152 * srgb[1] + 0.0722 * srgb[2];
    return luminance < 0.45 ? '#ffffff' : '#111111';
}

let captureCssCache = null;

function getCaptureCssText() {
    if (captureCssCache !== null) return captureCssCache;
    let cssText = '';
    for (const sheet of Array.from(document.styleSheets)) {
        try {
            const rules = sheet.cssRules;
            if (!rules) continue;
            for (const rule of Array.from(rules)) {
                cssText += rule.cssText + '\n';
            }
        } catch (error) {
            // Cross-origin stylesheet olabilir; export icin atla.
        }
    }
    captureCssCache = cssText;
    return cssText;
}

function captureElementAsImage(element, width, height, scale = 1, extraCss = '') {
    const clone = element.cloneNode(true);
    clone.style.transform = 'none';
    clone.style.transformOrigin = 'top left';
    clone.style.width = `${width}px`;
    clone.style.height = `${height}px`;

    const serializer = new XMLSerializer();
    const serialized = serializer.serializeToString(clone);
    const cssText = getCaptureCssText();
    const mergedCss = `${cssText}\n${extraCss || ''}`;

    const scaledWidth = Math.max(1, Math.round(width * scale));
    const scaledHeight = Math.max(1, Math.round(height * scale));

    const svg =
        '<?xml version="1.0" encoding="UTF-8"?>' +
        `<svg xmlns="http://www.w3.org/2000/svg" width="${scaledWidth}" height="${scaledHeight}" viewBox="0 0 ${width} ${height}">` +
        `<foreignObject x="0" y="0" width="${width}" height="${height}">` +
        `<html xmlns="http://www.w3.org/1999/xhtml">` +
        `<head><meta charset="utf-8"/><style>${mergedCss}</style></head>` +
        `<body style="margin:0;padding:0;background:#fff;">${serialized}</body>` +
        `</html>` +
        `</foreignObject>` +
        `</svg>`;

    const url = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(svg);

    return new Promise((resolve, reject) => {
        const img = new Image();
        img.crossOrigin = 'anonymous';
        img.onload = () => resolve(img);
        img.onerror = () => reject(new Error('Editor goruntusu yakalanamadi.'));
        img.src = url;
    });
}

function computeDeskCropCells(desks, marginCells) {
    const totalCols = GRID_CONFIG.cols;
    const totalRows = GRID_CONFIG.rows;

    let hasDesk = false;
    let minX = totalCols;
    let minY = totalRows;
    let maxX = 1;
    let maxY = 1;

    desks.forEach((desk) => {
        if (!desk) return;
        const x = Number(desk.grid_x) || 1;
        const y = Number(desk.grid_y) || 1;
        const w = Math.max(1, Number(desk.width) || 1);
        const h = Math.max(1, Number(desk.height) || 1);

        if (x < 1 || y < 1) return;
        if (x > totalCols || y > totalRows) return;

        hasDesk = true;
        minX = Math.min(minX, x);
        minY = Math.min(minY, y);
        maxX = Math.max(maxX, x + w - 1);
        maxY = Math.max(maxY, y + h - 1);
    });

    if (!hasDesk) {
        return { minX: 1, minY: 1, width: totalCols, height: totalRows };
    }

    minX = Math.max(1, minX - marginCells);
    minY = Math.max(1, minY - marginCells);
    maxX = Math.min(totalCols, maxX + marginCells);
    maxY = Math.min(totalRows, maxY + marginCells);

    return {
        minX,
        minY,
        width: Math.max(1, maxX - minX + 1),
        height: Math.max(1, maxY - minY + 1)
    };
}

async function exportLayoutAsPng(paper = 'A4') {
    if (!elements.grid) {
        alert('Grid bulunamadi.');
        return;
    }

    const dpi = 200;
    const paperSpec = paper === 'A3'
        ? { widthMm: 420, heightMm: 297 }
        : { widthMm: 297, heightMm: 210 };

    const output = document.createElement('canvas');
    output.width = Math.round(mmToPx(paperSpec.widthMm, dpi));
    output.height = Math.round(mmToPx(paperSpec.heightMm, dpi));

    const outCtx = output.getContext('2d', { alpha: false });
    if (!outCtx) {
        alert('PNG cikti olusturulamadi (Canvas desteklenmiyor).');
        return;
    }

    outCtx.fillStyle = '#ffffff';
    outCtx.fillRect(0, 0, output.width, output.height);

    const now = new Date();
    const margin = Math.round(mmToPx(10, dpi));

    const contentX = margin;
    const contentW = output.width - margin * 2;
    let cursorY = margin;

    // Baslik (yatay)
    const headerH = Math.round(mmToPx(14, dpi));
    const headerPadX = Math.round(mmToPx(4, dpi));

    outCtx.fillStyle = '#2b2b2b';
    outCtx.fillRect(contentX, cursorY, contentW, headerH);
    outCtx.strokeStyle = 'rgba(0,0,0,0.35)';
    outCtx.lineWidth = 1;
    outCtx.strokeRect(contentX + 0.5, cursorY + 0.5, contentW - 1, headerH - 1);

    const title = 'Masa Yerlesim Plani';
    const meta = `Olusturma: ${formatDateTime(now)}`;

    outCtx.textBaseline = 'middle';
    outCtx.fillStyle = '#ffffff';
    outCtx.font = `bold ${Math.round(headerH * 0.45)}px Arial`;
    outCtx.textAlign = 'left';
    outCtx.fillText(title, contentX + headerPadX, cursorY + headerH / 2);

    outCtx.font = `bold ${Math.round(headerH * 0.32)}px Arial`;
    outCtx.textAlign = 'right';
    outCtx.fillText(meta, contentX + contentW - headerPadX, cursorY + headerH / 2);

    cursorY += headerH + Math.round(mmToPx(5, dpi));

    // Kategoriler (Gruplar)
    const groups = Array.isArray(state.groups) ? [...state.groups] : [];
    groups.sort((a, b) => String(a.name).localeCompare(String(b.name), 'tr'));
    if (groups.length) {
        const rowH = Math.round(mmToPx(8, dpi));
        const gapX = Math.round(mmToPx(3, dpi));
        const gapY = Math.round(mmToPx(3, dpi));
        const padX = Math.round(mmToPx(4, dpi));

        outCtx.font = `bold ${Math.round(rowH * 0.42)}px Arial`;
        outCtx.textAlign = 'left';
        outCtx.textBaseline = 'middle';
        outCtx.fillStyle = '#111111';

        const label = 'Gruplar:';
        const labelW = Math.ceil(outCtx.measureText(label).width);
        let x = contentX;
        let y = cursorY;

        outCtx.fillText(label, x, y + rowH / 2);
        x += labelW + Math.round(mmToPx(5, dpi));

        const maxBlockW = Math.round(mmToPx(60, dpi));
        groups.forEach((group) => {
            const name = group && group.name ? String(group.name).trim() : '';
            if (!name) return;
            const bg = normalizeHexColor(group.color_hex, '#b07d45');

            const textW = Math.ceil(outCtx.measureText(name).width);
            const blockW = Math.min(maxBlockW, textW + padX * 2);

            if (x + blockW > contentX + contentW) {
                x = contentX;
                y += rowH + gapY;
            }

            outCtx.fillStyle = bg;
            outCtx.fillRect(x, y, blockW, rowH);
            outCtx.strokeStyle = 'rgba(0,0,0,0.25)';
            outCtx.lineWidth = 1;
            outCtx.strokeRect(x + 0.5, y + 0.5, blockW - 1, rowH - 1);

            outCtx.fillStyle = pickTextColor(bg);
            outCtx.textAlign = 'center';
            outCtx.fillText(name, x + blockW / 2, y + rowH / 2);

            x += blockW + gapX;
        });

        cursorY = y + rowH + Math.round(mmToPx(6, dpi));
    }

    const gridRect = elements.grid.getBoundingClientRect();
    const currentScale = viewportState.scale || 1;
    const baseWidth = Math.max(1, gridRect.width / currentScale);
    const baseHeight = Math.max(1, gridRect.height / currentScale);

    const desks = Array.isArray(state.desks) ? state.desks : [];
    const cropCells = computeDeskCropCells(desks, 2);

    const step = GRID_CELL_SIZE + GRID_GAP;
    let cropLeft = GRID_PADDING + (cropCells.minX - 1) * step;
    let cropTop = GRID_PADDING + (cropCells.minY - 1) * step;
    let cropWidth = cropCells.width * GRID_CELL_SIZE + (cropCells.width - 1) * GRID_GAP;
    let cropHeight = cropCells.height * GRID_CELL_SIZE + (cropCells.height - 1) * GRID_GAP;

    cropLeft = Math.max(0, Math.min(baseWidth, cropLeft));
    cropTop = Math.max(0, Math.min(baseHeight, cropTop));
    cropWidth = Math.max(1, Math.min(baseWidth - cropLeft, cropWidth));
    cropHeight = Math.max(1, Math.min(baseHeight - cropTop, cropHeight));

    const captureScale = 2;
    const exportCss = `
        #deskGrid { border-radius: 0 !important; box-shadow: none !important; }
        #deskGrid::after { content: none !important; display: none !important; }
    `;
    const img = await captureElementAsImage(elements.grid, baseWidth, baseHeight, captureScale, exportCss);

    const scaleX = img.width / baseWidth;
    const scaleY = img.height / baseHeight;
    const scale = Math.min(scaleX, scaleY);

    const sx = Math.round(cropLeft * scale);
    const sy = Math.round(cropTop * scale);
    const sw = Math.round(cropWidth * scale);
    const sh = Math.round(cropHeight * scale);

    const rotated = document.createElement('canvas');
    rotated.width = Math.max(1, sh);
    rotated.height = Math.max(1, sw);

    const rotCtx = rotated.getContext('2d', { alpha: false });
    if (!rotCtx) {
        alert('PNG cikti olusturulamadi (Canvas desteklenmiyor).');
        return;
    }
    rotCtx.fillStyle = '#ffffff';
    rotCtx.fillRect(0, 0, rotated.width, rotated.height);

    rotCtx.translate(rotated.width, 0);
    rotCtx.rotate(Math.PI / 2);
    rotCtx.drawImage(img, sx, sy, sw, sh, 0, 0, sw, sh);

    const maxW = output.width - margin * 2;
    const maxH = output.height - margin - cursorY;
    const fit = Math.min(maxW / rotated.width, maxH / rotated.height);
    const drawW = rotated.width * fit;
    const drawH = rotated.height * fit;
    const dx = contentX + (maxW - drawW) / 2;
    const dy = cursorY + (maxH - drawH) / 2;
    outCtx.drawImage(rotated, dx, dy, drawW, drawH);

    output.toBlob(
        (blob) => {
            if (!blob) {
                alert('PNG cikti olusturulamadi.');
                return;
            }
            const url = URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = url;
            link.download = `deskmap_${paper}_${formatTimestamp(now)}.png`;
            document.body.appendChild(link);
            link.click();
            link.remove();
            URL.revokeObjectURL(url);
        },
        'image/png',
        1
    );
}

elements.exportExcelBtn?.addEventListener('click', () => {
    window.location.href = 'export/desks.php';
});

elements.exportPngA4Btn?.addEventListener('click', () => {
    exportLayoutAsPng('A4').catch((error) => {
        console.error(error);
        alert(error.message || 'PNG cikti olusturulamadi.');
    });
});

elements.exportPngA3Btn?.addEventListener('click', () => {
    exportLayoutAsPng('A3').catch((error) => {
        console.error(error);
        alert(error.message || 'PNG cikti olusturulamadi.');
    });
});

elements.zoomInBtn?.addEventListener('click', () => adjustZoom(0.1));
elements.zoomOutBtn?.addEventListener('click', () => adjustZoom(-0.1));
elements.zoomResetBtn?.addEventListener('click', () => resetZoom());
elements.viewport?.addEventListener('pointerdown', startPan);
elements.viewport?.addEventListener('wheel', handleWheelZoom, { passive: false });
window.addEventListener('resize', () => {
    clampViewportOffsets();
    applyViewportTransform();
});

requestAnimationFrame(centerViewport);
loadInitialData();
