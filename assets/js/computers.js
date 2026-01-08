const initialRole = document.body && document.body.dataset && document.body.dataset.role
    ? String(document.body.dataset.role).toLowerCase()
    : 'viewer';
const state = {
    role: initialRole === 'admin' ? 'admin' : 'viewer',
    templates: [],
    templatesError: null,
    templateEditIndex: null,
    computers: []
};

const elements = {
    templateList: document.getElementById('templateList'),
    manageTemplatesBtn: document.getElementById('manageTemplatesBtn'),
    templateModalOverlay: document.getElementById('templateModalOverlay'),
    templateManageList: document.getElementById('templateManageList'),
    templateCreateForm: document.getElementById('templateCreateForm'),
    tplResetBtn: document.getElementById('tplResetBtn'),
    tplSubmitBtn: document.getElementById('tplSubmitBtn'),
    tplCancelEditBtn: document.getElementById('tplCancelEditBtn'),
    tplEditIndexInput: document.getElementById('tplEditIndexInput'),
    tplFormTitle: document.getElementById('tplFormTitle'),
    form: document.getElementById('computerForm'),
    tableBody: document.getElementById('computerTableBody'),
    resetBtn: document.getElementById('resetFormBtn'),
    inputs: {
        inventory: document.getElementById('inventoryInput'),
        serial: document.getElementById('serialInput'),
        brand: document.getElementById('brandInput'),
        model: document.getElementById('modelInput'),
        cpu: document.getElementById('cpuInput'),
        ram: document.getElementById('ramInput'),
        disk: document.getElementById('diskInput'),
        os: document.getElementById('osInput')
    },
    tplInputs: {
        name: document.getElementById('tplNameInput'),
        brand: document.getElementById('tplBrandInput'),
        model: document.getElementById('tplModelInput'),
        cpu: document.getElementById('tplCpuInput'),
        ram: document.getElementById('tplRamInput'),
        disk: document.getElementById('tplDiskInput'),
        os: document.getElementById('tplOsInput')
    }
};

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
    if (overlay === elements.templateModalOverlay) {
        elements.templateCreateForm?.reset();
        setTemplateEditMode(null);
        renderManageTemplates();
    }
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

async function loadTemplates(options = {}) {
    const { alertOnError = false } = options || {};
    state.templatesError = null;
    try {
        state.templates = await request('api/computer_templates/index.php');
    } catch (error) {
        console.error('Template load error:', error);
        state.templates = [];
        state.templatesError = error.message || 'Sablon yuklenemedi';
        if (alertOnError) {
            alert(state.templatesError);
        }
    }
    renderTemplates();
    renderManageTemplates();
    return state.templatesError === null;
}

async function loadComputers() {
    try {
        state.computers = await request('api/computers/index.php');
        renderComputers();
    } catch (error) {
        console.error(error);
        renderComputers(error.message);
    }
}

function renderTemplates() {
    if (!elements.templateList) return;
    if (state.templatesError) {
        elements.templateList.innerHTML = `<p class="muted">${escapeHtml(state.templatesError)}</p>`;
        return;
    }
    if (!state.templates.length) {
        elements.templateList.innerHTML = '<p class="muted">Tanimli sablon yok.</p>';
        return;
    }
    elements.templateList.innerHTML = state.templates
        .map(
            (template, index) => `
            <article class="template-card" data-index="${index}">
                <h4>${escapeHtml(template.name)}</h4>
                <ul>
                    <li>${escapeHtml(template.brand)} ${escapeHtml(template.model)}</li>
                    <li>${escapeHtml(template.cpu)}</li>
                    <li>${escapeHtml(template.ram)} / ${escapeHtml(template.disk)}</li>
                    <li>${escapeHtml(template.os)}</li>
                </ul>
                <button type="button" class="ghost-btn" data-action="apply" data-index="${index}">
                    Sablonu Kullan
                </button>
            </article>
        `
        )
        .join('');

    elements.templateList.querySelectorAll('[data-action="apply"]').forEach((button) => {
        button.addEventListener('click', () => {
            const template = state.templates[Number(button.dataset.index)];
            applyTemplate(template);
        });
    });
}

function renderManageTemplates() {
    if (!elements.templateManageList) return;

    if (state.templatesError) {
        elements.templateManageList.innerHTML = `<p class="muted">${escapeHtml(state.templatesError)}</p>`;
        return;
    }
    if (!state.templates.length) {
        elements.templateManageList.innerHTML = '<p class="muted">Tanimli sablon yok.</p>';
        return;
    }

    elements.templateManageList.innerHTML = state.templates
        .map(
            (template, index) => `
            <article class="template-card ${state.templateEditIndex === index ? 'editing' : ''}" data-index="${index}">
                <h4>${escapeHtml(template.name)}</h4>
                <ul>
                    <li>${escapeHtml(template.brand)} ${escapeHtml(template.model)}</li>
                    <li>${escapeHtml(template.cpu)}</li>
                    <li>${escapeHtml(template.ram)} / ${escapeHtml(template.disk)}</li>
                    <li>${escapeHtml(template.os)}</li>
                </ul>
                <div class="template-manage-actions">
                    <button type="button" class="ghost-btn" data-action="edit-template" data-index="${index}">Duzenle</button>
                    <button type="button" class="danger-btn" data-action="delete-template" data-index="${index}">Sil</button>
                </div>
            </article>
        `
        )
        .join('');
}

function setTemplateEditMode(index) {
    state.templateEditIndex = Number.isFinite(index) ? index : null;

    if (elements.tplEditIndexInput) {
        elements.tplEditIndexInput.value = state.templateEditIndex === null ? '' : String(state.templateEditIndex);
    }

    if (elements.tplFormTitle) {
        elements.tplFormTitle.textContent = state.templateEditIndex === null ? 'Yeni Sablon' : 'Sablon Duzenle';
    }

    if (elements.tplSubmitBtn) {
        elements.tplSubmitBtn.textContent = state.templateEditIndex === null ? 'Ekle' : 'Kaydet';
    }

    if (elements.tplCancelEditBtn) {
        elements.tplCancelEditBtn.hidden = state.templateEditIndex === null;
    }
}

function fillTemplateForm(template) {
    if (!template) return;
    if (elements.tplInputs.name) elements.tplInputs.name.value = template.name ?? '';
    if (elements.tplInputs.brand) elements.tplInputs.brand.value = template.brand ?? '';
    if (elements.tplInputs.model) elements.tplInputs.model.value = template.model ?? '';
    if (elements.tplInputs.cpu) elements.tplInputs.cpu.value = template.cpu ?? '';
    if (elements.tplInputs.ram) elements.tplInputs.ram.value = template.ram ?? '';
    if (elements.tplInputs.disk) elements.tplInputs.disk.value = template.disk ?? '';
    if (elements.tplInputs.os) elements.tplInputs.os.value = template.os ?? '';
}

function applyTemplate(template) {
    if (!template) return;
    elements.inputs.brand.value = template.brand;
    elements.inputs.model.value = template.model;
    elements.inputs.cpu.value = template.cpu;
    elements.inputs.ram.value = template.ram;
    elements.inputs.disk.value = template.disk;
    elements.inputs.os.value = template.os;
}

function renderComputers(errorMessage) {
    if (!elements.tableBody) return;
    if (errorMessage) {
        elements.tableBody.innerHTML = `
            <tr>
                <td colspan="8" class="muted center">${errorMessage}</td>
            </tr>
        `;
        return;
    }
    if (!state.computers.length) {
        elements.tableBody.innerHTML = `
            <tr>
                <td colspan="8" class="muted center">Kayitli bilgisayar yok.</td>
            </tr>
        `;
        return;
    }

    elements.tableBody.innerHTML = state.computers
        .map(
            (pc) => `
            <tr>
                <td>${pc.inventory_number}</td>
                <td>${pc.serial_number ? pc.serial_number : '-'}</td>
                <td>${pc.brand}</td>
                <td>${pc.model}</td>
                <td>${pc.cpu}</td>
                <td>${pc.ram}</td>
                <td>${pc.disk}</td>
                <td>${pc.os}</td>
            </tr>
        `
        )
        .join('');
}

elements.form?.addEventListener('submit', async (event) => {
    event.preventDefault();
    const serialValue = elements.inputs.serial.value.trim();
    const payload = {
        inventory_number: elements.inputs.inventory.value.trim(),
        serial_number: serialValue ? serialValue : null,
        brand: elements.inputs.brand.value.trim(),
        model: elements.inputs.model.value.trim(),
        cpu: elements.inputs.cpu.value.trim(),
        ram: elements.inputs.ram.value.trim(),
        disk: elements.inputs.disk.value.trim(),
        os: elements.inputs.os.value.trim()
    };

    try {
        await request('api/computers/index.php', {
            method: 'POST',
            body: JSON.stringify(payload)
        });
        await loadComputers();
        elements.form.reset();
        applyTemplate({
            brand: '',
            model: '',
            cpu: '',
            ram: '',
            disk: '',
            os: ''
        });
        alert('Bilgisayar kaydedildi');
    } catch (error) {
        alert(error.message);
    }
});

elements.resetBtn?.addEventListener('click', () => {
    elements.form?.reset();
});

wireModalOverlay(elements.templateModalOverlay);

elements.manageTemplatesBtn?.addEventListener('click', async () => {
    if (state.role !== 'admin') return;
    elements.templateCreateForm?.reset();
    setTemplateEditMode(null);
    await loadTemplates({ alertOnError: true });
    openModal(elements.templateModalOverlay, elements.tplInputs.name);
});

elements.tplResetBtn?.addEventListener('click', () => {
    elements.templateCreateForm?.reset();
    setTemplateEditMode(null);
    renderManageTemplates();
});

elements.tplCancelEditBtn?.addEventListener('click', () => {
    elements.templateCreateForm?.reset();
    setTemplateEditMode(null);
    renderManageTemplates();
});

elements.templateCreateForm?.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (state.role !== 'admin') return;

    const payload = {
        name: elements.tplInputs.name ? elements.tplInputs.name.value.trim() : '',
        brand: elements.tplInputs.brand ? elements.tplInputs.brand.value.trim() : '',
        model: elements.tplInputs.model ? elements.tplInputs.model.value.trim() : '',
        cpu: elements.tplInputs.cpu ? elements.tplInputs.cpu.value.trim() : '',
        ram: elements.tplInputs.ram ? elements.tplInputs.ram.value.trim() : '',
        disk: elements.tplInputs.disk ? elements.tplInputs.disk.value.trim() : '',
        os: elements.tplInputs.os ? elements.tplInputs.os.value.trim() : ''
    };

    if (!payload.name) return;

    try {
        const editIndex = state.templateEditIndex;
        const isEdit = editIndex !== null && Number.isFinite(editIndex);

        state.templates = await request(
            isEdit ? `api/computer_templates/index.php?index=${editIndex}` : 'api/computer_templates/index.php',
            {
                method: isEdit ? 'PUT' : 'POST',
                body: JSON.stringify(payload)
            }
        );
        state.templatesError = null;
        renderTemplates();
        renderManageTemplates();
        elements.templateCreateForm.reset();
        setTemplateEditMode(null);
        alert(isEdit ? 'Sablon guncellendi.' : 'Sablon eklendi.');
    } catch (error) {
        alert(error.message);
    }
});

elements.templateManageList?.addEventListener('click', async (event) => {
    const target = event.target;
    if (!(target instanceof HTMLElement)) return;
    const action = target.dataset.action;
    if (!action) return;

    const index = Number(target.dataset.index);
    if (!Number.isFinite(index)) return;

    if (action === 'edit-template') {
        const template = state.templates[index];
        if (!template) return;
        fillTemplateForm(template);
        setTemplateEditMode(index);
        renderManageTemplates();
        if (elements.tplInputs.name) {
            elements.tplInputs.name.focus();
        }
        return;
    }

    if (action === 'delete-template') {
        if (!confirm('Bu sablonu silmek istiyor musunuz?')) return;

        target.setAttribute('disabled', 'disabled');
        try {
            state.templates = await request(`api/computer_templates/index.php?index=${index}`, { method: 'DELETE' });
            state.templatesError = null;

            if (state.templateEditIndex === index) {
                elements.templateCreateForm?.reset();
                setTemplateEditMode(null);
            } else if (state.templateEditIndex !== null && state.templateEditIndex > index) {
                setTemplateEditMode(state.templateEditIndex - 1);
            }

            renderTemplates();
            renderManageTemplates();
            alert('Sablon silindi.');
        } catch (error) {
            alert(error.message);
        } finally {
            target.removeAttribute('disabled');
        }
    }
});

window.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape') return;
    if (elements.templateModalOverlay && !elements.templateModalOverlay.hidden) {
        closeModal(elements.templateModalOverlay);
        setTemplateEditMode(null);
    }
});

setTemplateEditMode(null);
loadTemplates({ alertOnError: false });
loadComputers();
