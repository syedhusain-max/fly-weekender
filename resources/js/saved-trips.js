const STORAGE_KEY_SAVED = 'fw_saved_trips_v1';
const STORAGE_KEY_THEME = 'fw_theme_v1';

export function readSavedTrips() {
    try {
        const raw = window.localStorage.getItem(STORAGE_KEY_SAVED);
        const parsed = raw ? JSON.parse(raw) : [];
        return Array.isArray(parsed) ? parsed : [];
    } catch {
        return [];
    }
}

export function writeSavedTrips(trips) {
    try {
        window.localStorage.setItem(STORAGE_KEY_SAVED, JSON.stringify(trips));
    } catch {
        // Ignore storage quota errors
    }
    window.dispatchEvent(new CustomEvent('fw:saved-changed', { detail: { count: trips.length, trips } }));
}

export function toggleSavedTrip(item) {
    const existing = readSavedTrips();
    const idx = existing.findIndex((t) => t.key === item.key);
    if (idx >= 0) {
        existing.splice(idx, 1);
        writeSavedTrips(existing);
        return false;
    }
    existing.unshift({ ...item, savedAt: new Date().toISOString() });
    writeSavedTrips(existing.slice(0, 30));
    return true;
}

export function syncThemeMeta(isDark) {
    const meta = document.querySelector('meta[name="theme-color"]');
    if (meta) {
        meta.setAttribute('content', isDark ? '#0a0b0d' : '#f7f7f5');
    }
}

export function initThemeToggle() {
    syncThemeMeta(document.documentElement.classList.contains('dark'));

    const applyTheme = (theme) => {
        const isDark = theme === 'dark';
        document.documentElement.classList.toggle('dark', isDark);
        syncThemeMeta(isDark);
        document.querySelectorAll('[data-theme-toggle]').forEach((btn) => {
            btn.setAttribute('aria-pressed', isDark ? 'true' : 'false');
        });
        window.dispatchEvent(new CustomEvent('fw:theme-changed', { detail: { theme } }));
    };

    document.querySelectorAll('[data-theme-toggle]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const next = document.documentElement.classList.contains('dark') ? 'light' : 'dark';
            try {
                window.localStorage.setItem(STORAGE_KEY_THEME, next);
            } catch {
                // ignore
            }
            applyTheme(next);
        });
    });
}
