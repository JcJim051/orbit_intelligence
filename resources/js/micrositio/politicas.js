let filters = { query: '', sector: '', state: 'todas' };

export function iniciarPoliticas() {
    const workspace = document.querySelector('[data-policy-workspace]');
    if (!workspace) return;
    const query = workspace.querySelector('[data-policy-query]');
    const sector = workspace.querySelector('[data-policy-sector]');
    const items = [...workspace.querySelectorAll('[data-policy-item]')];
    const normalize = value => value.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('es').trim();
    query.value = filters.query;
    sector.value = [...sector.options].some(option => option.value === filters.sector) ? filters.sector : '';
    workspace.querySelector('[name="policy-state"][value="' + filters.state + '"]').checked = true;
    const menu = workspace.querySelector('.policy-menu');
    const pagination = workspace.querySelector('[data-policy-pagination]');
    const previous = workspace.querySelector('[data-policy-previous]');
    const next = workspace.querySelector('[data-policy-next]');
    const pageStatus = workspace.querySelector('[data-policy-page]');
    const pageSize = 5;
    let page = 1;
    const filter = (revealSelected = false) => {
        const words = normalize(query.value).split(/\s+/).filter(Boolean);
        const state = workspace.querySelector('[name="policy-state"]:checked').value;
        filters = { query: query.value, sector: sector.value, state };
        const matches = items.filter(item => {
            const text = normalize(item.dataset.policySearch);
            const visible = words.every(word => text.includes(word))
                && (!sector.value || item.dataset.policySectorValue === sector.value)
                && (state === 'todas' || (state === 'vigentes' ? item.dataset.policyCurrent === '1' : item.dataset.policyExpiring === '1'));
            return visible;
        });
        const count = matches.length;
        const totalPages = Math.max(1, Math.ceil(count / pageSize));
        if (revealSelected) {
            const selected = matches.findIndex(item => item.getAttribute('aria-current') === 'page');
            if (selected >= 0) page = Math.floor(selected / pageSize) + 1;
        }
        page = Math.max(1, Math.min(page, totalPages));
        const visible = new Set(matches.slice((page - 1) * pageSize, page * pageSize));
        items.forEach(item => { item.hidden = !visible.has(item); });
        pagination.hidden = count <= pageSize;
        previous.disabled = page === 1;
        next.disabled = page === totalPages;
        pageStatus.textContent = page + ' de ' + totalPages;
        menu.scrollTop = 0;
        workspace.querySelector('[data-policy-count]').textContent = count + (count === 1 ? ' política disponible' : ' políticas disponibles');
        workspace.querySelector('[data-policy-empty]').hidden = count > 0 || items.length === 0;
    };
    workspace.querySelector('[data-policy-reset]').addEventListener('click', () => {
        query.value = '';
        sector.value = '';
        workspace.querySelector('[name="policy-state"][value="todas"]').checked = true;
        page = 1;
        filter();
        query.focus();
    });
    previous.addEventListener('click', () => { page--; filter(); });
    next.addEventListener('click', () => { page++; filter(); });
    const resetPage = () => { page = 1; filter(); };
    filter(true);
    query.addEventListener('input', resetPage);
    sector.addEventListener('change', resetPage);
    workspace.querySelectorAll('[name="policy-state"]').forEach(input => input.addEventListener('change', resetPage));
    workspace.querySelectorAll('[data-policy-folder]').forEach(button => button.addEventListener('click', () => {
        workspace.querySelectorAll('[data-policy-folder]').forEach(folder => folder.setAttribute('aria-pressed', String(folder === button)));
        workspace.querySelectorAll('[data-policy-folder-panel]').forEach(panel => { panel.hidden = panel.dataset.policyFolderPanel !== button.dataset.policyFolder; });
    }));
    const dashboard = workspace.querySelector('[data-policy-dashboard]');
    dashboard?.addEventListener('click', () => {
        const expanded = dashboard.getAttribute('aria-expanded') === 'true';
        dashboard.setAttribute('aria-expanded', String(!expanded));
        workspace.querySelector('#policy-dashboard-notice').hidden = expanded;
    });
}
