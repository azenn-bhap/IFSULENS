function openRejectModal(id, code) {
    document.getElementById('rejId').value = id;
    document.getElementById('rejCode').textContent = code;
    document.getElementById('rejectModal').classList.add('open');
}

function closeModals() {
    document.querySelectorAll('.modal').forEach(m => m.classList.remove('open'));
}

function filterTables() {
    const q = document.getElementById('teacherSearch').value.toLowerCase();
    document.querySelectorAll('.searchable-table tbody tr').forEach(r => {
        r.style.display = r.textContent.toLowerCase().includes(q) ? '' : 'none';
    });
}
