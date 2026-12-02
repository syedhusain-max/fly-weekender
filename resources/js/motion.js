export function bindInteractiveCards() {
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const finePointer = window.matchMedia('(pointer: fine)').matches;

    // Tactile 3D Wallet boarding-pass tilt + globe focus sync
    document.querySelectorAll('.boarding-pass').forEach((card) => {
        if (card.dataset.tiltBound === '1') {
            return;
        }
        card.dataset.tiltBound = '1';
        const focusIata = card.dataset.globeFocus || '';

        const emitGlobeFocus = () => {
            if (focusIata) {
                window.dispatchEvent(new CustomEvent('globe:focus', { detail: { iata: focusIata } }));
            }
        };

        card.addEventListener('mouseenter', emitGlobeFocus);
        card.addEventListener('focusin', emitGlobeFocus);
        card.addEventListener('mouseleave', () => {
            card.style.transform = '';
            if (focusIata) {
                window.dispatchEvent(new CustomEvent('globe:focus', { detail: { iata: null } }));
            }
        });

        if (finePointer && !reducedMotion) {
            card.addEventListener('pointermove', (e) => {
                const rect = card.getBoundingClientRect();
                if (!rect.width || !rect.height) {
                    return;
                }
                const px = (e.clientX - rect.left) / rect.width;
                const py = (e.clientY - rect.top) / rect.height;
                const rx = (0.5 - py) * 5;
                const ry = (px - 0.5) * 6;

                card.style.setProperty('--mx', `${Math.round(px * 100)}%`);
                card.style.setProperty('--my', `${Math.round(py * 100)}%`);
                card.style.transform = `perspective(1000px) rotateX(${rx.toFixed(2)}deg) rotateY(${ry.toFixed(2)}deg) translateZ(2px)`;
            });
        }
    });

    // Also focus globe when hovering/focusing popular route rows
    document.querySelectorAll('[data-globe-focus]').forEach((el) => {
        if (el.classList.contains('boarding-pass') || el.dataset.focusBound === '1') {
            return;
        }
        el.dataset.focusBound = '1';
        el.addEventListener('mouseenter', () => {
            const iata = el.dataset.globeFocus || '';
            window.dispatchEvent(new CustomEvent('globe:focus', { detail: { iata } }));
        });
        el.addEventListener('focusin', () => {
            const iata = el.dataset.globeFocus || '';
            window.dispatchEvent(new CustomEvent('globe:focus', { detail: { iata } }));
        });
    });

    // IntersectionObserver fallback for staggered card reveals
    const revealEls = document.querySelectorAll('[data-reveal]:not(.is-in)');
    if (revealEls.length > 0) {
        if (reducedMotion || typeof IntersectionObserver === 'undefined') {
            revealEls.forEach((el) => el.classList.add('is-in'));
        } else {
            const io = new IntersectionObserver(
                (entries) => {
                    entries.forEach((entry) => {
                        if (entry.isIntersecting) {
                            entry.target.classList.add('is-in');
                            io.unobserve(entry.target);
                        }
                    });
                },
                { rootMargin: '0px 0px -6% 0px' },
            );
            revealEls.forEach((el) => io.observe(el));
        }
    }
}

export function initAppleMotion() {
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    // 1. Frosted nav scroll elevation
    const nav = document.querySelector('.apple-nav');
    if (nav) {
        const updateNav = () => {
            nav.classList.toggle('is-scrolled', window.scrollY > 8);
        };
        updateNav();
        window.addEventListener('scroll', updateNav, { passive: true });
    }

    // 2. Spotlight Cmd+K / '/' shortcut
    const spotlightInput = document.querySelector('[data-spotlight-input]');
    if (spotlightInput) {
        window.addEventListener('keydown', (event) => {
            const activeTag = document.activeElement?.tagName?.toLowerCase();
            const isEditingField = activeTag === 'input' || activeTag === 'textarea' || activeTag === 'select';

            if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
                event.preventDefault();
                spotlightInput.focus();
                spotlightInput.select?.();
            } else if (event.key === '/' && !isEditingField && !event.metaKey && !event.ctrlKey) {
                event.preventDefault();
                spotlightInput.focus();
            }
        });
    }

    // 3. Boarding pass 3D tilt, route focus, and scroll reveals
    bindInteractiveCards();

    // 5. Telemetry KPI number tick (real DB numbers only)
    document.querySelectorAll('[data-count-up]').forEach((el) => {
        const raw = Number(el.dataset.countUp);
        const suffix = el.dataset.countSuffix || '';
        if (!Number.isFinite(raw)) {
            return;
        }
        const fmt = new Intl.NumberFormat();
        if (reducedMotion || raw === 0) {
            el.textContent = `${fmt.format(raw)}${suffix}`;
            return;
        }

        const duration = 480;
        const start = performance.now();
        const step = (now) => {
            const p = Math.min(1, (now - start) / duration);
            const eased = 1 - Math.pow(1 - p, 3);
            const value = Math.round(raw * eased);
            el.textContent = `${fmt.format(value)}${suffix}`;
            if (p < 1) {
                requestAnimationFrame(step);
            }
        };
        requestAnimationFrame(step);
    });
}

