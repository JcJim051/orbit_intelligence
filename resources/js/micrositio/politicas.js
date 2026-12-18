import { iniciarMarcoEstrategico } from './framework.js';

let filters = { query: '', sector: '', state: 'todas' };

export function iniciarPoliticas() {
    const workspace = document.querySelector('[data-policy-workspace]');
    if (!workspace) return;
    iniciarMarcoEstrategico(workspace);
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
    const tabs = [...workspace.querySelectorAll('[data-policy-tab]')];
    const selectTab = tab => {
        tabs.forEach(item => item.setAttribute('aria-selected', String(item === tab)));
        workspace.querySelectorAll('[data-policy-tab-panel]').forEach(panel => { panel.hidden = panel.dataset.policyTabPanel !== tab.dataset.policyTab; });
    };
    tabs.forEach((tab, index) => {
        tab.addEventListener('click', () => selectTab(tab));
        tab.addEventListener('keydown', event => {
            const directions = { ArrowRight: 1, ArrowLeft: -1 };
            let target;
            if (event.key in directions) target = tabs[(index + directions[event.key] + tabs.length) % tabs.length];
            if (event.key === 'Home') target = tabs[0];
            if (event.key === 'End') target = tabs[tabs.length - 1];
            if (target) { event.preventDefault(); target.focus(); selectTab(target); }
        });
    });
    const year = workspace.querySelector('[data-policy-report-year]');
    const semester = workspace.querySelector('[data-policy-report-semester]');
    const indicatorQuery = workspace.querySelector('[data-policy-indicator-query]');
    const reports = [...workspace.querySelectorAll('[data-policy-indicator]')];
    const reportScroll = workspace.querySelector('[data-policy-indicators-scroll]');
    const reportPagination = workspace.querySelector('[data-policy-report-pagination]');
    const reportPrevious = workspace.querySelector('[data-policy-report-previous]');
    const reportNext = workspace.querySelector('[data-policy-report-next]');
    const reportPages = [...workspace.querySelectorAll('[data-policy-report-page]')];
    const reportPageSize = 10;
    let reportPage = 1;
    const filterReports = () => {
        workspace.querySelectorAll('[data-policy-year-section]').forEach(section => { section.hidden = section.dataset.policyYearSection !== year.value || (semester && section.dataset.policySemesterSection && section.dataset.policySemesterSection !== semester.value); });
        const text = normalize(indicatorQuery.value);
        const matches = reports.filter(report => normalize(report.dataset.policyIndicator).includes(text)
            && (!semester || report.dataset.policyReportPeriod === year.value + '-' + semester.value));
        const count = matches.length;
        const pages = Math.max(1, Math.ceil(count / reportPageSize));
        reportPage = Math.max(1, Math.min(reportPage, pages));
        const start = (reportPage - 1) * reportPageSize;
        const visible = new Set(matches.slice(start, start + reportPageSize));
        reports.forEach(report => { report.hidden = !visible.has(report); });
        workspace.querySelector('[data-policy-indicator-count]').textContent = count > reportPageSize
            ? (start + 1) + ' a ' + Math.min(start + reportPageSize, count) + ' de ' + count + ' indicadores'
            : count + (count === 1 ? ' indicador' : ' indicadores');
        if (reportScroll) reportScroll.scrollTop = 0;
        if (reportPagination) reportPagination.hidden = pages <= 1;
        if (reportPrevious) reportPrevious.disabled = reportPage === 1;
        if (reportNext) reportNext.disabled = reportPage === pages;
        reportPages.forEach(button => {
            const number = Number(button.dataset.policyReportPage);
            button.hidden = number > pages;
            if (number === reportPage) button.setAttribute('aria-current', 'page');
            else button.removeAttribute('aria-current');
        });
    };
    if (year && indicatorQuery) {
        const resetReports = () => { reportPage = 1; filterReports(); };
        const turnReportPage = page => {
            reportPage = page;
            filterReports();
        };
        year.addEventListener('change', resetReports);
        semester?.addEventListener('change', resetReports);
        indicatorQuery.addEventListener('input', resetReports);
        reportPrevious?.addEventListener('click', () => turnReportPage(reportPage - 1));
        reportNext?.addEventListener('click', () => turnReportPage(reportPage + 1));
        reportPages.forEach(button => button.addEventListener('click', () => turnReportPage(Number(button.dataset.policyReportPage))));
        filterReports();
    }
    const dashboard = workspace.querySelector('[data-policy-dashboard]');
    dashboard?.addEventListener('click', () => {
        const followup = tabs.find(tab => tab.dataset.policyTab === 'seguimiento');
        if (followup) { selectTab(followup); followup.focus(); return; }
        const expanded = dashboard.getAttribute('aria-expanded') === 'true';
        dashboard.setAttribute('aria-expanded', String(!expanded));
        workspace.querySelector('#policy-dashboard-notice').hidden = expanded;
    });
}
