// The preview in the editor: puts the page made by the program into a frame where no script can run, and points at the
// edited item. Only what has changed is replaced, so it does not flash while typing.
document.addEventListener('alpine:init', () => {
    window.Alpine.data('startPagePreview', () => ({
        init() {
            const root = this.$el;
            const frame = root.querySelector('iframe');
            let shown = null;

            const show = () => {
                const { html, mark, mode } = root.dataset;
                const target = frame.contentDocument;

                // The frame can still be without any content.
                if (target?.documentElement) {
                    target.documentElement.dataset.mode = mode;
                }

                if (!target?.body || shown === html + mark) {
                    return;
                }

                const page = new DOMParser().parseFromString(html, 'text/html');
                page.querySelectorAll('script').forEach((script) => script.remove());
                const scrolled = frame.contentWindow.scrollY;

                if (target.head.innerHTML !== page.head.innerHTML) {
                    target.head.replaceWith(target.importNode(page.head, true));
                }

                target.body.replaceWith(target.importNode(page.body, true));
                target.body.inert = true;
                const item = mark ? target.querySelector(mark) : null;

                if (item) {
                    item.style.outline = '3px solid #d9822b';
                    item.style.outlineOffset = '-1px';
                }

                // The first time it has to wait for the style sheet of the page.
                const scroll = () => {
                    const place = item?.getBoundingClientRect();
                    const isInView = place && place.top >= 80 && place.bottom <= frame.clientHeight;
                    frame.contentWindow.scrollTo(0, !place || isInView ? frame.contentWindow.scrollY : frame.contentWindow.scrollY + place.top - frame.clientHeight / 3);
                };
                frame.contentWindow.scrollTo(0, scrolled);
                scroll();
                shown === null && [150, 600].forEach((delay) => setTimeout(scroll, delay));
                shown = html + mark;
            };

            const observer = new MutationObserver(show);
            observer.observe(root, { attributes: true, attributeFilter: ['data-html', 'data-mark', 'data-mode'] });
            frame.addEventListener('load', () => {
                shown = null;
                show();
            });
            show();
        },
    }));
});
