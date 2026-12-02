(function () {
    'use strict';
    const table = document.getElementById('expert-year-table');
    if (!table) return;
    const rows = Array.from(table.querySelectorAll('tbody tr'));
    const search = document.getElementById('expert-year-search');
    const status = document.getElementById('expert-year-status');
    const source = document.getElementById('expert-year-source');
    const size = document.getElementById('expert-year-size');
    const prev = document.getElementById('expert-year-prev');
    const next = document.getElementById('expert-year-next');
    const range = document.getElementById('expert-year-range');
    const selection = document.getElementById('expert-year-selection');
    const progress = document.getElementById('expert-year-progress');
    let page = 0;
    function render() {
        const query = search.value.trim().toLocaleLowerCase('ru');
        const filtered = rows.filter(row => {
            const name = row.querySelector('.expert-year-name').textContent.toLocaleLowerCase('ru');
            const matchStatus = status.value === 'all' || row.dataset.status === status.value || (status.value === 'conflict' && row.dataset.conflict === '1');
            const matchSource = source.value === 'all' || (source.value === 'links' && row.dataset.links === '1') || (source.value === 'names' && row.dataset.names === '1') || (source.value === 'none' && row.dataset.links !== '1' && row.dataset.names !== '1');
            return name.includes(query) && matchStatus && matchSource;
        });
        const limit = size.value === 'all' ? Math.max(filtered.length, 1) : Number(size.value);
        const pages = Math.max(1, Math.ceil(filtered.length / limit));
        page = Math.min(page, pages - 1);
        const start = page * limit, end = Math.min(start + limit, filtered.length);
        const visible = new Set(filtered.slice(start, end));
        rows.forEach(row => { row.hidden = !visible.has(row); });
        prev.disabled = page === 0; next.disabled = page >= pages - 1;
        range.textContent = 'Найдено: ' + filtered.length + '; показано: ' + (filtered.length ? start + 1 : 0) + '–' + end + '; страница ' + (page + 1) + ' из ' + pages;
        selection.textContent = 'Выбрано карточек: ' + rows.filter(row => row.querySelector('input').checked).length;
    }
    [search, status, source, size].forEach(control => control.addEventListener(control === search ? 'input' : 'change', () => { page = 0; render(); }));
    prev.addEventListener('click', () => { page--; render(); });
    next.addEventListener('click', () => { page++; render(); });
    table.addEventListener('change', render);
    document.getElementById('expert-year-select').addEventListener('click', () => { rows.forEach(row => { const box = row.querySelector('input'); if (!box.disabled) box.checked = true; }); render(); });
    document.getElementById('expert-year-clear').addEventListener('click', () => { rows.forEach(row => { row.querySelector('input').checked = false; }); render(); });
    document.getElementById('expert-year-apply').addEventListener('click', async event => {
        const ids = rows.map(row => row.querySelector('input')).filter(box => box.checked && !box.disabled).map(box => box.value);
        const links = document.getElementById('expert-year-use-links').checked;
        const names = document.getElementById('expert-year-use-names').checked;
        if (!ids.length || (!links && !names)) { progress.textContent = 'Отметьте карточки и хотя бы один источник.'; return; }
        if (!window.confirm('Назначить годы ' + ids.length + ' выбранным карточкам? ' + (names ? 'Предложения по ФИО также будут применены.' : 'Будут использованы только связи страниц.'))) return;
        const button = event.currentTarget;
        button.disabled = true;
        const result = {updated: 0, skipped: 0, errors: 0};
        let completed = 0;
        try {
            for (let offset = 0; offset < ids.length; offset += 50) {
                const batch = ids.slice(offset, offset + 50), form = new FormData();
                form.append('action', 'pro_bono_expert_year_apply'); form.append('nonce', proBonoExpertYears.nonce);
                form.append('links', links ? '1' : '0'); form.append('names', names ? '1' : '0');
                batch.forEach(id => form.append('ids[]', id));
                const response = await fetch(proBonoExpertYears.ajax, {method: 'POST', credentials: 'same-origin', body: form});
                const json = await response.json();
                if (!response.ok || !json.success) throw new Error(json.data || 'Ошибка сервера');
                Object.keys(result).forEach(key => { result[key] += Number(json.data[key] || 0); });
                completed += batch.length;
                progress.textContent = 'Обработано ' + completed + ' из ' + ids.length + '; обновлено: ' + result.updated + '; пропущено: ' + result.skipped + '; ошибок: ' + result.errors + '.';
            }
            progress.textContent += ' Обновите страницу для нового предварительного просмотра.';
        } catch (error) {
            progress.textContent += ' Ошибка соединения или сервера: ' + error.message + '. Некоторые записи последнего пакета могли сохраниться. Обновите страницу и повторите проверку.';
        }
    });
    render();
}());
