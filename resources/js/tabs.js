// Tabs for long pages (Settings, Reports, a job card). The tab list is a
// set of links to sections on the page; with this script only the chosen
// section is shown. Without it the links simply jump down the page.
//
// The chosen tab is kept in the address (#estimate), so links and
// redirects can open a particular tab, and remembered per page for the
// next visit in the same browser tab.
document.querySelectorAll('[data-tabs]').forEach((list) => {
    const tabs = [...list.querySelectorAll('a[href^="#"]')];
    const panels = new Map(tabs.map((tab) => [tab, document.getElementById(tab.hash.slice(1))]));

    if ([...panels.values()].some((panel) => !panel)) {
        return;
    }

    const memory = `tab:${location.pathname}`;

    list.setAttribute('role', 'tablist');

    tabs.forEach((tab) => {
        const panel = panels.get(tab);

        tab.setAttribute('role', 'tab');
        tab.setAttribute('aria-controls', panel.id);
        tab.id = tab.id || `tab-${panel.id}`;
        panel.setAttribute('role', 'tabpanel');
        panel.setAttribute('aria-labelledby', tab.id);
        panel.setAttribute('data-tab-panel', '');
    });

    const select = (tab, { focus = false, remember = true } = {}) => {
        tabs.forEach((other) => {
            const chosen = other === tab;

            other.setAttribute('aria-selected', String(chosen));
            other.tabIndex = chosen ? 0 : -1;
            panels.get(other).hidden = !chosen;
        });

        if (remember) {
            sessionStorage.setItem(memory, tab.hash);
            history.replaceState(null, '', tab.hash);
        }

        if (focus) {
            tab.focus();
        }

        tab.scrollIntoView({ block: 'nearest', inline: 'nearest' });
    };

    // A hash may name a tab's section or something inside one.
    const tabFor = (hash) => {
        const target = hash.length > 1 ? document.getElementById(decodeURIComponent(hash.slice(1))) : null;

        return target ? tabs.find((tab) => panels.get(tab).contains(target)) : undefined;
    };

    const bringIntoView = (tab) => {
        const panel = panels.get(tab);

        if (panel.getBoundingClientRect().top < 0) {
            panel.scrollIntoView({ block: 'start' });
        }
    };

    tabs.forEach((tab) => {
        tab.addEventListener('click', (event) => {
            event.preventDefault();
            select(tab);
            bringIntoView(tab);
        });
    });

    list.addEventListener('keydown', (event) => {
        const current = tabs.indexOf(document.activeElement);

        if (current === -1) {
            return;
        }

        const move = { ArrowRight: 1, ArrowDown: 1, ArrowLeft: -1, ArrowUp: -1 }[event.key];
        const target = event.key === 'Home' ? 0 : event.key === 'End' ? tabs.length - 1 : move ? (current + move + tabs.length) % tabs.length : null;

        if (target !== null) {
            event.preventDefault();
            select(tabs[target], { focus: true });
        }
    });

    // Links elsewhere on the page that point into a tab ("See who", "Go to
    // the estimate") open that tab.
    window.addEventListener('hashchange', () => {
        const tab = tabFor(location.hash);

        if (tab) {
            select(tab);
            document.getElementById(location.hash.slice(1))?.scrollIntoView({ block: 'start' });
        }
    });

    // A form spread over several tabs: when the browser refuses to submit
    // because of a field on a hidden tab, show that tab so the message can
    // be seen.
    document.addEventListener('invalid', (event) => {
        const tab = tabs.find((candidate) => panels.get(candidate).contains(event.target));

        if (tab && panels.get(tab).hidden) {
            select(tab);
        }
    }, true);

    const start = tabFor(location.hash)
        ?? tabs.find((tab) => tab.hasAttribute('data-tab-attention'))
        ?? tabFor(sessionStorage.getItem(memory) ?? '')
        ?? tabs[0];

    select(start, { remember: false });

    if (tabFor(location.hash)) {
        requestAnimationFrame(() => bringIntoView(start));
    }
});

// Forms that should not be left half-edited: show a reminder once anything
// changes, and ask before the page is closed with changes unsaved.
document.querySelectorAll('[data-warn-unsaved]').forEach((form) => {
    const notice = form.querySelector('[data-unsaved-notice]');
    let dirty = false;

    const markDirty = () => {
        dirty = true;
        notice?.removeAttribute('hidden');
    };

    form.addEventListener('input', markDirty);
    form.addEventListener('change', markDirty);
    form.addEventListener('submit', () => {
        dirty = false;
    });

    window.addEventListener('beforeunload', (event) => {
        if (dirty) {
            event.preventDefault();
        }
    });
});
