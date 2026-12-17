---
name: Modern Placement System
colors:
  surface: '#f8f9ff'
  surface-dim: '#cbdbf5'
  surface-bright: '#f8f9ff'
  surface-container-lowest: '#ffffff'
  surface-container-low: '#eff4ff'
  surface-container: '#e5eeff'
  surface-container-high: '#dce9ff'
  surface-container-highest: '#d3e4fe'
  on-surface: '#0b1c30'
  on-surface-variant: '#444653'
  inverse-surface: '#213145'
  inverse-on-surface: '#eaf1ff'
  outline: '#757684'
  outline-variant: '#c4c5d5'
  surface-tint: '#3755c3'
  primary: '#00288e'
  on-primary: '#ffffff'
  primary-container: '#1e40af'
  on-primary-container: '#a8b8ff'
  inverse-primary: '#b8c4ff'
  secondary: '#0058be'
  on-secondary: '#ffffff'
  secondary-container: '#2170e4'
  on-secondary-container: '#fefcff'
  tertiary: '#003d27'
  on-tertiary: '#ffffff'
  tertiary-container: '#00563a'
  on-tertiary-container: '#3fd298'
  error: '#ba1a1a'
  on-error: '#ffffff'
  error-container: '#ffdad6'
  on-error-container: '#93000a'
  primary-fixed: '#dde1ff'
  primary-fixed-dim: '#b8c4ff'
  on-primary-fixed: '#001453'
  on-primary-fixed-variant: '#173bab'
  secondary-fixed: '#d8e2ff'
  secondary-fixed-dim: '#adc6ff'
  on-secondary-fixed: '#001a42'
  on-secondary-fixed-variant: '#004395'
  tertiary-fixed: '#6ffbbe'
  tertiary-fixed-dim: '#4edea3'
  on-tertiary-fixed: '#002113'
  on-tertiary-fixed-variant: '#005236'
  background: '#f8f9ff'
  on-background: '#0b1c30'
  surface-variant: '#d3e4fe'
typography:
  headline-xl:
    fontFamily: Hanken Grotesk
    fontSize: 32px
    fontWeight: '700'
    lineHeight: 40px
    letterSpacing: -0.02em
  headline-xl-mobile:
    fontFamily: Hanken Grotesk
    fontSize: 26px
    fontWeight: '700'
    lineHeight: 32px
    letterSpacing: -0.02em
  headline-lg:
    fontFamily: Hanken Grotesk
    fontSize: 24px
    fontWeight: '600'
    lineHeight: 32px
    letterSpacing: -0.015em
  headline-lg-mobile:
    fontFamily: Hanken Grotesk
    fontSize: 20px
    fontWeight: '600'
    lineHeight: 28px
    letterSpacing: -0.015em
  headline-md:
    fontFamily: Hanken Grotesk
    fontSize: 18px
    fontWeight: '600'
    lineHeight: 24px
    letterSpacing: -0.01em
  body-lg:
    fontFamily: Inter
    fontSize: 16px
    fontWeight: '400'
    lineHeight: 24px
  body-md:
    fontFamily: Inter
    fontSize: 14px
    fontWeight: '400'
    lineHeight: 20px
  body-sm:
    fontFamily: Inter
    fontSize: 13px
    fontWeight: '400'
    lineHeight: 18px
  label-lg:
    fontFamily: Inter
    fontSize: 14px
    fontWeight: '600'
    lineHeight: 20px
    letterSpacing: 0.01em
  label-md:
    fontFamily: Inter
    fontSize: 12px
    fontWeight: '500'
    lineHeight: 16px
    letterSpacing: 0.02em
  label-sm:
    fontFamily: Inter
    fontSize: 11px
    fontWeight: '600'
    lineHeight: 14px
    letterSpacing: 0.04em
rounded:
  sm: 0.25rem
  DEFAULT: 0.5rem
  md: 0.75rem
  lg: 1rem
  xl: 1.5rem
  full: 9999px
spacing:
  gutter: 1rem
  gutter-mobile: 0.75rem
  margin: 1.5rem
  margin-mobile: 1rem
  space-xs: 0.25rem
  space-sm: 0.5rem
  space-md: 1rem
  space-lg: 1.5rem
  space-xl: 2rem
---

## Brand & Style

This design system conveys institutional prestige, rigorous clarity, and career-defining opportunity. Designed for three distinct archetypes—ambitious students tracking life-changing milestones, enterprise recruiters managing hiring pipelines, and placement officers orchestrating complex compliance workflows—the interface prioritizes trust, high signal-to-noise ratio, and effortless navigation.

The visual direction follows a **Modern Precision & Refined Minimalism** approach. It blends generous white space, crisp 1-pixel architectural borders, restrained micro-interactions, and balanced optical hierarchy. Instead of visual noise, decorative illustrations, or heavy gradients, the system relies on sharp typographic scale, precise status signaling, and structured metadata presentation.

Key emotional traits:
- **Meritocratic & Credible:** Feels authoritative, institutional, and dependable.
- **Calm Under Pressure:** De-stresses critical deadlines, interview rounds, and application verifications through spacious data presentation.
- **Focused & Efficient:** Enables rapid decision-making across high-density workflows in recruiter and administrative views.

## Colors

The palette balances clean slate-gray neutrals with purposeful functional accents:

- **Primary (`#1E40AF` - Deep Cobalt):** Used for top-level interactive anchors, primary navigation badges, selected states, and structural brand highlights.
- **Secondary (`#3B82F6` - Bright Indigo):** Active links, focused states, primary action buttons, and active tab indicators.
- **Tertiary / Success (`#10B981` - Emerald):** Reserved exclusively for successful validation, "Placed" statuses, verified offer letters, and confirmed interview attendance.
- **Warning / Review (`#F59E0B` - Warm Amber):** Denotes "Under Review," pending cell approval, conditional shortlists, and approaching slot deadlines.
- **Destructive / Error (`#EF4444` - Crimson):** Denotes rejected applications, scheduling conflicts, and revoked drives.
- **Neutrals & Surfaces:**
  - Base canvas: `#F8FAFC` (Slate 50) for mobile canvas backdrop.
  - Surface cards: `#FFFFFF` (Pure White) providing contrast against the base canvas.
  - Border lines: `#E2E8F0` (Slate 200) for structural framing.
  - Secondary text: `#64748B` (Slate 500) for timestamps, company metadata, and helper text.
  - Primary text: `#0F172A` (Slate 900) for legible, high-contrast headings and primary labels.

## Typography

The type system pairs **Hanken Grotesk** for structured, confident headlines with **Inter** for neutral, utilitarian body copy and metadata chips.

- Use `headline-xl` and `headline-xl-mobile` sparingly: landing dashboards, role switchers, or total placement metric headers.
- Use `headline-md` for company cards, drive titles, and section headers.
- Tabular figures (`font-variant-numeric: tabular-nums`) must be enabled on all numerical data: CTC offers, CGPA cutoffs, applicant counts, and stage deadlines.
- All badge indicators and status chips strictly use `label-sm` or `label-md` with upper or title casing for legibility at small sizes.

## Layout & Spacing

The layout is built around an 8-point vertical cadence tailored for touch targets and mobile application density:

- **Mobile First Framework:** Mobile views use a full-width 4-column fluid layout bounded by `margin-mobile: 1rem` and `gutter-mobile: 0.75rem`. Bottom sheet modals and fixed action dock bars ensure one-handed ergonomics.
- **Tablet & Desktop Reflow:** On screens wider than 768px, the layout converts to an 8-column layout, and on 1024px+ it transitions to a 12-column grid with a fixed 280px navigation rail for Placement Cell and Recruiter portals.
- **Card Padding Cadence:** Internal card padding is strictly uniform: `1rem` on mobile and `1.5rem` on desktop. Never pack cards flush against the screen edges—always preserve outer margin gutters.
- **Safe Area Insets:** Fixed action footers (e.g., "Apply to Drive," "Shortlist Candidate") must respect iOS and Android bottom safe areas plus `space-md` separation.

## Elevation & Depth

Visual hierarchy is maintained through **Tonal Surface Layering** and **Low-Contrast Structural Outlines**, rather than heavy drop shadows:

- **Level 0 (Canvas):** `#F8FAFC` flat surface.
- **Level 1 (Default Cards & Modules):** Pure white `#FFFFFF` surface with a crisp `1px solid #E2E8F0` border. No drop shadow.
- **Level 2 (Interactive Floating Elements / Sticky Bars):** Pure white `#FFFFFF` surface, `1px solid #CBD5E1` border, paired with an ambient diffuse shadow: `box-shadow: 0 4px 20px -2px rgba(15, 23, 42, 0.06)`.
- **Level 3 (Modals & Action Drawers):** `#FFFFFF` surface over a 35% opacity `#0F172A` backdrop blur (`backdrop-filter: blur(4px)`). Elevates with `box-shadow: 0 20px 25px -5px rgba(15, 23, 42, 0.1)`.
- **Active States:** Subtle 1px inset or border color shift to `#3B82F6` rather than aggressive multi-layered glows.

## Shapes

The design uses a clean, architectural curvature (`roundedness: 2` / 8px baseline):

- **Default UI Cards & Containers:** `0.5rem` (8px) radius. Retains a crisp, modern feel without looking overly playful.
- **Input Fields & Form Elements:** `0.5rem` (8px) radius to maintain harmony with surrounding card modules.
- **Modals & Bottom Drawers:** `1rem` (16px) top border radius (`rounded-lg`) for smooth tactile sliding sheets.
- **Badges & Status Chips:** Full pill radius (`9999px`) to visually differentiate metadata flags from interactive rectangular cards.
- **Interactive Buttons:** `0.5rem` (8px) radius for compact primary/secondary controls; full pill radius (`9999px`) is allowed strictly for circular icon triggers (e.g., notification bells, quick filters).

## Components

### Buttons
- **Primary:** Background `#1E40AF`, text `#FFFFFF`, font `label-lg`, height 44px on mobile for accessibility. Active state darkens to `#172554`.
- **Secondary / Outline:** Background transparent, border `1px solid #CBD5E1`, text `#0F172A`. Hover/Active background `#F1F5F9`.
- **Subtle / Ghost:** Borderless, text `#64748B`, background on hover `#F1F5F9`.

### Status Badges & Pill Chips
- **Placed / Shortlisted:** Background `#ECFDF5`, text `#065F46`, border `1px solid #A7F3D0`.
- **Under Review / Round Ongoing:** Background `#FFFBEB`, text `#92400E`, border `1px solid #FDE68A`.
- **Pending Cell Verification:** Background `#EFF6FF`, text `#1E40AF`, border `1px solid #BFDBFE`.
- **Rejected / Ineligible:** Background `#FEF2F2`, text `#991B1B`, border `1px solid #FECACA`.

### Cards & Placement Drive Modules
- Solid `#FFFFFF` background with `1px solid #E2E8F0` border.
- Header row contains company avatar/logo (40x40px, rounded-md), company name, and CTC pill tag on the right.
- Middle body summarizes: Role title, eligibility CGPA, batch year, and round timeline.
- Bottom partition separated by a `1px solid #F1F5F9` rule line, hosting application deadline countdown and action button.

### Form Inputs & Select Fields
- Base height 44px, border `1px solid #CBD5E1`, text color `#0F172A`, placeholder `#94A3B8`.
- Focus state: border color `#3B82F6` with an optical ring `0 0 0 3px rgba(59, 130, 246, 0.15)`.
- Field labels use `label-md` in `#475569` positioned above the input with `0.25rem` spacing.

### Checkboxes & Radios
- Size 18x18px with `4px` corner radius for checkboxes and circular for radios.
- Unchecked: `1.5px solid #CBD5E1` with white fill.
- Checked: `#1E40AF` fill with white glyph checkmark or center dot.

### Lists & Activity Feeds
- Clean row layout with `12px` vertical padding, separated by `1px solid #F1F5F9`.
- Uses leading role avatars or status indicator dots (8px circle) to signal stage progress without visual clutter.

### Application Pipeline Stepper (Domain-Specific)
- Horizontal line-connected multi-stage stepper (e.g., Applied → OA Round → Tech Interview → HR → Placed).
- Completed: `#10B981` solid line and filled icon checkmark.
- Active: `#3B82F6` pulsing indicator dot with bold step label.
- Upcoming: `#E2E8F0` line and muted `#94A3B8` circle.