import test from 'node:test';
import assert from 'node:assert/strict';
import { iniciarPoliticas } from '../../resources/js/micrositio/politicas.js';

function fixture(selected = 0, withReports = false, reportCount = 2) {
    const element = () => ({ value: '', hidden: false, disabled: false, textContent: '', events: {}, attrs: {}, setAttribute(name, value) { this.attrs[name] = value; }, removeAttribute(name) { delete this.attrs[name]; }, addEventListener(type, fn) { this.events[type] = fn; }, focus() {} });
    const query = element();
    const sector = { ...element(), options: [{ value: '' }] };
    const states = ['todas', 'vigentes', 'por-vencer'].map(value => ({ ...element(), value, checked: value === 'todas' }));
    const items = Array.from({ length: 26 }, (_, i) => ({ ...element(), dataset: { policySearch: 'Política ' + (i + 1), policySectorValue: '', policyCurrent: '1', policyExpiring: '0' }, getAttribute: () => i === selected ? 'page' : null }));
    const nodes = { '[data-policy-query]': query, '[data-policy-sector]': sector, '.policy-menu': { scrollTop: 100 }, '[data-policy-pagination]': element(), '[data-policy-previous]': element(), '[data-policy-next]': element(), '[data-policy-page]': element(), '[data-policy-count]': element(), '[data-policy-empty]': element(), '[data-policy-reset]': element() };
    const reports = [...Array(reportCount).fill('2026-2'), '2025-2'].map((period, i) => ({...element(), dataset: {policyReportPeriod: period, policyIndicator: 'Indicador ' + i}}));
    const sections = ['2026-1', '2026-2', '2025-1', '2025-2'].map(period => ({...element(), dataset: {policyYearSection: period.split('-')[0], policySemesterSection: period.split('-')[1]}}));
    if (withReports) {
        nodes['[data-policy-report-year]'] = {...element(), value: '2026'};
        nodes['[data-policy-report-semester]'] = {...element(), value: '2'};
        nodes['[data-policy-indicator-query]'] = element();
        nodes['[data-policy-indicator-count]'] = element();
    }
    const reportPages = Array.from({length: Math.max(1, Math.ceil(reportCount / 10))}, (_, i) => ({...element(), attrs: {}, dataset: {policyReportPage: String(i + 1)}}));
    if (withReports) {
        nodes['[data-policy-indicators-scroll]'] = {scrollTop: 100};
        nodes['[data-policy-report-pagination]'] = element();
        nodes['[data-policy-report-previous]'] = element();
        nodes['[data-policy-report-next]'] = element();
    }
    const workspace = {
        querySelector(selector) {
            if (selector === '[name="policy-state"]:checked') return states.find(x => x.checked);
            if (selector.startsWith('[name="policy-state"][value=')) return states.find(x => selector.includes('"' + x.value + '"'));
            return nodes[selector] ?? null;
        },
        querySelectorAll: selector => selector === '[data-policy-report-page]' && withReports ? reportPages : selector === '[data-policy-indicator]' && withReports ? reports : selector === '[data-policy-year-section]' && withReports ? sections : selector === '[data-policy-item]' ? items : selector === '[name="policy-state"]' ? states : [],
    };
    globalThis.document = { querySelector: () => workspace };
    iniciarPoliticas();
    return { query, items, nodes, reports, sections, reportPages, visible: () => items.filter(x => !x.hidden), click: selector => nodes[selector].events.click() };
}

test('pagina las 26 políticas sin perder registros y controla los extremos', () => {
    const f = fixture();
    assert.equal(f.visible().length, 5);
    assert.equal(f.nodes['[data-policy-page]'].textContent, '1 de 6');
    assert.equal(f.nodes['[data-policy-previous]'].disabled, true);
    const seen = new Set(f.visible());
    for (let i = 0; i < 5; i++) {
        f.click('[data-policy-next]');
        f.visible().forEach(x => seen.add(x));
    }
    assert.equal(seen.size, 26);
    assert.equal(f.visible().length, 1);
    assert.equal(f.nodes['[data-policy-next]'].disabled, true);
    assert.equal(f.nodes['.policy-menu'].scrollTop, 0);
    f.click('[data-policy-previous]');
    assert.equal(f.visible().length, 5);
});

test('abre la página de la política seleccionada y reinicia al buscar o limpiar', () => {
    const f = fixture(25);
    assert.equal(f.nodes['[data-policy-page]'].textContent, '6 de 6');
    assert.equal(f.visible()[0], f.items[25]);
    f.query.value = 'Política 12';
    f.query.events.input();
    assert.deepEqual(f.visible(), [f.items[11]]);
    assert.equal(f.nodes['[data-policy-pagination]'].hidden, true);
    f.query.value = 'No existe';
    f.query.events.input();
    assert.equal(f.visible().length, 0);
    assert.equal(f.nodes['[data-policy-empty]'].hidden, false);
    f.click('[data-policy-reset]');
    assert.equal(f.visible().length, 5);
    assert.equal(f.nodes['[data-policy-page]'].textContent, '1 de 6');
});

test('filtra aprobaciones por año y semestre sin reutilizar datos de otro período', () => {
    const f = fixture(0, true);
    const year = f.nodes['[data-policy-report-year]'];
    const semester = f.nodes['[data-policy-report-semester]'];
    assert.equal(f.reports.filter(r => !r.hidden).length, 2);
    semester.value = '1'; semester.events.change();
    assert.equal(f.reports.filter(r => !r.hidden).length, 0);
    assert.equal(f.nodes['[data-policy-indicator-count]'].textContent, '0 indicadores');
    assert.deepEqual(f.sections.filter(r => !r.hidden).map(r => r.dataset.policyYearSection + '-' + r.dataset.policySemesterSection), ['2026-1']);
    semester.value = '2'; year.value = '2025'; year.events.change();
    assert.deepEqual(f.reports.filter(r => !r.hidden).map(r => r.dataset.policyReportPeriod), ['2025-2']);
    const search = f.nodes['[data-policy-indicator-query]'];
    search.value = 'No existe'; search.events.input();
    assert.equal(f.reports.filter(r => !r.hidden).length, 0);
});

test('pagina los 56 indicadores en seis páginas sin perder registros y permite acceso directo', () => {
    const f = fixture(0, true, 56);
    const visible = () => f.reports.filter(report => !report.hidden);
    const seen = new Set(visible());
    assert.equal(visible().length, 10);
    const scroll = f.nodes['[data-policy-indicators-scroll]'];
    assert.equal(scroll.scrollTop, 0);
    scroll.scrollTop = 150;
    assert.equal(f.nodes['[data-policy-indicator-count]'].textContent, '1 a 10 de 56 indicadores');
    assert.equal(f.nodes['[data-policy-report-previous]'].disabled, true);
    assert.equal(f.nodes['[data-policy-report-pagination]'].hidden, false);
    for (let i = 0; i < 5; i++) {
        f.click('[data-policy-report-next]');
        visible().forEach(report => seen.add(report));
    }
    assert.equal(seen.size, 56);
    assert.equal(scroll.scrollTop, 0);
    assert.equal(visible().length, 6);
    assert.equal(f.nodes['[data-policy-indicator-count]'].textContent, '51 a 56 de 56 indicadores');
    assert.equal(f.nodes['[data-policy-report-next]'].disabled, true);
    assert.equal(f.reportPages[5].attrs['aria-current'], 'page');
    f.reportPages[0].events.click();
    assert.equal(f.nodes['[data-policy-report-previous]'].disabled, true);
    assert.equal(f.reportPages[0].attrs['aria-current'], 'page');
    assert.equal(f.reportPages[5].attrs['aria-current'], undefined);
});

test('busca en todas las páginas y reinicia al cambiar búsqueda, año o semestre', () => {
    const f = fixture(0, true, 56);
    const count = f.nodes['[data-policy-indicator-count]'];
    const search = f.nodes['[data-policy-indicator-query]'];
    f.reportPages[5].events.click();
    search.value = 'Indicador 55'; search.events.input();
    assert.deepEqual(f.reports.filter(report => !report.hidden), [f.reports[55]]);
    assert.equal(count.textContent, '1 indicador');
    assert.equal(f.nodes['[data-policy-report-pagination]'].hidden, true);
    search.value = ''; search.events.input();
    assert.equal(count.textContent, '1 a 10 de 56 indicadores');
    f.reportPages[5].events.click();
    const year = f.nodes['[data-policy-report-year]'];
    year.value = '2025'; year.events.change();
    assert.equal(count.textContent, '1 indicador');
    year.value = '2026'; year.events.change();
    assert.equal(count.textContent, '1 a 10 de 56 indicadores');
    const semester = f.nodes['[data-policy-report-semester]'];
    semester.value = '1'; semester.events.change();
    assert.equal(count.textContent, '0 indicadores');
    assert.equal(f.reports.filter(report => !report.hidden).length, 0);
    semester.value = '2'; semester.events.change();
    assert.equal(count.textContent, '1 a 10 de 56 indicadores');
});
