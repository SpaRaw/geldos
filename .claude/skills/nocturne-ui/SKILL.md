---
name: nocturne-ui
description: "Implement Geldos frontend UI exactly like the approved Nocturne design (docs/design). Use for every frontend ticket that adds or changes visible UI, and in the `ui` review gate."
---

# Nocturne UI: build it like the design

The approved design lives in `docs/design/`:
- `docs/design/screens.md`: every screen, its route, component tree, copy keys and states. **Source of truth.**
- `docs/design/prototype/Geldos.dc.html`: clickable reference (open in a browser, turn 2 = current). `Geldos Prototype v2.dc.html` holds all exact values (inline styles, logic for splits, settle-up, recurring).
- `docs/design/nocturne-guide.md`: the design-system rules.

Before writing UI: open the matching screen in `screens.md`, then read its block in the v2 prototype for exact sizes, spacing and copy. Do not invent layout, colors, icons or copy that is not there. Missing state or edge case → follow the closest existing pattern, note it in the PR.

## Tokens (frontend/src/index.css)
- Colors only via shadcn vars (`bg-background`, `bg-card`, `text-foreground`, `text-muted-foreground`, `border-border`, `text-primary`) and the ramps `brand-100…900` (accent) and `ink-100…900` (neutral). No hex, no arbitrary colors, no pure black/white.
- Ramp usage on the dark ground: 700–900 for tinted fills, hovers, subtle borders; 500 = base; 100–300 for text on tints. Body-size text in accent color → `text-brand-300`, never `text-primary` (3:1 only).
- Income amounts `text-brand-300` with `+`; expenses `text-foreground` with `−`; transfers `text-ink-300`. Never color-only: sign always shown.
- Radius: `rounded-md` (8px) default, `rounded-lg` (14px) for sheets and the QR frame, `rounded-full` avatars/FAB.
- Elevation: `shadow-sm` (edge) on cards, `shadow-lg` only on sheets/dialogs. Never stack shadows.
- Glow (`glow-primary`) only on one hero mark per screen: FAB, progress fills, the Freies-Geld ring.

## Type
- Inter Variable, weight 400 body / 500 headings and amounts. Never bolder than 500 (`font-medium` max; no `font-semibold`/`font-bold`).
- Scale (no arbitrary sizes): screen title `text-2xl font-medium tracking-tight`; hero amount `text-4xl` (dashboard ring card `text-3xl`); card title `text-lg`; row title `text-sm font-medium`; row meta `text-xs text-muted-foreground`; kicker `text-xs uppercase tracking-widest text-primary`; tab labels `text-xs`.
- All amounts: `tabular-nums`, formatted by `formatCents` from `@/lib/money`.

## Patterns (copy these, don't vary them)
- **Buttons**: primary = outlined (`border border-primary text-primary bg-transparent hover:bg-primary/10 active:bg-primary/20`). Secondary = `border-border`. Ghost = text-primary. Never a filled accent button.
- **List row**: icon tile 36px `rounded-md bg-card` + title/meta stack + right-aligned amount; separator = `rule-fade` utility, not `border-b`.
- **Edit affordance**: rows that open a detail get a separate trailing pencil icon button (`PencilSimple`, 44px hit area) that opens the settings sheet. The row itself opens the detail. Never nest buttons.
- **Segmented control**: bordered group, active option = `text-primary` + inset 1px primary ring.
- **Chips** (category, account, payer, group, split participants): `rounded-md border px-2.5 py-1.5 text-sm`; active = `border-primary text-primary bg-primary/10`.
- **Toggle row** (Teilen, Wiederholen): bordered box, switch on the right; expanded panel below when on.
- **Sheets**: bottom sheet (`rounded-t-lg bg-card shadow-lg`, grab handle 36×4), backdrop `bg-overlay backdrop-blur-[2px]`. Quick add keeps keypad + Save pinned at the bottom; the middle scrolls.
- **Toast**: sonner, bottom above the tab bar, check icon in primary.
- **Bottom nav**: Übersicht · Konten · FAB (+) · Gemeinsam · Freunde. Active = primary color, filled icon, 2px glowing top bar. Settings live in the avatar sheet (header right).

## Icons
Phosphor (`@phosphor-icons/react`), regular weight; `fill` weight only for the active tab. Use the exact icon named in `screens.md`. Don't mix in lucide for feature UI (shadcn primitives may keep theirs).

## Behaviour that must match
- Quick add ≤ 3 steps (amount → category → save). FAB is contextual: in a group → share pre-enabled with that group; in an account → booked there; in a savings-goal account → transfer into it.
- Split: 2-member group → slider (step 5 %); ≥3 members → Gleich (pick participants) / Beträge / Prozent; sums must equal total / 100 % before save.
- Settle-up: minimal transfers; only transfers involving me are actionable (payer: "Als bezahlt markieren"; receiver: "Erhalt bestätigen"). Others are listed read-only.
- Settle-up mode is required when creating a group; editable later only in group settings (gear). Zielkonto lives in group settings.
- Recurring: monthly/yearly, start, optional end; listed under Konten → Wiederkehrend with next date; pencil edits amount/interval/end or stops it.

## Review checklist (gate `ui`, in addition to ui-designer's)
Matches screens.md layout and copy · tokens/ramps only · weights ≤ 500 · outlined primary · rule-fade separators · pencil pattern · Phosphor icons · glow only on the hero mark · DE + EN strings · 320 px width without overflow.
