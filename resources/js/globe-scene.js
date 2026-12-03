import * as THREE from 'three';

const AIRPORT_COORDS = {
    DXB: [25.2532, 55.3657],
    AUH: [24.433, 54.6511],
    SHJ: [25.3286, 55.5172],
    DOH: [25.2731, 51.6081],
    RUH: [24.9576, 46.6988],
    JED: [21.6796, 39.1565],
    BOM: [19.0896, 72.8656],
    DEL: [28.5562, 77.1],
    BLR: [13.1986, 77.7066],
    COK: [10.152, 76.4019],
    LHR: [51.47, -0.4543],
    LON: [51.5072, -0.1276],
    MAN: [53.3537, -2.275],
    SIN: [1.3644, 103.9915],
    TBS: [41.6692, 44.9547],
    EVN: [40.1473, 44.3959],
    ALA: [43.3521, 77.0405],
    MCT: [23.5933, 58.2844],
    BKK: [13.69, 100.7501],
    HKT: [8.1132, 98.3169],
    CMB: [7.1808, 79.8841],
    MLE: [4.1918, 73.5291],
    KUL: [2.7456, 101.7099],
    IST: [41.2753, 28.7519],
    SAW: [40.8986, 29.3092],
    AMM: [31.7226, 35.9932],
    DPS: [-8.7482, 115.1672],
    BAH: [26.2708, 50.6336],
    CAI: [30.1219, 31.4056],
    LCA: [34.8751, 33.6249],
    TIA: [41.4147, 19.7206],
    BEG: [44.8184, 20.3091],
    PRG: [50.1008, 14.26],
    CDG: [49.0097, 2.5479],
    SYD: [-33.9461, 151.1772],
    MEL: [-37.669, 144.841],
    NRT: [35.772, 140.3929],
    JFK: [40.6413, -73.7781],
    ZRH: [47.4647, 8.5492],
    FCO: [41.8003, 12.2389],
    BCN: [41.2974, 2.0833],
    GYD: [40.4675, 50.0467],
    BAK: [40.4675, 50.0467],
    TAS: [41.2579, 69.2812],
    SGN: [10.8188, 106.6519],
    KWI: [29.2266, 47.9689],
    KTM: [27.6966, 85.3591],
    VIE: [48.1103, 16.5697],
    ICN: [37.4602, 126.4407],
};

const STATUS_COLORS = {
    visa_free: 0x30d158,
    visa_on_arrival: 0x2997ff,
    evisa: 0xffd60a,
    visa_required: 0xff453a,
};

function latLonToVector3(lat, lon, radius) {
    const phi = (90 - lat) * (Math.PI / 180);
    const theta = (lon + 180) * (Math.PI / 180);

    return new THREE.Vector3(
        -radius * Math.sin(phi) * Math.cos(theta),
        radius * Math.cos(phi),
        radius * Math.sin(phi) * Math.sin(theta),
    );
}

function targetAnglesForCoord(lat, lon) {
    // Rotate globe group so (lat, lon) faces +Z camera nicely
    const phi = (90 - lat) * (Math.PI / 180);
    const theta = (lon + 180) * (Math.PI / 180);
    const point = new THREE.Vector3(
        -Math.sin(phi) * Math.cos(theta),
        Math.cos(phi),
        Math.sin(phi) * Math.sin(theta),
    );
    const rotY = Math.atan2(-point.x, point.z);
    const rotX = THREE.MathUtils.clamp(lat * (Math.PI / 180) * 0.55, -0.55, 0.55);
    return { rotX, rotY };
}

function buildGraticuleRing(radius, tiltX, tiltZ, color, opacity) {
    const points = [];
    const segments = 96;
    for (let i = 0; i <= segments; i++) {
        const angle = (i / segments) * Math.PI * 2;
        points.push(new THREE.Vector3(Math.cos(angle) * radius, 0, Math.sin(angle) * radius));
    }
    const geometry = new THREE.BufferGeometry().setFromPoints(points);
    const material = new THREE.LineBasicMaterial({ color, transparent: true, opacity });
    const ring = new THREE.Line(geometry, material);
    ring.rotation.x = tiltX;
    ring.rotation.z = tiltZ;
    return ring;
}

export function initFlightGlobe() {
    const canvas = document.querySelector('[data-flight-globe]');
    if (!canvas) {
        return;
    }

    const stage = canvas.closest('.globe-stage') || canvas.parentElement;
    const toggleBtn = stage?.querySelector('[data-globe-toggle]') || null;
    const focusLabelEl = stage?.querySelector('[data-globe-caption]') || null;
    const defaultCaption = focusLabelEl ? focusLabelEl.textContent.trim() : '';

    let routes = [];
    try {
        routes = JSON.parse(canvas.dataset.routes || '[]');
    } catch {
        routes = [];
    }

    const originIata = (canvas.dataset.origin || 'DXB').toUpperCase();
    const originCoord = AIRPORT_COORDS[originIata] || AIRPORT_COORDS.DXB;

    let renderer;
    try {
        renderer = new THREE.WebGLRenderer({
            canvas,
            antialias: true,
            alpha: true,
            powerPreference: 'high-performance',
        });
    } catch {
        return;
    }

    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const GLOBE_RADIUS = 1.52;

    const scene = new THREE.Scene();
    const camera = new THREE.PerspectiveCamera(36, 1, 0.1, 40);
    camera.position.set(0, 0.12, 4.45);

    // High-contrast Apple Weather / Flighty obsidian studio lighting
    scene.add(new THREE.HemisphereLight(0xdbeafe, 0x0c1424, 1.45));

    const keyLight = new THREE.DirectionalLight(0xffffff, 1.65);
    keyLight.position.set(4.5, 5.2, 5.8);
    scene.add(keyLight);

    const rimLight = new THREE.DirectionalLight(0x2997ff, 1.35);
    rimLight.position.set(-4.8, -1.6, -3.2);
    scene.add(rimLight);

    const globeGroup = new THREE.Group();
    scene.add(globeGroup);

    const routesGroup = new THREE.Group();
    globeGroup.add(routesGroup);

    // Deep midnight sapphire-titanium globe
    const sphereGeo = new THREE.SphereGeometry(GLOBE_RADIUS, 64, 64);
    const sphereMat = new THREE.MeshPhysicalMaterial({
        color: 0x15233d,
        emissive: 0x081020,
        roughness: 0.46,
        metalness: 0.22,
        clearcoat: 0.45,
        clearcoatRoughness: 0.28,
    });
    globeGroup.add(new THREE.Mesh(sphereGeo, sphereMat));

    // Crisp illuminated latitude/longitude graticule ribs
    [-0.5, 0, 0.5].forEach((latRatio) => {
        const y = latRatio * GLOBE_RADIUS * 0.85;
        const r = Math.sqrt(Math.max(0.05, GLOBE_RADIUS * GLOBE_RADIUS - y * y)) + 0.005;
        const ring = buildGraticuleRing(r, 0, 0, 0x3b5988, 0.55);
        ring.position.y = y;
        globeGroup.add(ring);
    });

    for (let i = 0; i < 6; i++) {
        globeGroup.add(buildGraticuleRing(GLOBE_RADIUS + 0.005, Math.PI / 2, (i * Math.PI) / 6, 0x334d75, 0.4));
    }

    // Subtle outer orbital trajectory ring
    const orbitRing = buildGraticuleRing(GLOBE_RADIUS + 0.24, 0.32, -0.18, 0x4b74b5, 0.45);
    scene.add(orbitRing);

    // Luminous sapphire atmospheric edge rim
    const haloGeo = new THREE.SphereGeometry(GLOBE_RADIUS + 0.1, 48, 48);
    const haloMat = new THREE.MeshBasicMaterial({
        color: 0x2997ff,
        transparent: true,
        opacity: 0.12,
        side: THREE.BackSide,
    });
    globeGroup.add(new THREE.Mesh(haloGeo, haloMat));

    // Bright global city anchor dots
    const ambientDotGeo = new THREE.SphereGeometry(0.017, 10, 10);
    const ambientDotMat = new THREE.MeshBasicMaterial({ color: 0x87a9da });
    Object.values(AIRPORT_COORDS).forEach(([lat, lon]) => {
        const dot = new THREE.Mesh(ambientDotGeo, ambientDotMat);
        dot.position.copy(latLonToVector3(lat, lon, GLOBE_RADIUS + 0.01));
        globeGroup.add(dot);
    });

    // Origin beacon & flight corridors container
    let activeOriginIata = originIata;
    let activeOriginCoord = originCoord;
    let pulseRing = null;
    let pulseRingMat = null;
    const routeObjects = new Map();
    const beadGeo = new THREE.SphereGeometry(0.034, 14, 14);
    const destGeo = new THREE.SphereGeometry(0.036, 14, 14);
    const pulseRingGeo = new THREE.RingGeometry(0.06, 0.088, 32);

    const rebuildRoutes = (nextOriginIata, nextRoutes) => {
        routeObjects.clear();
        while (routesGroup.children.length > 0) {
            const child = routesGroup.children[0];
            routesGroup.remove(child);
            if (child.geometry && child.geometry !== beadGeo && child.geometry !== destGeo && child.geometry !== pulseRingGeo) {
                child.geometry.dispose();
            }
            if (child.material && child.material !== pulseRingMat) {
                child.material.dispose();
            }
        }

        activeOriginIata = (nextOriginIata || 'DXB').toUpperCase();
        activeOriginCoord = AIRPORT_COORDS[activeOriginIata] || AIRPORT_COORDS.DXB;

        const originVec = latLonToVector3(activeOriginCoord[0], activeOriginCoord[1], GLOBE_RADIUS + 0.025);
        const originBeacon = new THREE.Mesh(
            new THREE.SphereGeometry(0.052, 18, 18),
            new THREE.MeshBasicMaterial({ color: 0x2997ff }),
        );
        originBeacon.position.copy(originVec);
        routesGroup.add(originBeacon);

        pulseRingMat = new THREE.MeshBasicMaterial({
            color: 0x64b5ff,
            transparent: true,
            opacity: 0.85,
            side: THREE.DoubleSide,
        });
        pulseRing = new THREE.Mesh(pulseRingGeo, pulseRingMat);
        pulseRing.position.copy(originVec.clone().normalize().multiplyScalar(GLOBE_RADIUS + 0.018));
        pulseRing.lookAt(originVec.clone().multiplyScalar(2));
        routesGroup.add(pulseRing);

        (Array.isArray(nextRoutes) ? nextRoutes : []).forEach((route, idx) => {
            const iata = String(route.iata || '').toUpperCase();
            const destCoord = AIRPORT_COORDS[iata];
            if (!destCoord || iata === activeOriginIata) {
                return;
            }

            const colorHex = STATUS_COLORS[route.status] || STATUS_COLORS.visa_on_arrival;
            const start = latLonToVector3(activeOriginCoord[0], activeOriginCoord[1], GLOBE_RADIUS + 0.015);
            const end = latLonToVector3(destCoord[0], destCoord[1], GLOBE_RADIUS + 0.015);
            const distance = start.distanceTo(end);
            const arcLift = Math.min(0.88, Math.max(0.24, distance * 0.36));

            const mid = start.clone().add(end).multiplyScalar(0.5).normalize().multiplyScalar(GLOBE_RADIUS + arcLift);
            const curve = new THREE.QuadraticBezierCurve3(start, mid, end);
            const arcGeo = new THREE.TubeGeometry(curve, 36, 0.013, 8, false);
            const arcMat = new THREE.MeshBasicMaterial({
                color: colorHex,
                transparent: true,
                opacity: 0.78,
            });
            const arcMesh = new THREE.Mesh(arcGeo, arcMat);
            routesGroup.add(arcMesh);

            const destMat = new THREE.MeshBasicMaterial({ color: colorHex });
            const destMesh = new THREE.Mesh(destGeo, destMat);
            destMesh.position.copy(end);
            routesGroup.add(destMesh);

            const beadMat = new THREE.MeshBasicMaterial({ color: 0xffffff });
            const beadMesh = new THREE.Mesh(beadGeo, beadMat);
            routesGroup.add(beadMesh);

            routeObjects.set(iata, {
                iata,
                city: route.city || iata,
                coord: destCoord,
                curve,
                arcMat,
                destMesh,
                beadMesh,
                phase: (idx * 0.19) % 1,
                speed: 0.2 + (idx % 3) * 0.04,
            });
        });
    };

    rebuildRoutes(originIata, routes);

    // Initial orientation aimed near origin
    const initialAngles = targetAnglesForCoord(originCoord[0], originCoord[1]);
    globeGroup.rotation.x = initialAngles.rotX;
    globeGroup.rotation.y = initialAngles.rotY - 0.22;

    let targetRotX = globeGroup.rotation.x;
    let targetRotY = globeGroup.rotation.y;
    let focusedIata = null;
    let isDragging = false;
    let lastPointerX = 0;
    let lastPointerY = 0;
    let isUserPaused = reducedMotion;
    let isVisible = true;
    let rafId = null;

    const resize = () => {
        if (!stage) {
            return;
        }
        const width = Math.max(240, stage.clientWidth);
        const height = Math.max(240, stage.clientHeight);
        renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
        renderer.setSize(width, height, false);
        camera.aspect = width / height;
        camera.updateProjectionMatrix();
    };

    resize();
    const ro = typeof ResizeObserver !== 'undefined' ? new ResizeObserver(resize) : null;
    if (ro && stage) {
        ro.observe(stage);
    }

    // Highlight / aim globe on card or route hover/focus
    const applyFocus = (iata) => {
        focusedIata = iata && routeObjects.has(iata) ? iata : null;
        routeObjects.forEach((entry, code) => {
            const isActive = code === focusedIata;
            entry.arcMat.opacity = isActive ? 0.98 : (focusedIata ? 0.25 : 0.56);
            entry.destMesh.scale.setScalar(isActive ? 1.55 : 1);
        });

        if (focusedIata) {
            const entry = routeObjects.get(focusedIata);
            const midLat = (activeOriginCoord[0] + entry.coord[0]) / 2;
            const midLon = (activeOriginCoord[1] + entry.coord[1]) / 2;
            const angles = targetAnglesForCoord(midLat, midLon);
            targetRotX = angles.rotX;
            targetRotY = angles.rotY;
            if (focusLabelEl) {
                focusLabelEl.textContent = `${activeOriginIata} to ${entry.city} (${entry.iata})`;
            }
        } else if (focusLabelEl) {
            focusLabelEl.textContent = defaultCaption;
        }
    };

    window.addEventListener('globe:update', (event) => {
        const nextOrigin = event.detail?.origin || activeOriginIata;
        const nextRoutes = event.detail?.routes || [];
        focusedIata = null;
        rebuildRoutes(nextOrigin, nextRoutes);
        const angles = targetAnglesForCoord(activeOriginCoord[0], activeOriginCoord[1]);
        targetRotX = angles.rotX;
        targetRotY = angles.rotY - 0.18;
        if (focusLabelEl) {
            focusLabelEl.textContent = defaultCaption;
        }
        if (isUserPaused) {
            globeGroup.rotation.x = targetRotX;
            globeGroup.rotation.y = targetRotY;
            renderSingleFrame(performance.now() * 0.001);
        }
    });

    window.addEventListener('globe:focus', (event) => {
        const nextIata = event.detail?.iata ? String(event.detail.iata).toUpperCase() : null;
        applyFocus(nextIata);
        if (isUserPaused) {
            renderSingleFrame(performance.now() * 0.001);
        }
    });

    // Interactive drag-to-orbit
    canvas.addEventListener('pointerdown', (e) => {
        isDragging = true;
        focusedIata = null;
        lastPointerX = e.clientX;
        lastPointerY = e.clientY;
        canvas.setPointerCapture?.(e.pointerId);
    });

    window.addEventListener('pointermove', (e) => {
        if (!isDragging) {
            return;
        }
        const dx = e.clientX - lastPointerX;
        const dy = e.clientY - lastPointerY;
        lastPointerX = e.clientX;
        lastPointerY = e.clientY;

        targetRotY += dx * 0.007;
        targetRotX = THREE.MathUtils.clamp(targetRotX + dy * 0.005, -0.75, 0.75);
        if (isUserPaused) {
            globeGroup.rotation.x = targetRotX;
            globeGroup.rotation.y = targetRotY;
            renderSingleFrame(performance.now() * 0.001);
        }
    });

    window.addEventListener('pointerup', () => {
        isDragging = false;
    });

    // Subtle scroll-coupled camera zoom when scrolling hero
    let scrollFactor = 0;
    const onScroll = () => {
        const y = window.scrollY || 0;
        scrollFactor = THREE.MathUtils.clamp(y / 520, 0, 1);
    };
    window.addEventListener('scroll', onScroll, { passive: true });

    const renderSingleFrame = (elapsedSec) => {
        // Gentle pulse on origin ring
        if (pulseRing && pulseRingMat) {
            const pulse = 1 + (elapsedSec * 0.9) % 0.65;
            pulseRing.scale.setScalar(pulse);
            pulseRingMat.opacity = Math.max(0.08, 0.65 - ((elapsedSec * 0.9) % 0.65));
        }

        routeObjects.forEach((entry) => {
            const t = (entry.phase + elapsedSec * entry.speed) % 1;
            entry.beadMesh.position.copy(entry.curve.getPoint(t));
        });

        camera.position.z = 4.45 - scrollFactor * 0.28;
        camera.position.y = 0.12 - scrollFactor * 0.1;
        renderer.render(scene, camera);
    };

    const clock = new THREE.Clock();
    const tick = () => {
        if (isUserPaused || !isVisible || document.hidden) {
            rafId = null;
            return;
        }

        const delta = Math.min(clock.getDelta(), 0.05);
        const elapsed = clock.getElapsedTime();

        if (!isDragging && !focusedIata) {
            targetRotY += delta * 0.16;
        }

        globeGroup.rotation.y += (targetRotY - globeGroup.rotation.y) * 0.08;
        globeGroup.rotation.x += (targetRotX - globeGroup.rotation.x) * 0.08;
        orbitRing.rotation.y -= delta * 0.06;

        renderSingleFrame(elapsed);
        rafId = requestAnimationFrame(tick);
    };

    const syncPlayback = () => {
        if (toggleBtn) {
            toggleBtn.setAttribute('aria-pressed', String(!isUserPaused));
            const labelNode = toggleBtn.querySelector('[data-globe-toggle-label]');
            if (labelNode) {
                labelNode.textContent = isUserPaused ? 'Play globe' : 'Pause globe';
            }
        }
        if (!isUserPaused && isVisible && !document.hidden && !rafId) {
            clock.getDelta();
            rafId = requestAnimationFrame(tick);
        }
    };

    if (toggleBtn) {
        toggleBtn.addEventListener('click', () => {
            isUserPaused = !isUserPaused;
            syncPlayback();
        });
    }

    if (typeof IntersectionObserver !== 'undefined' && stage) {
        const io = new IntersectionObserver(
            (entries) => {
                isVisible = entries[0]?.isIntersecting ?? true;
                syncPlayback();
            },
            { threshold: 0.05 },
        );
        io.observe(stage);
    }

    document.addEventListener('visibilitychange', syncPlayback);

    // Render initial crisp frame immediately
    renderSingleFrame(0.35);
    syncPlayback();
}

