(function () {
    'use strict';
    const form = document.getElementById('pbri-form');
    const output = document.getElementById('pbri-output');
    const progress = document.getElementById('pbri-progress');
    const counter = document.getElementById('pbri-count');
    let job = '', cursor = 0, confirmed = false;
    function element(tag, value) { const el = document.createElement(tag); if (value !== undefined) el.textContent = value; return el; }
    function showError(error) { const p = element('p', error.message || String(error)); p.className = 'notice notice-error'; output.appendChild(p); }
    async function send(action, values) {
        const data = values instanceof FormData ? values : new FormData();
        if (!(values instanceof FormData)) Object.entries(values).forEach(([key, value]) => data.append(key, value));
        data.append('action', action); data.append('nonce', pbri.nonce);
        const response = await fetch(pbri.ajax, {method: 'POST', credentials: 'same-origin', body: data});
        const json = await response.json();
        if (!response.ok || !json.success) throw new Error(json.data || 'Ошибка сервера');
        return json.data;
    }
    function issues(list) {
        if (!list.length) return;
        const details = element('details'), summary = element('summary', 'Проблемные строки: ' + list.length), ul = element('ul');
        list.forEach(item => ul.appendChild(element('li', 'Строка ' + item.line + ': ' + item.reason)));
        details.append(summary, ul); output.appendChild(details);
    }
    function summary(data) {
        output.replaceChildren(element('h2', 'Предварительный просмотр'));
        output.appendChild(element('p', 'Файл: ' + data.filename + '; лист: ' + data.sheet + '; год: ' + data.year));
        output.appendChild(element('p', 'Найдено: ' + data.total + '; корректных: ' + data.valid + '; некорректных: ' + data.invalid + '; дубликатов в файле: ' + data.duplicates + '; совпадений в базе: ' + data.matches));
        output.appendChild(element('p', 'Создать: ' + data.counts.create + '; обновить: ' + data.counts.update + '; пропустить: ' + data.counts.skip + '; конфликты и ошибки: ' + data.counts.errors));
        const controls = element('p');
        const searchLabel = element('label', 'Поиск по ФИО: '), search = element('input');
        search.type = 'search'; searchLabel.appendChild(search);
        const actionLabel = element('label', ' Действие: '), actionFilter = element('select');
        const labels = {create: 'Создать', update: 'Обновить', skip: 'Пропустить', error: 'Ошибка', conflict: 'Конфликт'};
        [['all', 'Все'], ...Object.entries(labels)].forEach(([value, name]) => { const option = element('option', name); option.value = value; actionFilter.appendChild(option); });
        actionLabel.appendChild(actionFilter);
        const sizeLabel = element('label', ' Показывать: '), size = element('select');
        [['25', '25'], ['50', '50'], ['100', '100'], ['all', 'Все']].forEach(([value, name]) => { const option = element('option', name); option.value = value; size.appendChild(option); });
        sizeLabel.appendChild(size); controls.append(searchLabel, actionLabel, sizeLabel); output.appendChild(controls);
        const table = element('table'); table.className = 'widefat striped';
        const head = element('thead'), headRow = element('tr'); ['Строка', 'ФИО', 'Номинация', 'Действие'].forEach(v => headRow.appendChild(element('th', v))); head.appendChild(headRow);
        const body = element('tbody'); table.append(head, body); output.appendChild(table);
        const navigation = element('p'), range = element('span'), previous = element('button', '← Назад'), next = element('button', 'Вперёд →');
        previous.type = next.type = 'button'; previous.className = next.className = 'button';
        navigation.append(previous, document.createTextNode(' '), range, document.createTextNode(' '), next); output.appendChild(navigation);
        let page = 0;
        function renderRows() {
            const query = search.value.trim().toLocaleLowerCase('ru');
            const filtered = data.rows.filter(item => item.name.toLocaleLowerCase('ru').includes(query) && (actionFilter.value === 'all' || actionFilter.value === item.action));
            const limit = size.value === 'all' ? Math.max(filtered.length, 1) : Number(size.value);
            const pages = Math.max(1, Math.ceil(filtered.length / limit)); page = Math.min(page, pages - 1);
            const start = page * limit, end = Math.min(start + limit, filtered.length);
            body.replaceChildren();
            filtered.slice(start, end).forEach(item => {
                const row = element('tr'); [item.line, item.name, item.nomination || 'Рейтинг'].forEach(v => row.appendChild(element('td', String(v))));
                const cell = element('td'), text = labels[item.action] || item.action;
                if (item.action === 'error' || item.action === 'conflict') {
                    const notice = element('div'); notice.className = 'notice notice-error inline'; notice.appendChild(element('p', text + (item.reason ? ': ' + item.reason : ''))); cell.appendChild(notice);
                } else { cell.textContent = text + (item.reason ? ': ' + item.reason : ''); }
                row.appendChild(cell); body.appendChild(row);
            });
            range.textContent = 'Найдено: ' + filtered.length + '; показано: ' + (filtered.length ? start + 1 : 0) + '–' + end + '; страница ' + (page + 1) + ' из ' + pages;
            previous.disabled = page === 0; next.disabled = page >= pages - 1;
        }
        [search, actionFilter, size].forEach(control => control.addEventListener(control === search ? 'input' : 'change', () => { page = 0; renderRows(); }));
        previous.addEventListener('click', () => { page--; renderRows(); }); next.addEventListener('click', () => { page++; renderRows(); });
        renderRows(); issues(data.issues);
        let confirmBox;
        if (data.sheet_year && data.sheet_year !== data.year) {
            const label = element('label'); confirmBox = document.createElement('input'); confirmBox.type = 'checkbox';
            label.append(confirmBox, document.createTextNode(' Подтверждаю: год в файле ' + data.sheet_year + ' отличается от выбранного года ' + data.year));
            const p = element('p'); p.appendChild(label); output.appendChild(p);
        }
        const button = element('button', 'Импортировать участников'); button.type = 'button'; button.className = 'button button-primary';
        button.addEventListener('click', async () => {
            if (confirmBox && !confirmBox.checked) { showError(new Error('Подтвердите несовпадение годов.')); return; }
            if (!window.confirm('Начать импорт участников выбранного года?')) return;
            confirmed = !!confirmBox; button.disabled = true; form.querySelectorAll('input, select, button').forEach(el => { el.disabled = true; });
            progress.hidden = false; await batch();
        });
        output.appendChild(element('p')).appendChild(button);
    }
    async function batch() {
        try {
            const result = await send('pbri_batch', {id: job, cursor: cursor, confirm_year: confirmed ? 1 : ''});
            cursor = result.cursor; progress.value = result.total ? Math.round(100 * cursor / result.total) : 100;
            counter.textContent = 'Обработано ' + cursor + ' из ' + result.total + ' (' + progress.value + '%)';
            if (!result.done) { await batch(); return; }
            finish(result);
        } catch (error) {
            showError(error);
            const retry = element('button', 'Продолжить после ошибки'); retry.type = 'button'; retry.className = 'button';
            retry.onclick = async () => { retry.disabled = true; try { const state = await send('pbri_status', {id: job}); cursor = state.cursor; if (state.done) finish(state); else await batch(); } catch (e) { showError(e); retry.disabled = false; } };
            output.appendChild(retry);
        }
    }
    function finish(result) {
            progress.value = 100;
            counter.textContent = 'Обработано ' + result.cursor + ' из ' + result.total + ' (100%)';
            output.replaceChildren(element('h2', 'Импорт завершён'));
            output.appendChild(element('p', 'Год: ' + result.year + '; создано: ' + result.stats.create + '; обновлено: ' + result.stats.update + '; пропущено существующих: ' + result.stats.skip + '; дубликатов: ' + result.stats.duplicates + '; ошибок и конфликтов: ' + result.stats.errors));
            issues(result.issues); const link = element('a', 'Перейти к участникам этого года'); link.href = result.list; output.appendChild(link);
    }
    form.addEventListener('change', () => { job = ''; output.replaceChildren(); progress.hidden = true; counter.textContent = ''; });
    form.addEventListener('submit', async event => {
        event.preventDefault(); output.replaceChildren(element('p', 'Проверка файла…')); progress.hidden = true; counter.textContent = '';
        try {
            const upload = await send('pbri_upload', new FormData(form)); job = upload.id; cursor = 0;
            let sheet = 0;
            if (upload.sheets.length > 1) {
                output.replaceChildren(element('p', 'Выберите лист:')); const select = element('select');
                upload.sheets.forEach((name, index) => { const option = element('option', name); option.value = index; select.appendChild(option); });
                const button = element('button', 'Показать предварительный просмотр'); button.type = 'button'; button.className = 'button button-primary';
                button.onclick = async () => { try { summary(await send('pbri_preview', {id: job, sheet: select.value})); } catch (e) { showError(e); } };
                output.append(select, button); return;
            }
            summary(await send('pbri_preview', {id: job, sheet: sheet}));
        } catch (error) { output.replaceChildren(); showError(error); }
    });
}());
