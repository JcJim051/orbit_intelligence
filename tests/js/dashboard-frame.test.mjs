import test from 'node:test';
import assert from 'node:assert/strict';
import { mountDashboardFrames } from '../../resources/js/micrositio/dashboard-frame.js';

function setup({supported = true, rejected = false} = {}) {
    const events = {}, buttons = {};
    const state = { loaded: false, hiddenLoader: false, full: 0 };
    const expand = {hidden: true, addEventListener: (event, fn) => buttons[event] = fn};
    const container = {
        classList: {add: () => state.loaded = true},
        querySelector: () => ({setAttribute: () => state.hiddenLoader = true}),
        previousElementSibling: {querySelector: () => expand},
        requestFullscreen: supported ? () => { state.full++; return rejected ? Promise.reject(new Error('denied')) : Promise.resolve(); } : undefined,
    };
    const frame = {
        closest: () => container,
        ownerDocument: {fullscreenEnabled: supported},
        addEventListener: (event, fn) => events[event] = fn,
    };
    mountDashboardFrames({querySelectorAll: () => [frame]});
    return {events, buttons, state, expand};
}

test('shows the report after load and hides the placeholder', () => {
    const {events, state} = setup();
    events.load();
    assert.equal(state.loaded, true);
    assert.equal(state.hiddenLoader, true);
});

test('fullscreen opens only after an explicit click', () => {
    const {expand, state, buttons} = setup();
    assert.equal(expand.hidden, false);
    assert.equal(state.full, 0);
    buttons.click();
    assert.equal(state.full, 1);
});

test('unsupported fullscreen does not display a broken button', () => {
    const {expand, buttons} = setup({supported: false});
    assert.equal(expand.hidden, true);
    assert.equal(buttons.click, undefined);
});

test('denied fullscreen gracefully hides the unsupported control', async () => {
    const {expand, buttons} = setup({rejected: true});
    buttons.click();
    await Promise.resolve();
    assert.equal(expand.hidden, true);
});
