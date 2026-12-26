/*
 * Suggestions under the search fields marked with data-hg-search-suggest: the titles of the first hits.
 * Events on the form (cancelable): "hg-search:suggestions" (detail.items may be changed), "hg-search:choose".
 */
(() => {
    if (window.hgSearchSuggest) {
        return;
    }

    let count = 0;

    const init = (form) => {
        const input = form.querySelector('input[name="q"]');
        if (!input || input.dataset.hgSearchReady) {
            return;
        }
        input.dataset.hgSearchReady = '1';

        const list = document.createElement('ul');
        list.id = `hg-search-suggestions-${++count}`;
        list.className = 'hg-search-suggestions';
        list.setAttribute('role', 'listbox');
        list.setAttribute('aria-label', form.dataset.suggestionsLabel || '');
        list.hidden = true;
        input.after(list);
        input.setAttribute('role', 'combobox');
        input.setAttribute('aria-autocomplete', 'list');
        input.setAttribute('aria-controls', list.id);
        input.setAttribute('aria-expanded', 'false');
        input.setAttribute('autocomplete', 'off');

        let items = [];
        let active = -1;
        let timer = null;
        let request = null;

        const emit = (name, detail) => form.dispatchEvent(new CustomEvent(name, {bubbles: true, cancelable: true, detail}));

        const close = () => {
            clearTimeout(timer);
            request?.abort();
            list.hidden = true;
            active = -1;
            input.setAttribute('aria-expanded', 'false');
            input.removeAttribute('aria-activedescendant');
        };

        const choose = (item) => {
            if (!emit('hg-search:choose', {item})) {
                return;
            }
            if (item.url) {
                window.location.assign(item.url);
            } else {
                input.value = item.title;
                form.requestSubmit();
            }
        };

        const activate = (index) => {
            active = index;
            [...list.children].forEach((option, i) => option.setAttribute('aria-selected', i === active ? 'true' : 'false'));
            if (active < 0) {
                input.removeAttribute('aria-activedescendant');
            } else {
                input.setAttribute('aria-activedescendant', list.children[active].id);
            }
        };

        const show = (found) => {
            const detail = {items: found, term: input.value};
            if (!emit('hg-search:suggestions', detail)) {
                return;
            }
            items = detail.items;
            list.replaceChildren(...items.map((item, i) => {
                const option = document.createElement('li');
                option.id = `${list.id}-${i}`;
                option.className = 'hg-search-suggestions__item';
                option.setAttribute('role', 'option');
                option.textContent = item.title;
                // mousedown: before the field loses the focus
                option.addEventListener('mousedown', (event) => event.preventDefault());
                option.addEventListener('click', () => choose(item));
                return option;
            }));
            activate(-1);
            list.hidden = 0 === items.length;
            input.setAttribute('aria-expanded', String(!list.hidden));
        };

        const load = async (term) => {
            request = new AbortController();
            const url = new URL(form.getAttribute('action') || window.location.pathname, window.location.href);
            url.search = new URLSearchParams({suggest: term}).toString();
            try {
                const response = await fetch(url, {signal: request.signal, headers: {Accept: 'application/json'}});
                if (response.ok) {
                    show(await response.json());
                }
            } catch {
                // without suggestions the form still works
            }
        };

        input.addEventListener('input', () => {
            close();
            const term = input.value.trim();
            if (term.length >= 2) {
                timer = setTimeout(() => load(term), 200);
            }
        });
        input.addEventListener('keydown', (event) => {
            if ('Escape' === event.key && !list.hidden) {
                event.preventDefault();
                close();
            } else if (('ArrowDown' === event.key || 'ArrowUp' === event.key) && !list.hidden) {
                event.preventDefault();
                const step = 'ArrowDown' === event.key ? 1 : -1;
                // -1 is the field itself
                activate(((active + 1 + step + items.length + 1) % (items.length + 1)) - 1);
            } else if ('Enter' === event.key && !list.hidden && active >= 0) {
                event.preventDefault();
                choose(items[active]);
            }
        });
        input.addEventListener('blur', close);
    };

    window.hgSearchSuggest = (root = document) => root.querySelectorAll('form[data-hg-search-suggest]').forEach(init);

    if ('loading' === document.readyState) {
        document.addEventListener('DOMContentLoaded', () => window.hgSearchSuggest());
    } else {
        window.hgSearchSuggest();
    }
    document.addEventListener('turbo:load', () => window.hgSearchSuggest());
})();
