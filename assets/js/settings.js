const elements = {
    userCreateForm: document.getElementById('userCreateForm'),
    userNameInput: document.getElementById('userNameInput'),
    userPassInput: document.getElementById('userPassInput'),
    userRoleSelect: document.getElementById('userRoleSelect'),
    userFormResetBtn: document.getElementById('userFormResetBtn'),
    usersTableBody: document.getElementById('usersTableBody'),
    gridSettingsForm: document.getElementById('gridSettingsForm'),
    gridColsInput: document.getElementById('gridColsInput'),
    gridRowsInput: document.getElementById('gridRowsInput'),
    gridReloadBtn: document.getElementById('gridReloadBtn')
};

const state = {
    users: [],
    settings: {
        grid_cols: 30,
        grid_rows: 30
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

function renderUsers(errorMessage) {
    if (!elements.usersTableBody) return;

    if (errorMessage) {
        elements.usersTableBody.innerHTML = `
            <tr>
                <td colspan="5" class="muted center">${escapeHtml(errorMessage)}</td>
            </tr>
        `;
        return;
    }

    if (!state.users.length) {
        elements.usersTableBody.innerHTML = `
            <tr>
                <td colspan="5" class="muted center">Kayitli kullanici yok.</td>
            </tr>
        `;
        return;
    }

    elements.usersTableBody.innerHTML = state.users
        .map((user) => {
            const username = escapeHtml(user.username);
            const createdAt = escapeHtml(user.created_at);
            const role = String(user.role || 'viewer').toLowerCase() === 'admin' ? 'admin' : 'viewer';
            return `
                <tr data-id="${user.id}">
                    <td>${username}</td>
                    <td>
                        <select class="table-control role-select">
                            <option value="viewer" ${role === 'viewer' ? 'selected' : ''}>Yonetici</option>
                            <option value="admin" ${role === 'admin' ? 'selected' : ''}>Admin</option>
                        </select>
                    </td>
                    <td class="muted">${createdAt}</td>
                    <td>
                        <input type="password" class="table-control password-input" placeholder="Degistirmek icin girin">
                    </td>
                    <td class="center">
                        <div class="table-actions">
                            <button type="button" class="primary-btn table-btn" data-action="save">Kaydet</button>
                            <button type="button" class="danger-btn table-btn" data-action="delete">Sil</button>
                        </div>
                    </td>
                </tr>
            `;
        })
        .join('');
}

async function loadUsers() {
    try {
        state.users = await request('api/users/index.php');
        renderUsers();
    } catch (error) {
        console.error(error);
        renderUsers(error.message);
    }
}

async function loadSettings() {
    try {
        state.settings = await request('api/settings/index.php');
    } catch (error) {
        console.error(error);
        state.settings = { grid_cols: 30, grid_rows: 30 };
        alert(error.message);
    }

    if (elements.gridColsInput) {
        elements.gridColsInput.value = String(state.settings.grid_cols ?? 30);
    }
    if (elements.gridRowsInput) {
        elements.gridRowsInput.value = String(state.settings.grid_rows ?? 30);
    }
}

elements.userCreateForm?.addEventListener('submit', async (event) => {
    event.preventDefault();

    const username = elements.userNameInput ? elements.userNameInput.value.trim() : '';
    const password = elements.userPassInput ? elements.userPassInput.value : '';
    const role = elements.userRoleSelect ? String(elements.userRoleSelect.value) : 'viewer';

    if (!username || !password) return;

    try {
        await request('api/users/index.php', {
            method: 'POST',
            body: JSON.stringify({ username, password, role })
        });
        elements.userCreateForm.reset();
        await loadUsers();
        alert('Kullanici eklendi.');
    } catch (error) {
        alert(error.message);
    }
});

elements.userFormResetBtn?.addEventListener('click', () => {
    elements.userCreateForm?.reset();
});

elements.usersTableBody?.addEventListener('click', async (event) => {
    const target = event.target;
    if (!(target instanceof HTMLElement)) return;
    const action = target.dataset.action;
    if (!action) return;

    const row = target.closest('tr');
    if (!row) return;
    const id = Number(row.dataset.id);
    if (!id) return;

    if (action === 'delete') {
        if (!confirm('Bu kullaniciyi silmek istiyor musunuz?')) return;
        target.setAttribute('disabled', 'disabled');
        try {
            await request(`api/users/index.php?id=${id}`, { method: 'DELETE' });
            await loadUsers();
            alert('Kullanici silindi.');
        } catch (error) {
            alert(error.message);
        } finally {
            target.removeAttribute('disabled');
        }
        return;
    }

    if (action === 'save') {
        const roleSelect = row.querySelector('.role-select');
        const passInput = row.querySelector('.password-input');
        const nextRole = roleSelect instanceof HTMLSelectElement ? roleSelect.value : 'viewer';
        const nextPassword = passInput instanceof HTMLInputElement ? passInput.value : '';

        const payload = { role: nextRole };
        if (nextPassword.trim() !== '') {
            payload.password = nextPassword;
        }

        target.setAttribute('disabled', 'disabled');
        try {
            await request(`api/users/index.php?id=${id}`, {
                method: 'PUT',
                body: JSON.stringify(payload)
            });
            if (passInput instanceof HTMLInputElement) {
                passInput.value = '';
            }
            await loadUsers();
            alert('Kaydedildi.');
        } catch (error) {
            alert(error.message);
        } finally {
            target.removeAttribute('disabled');
        }
    }
});

elements.gridSettingsForm?.addEventListener('submit', async (event) => {
    event.preventDefault();
    const cols = elements.gridColsInput ? Number(elements.gridColsInput.value) : 30;
    const rows = elements.gridRowsInput ? Number(elements.gridRowsInput.value) : 30;

    try {
        state.settings = await request('api/settings/index.php', {
            method: 'PUT',
            body: JSON.stringify({ grid_cols: cols, grid_rows: rows })
        });
        if (elements.gridColsInput) {
            elements.gridColsInput.value = String(state.settings.grid_cols);
        }
        if (elements.gridRowsInput) {
            elements.gridRowsInput.value = String(state.settings.grid_rows);
        }
        alert('Grid kaydedildi. Editor sayfasinda yenileme ile uygulanir.');
    } catch (error) {
        alert(error.message);
    }
});

elements.gridReloadBtn?.addEventListener('click', () => {
    loadSettings();
});

loadSettings();
loadUsers();

