# 04 · UI state system

Evidence: [`12-Interaction.png`](evidence/png/12-Interaction.png), [`13-Feedback.png`](evidence/png/13-Feedback.png).

There are two layers, and they never mix:
- **Interaction states** belong to controls. They use the green and neutral tokens.
- **Business statuses** belong to records. They use the six status roles ([05-status-catalog.md](05-status-catalog.md)) and always show text.

So a disabled button never borrows a status color, and a status badge never changes on hover.

## 1. Interaction states

| State | Appearance | Behavior | Copy |
|---|---|---|---|
| Default | Tokens at rest; inputs white with a 1 px `border-input` | — | Verb labels |
| Hover | One fill step (primary → `primary-hover`; others → `sunken`/`muted`); links underline; 120 ms; no elevation change | Pointer devices only; never the only cue that something is interactive | — |
| Focus-visible | `outline-2 outline-offset-2 outline-ring` (inside tables and listboxes `-outline-offset-2`; on the rail `outline-white`) | Always visible. Sticky bars reserve `scroll-margin-top`/`bottom` so the ring is never covered. Focus returns to the trigger when an overlay closes. | — |
| Pressed | One step darker than hover + `shadow-[var(--shadow-pressed)]` on primary; no scale | Toggles expose `aria-pressed` and keep the pressed look while on | — |
| Selected | `bg-accent` + `border-primary` + inset 1 px `primary` + a mark (check/dot) or `font-semibold` | `aria-selected` / `aria-checked` / `aria-current`. Never color alone. | — |
| Disabled | `bg-muted text-subtle-foreground`, no shadow, `cursor-not-allowed`, **no opacity fade** | Disable only actions that can become possible on this screen | Say why, next to the control: “Release needs a verified PDF first.” |
| Read-only | Value as text in the field slot; optional neutral badge with `Lock` | Selectable and copyable | Name who maintains it: “Maintained by chapter staff.” |
| Permission-restricted | The action is absent. Where the page shows gated content, an AuthorityStrip or `StatusBadge role="authority"` “View only” states the limit. | Never a disabled button for a missing permission. Server authorization is unchanged. | “You can view filings. Recording filings needs the PMA filing recorder permission.” |
| Loading (control) | `Button loading`: spinner before the unchanged label, `aria-busy` | The button disables once the request starts (`form.processing`) | Keep the label; never “Loading…” on a button |

## 2. Application states

Every state answers three questions: what happened, whether anything was saved or changed, and what to do next. No state is a dead end.

| State | Appearance (component) | Copy pattern | Actions | Recovery |
|---|---|---|---|---|
| **Initial load / deferred props** | `Skeleton` mirroring final columns, rows and row height; after 300 ms; `aria-busy="true"` | Screen-reader text “Loading {thing}…” | — | If not resolved after 10 s, show the network-failure notice |
| **Background refresh** (Inertia visit) | Inertia progress bar (3 px, `brand-green-600`); content stays interactive; count line reads “Updating…” (`aria-live="polite"`) | “Updating…” | All remain usable | On failure keep the old content and show a warning notice “Couldn’t refresh. Showing results from {time}.” + Retry |
| **Empty** (nothing exists) | `EmptyState variant="dashed"` | Name the thing: “No PMA remittance filings recorded yet.” + one line of what goes here | Create action only if the user may take it; otherwise “Ask {role} to …” | — |
| **No results** (filters) | `EmptyState` (no border) inside the table area | “No submissions match “{query}”.” + echo of the active filters | `outline` “Clear filters”, ghost “View all {things}” | Filters stay in the URL |
| **Unavailable / missing evidence** | Bronze dashed frame (`border-2 border-dashed border-seal-bronze-border bg-seal-bronze-surface`) + provenance or neutral badge | What exists, what is absent, and that nothing is fabricated: “Historical certificate metadata is recorded, but no original file was preserved. ACMS does not create a substitute.” | Download what exists | Named owner for follow-up when the domain has one |
| **Inline validation** | Field invalid style + error line ([03 §2.3](03-components.md)) | How to fix, with an example: “Use the format MM/DD/YYYY. The date can’t be in the future.” | — | Focus moves to the first invalid field (existing `lib/form-errors.ts`); the error clears when the field becomes valid |
| **Validation summary** (forms with 5+ fields) | `Alert variant="danger"` above the form, links to each field | “{n} fields need attention” | Links focus the fields | — |
| **Submission failure** (server error, conflict) | `Alert variant="danger"` above the form, `role="alert"` | “{Action} was not saved.” + reason + what is kept: “This submission changed after you opened it. Reload to see its current status; your notes are kept.” | Retry or Reload | Form values preserved |
| **Success** | Flash as `Alert variant="success"` under the page header (not a floating toast), dismissible | Past tense + record + amount/period: “Payment submission #15 confirmed. PHP 2,500.00 allocated to FY 2025–2026 Annual Dues.” | Link to the next logical step (“Next in queue”) where that route already exists | Dismiss; never auto-hides |
| **Warning** | `Alert variant="warning"` | Condition first, then consequence | Optional link that resolves it | Disappears when the condition clears |
| **Informational** | `Alert variant="info"` | Plain statement | Optional link | — |
| **Authority / gate limit** | `AuthorityStrip` (page) or `Alert variant="authority"` (section) | “{Plain title} · {codes}” + one sentence | Details | Not resolvable here; never dismissible |
| **Destructive confirmation** | `destructive-outline` trigger → `AlertDialog` with a `destructive` confirm | Title: verb + object + amount (“Void obligation of PHP 2,500.00?”). Body: consequence + whether it can be undone. | Cancel (initial focus) · Confirm | Result shown as a flash |
| **Irreversible confirmation** (confirm payment, cast ballot, certify, release) | `AlertDialog` with a `default` confirm | Same pattern; states what becomes visible to whom | Cancel (initial focus) · Confirm | — |
| **Unsaved changes** (P-06) | In-app navigation: `AlertDialog`. Tab close/reload: the browser’s native prompt (unchanged). | “Leave without saving?” / “Your changes to {section} will be lost.” | `outline` “Keep editing” · `destructive-outline` “Discard changes” | Focus returns to the form |
| **Upload in progress** | FileUploadField uploading row + `Button loading` | “uploading {n} %” | Remove (before submit) | Other fields unaffected |
| **Invalid file** | FileUploadField invalid row | “This file type can’t be used. Choose a JPG, PNG or PDF.” / “This file is larger than {limit}.” | Replace | — |
| **Missing document** | See *Unavailable / missing evidence* | — | — | — |
| **Session expired** (419) | Branded auth card | “Your session ended for security. Sign in again to continue.” | `default` “Sign in” | Return to the intended URL |
| **Authentication failure** | `Alert variant="danger"` + field edge | “These credentials do not match an activated account. Check the email and password, or recover your account.” Never reveal which part failed. | Recover account link | Email kept |
| **Expired / used link** | Auth card + warning notice | “This link can’t be used. The activation link has expired or was already used. Nothing on your account has changed.” | `outline` “Return to sign in” | “Ask chapter staff to send a new activation link.” |
| **Access denied** (403) | Shell kept; centered `EmptyState` with `Lock` | “You don’t have access to {area}.” + who grants access | `default` “Go to your workspace” | No retry loop |
| **Not found** (404) | Branded page in the shell when signed in, the auth frame otherwise | “We couldn’t find that page.” | “Go to your workspace” | — |
| **Server error** (500) | Branded auth frame | “Something went wrong on our side. Nothing was changed.” | “Try again” · “Go to your workspace” | — |
| **Network failure** (Inertia `networkError`) | `Alert variant="warning"` with Retry | “Couldn’t reach ACMS. Your {action} was not sent. Check your connection and try again; the form is unchanged.” | `outline sm` “Retry” | The submit button returns to its normal state |
| **Interrupted operation** | A business status (e.g. “Interrupted (Resumable)”), not an application state | — | Resume where the domain already allows it | — |
| **Long content / overflow** | Names wrap; identifiers nowrap inside scrollers; hashes `break-all`; long badges `wrap`; wide tables in their own scroller | — | — | Never horizontal scroll at page level (fixes the 588 / 527 / 453 px overflows in the handoff) |

## 3. Copy rules

- Use sentence case. Enum labels are used verbatim.
- Lead with plain language and put GATE, ADR and ART codes after it, as references.
- Buttons are verb + object. “…” marks a button that opens a further step.
- Members get “your”; staff see the member’s name.
- Dates read “Dec 13, 2026, 6:04 PM”, with the timezone (“Asia/Manila”) wherever the time matters.
- Missing data is named, never left as a bare “—”, in detail views.
- Use curly quotes and the “…” character.
