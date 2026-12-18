import test from 'node:test';
import assert from 'node:assert/strict';
import { iniciarMarcoEstrategico } from '../../resources/js/micrositio/framework.js';

function fixture() {
    function element(dataset = {}) {
        return {dataset, hidden: false, events: {}, attrs: {}, focused: false,
            addEventListener(name, fn) { this.events[name] = fn; },
            setAttribute(name, value) { this.attrs[name] = value; },
            focus() { this.focused = true; },
        };
    }
    const keys = ['objetivos', 'ejes', 'lineamientos', 'acciones'];
    const tabs = keys.map(key => element({frameworkTab: key}));
    const panels = keys.map(key => element({frameworkPanel: key}));
    const query = {...element(), value: ''};
    const count = {...element(), textContent: ''};
    const empty = element();
    const content = {children: [], replaceChildren(...children) { this.children = children; }};
    const dialog = {...element(), open: false,
        showModal() { this.open = true; },
        close() { this.open = false; this.events.close(); },
        getBoundingClientRect: () => ({left: 20, right: 400, top: 20, bottom: 400}),
    };
    const close = element();
    const actions = ['Optimizar acueductos Social', 'Atención educativa Educación', 'Planes de alimentación Social'].map(text => {
        const action = element({frameworkSearchText: text});
        const template = {content: {cloneNode: () => ({text})}};
        action.querySelector = () => template;
        return action;
    });
    const buttons = actions.map(action => ({...element(), closest: () => action}));
    const single = {'[data-framework-search]': query, '[data-framework-count]': count, '[data-framework-empty]': empty,
        '[data-framework-dialog]': dialog, '[data-framework-detail-content]': content, '[data-framework-close]': close};
    const multiple = {'[data-framework-tab]': tabs, '[data-framework-panel]': panels,
        '[data-framework-action]': actions, '[data-framework-open]': buttons};
    const root = {querySelector: selector => single[selector], querySelectorAll: selector => multiple[selector] ?? []};
    iniciarMarcoEstrategico({querySelectorAll: () => [root]});
    return {tabs, panels, query, count, empty, actions, buttons, dialog, close, content};
}

test('changes only the framework panel and maintains one selected keyboard stop', () => {
    const f = fixture();
    f.tabs[3].events.click();
    assert.deepEqual(f.panels.filter(panel => !panel.hidden).map(panel => panel.dataset.frameworkPanel), ['acciones']);
    assert.equal(f.tabs[3].attrs['aria-selected'], 'true');
    assert.deepEqual(f.tabs.map(tab => tab.tabIndex), [-1, -1, -1, 0]);
});

test('arrow keys wrap, Home and End select and focus the corresponding tab', () => {
    const f = fixture();
    let prevented = 0;
    const event = key => ({key, preventDefault() { prevented++; }});
    f.tabs[0].events.keydown(event('ArrowLeft'));
    assert.equal(f.tabs[3].focused, true);
    assert.equal(f.panels[3].hidden, false);
    f.tabs[3].events.keydown(event('Home'));
    assert.equal(f.panels[0].hidden, false);
    f.tabs[0].events.keydown(event('End'));
    assert.equal(f.panels[3].hidden, false);
    f.tabs[3].events.keydown(event('ArrowRight'));
    assert.equal(f.panels[0].hidden, false);
    assert.equal(prevented, 4);
});

test('searches names and departments without accents and recovers after an empty result', () => {
    const f = fixture();
    f.query.value = 'atencion educacion'; f.query.events.input();
    assert.deepEqual(f.actions.map(action => action.hidden), [true, false, true]);
    assert.equal(f.count.textContent, '1 de 3 acciones');
    f.query.value = 'No existe'; f.query.events.input();
    assert.equal(f.empty.hidden, false);
    assert.equal(f.count.textContent, '0 de 3 acciones');
    f.query.value = ''; f.query.events.input();
    assert.equal(f.empty.hidden, true);
    assert.deepEqual(f.actions.map(action => action.hidden), [false, false, false]);
});

test('opens the chosen action, closes explicitly or outside, and restores focus', () => {
    const f = fixture();
    assert.equal(f.dialog.open, false);
    f.buttons[1].events.click();
    assert.equal(f.dialog.open, true);
    assert.equal(f.content.children[0].text, 'Atención educativa Educación');
    f.close.events.click();
    assert.equal(f.dialog.open, false);
    assert.equal(f.buttons[1].focused, true);
    f.buttons[0].events.click();
    f.dialog.events.click({target: f.dialog, clientX: 30, clientY: 30});
    assert.equal(f.dialog.open, true);
    f.dialog.events.click({target: f.dialog, clientX: 0, clientY: 0});
    assert.equal(f.dialog.open, false);
    assert.equal(f.buttons[0].focused, true);
});
