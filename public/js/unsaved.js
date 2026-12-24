// A panel with something unsaved in it does not close by accident: before Esc, a click beside it or its X takes effect, the
// browser asks. The same before leaving the page. "Cancel" is on purpose, so it does not ask, and neither does a panel in
// which nothing has changed.
(() => {
    // What the open panel, or the page with a form of its own (Look), holds; without what only the preview or the server
    // needs, and without telling apart the ways of being empty.
    const isOwn = (key) => key !== '_lock' && !key.startsWith('preview_');
    const plain = (value) => {
        if (value === null || typeof value !== 'object') {
            return value === null || value === undefined ? '' : String(value);
        }

        const parts = Object.entries(value).filter(([key]) => isOwn(key)).map(([key, part]) => [key, plain(part)]).filter(([, part]) => part !== '');
        return parts.length ? parts.sort(([one], [other]) => (one < other ? -1 : 1)) : '';
    };
    // The page of the look has no panel, but counts its savings: after each of them it starts anew.
    const forms = () => (window.Livewire?.all() ?? []).flatMap(({ id, $wire: wire }) => {
        const panel = Array.isArray(wire.mountedActions) ? wire.mountedActions.at(-1) : null;

        return panel ? [{ key: `${id} ${panel.name}`, isPanel: true, data: panel.data }]
            : (typeof wire.saved === 'number' ? [{ key: `${id} ${wire.saved}`, isPanel: false, data: wire.data }] : []);
    });
    const text = (form) => JSON.stringify(plain(form.data ?? {}));

    let start = new Map();
    // Only once: what is already known stays, because typing goes to the server all the time.
    const remember = () => {
        const seen = forms();
        start = new Map(seen.map((form) => [form.key, start.get(form.key) ?? text(form)]));
    };
    const isChanged = (onlyPanel) => forms().some((form) => (form.isPanel || !onlyPanel) && start.has(form.key) && start.get(form.key) !== text(form));
    const mayClose = () => !isChanged(true) || window.confirm(document.querySelector('meta[name="unsaved"]').content);
    const stop = (event) => {
        event.preventDefault();
        event.stopImmediatePropagation();
    };

    document.addEventListener('livewire:initialized', () => {
        remember();
        window.Livewire.hook('commit', ({ succeed }) => succeed(() => setTimeout(remember)));
    });
    document.addEventListener('x-modal-opened', () => setTimeout(remember));

    // On the window, before the panel itself hears of it. A list that is open in the panel stops the key, and only closes.
    window.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && document.querySelector('.fi-modal-open') && !mayClose()) {
            stop(event);
        }
    });
    window.addEventListener('click', (event) => {
        const isBeside = event.target.matches?.('.fi-modal-window-ctn');

        if ((isBeside || event.target.closest?.('.fi-modal-close-btn')) && event.target.closest('.fi-modal-open') && !mayClose()) {
            stop(event);
        }
    }, true);
    window.addEventListener('beforeunload', (event) => {
        if (isChanged(false)) {
            event.preventDefault();
        }
    });
})();
