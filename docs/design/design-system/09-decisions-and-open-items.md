# 09 · Decisions, approvals and open items

## Decided

| Date | Decision | Source |
|---|---|---|
| Dec 11, 2026 | Inter is the interface face; content widths are 48 / 68 / 88 rem; compact staff density; staff and member shells are separate (D-01–D-08) | [UI-UX-DESIGN-DECISIONS.md](../UI-UX-DESIGN-DECISIONS.md) |
| Dec 13, 2026 | “Seal & Ledger” direction accepted as the design artifact to translate into this specification | Owner instruction |
| Dec 13, 2026 | **No accent lines**: no colored left, top or bottom bars on nav items, cards, steps, headers or mastheads; selection uses fills | Owner comments on the canvas (sidebar; eligibility checklist) |
| Dec 13, 2026 | **Filled tabs**: the current tab in `SectionTabs`, queue tabs and stage tabs is a filled pill (`bg-accent`, bold), with no underline | Owner answer in chat |

## Approvals required before the affected slice ships

| ID | Proposal | Affects | Until approved |
|---|---|---|---|
| P-01 | Seal-derived green identity replaces provisional navy (closes DIG-01) | Slice 1 | Do not ship slice 1 to users; it may be built on a branch |
| P-02 | Source Serif 4 for record titles, mastheads and sign-in | Fonts, `--font-serif` | Omit the `@font-face` rules; `--font-serif` falls back to Georgia |
| P-03 | ACMS + PMA co-brand lockup on PMA-facing records | Report and filing mastheads | ACMS seal only |
| P-04 | AuthorityStrip replaces paragraph callouts | Most staff pages | Keep the callouts, restyled as `Alert variant="authority"` with the full text |
| P-05 | Election workspace local nav with per-step state | Election pages | Keep today’s “Back to …” links and page-level navigation |
| P-06 | In-app “Leave without saving?” AlertDialog instead of native `confirm()` | `use-unsaved-changes-guard.ts`, browser tests | Keep native `confirm()` |
| P-07 | Breadcrumb replaces desktop “Back to …” buttons | Page headers, browser tests | Keep the buttons as ghost `sm` actions in the header |
| P-08 | Deceased → neutral; new authority role mappings | `status-badge.tsx` | Keep Deceased as danger; still add the authority role for new mappings |
| P-09 | Mobile filter sheet button reads “Show N results” | Filter sheet | Label is “Apply filters” |

## Open design questions

None. Tabs were settled as filled on Dec 13, 2026 (see *Decided*).

## Client holds that this design must not resolve

- **Q13:** scope of the multi-year arrears notice on Verification Detail (single-period claims only, as today).
- **Q31 / ADR 0004:** allocations are confirmed individually and are never pre-checked.
- **Q25 / D-19:** migration discrepancy dispositions stay per-record; no bulk selection.
- **Q26:** office contact wording on sign-in and unlinked 403 stays a placeholder.
- **ADR 0004 decision 4:** decline taxonomy and decline-before-replacement behavior stay unchanged.
- **DIG-01:** official brand assets. P-01 proposes the seal; committee confirmation and a vector original are still needed.

## Known gaps

- Dark mode is out of scope (the app declares `color-scheme: light`).
- Running print footers need Chromium 131+ margin boxes; other browsers print without the footer.
- The canvas renders in [evidence/](evidence/) were produced from the design artifact in headless Chromium. They are not screenshots of the running application.
