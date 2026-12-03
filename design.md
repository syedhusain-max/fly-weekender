# Fly-Weekender Design System (`DESIGN.md`)

Mode: **Operate** (task-driven travel utility & flight/visa workspace)

## Surfaces & Color Roles
- **Light Mode (Warm Stone):**
  - Canvas: `#f7f7f5`
  - Elevated Surface: `#ffffff`
  - Subtle Secondary Panel: `#efefec`
  - Pressed/Hover Fill: `#e5e5e0`
  - Primary Ink: `#141615`
  - Secondary Ink: `#4b504d`
  - Muted Ink: `#6b706d`
- **Dark Mode (OLED Charcoal):**
  - Canvas: `#0a0b0d`
  - Elevated Surface: `#131519`
  - Subtle Secondary Panel: `#1c1f26`
  - Elevated Subtle: `#262a33`
  - Primary Ink: `#f4f5f6`
  - Secondary Ink: `#c5c9d1`
  - Muted Ink: `#8b919d`
- **Accent & Semantic:**
  - Single Primary Accent: Deep Aviation Emerald-Pine (`#0d6e5b` light / `#2dd4a8` dark with `#04291f` ink)
  - Success (Visa-Free / Lowest Fare): `#047857` / `#34d399`
  - Info (Visa on Arrival): `#1d4ed8` / `#60a5fa`
  - Warning (eVisa / Fair Fare): `#b45309` / `#fbbf24`
  - Danger (Visa Required / Peak Fare): `#be123c` / `#fb7185`

## Typography
- **UI & Headings:** `Plus Jakarta Sans` (single cohesive geometric sans, tight tracking `-0.02em` to `-0.03em`)
- **Data / Aviation Identifiers:** `JetBrains Mono` strictly for IATA codes, flight identifiers, and tabular metrics (`font-variant-numeric: tabular-nums`)

## Surface Polish & Geometry (`better-ui` + Craft Floor)
- **Concentric Radii:** Outer containers `20px` + `8px` padding → Inner containers `12px`; Destination cards `16px` + `8px` padding → Media frame `8px`.
- **Elevation vs Structure:** Cards use `border: 1px solid transparent` + layered `oklch` `--shadow-border` (three-layer ring+lift in light mode; single `oklch(1 0 0 / 0.08)` crisp ring in dark mode). Inputs and dividers retain structural borders.
- **Image Outlines:** `outline: 1px solid var(--image-outline); outline-offset: -1px;` (`oklch(0 0 0 / 0.1)` light, `oklch(1 0 0 / 0.1)` dark).
- **Icons & Optical Alignment:** Consistent `1.5px`-stroke vector SVG icons (zero emoji UI chrome). Primary CTA buttons nudge trailing arrow padding `-2px` (`ps-4 pe-3.5`).
- **Mobile Native App Idioms:** Zero horizontal scroll (`overflow-x: clip`), `16px` form inputs on mobile, `44×44px` minimum touch targets, `touch-action: manipulation`, flush bottom tab bar with `env(safe-area-inset-bottom)`, slide-up bottom sheets with `overscroll-behavior: contain`, and dynamic `<meta name="theme-color">`.
