// The start page: light or dark, search while typing, closing messages and help texts. Without it every link still works.

// Before the page appears. The computer decides, unless the visitor has switched to the other one in this browser.
const mode = {
    key: 'erbstart-mode',
    computer: window.matchMedia('(prefers-color-scheme: dark)'),
    // Some browsers refuse to keep anything; then the choice lasts as long as the page.
    remember(choice) {
        try {
            choice ? localStorage.setItem(this.key, choice) : localStorage.removeItem(this.key);
        } catch {}
    },
    remembered() {
        try {
            return localStorage.getItem(this.key);
        } catch {
            return null;
        }
    },
    use(choice) {
        document.documentElement.dataset.mode = ['light', 'dark'].includes(choice) ? choice : '';
    },
    switch() {
        const usual = this.computer.matches ? 'dark' : 'light';
        const other = (document.documentElement.dataset.mode || usual) === 'dark' ? 'light' : 'dark';
        // Back at what the computer says, the page follows the computer again.
        const choice = other === usual ? null : other;
        this.remember(choice);
        this.use(choice);
    },
};
mode.use(mode.remembered());

document.addEventListener('DOMContentLoaded', () => {
    const switcher = document.getElementById('mode');

    if (switcher) {
        switcher.hidden = false;
        switcher.addEventListener('click', () => mode.switch());
    }

    // Only in a downloaded file, which nobody refreshes: a message goes after its last day.
    const today = new Date();
    const day = [today.getFullYear(), today.getMonth() + 1, today.getDate()].map((part) => String(part).padStart(2, '0')).join('-');
    document.querySelectorAll('[data-until]').forEach((message) => message.dataset.until < day && message.remove());

    document.querySelectorAll('[data-message]').forEach((message) => {
        const close = message.querySelector('button');
        close.hidden = false;
        close.addEventListener('click', () => message.remove());
    });

    // A help text closes when something else is clicked, and with Esc.
    const helps = [...document.querySelectorAll('details[data-help]')];
    document.addEventListener('click', (event) => helps.forEach((help) => {
        help.open = help.open && help.contains(event.target);
    }));
    document.addEventListener('keydown', (event) => {
        const open = event.key === 'Escape' && helps.find((help) => help.open);

        if (open) {
            open.open = false;
            open.querySelector('summary').focus();
        }
    });

    const box = document.getElementById('search');

    if (!box) {
        return;
    }

    const input = box.querySelector('input');
    const clear = box.querySelector('button');
    const noMatch = document.getElementById('no-match');

    // Without accents and capitals: "arviz" finds "Árvíz".
    const plain = (text) => text.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase();
    const links = [...document.querySelectorAll('[data-link]')].map((element) => ({ element, text: plain(element.textContent) }));
    const cards = [...document.querySelectorAll('.card')];

    const filter = () => {
        const words = plain(input.value).split(/\s+/).filter(Boolean);
        let found = 0;

        links.forEach(({ element, text }) => {
            element.hidden = !words.every((word) => text.includes(word));
            found += element.hidden ? 0 : 1;
        });
        cards.forEach((card) => {
            card.hidden = !card.querySelector('[data-link]:not([hidden])');
        });
        clear.hidden = input.value === '';
        noMatch.hidden = words.length === 0 || found > 0;
    };

    const reset = () => {
        input.value = '';
        filter();
    };

    input.addEventListener('input', filter);
    clear.addEventListener('click', () => {
        reset();
        input.focus();
    });
    document.addEventListener('keydown', (event) => {
        const typing = event.target.closest?.('input, textarea, select, [contenteditable]');

        if (((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') || (event.key === '/' && !typing)) {
            event.preventDefault();
            input.focus();
            input.select();
        } else if (event.key === 'Escape' && (input.value !== '' || document.activeElement === input)) {
            event.preventDefault();
            reset();
            input.blur();
        }
    });

    box.hidden = false;
    // Coming back to the page, the browser may put the earlier text into the field again.
    filter();
});
