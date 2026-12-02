import Alpine from 'alpinejs';
import { initFlightGlobe } from './globe-scene';
import { initAppleMotion } from './motion';

window.Alpine = Alpine;
Alpine.start();

const bootInteractiveLayer = () => {
    initAppleMotion();
    initFlightGlobe();
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bootInteractiveLayer);
} else {
    bootInteractiveLayer();
}
