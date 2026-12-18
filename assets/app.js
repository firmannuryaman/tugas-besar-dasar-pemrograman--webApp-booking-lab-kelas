const toast = document.getElementById('toast');
let toastTimer;
function showToast(message) {
    toast.textContent = message;
    toast.classList.add('show');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => toast.classList.remove('show'), 2800);
}

document.querySelectorAll('.tab').forEach((tab) => {
    tab.addEventListener('click', () => {
        document.querySelectorAll('.tab').forEach((item) => item.classList.remove('active'));
        tab.classList.add('active');
        const view = tab.dataset.view;
        document.querySelectorAll('.card').forEach((card) => card.style.display = '');
        if (view === 'room') {
            document.getElementById('scheduleCard').style.display = 'none';
            showToast('Tampilan ruang aktif');
        }
        if (view === 'conflict') {
            document.querySelectorAll('.card').forEach((card) => card.style.display = 'none');
            document.querySelector('.conflict-card').style.display = '';
            showToast('Menampilkan log konflik');
        }
    });
});

document.getElementById('globalSearch').addEventListener('input', (event) => {
    const query = event.target.value.toLowerCase().trim();
    document.querySelectorAll('.searchable').forEach((item) => {
        item.style.display = !query || item.dataset.search.toLowerCase().includes(query) ? '' : 'none';
    });
});

async function postAction(action, data = {}) {
    const body = new URLSearchParams({ action, ...data });
    const response = await fetch('index.php', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body });
    return response.json();
}

document.getElementById('runRules').addEventListener('click', async (event) => {
    const button = event.currentTarget;
    button.disabled = true;
    button.textContent = 'Memeriksa...';
    try {
        const result = await postAction('run_rules');
        showToast(`Mesin aturan selesai: ${result.conflicts} konflik ditemukan`);
        if (result.conflicts > 0) window.setTimeout(() => window.location.reload(), 900);
    } catch {
        showToast('Mesin aturan gagal dijalankan');
    } finally {
        button.disabled = false;
        button.textContent = 'Jalankan Mesin Aturan';
    }
});

document.getElementById('autoAllocate').addEventListener('click', async () => {
    try {
        const result = await postAction('auto_allocate');
        showToast(result.message);
        if (result.success) window.setTimeout(() => window.location.reload(), 900);
    } catch {
        showToast('Alokasi otomatis gagal dijalankan');
    }
});

document.querySelectorAll('.rule-toggle').forEach((toggle) => {
    toggle.addEventListener('change', async () => {
        try {
            await postAction('toggle_rule', { rule_key: toggle.dataset.rule, is_active: toggle.checked ? '1' : '0' });
            showToast(`${toggle.dataset.rule.replaceAll('_', ' ')} ${toggle.checked ? 'diaktifkan' : 'dinonaktifkan'}`);
        } catch {
            toggle.checked = !toggle.checked;
            showToast('Perubahan rule gagal disimpan');
        }
    });
});

document.querySelectorAll('.approve').forEach((button) => {
    button.addEventListener('click', () => {
        button.closest('.queue-item').remove();
        showToast('Permintaan berhasil dialokasikan');
    });
});
document.querySelector('.close-tip').addEventListener('click', (event) => event.currentTarget.closest('.tip-card').remove());
