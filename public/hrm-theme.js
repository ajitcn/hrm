(() => {
    const storageKey = 'hrm-color-theme';
    const root = document.documentElement;

    function applyTheme(theme) {
        const dark = theme === 'dark';
        root.dataset.theme = dark ? 'dark' : 'light';
        const label = dark ? 'Light mode' : 'Dark mode';
        const description = `Switch to ${label.toLowerCase()}`;
        document.querySelectorAll('[data-theme-toggle]').forEach((button) => {
            button.querySelector('[data-theme-toggle-label]').textContent = label;
            button.setAttribute('aria-label', description);
            button.title = description;
            button.hidden = false;
        });
    }

    try {
        applyTheme(localStorage.getItem(storageKey));
    } catch {
        applyTheme('light');
    }

    document.addEventListener('DOMContentLoaded', () => applyTheme(root.dataset.theme), { once: true });
    document.addEventListener('hrm:shell-replaced', () => applyTheme(root.dataset.theme));
    document.addEventListener('click', (event) => {
        if (!event.target.closest('[data-theme-toggle]')) return;

        const theme = root.dataset.theme === 'dark' ? 'light' : 'dark';
        applyTheme(theme);
        try {
            localStorage.setItem(storageKey, theme);
        } catch {
            // Theme switching still works for the current document.
        }
    });
    window.addEventListener('storage', (event) => {
        if (event.key === storageKey || event.key === null) applyTheme(event.newValue);
    });
})();
