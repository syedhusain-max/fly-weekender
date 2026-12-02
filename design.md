# Fly-Weekender Design System (`design.md`)

Locked Hallmark custom system (`v2.0.0`) shared across `/`, `/weekend-from/{origin}/{passport}`, `/telemetry`, and `/disclosure`.

## Aesthetic Concept

Apple Maps 3D Globe meets macOS Spotlight and Apple Wallet boarding passes:
- Cool sunlit titanium-alabaster canvas (`--color-paper`) paired with pure porcelain elevated passes (`--color-paper-2`) and frosted-glass sticky navigation (`.apple-nav`).
- Interactive Three.js light-titanium globe in the hero visualizing real great-circle flight arcs from the active departure hub to visa-eligible destinations.
- Hardware-accelerated 3D boarding-pass tilt with subtle specular sheen on pointer move, `⌘K` / `/` Spotlight keyboard focus, smooth CSS grid-row accordion for deterministic filters, and scroll-driven section choreography (`animation-timeline: view()` + `IntersectionObserver` fallback).

## Typography

- **Display & Body:** `Albert Sans` (`400`, `500`, `600` — max 3 weights across the site).
- **Outlier (`1` role only):** `JetBrains Mono` (`500`) exclusively for airport IATA codes, telemetry IDs, affiliate markers, sub IDs, error codes, and shortcut keycaps.
- **Labels, chips, nav links, table headers:** Sentence case, untracked (`letter-spacing: 0`).
- **Figures:** `tabular-nums` on all prices, latencies, counts, and dates.

## Surface Ladder & Tokens

Defined in `resources/css/tokens.css` using OKLCH (`hue: 250`):
1. Canvas: `--color-paper` (`oklch(96.8% 0.005 250)`)
2. Hairlines: `--color-rule` (`1px solid`)
3. Recessed trays: `--color-paper-3` (`oklch(93.6% 0.007 250)`, no border)
4. Elevated cards/passes: `--color-paper-2` (`oklch(99.2% 0.003 250)` + `1px` `--color-rule`)
5. Primary CTA (1 filled accent per page): `--color-accent` (`oklch(53.5% 0.205 255)`) with `--color-accent-ink`

