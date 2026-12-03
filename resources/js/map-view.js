import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

const LIGHT_TILES = 'https://{s}.basemaps.cartocdn.com/rastertiles/voyager/{z}/{x}/{y}{r}.png';
const DARK_TILES = 'https://{s}.basemaps.cartocdn.com/dark_all/{z}/{x}/{y}{r}.png';
const TILE_ATTR = '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> &copy; <a href="https://carto.com/attributions">CARTO</a>';

function buildCurvePoints(start, end, steps = 24) {
    const [lat1, lon1] = start;
    const [lat2, lon2] = end;
    const midLat = (lat1 + lat2) / 2;
    const midLon = (lon1 + lon2) / 2;
    const dist = Math.hypot(lat2 - lat1, lon2 - lon1);
    const curveLift = Math.min(8, dist * 0.16);
    const ctrlLat = midLat + curveLift;
    const ctrlLon = midLon;

    const pts = [];
    for (let i = 0; i <= steps; i += 1) {
        const t = i / steps;
        const oneMinusT = 1 - t;
        const lat = oneMinusT * oneMinusT * lat1 + 2 * oneMinusT * t * ctrlLat + t * t * lat2;
        const lon = oneMinusT * oneMinusT * lon1 + 2 * oneMinusT * t * ctrlLon + t * t * lon2;
        pts.push([lat, lon]);
    }
    return pts;
}

function parseMapPayload(rawAttr) {
    if (!rawAttr) return null;
    try {
        return JSON.parse(rawAttr);
    } catch {
        try {
            const normalized = rawAttr
                .replaceAll('&quot;', '"')
                .replaceAll('&#039;', "'")
                .replaceAll('&amp;', '&');
            return JSON.parse(normalized);
        } catch {
            return null;
        }
    }
}

export function initFlightMap() {
    const container = document.getElementById('fw-results-map');
    if (!container) return;

    const payload = parseMapPayload(container.getAttribute('data-map-payload'));
    if (!payload) return;

    const origin = payload.origin || { iata: 'DXB', city: 'Dubai', lat: 25.2532, lon: 55.3657 };
    const destinations = Array.isArray(payload.destinations) ? payload.destinations : [];

    const map = L.map(container, {
        zoomControl: true,
        scrollWheelZoom: false,
        attributionControl: true,
        minZoom: 2,
        maxZoom: 9,
    });

    const isDark = () => document.documentElement.classList.contains('dark');
    let tileLayer = L.tileLayer(isDark() ? DARK_TILES : LIGHT_TILES, {
        attribution: TILE_ATTR,
        subdomains: 'abcd',
        maxZoom: 18,
    }).addTo(map);

    const swapTiles = () => {
        const nextUrl = isDark() ? DARK_TILES : LIGHT_TILES;
        map.removeLayer(tileLayer);
        tileLayer = L.tileLayer(nextUrl, {
            attribution: TILE_ATTR,
            subdomains: 'abcd',
            maxZoom: 18,
        }).addTo(map);
    };

    window.addEventListener('fw:theme-changed', swapTiles);

    const originIcon = L.divIcon({
        className: 'fw-map-origin-wrap',
        html: `<div class="fw-map-origin-pin"><span>${origin.iata}</span></div>`,
        iconSize: [52, 26],
        iconAnchor: [26, 13],
    });
    L.marker([origin.lat, origin.lon], { icon: originIcon, zIndexOffset: 600 }).addTo(map);

    const bounds = L.latLngBounds([[origin.lat, origin.lon]]);
    const arcsByIata = new Map();
    const markersByIata = new Map();

    destinations.forEach((dest) => {
        if (typeof dest.lat !== 'number' || typeof dest.lon !== 'number') return;

        bounds.extend([dest.lat, dest.lon]);

        const statusClass =
            dest.visa_status === 'visa_free'
                ? 'is-vf'
                : dest.visa_status === 'visa_on_arrival'
                  ? 'is-voa'
                  : 'is-evisa';

        const arcColor =
            dest.visa_status === 'visa_free'
                ? '#0d6e5b'
                : dest.visa_status === 'visa_on_arrival'
                  ? '#1d4ed8'
                  : '#b45309';

        const arc = L.polyline(buildCurvePoints([origin.lat, origin.lon], [dest.lat, dest.lon]), {
            color: arcColor,
            weight: 1.6,
            opacity: 0.4,
            dashArray: '5 6',
            interactive: false,
        }).addTo(map);
        arcsByIata.set(dest.iata, arc);

        const pinIcon = L.divIcon({
            className: 'fw-map-pin-wrap',
            html: `<button type="button" class="fw-map-pin ${statusClass}" data-pin-iata="${dest.iata}" aria-label="${dest.city} (${dest.iata}) ${dest.price_label}">
                <span class="fw-map-pin-dot"></span>
                <span class="fw-map-pin-code">${dest.iata}</span>
                <span class="fw-map-pin-price">${dest.price_label}</span>
            </button>`,
            iconSize: [116, 32],
            iconAnchor: [58, 16],
        });

        const marker = L.marker([dest.lat, dest.lon], {
            icon: pinIcon,
            zIndexOffset: dest.is_best ? 500 : 200,
        }).addTo(map);

        marker.bindPopup(
            `<div class="fw-map-popup">
                <div class="fw-map-popup-head">
                    <span><strong>${dest.city}</strong> <span class="mono-code">(${dest.iata})</span></span>
                    <span class="fw-map-popup-score">${dest.match_score}% match</span>
                </div>
                <div class="fw-map-popup-meta">${dest.visa_label} &middot; ${dest.stops_label} &middot; ${dest.duration}</div>
                <div class="fw-map-popup-prices">
                    <div><span>Flight</span><strong>${dest.price_label}</strong></div>
                    <div><span>Est. trip</span><strong>${dest.trip_total_label}</strong></div>
                </div>
                <a href="${dest.flight_url}" target="_blank" rel="noopener noreferrer" class="fw-map-popup-cta">View flight deal</a>
            </div>`,
            { closeButton: true, maxWidth: 260 }
        );

        marker.on('click', () => {
            highlightDestination(dest.iata, true);
        });

        markersByIata.set(dest.iata, marker);
    });

    const fitMap = () => {
        if (destinations.length > 0) {
            map.fitBounds(bounds, { padding: [46, 46], maxZoom: 6 });
        } else {
            map.setView([origin.lat, origin.lon], 4);
        }
    };

    fitMap();

    function highlightDestination(iata, scrollToCard = false) {
        document.querySelectorAll('.fw-map-pin.is-active').forEach((el) => el.classList.remove('is-active'));
        document.querySelectorAll('[data-trip-card].is-map-active').forEach((el) => el.classList.remove('is-map-active'));

        arcsByIata.forEach((arc, key) => {
            arc.setStyle({ weight: key === iata ? 2.8 : 1.6, opacity: key === iata ? 0.88 : 0.3 });
        });

        const pinEl = container.querySelector(`.fw-map-pin[data-pin-iata="${iata}"]`);
        if (pinEl) pinEl.classList.add('is-active');

        const card = document.querySelector(`[data-trip-card="${iata}"]`);
        if (card) {
            card.classList.add('is-map-active');
            if (scrollToCard) {
                card.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        }
    }

    document.querySelectorAll('[data-trip-card]').forEach((card) => {
        const iata = card.getAttribute('data-trip-card');
        if (!iata) return;
        card.addEventListener('mouseenter', () => highlightDestination(iata, false));
        card.addEventListener('focusin', () => highlightDestination(iata, false));
    });

    requestAnimationFrame(() => {
        map.invalidateSize();
        fitMap();
        if (payload.target_iata && markersByIata.has(payload.target_iata)) {
            highlightDestination(payload.target_iata, false);
            markersByIata.get(payload.target_iata)?.openPopup();
        }
    });

    if (typeof ResizeObserver !== 'undefined') {
        let hadZero = container.clientWidth === 0 || container.clientHeight === 0;
        const ro = new ResizeObserver(() => {
            if (container.clientWidth > 0 && container.clientHeight > 0) {
                map.invalidateSize();
                if (hadZero) {
                    fitMap();
                    hadZero = false;
                }
            }
        });
        ro.observe(container);
    }

    window.fwInvalidateMap = () => {
        setTimeout(() => {
            map.invalidateSize();
            fitMap();
        }, 80);
    };
}
