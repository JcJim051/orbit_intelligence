import test from 'node:test';
import assert from 'node:assert/strict';
import { iniciarPoliticas } from '../../resources/js/micrositio/politicas.js';

function fixture(selected = 0) {
    const element = () => ({ value: '', hidden: false, disabled: false, textContent: '', events: {}, addEventListener(type, fn) { this.events[type] = fn; }, focus() {} });
    const query = element();
    const sector = { ...element(), options: [{ value: '' }] };
    const states = ['todas', 'vigentes', 'por-vencer'].map(value => ({ ...element(), value, checked: value === 'todas' }));
    const items = Array.from({ length: 26 }, (_, i) => ({ ...element(), dataset: { policySearch: 'Política ' + (i + 1), policySectorValue: '', policyCurrent: '1', policyExpiring: '0' }, getAttribute: () => i === selected ? 'page' : null }));
    const nodes = { '[data-policy-query]': query, '[data-policy-sector]': sector, '.policy-menu': { scrollTop: 100 }, '[data-policy-pagination]': element(), '[data-policy-previous]': element(), '[data-policy-next]': element(), '[data-policy-page]': element(), '[data-policy-count]': element(), '[data-policy-empty]': element(), '[data-policy-reset]': element() };
    const workspace = {
        querySelector(selector) {
            if (selector === '[name="policy-state"]:checked') return states.find(x => x.checked);
            if (selector.startsWith('[name="policy-state"][value=')) return states.find(x => selector.includes('"' + x.value + '"'));
            return nodes[selector] ?? null;
        },
        querySelectorAll: selector => selector === '[data-policy-item]' ? items : selector === '[name="policy-state"]' ? states : [],
    };
    globalThis.document = { querySelector: () => workspace };
    iniciarPoliticas();
    return { query, items, nodes, visible: () => items.filter(x => !x.hidden), click: selector => nodes[selector].events.click() };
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
