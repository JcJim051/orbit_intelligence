export function iniciarMarcoEstrategico(scope = document) {
    const normalize = value => value.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('es').trim();
    scope.querySelectorAll('[data-policy-framework]').forEach(root => {
        const tabs = [...root.querySelectorAll('[data-framework-tab]')];
        const panels = [...root.querySelectorAll('[data-framework-panel]')];
        const select = tab => {
            tabs.forEach(item => {
                item.setAttribute('aria-selected', String(item === tab));
                item.tabIndex = item === tab ? 0 : -1;
            });
            panels.forEach(panel => { panel.hidden = panel.dataset.frameworkPanel !== tab.dataset.frameworkTab; });
        };
        tabs.forEach((tab, index) => {
            tab.addEventListener('click', () => select(tab));
            tab.addEventListener('keydown', event => {
                let next;
                if (event.key === 'ArrowRight') next = tabs[(index + 1) % tabs.length];
                if (event.key === 'ArrowLeft') next = tabs[(index - 1 + tabs.length) % tabs.length];
                if (event.key === 'Home') next = tabs[0];
                if (event.key === 'End') next = tabs[tabs.length - 1];
                if (next) { event.preventDefault(); select(next); next.focus(); }
            });
        });
        const query = root.querySelector('[data-framework-search]');
        const actions = [...root.querySelectorAll('[data-framework-action]')];
        query?.addEventListener('input', () => {
            const words = normalize(query.value).split(/\s+/).filter(Boolean);
            let count = 0;
            actions.forEach(action => {
                const text = normalize(action.dataset.frameworkSearchText);
                action.hidden = !words.every(word => text.includes(word));
                if (!action.hidden) count++;
            });
            root.querySelector('[data-framework-count]').textContent = count + ' de ' + actions.length + ' acciones';
            root.querySelector('[data-framework-empty]').hidden = count !== 0;
        });
        const dialog = root.querySelector('[data-framework-dialog]');
        const content = root.querySelector('[data-framework-detail-content]');
        let trigger;
        root.querySelectorAll('[data-framework-open]').forEach(button => button.addEventListener('click', () => {
            const template = button.closest('[data-framework-action]')?.querySelector('[data-framework-action-detail]');
            if (!template || !dialog) return;
            trigger = button;
            content.replaceChildren(template.content.cloneNode(true));
            dialog.showModal();
        }));
        root.querySelector('[data-framework-close]')?.addEventListener('click', () => dialog.close());
        dialog?.addEventListener('close', () => { trigger?.focus(); });
        dialog?.addEventListener('click', event => {
            if (event.target !== dialog) return;
            const rect = dialog.getBoundingClientRect();
            if (event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom) dialog.close();
        });
    });
}
