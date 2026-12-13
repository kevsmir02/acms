# ACMS design system — implementation specification

**Direction:** “Seal & Ledger”: an institutional identity from the 1972 ACMS seal over ledger-precise data surfaces.
**Status:** The design artifact was finalized on Dec 13, 2026. Implementation has not started and no application code has changed. Some slices are gated on approvals ([09](09-decisions-and-open-items.md)).
**Baseline:** accepted `main` at `f127266` (PR #76).
**Source artifact:** Claude design canvas “ACMS design system” (artifact `c9698341-84cf-4931-b1fc-c9d70c3a931c`, version `1797162869-e828`).

This folder is the authoritative visual reference for implementation and UI review. It is written so the implementation agent can build every screen without making its own visual decisions.

## How to use this specification

1. Read the files in order. Each one names the evidence images it governs.
2. Take every value from the text and from [`tokens.css`](tokens.css). Never sample colors or measure spacing from the images.
3. Use the evidence images to confirm composition, hierarchy and placement, not exact values.
4. **Precedence when sources disagree:** this text and `tokens.css` > evidence PNG/PDF > the live canvas > the older single-file draft.
5. If a screen needs something these files do not define, stop and ask ([08 §4](08-implementation-map.md)).
6. Do not modify application code until the owner starts the implementation slices.

## Contents

| File | Covers |
|---|---|
| [`tokens.css`](tokens.css) | Normative CSS: `:root` tokens, `@theme` aliases, serif `@font-face`, base and print rules, with paste instructions |
| [`01-foundations.md`](01-foundations.md) | Brand assets and lockups, seal rules, the no-accent-lines rule, color usage and contrast, type scale with Tailwind classes, spacing roles, radius, elevation, icons, layout, breakpoints, motion |
| [`02-shells.md`](02-shells.md) | Staff workspace, member portal, authentication, page header, local navigation |
| [`03-components.md`](03-components.md) | Anatomy, exact class strings, variants and states for every shared and domain component |
| [`04-states.md`](04-states.md) | Interaction states; loading, empty, error, success, confirmation, upload, session, access and network states with copy, actions and recovery |
| [`05-status-catalog.md`](05-status-catalog.md) | Role, icon and label for every implemented business status enum |
| [`06-screens.md`](06-screens.md) | Six screen patterns, seven journeys, and the pattern for every page in `resources/js/pages` |
| [`07-responsive-print.md`](07-responsive-print.md) | Behavior per breakpoint, print page/type/masthead/footer/continuity, official vs specimen |
| [`08-implementation-map.md`](08-implementation-map.md) | Component → source file, ordered slices with acceptance checks, verification, escalation rules |
| [`09-decisions-and-open-items.md`](09-decisions-and-open-items.md) | Decisions made (including no accent lines and filled tabs), approvals P-01–P-09, client holds, known gaps |

## Visual evidence

Renders of every canvas artboard, made from the finalized artifact source in headless Chromium (Playwright, device scale 1, Inter and Source Serif 4 loaded). They stand in for canvas exports because none were present on disk or in the artifact. If the canvas’s own Export PDF/PNG files are added later, put them in `evidence/exports/` and keep these renders.

- `evidence/png/NN-Name.png`: full-page PNG at the artboard width.
- `evidence/pdf/NN-Name.pdf`: one PDF page per artboard at its exact size. Print boards are A4 landscape (1123 × 794 px).
- [`evidence/ACMS-design-system-canvas.pdf`](evidence/ACMS-design-system-canvas.pdf): all 29 boards in canvas order (29 pages).

| # | Canvas page | Artboard | Size (px) | Files |
|---|---|---|---|---|
| 01 | Overview & assessment | Overview & assessment | 1440 × 2040 | [PNG](evidence/png/01-Main.png) · [PDF](evidence/pdf/01-Main.pdf) |
| 02 | Brand & foundations | Brand identity | 1440 × 1900 | [PNG](evidence/png/02-Brand.png) · [PDF](evidence/pdf/02-Brand.pdf) |
| 03 | Brand & foundations | Color tokens | 1440 × 2200 | [PNG](evidence/png/03-Tokens.png) · [PDF](evidence/pdf/03-Tokens.pdf) |
| 04 | Brand & foundations | Type, space, shape, motion | 1440 × 1800 | [PNG](evidence/png/04-Type.png) · [PDF](evidence/pdf/04-Type.pdf) |
| 05 | Shells & navigation | Staff workspace shell | 1440 × 1280 | [PNG](evidence/png/05-StaffShell.png) · [PDF](evidence/pdf/05-StaffShell.pdf) |
| 06 | Shells & navigation | Member portal shell | 1440 × 1100 | [PNG](evidence/png/06-MemberShell.png) · [PDF](evidence/pdf/06-MemberShell.pdf) |
| 07 | Shells & navigation | Authentication | 1440 × 1600 | [PNG](evidence/png/07-Auth.png) · [PDF](evidence/pdf/07-Auth.pdf) |
| 08 | Shells & navigation | Staff rail (shared component) | 256 × 900 | [PNG](evidence/png/08-Rail.png) · [PDF](evidence/pdf/08-Rail.pdf) |
| 09 | Components | Controls & inputs | 1440 × 1900 | [PNG](evidence/png/09-Controls.png) · [PDF](evidence/pdf/09-Controls.pdf) |
| 10 | Components | Data, containers & overlays | 1440 × 1900 | [PNG](evidence/png/10-Containers.png) · [PDF](evidence/pdf/10-Containers.pdf) |
| 11 | Components | Domain components | 1440 × 2100 | [PNG](evidence/png/11-DomainParts.png) · [PDF](evidence/pdf/11-DomainParts.pdf) |
| 12 | States & statuses | Interaction states | 1440 × 1250 | [PNG](evidence/png/12-Interaction.png) · [PDF](evidence/pdf/12-Interaction.pdf) |
| 13 | States & statuses | Application states | 1440 × 2400 | [PNG](evidence/png/13-Feedback.png) · [PDF](evidence/pdf/13-Feedback.pdf) |
| 14 | States & statuses | Business status catalog | 1440 × 3400 | [PNG](evidence/png/14-Statuses.png) · [PDF](evidence/pdf/14-Statuses.pdf) |
| 15 | Screens & journeys | Member roster (dense table) | 1440 × 1000 | [PNG](evidence/png/15-Roster.png) · [PDF](evidence/pdf/15-Roster.pdf) |
| 16 | Screens & journeys | Payment verification | 1440 × 1200 | [PNG](evidence/png/16-Verification.png) · [PDF](evidence/pdf/16-Verification.pdf) |
| 17 | Screens & journeys | Member obligations & payment | 1440 × 1250 | [PNG](evidence/png/17-MemberPayment.png) · [PDF](evidence/pdf/17-MemberPayment.pdf) |
| 18 | Screens & journeys | Certificate processing | 1440 × 1150 | [PNG](evidence/png/18-Certificate.png) · [PDF](evidence/pdf/18-Certificate.pdf) |
| 19 | Screens & journeys | Member ballot | 1440 × 1150 | [PNG](evidence/png/19-Ballot.png) · [PDF](evidence/pdf/19-Ballot.pdf) |
| 20 | Screens & journeys | Election setup & certification | 1440 × 1250 | [PNG](evidence/png/20-ElectionDesk.png) · [PDF](evidence/pdf/20-ElectionDesk.pdf) |
| 21 | Screens & journeys | Historical reconciliation | 1440 × 1150 | [PNG](evidence/png/21-Reconciliation.png) · [PDF](evidence/pdf/21-Reconciliation.pdf) |
| 22 | Screens & journeys | Operational reports | 1440 × 1150 | [PNG](evidence/png/22-Reports.png) · [PDF](evidence/pdf/22-Reports.pdf) |
| 23 | Responsive & print | Responsive & print rules | 1440 × 1600 | [PNG](evidence/png/23-Responsive.png) · [PDF](evidence/pdf/23-Responsive.pdf) |
| 24 | Responsive & print | Mobile · roster | 390 × 1040 | [PNG](evidence/png/24-MobileRoster.png) · [PDF](evidence/pdf/24-MobileRoster.pdf) |
| 25 | Responsive & print | Mobile · submit payment | 390 × 1080 | [PNG](evidence/png/25-MobilePayment.png) · [PDF](evidence/pdf/25-MobilePayment.pdf) |
| 26 | Responsive & print | Mobile · verification | 390 × 1180 | [PNG](evidence/png/26-MobileVerify.png) · [PDF](evidence/pdf/26-MobileVerify.pdf) |
| 27 | Responsive & print | Print · financial report (A4 landscape) | 1123 × 794 | [PNG](evidence/png/27-PrintReport.png) · [PDF](evidence/pdf/27-PrintReport.pdf) |
| 28 | Responsive & print | Print · certificate specimen | 1123 × 794 | [PNG](evidence/png/28-PrintSpecimen.png) · [PDF](evidence/pdf/28-PrintSpecimen.pdf) |
| 29 | Accessibility & implementation | Accessibility, approvals & implementation map | 1440 × 2160 | [PNG](evidence/png/29-Guidelines.png) · [PDF](evidence/pdf/29-Guidelines.pdf) |

Notes on the evidence:
- Board 19 shows the ballot’s first step. The review and recorded steps are specified in [03 §5](03-components.md) and are interactive on the live canvas.
- All data in the renders is synthetic. The renders include the legacy ACMS and PMA seal images, so they carry the same custody note as the handoff asset previews: reuse candidates pending committee confirmation.
- The renders reflect two later canvas fixes: badges no longer stretch in column layouts, and the allocation legend no longer overlaps its border.

## Related documents

- [`../ACMS-DESIGN-SYSTEM.md`](../ACMS-DESIGN-SYSTEM.md): the earlier single-file draft, superseded by this folder.
- [`../UI-UX-DESIGN-DECISIONS.md`](../UI-UX-DESIGN-DECISIONS.md): the decision register (D-01…D-20) and client holds.
- [`../../engineering/ui-guidelines.md`](../../engineering/ui-guidelines.md): MUST rules that win on conflict.
- Handoff inventory (private, outside the repo): `~/Documents/Commissions/ACMS/ui-design-handoff/`.
