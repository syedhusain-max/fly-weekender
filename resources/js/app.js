import Alpine from 'alpinejs';
import { initAppleMotion } from './motion';
import { initFlightMap } from './map-view';
import { initThemeToggle, readSavedTrips, toggleSavedTrip, writeSavedTrips } from './saved-trips';

window.Alpine = Alpine;

document.addEventListener('alpine:init', () => {
    Alpine.store('ui', {
        tab: window.location.hash === '#gcc-holidays' ? 'holidays' : 'explore',
        filterSheetOpen: false,

        setTab(nextTab) {
            if (nextTab === 'saved') {
                Alpine.store('saved').drawerOpen = true;
                return;
            }
            this.tab = nextTab;
            if (window.innerWidth < 768) {
                window.scrollTo({ top: 0, behavior: 'smooth' });
            } else if (nextTab === 'holidays') {
                const target = document.getElementById('gcc-holidays');
                target?.scrollIntoView({ behavior: 'smooth' });
            }
        },

        openFilters() {
            this.filterSheetOpen = true;
        },

        closeFilters() {
            this.filterSheetOpen = false;
        },
    });

    Alpine.store('saved', {
        drawerOpen: false,
        items: readSavedTrips(),

        has(key) {
            return this.items.some((i) => i.key === key);
        },

        toggle(item) {
            toggleSavedTrip(item);
            this.items = readSavedTrips();
        },

        remove(key) {
            const next = this.items.filter((i) => i.key !== key);
            writeSavedTrips(next);
            this.items = next;
        },

        clear() {
            writeSavedTrips([]);
            this.items = [];
        },

        get count() {
            return this.items.length;
        },
    });
});

Alpine.start();

const bootInteractiveLayer = () => {
    initAppleMotion();
    initThemeToggle();
    initFlightMap();
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bootInteractiveLayer);
} else {
    bootInteractiveLayer();
}
