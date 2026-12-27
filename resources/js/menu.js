// Main menu: the Menu button on a phone, and the dropdown groups on wider
// screens. One group is open at a time; clicking away or pressing Escape
// closes it and returns focus to its button.
const header = document.querySelector('[data-site-header]');

if (header) {
    const toggle = header.querySelector('[data-menu-toggle]');
    const groups = [...header.querySelectorAll('[data-nav-group]')];

    const close = (group) => {
        group.removeAttribute('data-open');
        group.querySelector('[data-nav-toggle]').setAttribute('aria-expanded', 'false');
    };

    const closeAll = (except = null) => groups.filter((group) => group !== except).forEach(close);

    toggle?.addEventListener('click', () => {
        const open = header.toggleAttribute('data-menu-open');

        toggle.setAttribute('aria-expanded', String(open));
    });

    groups.forEach((group) => {
        const button = group.querySelector('[data-nav-toggle]');

        button.addEventListener('click', () => {
            closeAll(group);

            const open = group.toggleAttribute('data-open');

            button.setAttribute('aria-expanded', String(open));
        });

        group.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && group.hasAttribute('data-open')) {
                close(group);
                button.focus();
            }
        });
    });

    document.addEventListener('click', (event) => {
        if (!event.target.closest('[data-nav-group]')) {
            closeAll();
        }
    });

    document.addEventListener('focusin', (event) => {
        if (!event.target.closest('[data-nav-group]')) {
            closeAll();
        }
    });
}
