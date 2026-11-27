# Table space RSVP

ERP admin + storefront API for table space reservations. **Storefront:** wizard on `/pages/reserve-your-seats` (theme template `page.builder-table-rsvp`; section `ovs-builder-table-rsvp` + `ovs-event-rsvp-config.js` from `push-theme-builder-table-rsvp-layout.php`, env `EVENT_RSVP_STOREFRONT_PUBLIC_KEY`). Old slug `/pages/builder-table-rsvp` redirects to the new handle. **Day cards** paint from openings embedded in that config JS (snapshot at theme push) so the visit step is not gated on the cross-origin bootstrap round-trip; bootstrap still revalidates in the background.

**Openings list** includes sortable **Reservations** column as `{count} ({seats})` from `confirmed_reservations_count` + `confirmed_seats_reserved` (sum of confirmed `party_size`) on `GET /api/v1/event-rsvp/openings`.

## ERP routes (`resources/js/router.ts`)

| Route | Page |
| --- | --- |
| `/event-rsvp/openings` | Openings list |
| `/event-rsvp/openings/new` | Create opening |
| `/event-rsvp/openings/:id/edit` | Edit opening |
| `/event-rsvp/openings/:id` | Reservations + waitlist. **Day** (default) / **List** toggle on Reservations. **Day:** columns **Time | Seats | Reservations**, spanning blocks colored by **Reservation for** (lane-packed when overlapping), seats rail (`taken / seat_capacity` + **Walk in** = `(walk_in_seats ?? 0) + seat_capacity − taken`, including hold buffer on taken), legend sorted by start time with multi-select filter. Each confirmed block has **edit** (pencil) + **cancel** (trash) top-right; cancel opens staff-cancel confirm (no immediate cancel). **List:** Columns **Reserved on** (`created_at`, leftmost) + **Date** + **Timeslot** + Party / Reservation for / Email / Status; confirmed rows have **Edit** + **Cancel reservation**. **Edit** dialog: party size, start/end (30-min, opening date), Reservation for, email; saves via staff PATCH (capacity rules apply; no customer email; **not** blocked by storefront midnight lock). Default filter **All (incl. cancelled)** so cancels stay visible (**Cancelled** / **Staff cancelled** + `cancelled_at`). Confirmed-only filter still available for door ops. |
| `/event-rsvp/defaults` | Global defaults |

**Opening edit — Capacity:** optional **Walk-in seats** (`walk_in_seats` on the opening row) is a headcount for how many seats you held for walk-ins. It is **not** tied to **Use global defaults** and does not change online booking math. The opening detail header shows `N walk-in held` when set. Storefront day cards show `N walk-in seat(s)` under the event time when the value is set (null = hidden on the card). Day-view **Walk in** on the time rail = held walk-in seats + unused online seats (`(walk_in_seats ?? 0) + seat_capacity − taken`, hold buffer applied to taken).

Nav: **Events → Table space RSVP** / **RSVP defaults**.

List/detail **desktop tables**: all data columns sortable (click header, ↑/↓) via `useClientTableSort` — see **`spa-table-columns-sortable.mdc`**.

## Storefront API (no external-access cookie; key header)

| Method | Path | Notes |
| --- | --- | --- |
| GET | `/api/v1/storefront/event-rsvp/bootstrap` | Settings + storefront openings (`beta` / `public`, **event_date after today** Montreal). Includes Accepting=Off so the theme can show those days **disabled**; hides openings on the event day and earlier. |
| POST | `/api/v1/storefront/event-rsvp/openings/{uuid}/availability` | Body: `party_size`, `starts_at`, `ends_at` → `available`, `alternative_starts`. |
| POST | `/api/v1/storefront/event-rsvp/openings/{uuid}/fit-options` | Body: `party_size` → every fitting `(starts_at, ends_at, duration_minutes)` on the 30‑min grid (confirm recovery picker). |
| GET | `/api/v1/storefront/event-rsvp/reservations` | Customer’s active reservations (requires customer GID header). |
| POST | `/api/v1/storefront/event-rsvp/openings/{uuid}/reservations` | Create reservation. |
| PATCH | `/api/v1/storefront/event-rsvp/reservations/{uuid}` | Update (blocked **423** after midnight on event date). |
| DELETE | `/api/v1/storefront/event-rsvp/reservations/{uuid}` | Customer cancel. |
| POST | `/api/v1/storefront/event-rsvp/openings/{uuid}/waitlist` | Waitlist when full / no fitting slot. |

Headers: `X-Storefront-Event-Rsvp-Key`, `X-Shopify-Customer-Gid` (customer routes).

**Theme JS:** logged-in customers get `data-shopify-customer-gid` on `[data-ovs-event-rsvp-root]`; POST/PATCH/DELETE send that header (401 without it). Optional body: `customer_email`, `customer_display_name`. Storefront `fetch` uses `credentials: 'omit'` (API key + customer GID headers only — credentialed cross-origin calls fail against the ERP host).

**Reservation for:** after day, visit always **stops on Reservation for…** (even when pre-filled) until the customer taps **OK** (or Enter). Default from Shopify account: **first + last name → phone → email**. Saved as `customer_display_name`. Shown on confirm recap, success recap, **My reservations** (`For …`), and ERP door list column **Reservation for**.

**Customer copy:** uses **group** (not party) in UI. Intro teaser (always visible): secure seats ahead of time; **Reservations are completely optional!** + walk-ins FCFS; multiple reservations for more seats/slots. **Why we’re doing this**: crowded events / long travel / own tables and chairs / early stay; introducing reservation system + seats for your group + walk-in tables; prior-order to discourage misuse; invite community feedback (not “RSVP”). Intro disclosure links: **Why we're doing this**, **How it works**, **Having trouble?** (IG/FB contact dialog). **How it works** (dialog + intro `rsvp_intro_how`): four numbered steps (plan with group → sign in with prior purchase → reserve seats / shared tables → come in & take seats); **Good to Know** (cancel courtesy; walk-ins optional / FCFS seats subject to availability); closing thanks line. **Visit step order:** day → group size → **When can you come?** (open hours for that group from `fit-options` as a bullet list; one **Choose start time** control opens a flat timesheet; after a short selected highlight (~420ms) the same dialog switches to **Until** with a **Starting …** hint) → **Reservation for…** → policy. No separate stay-duration step; customers only pick start/until inside hours that still fit. Choosing a day **preloads `fit-options` for every group size** on that opening so switching party is usually instant; while the current size is still loading, a clear loading panel (copy + pulse bars) replaces the hours/pickers. Empty open-hours → contact line (Instagram / Facebook links; no storefront waitlist join). **Reserve now** (intro): if `customer.orders_count` ≥ 1, skip straight to day/visit; if guest or orders = 0, show **Before you reserve** eligibility dialog (prior-order requirement; guest sees **Already ordered?** log-in line; walk-in / ask a friend / contact us via IG/FB; body mentions placing an order) with **Close** and **Log in** (guests only). Confirm dialog: mandatory agreement checkbox (unchecked by default; **Reserve now** disabled until checked; resets on each open; POST body includes `agreement_accepted` + `agreement_version` `reservation-v1`; API 422 without it; row stores `agreement_accepted`, UTC `agreement_accepted_at`, `agreement_version` with customer GID + reservation UUID). Tap **Reserve now** locks the seats; availability POST runs first. Race (slot filled after load): dialog **That timeslot is no longer available** → **OK** reloads open hours on the time step (clears start/until). Create re-checks capacity. Success dialog: **Close** (secondary) returns to the **intro** step; **My reservations** (primary) does the same then opens the My reservations dialog.

**Prior-order gate:** Theme reads Shopify Liquid `customer.orders_count`. Eligible (≥1 order) never sees the eligibility dialog. Create reservation (storefront) also asserts a non-cancelled mirrored `shopify_orders` row for the customer GID.

**Max reservations per customer bypass:** Opening `max_reservations_per_customer` still applies to normal shoppers. Emails in `EVENT_RSVP_UNLIMITED_RESERVATION_EMAILS` / `config('event_rsvp.unlimited_reservation_emails')` (default includes `poming.lam@gmail.com`) skip that cap so the operator can book for customers under their own Shopify login. Prior-order and seat capacity rules still apply.

**Group size chips:** follow opening `max_party_size` from bootstrap (Build Weekend days are **8**). Quick picks are **Just me** + **2–5** (≤3 rows on the 2-col mobile grid). If the effective cap > 5, a **More options** chip opens a dialog for **6…max** (selected larger size shows as that number on the More chip). Before a day is chosen, chips use the **highest** `max_party_size` among visible openings so the grid does not flash a smaller set. Changing day re-renders chips to that opening’s cap.

**My reservations dialog:** `GET …/storefront/event-rsvp/reservations` (customer GID header) is **prefetched on page init** when signed in, so opening **My reservations** paints from cache (no wait on click). Create/cancel force a refresh. Each row: stacked **event** / **date · time** / **For … · party** (tight) with **Cancel** on the right. Desktop dialog is wider (`data-rsvp-res-dialog`, ~760px). Cancel opens a confirm dialog (**Keep reservation** / **Yes, cancel**) then `DELETE …/reservations/{uuid}`. Empty copy only when the API returns no rows.

**Timezone:** Montreal / Eastern — `America/Toronto` everywhere (`APP_TIMEZONE`, `DB_TIMEZONE`, `config/event_rsvp.php`, PHP `date.timezone`, Docker `TZ`, MySQL session/`--default-time-zone`). API resources emit ISO-8601 with Eastern offset + `timezone: America/Toronto`. Theme formats and POSTs wall times in that zone (not UTC `Z`).

**Event end respect:** reservation `ends_at` cannot pass the opening’s `ends_at` (API 422). Theme clamps duration to closing on submit, disables stay presets that overrun, and only offers arrivals with ≥30 minutes left before close. **My reservations** and the admin door list both show the stored `starts_at`/`ends_at` (no client-only end clamp) so selected = admin = customer list.

**Intro vs visit loading:** openings load via async `GET …/bootstrap`. The **intro** step stays fully interactive (no dimming, **Reserve now** / **My reservations** enabled) — nothing openings-related is shown there. Loading skeletons / empty / error copy for open days appear on the **visit** (reservation) step only.

**Mobile visit dock:** Critical fixed-dock CSS is **inline in the section `{% style %}` block** (in the HTML, not only CDN CSS — avoids stale `?v=` assets). The dock shell must **not** use the HTML `hidden` attribute (UA `display:none !important` was beating theme CSS). Visibility is `data-rsvp-step=visit` + `@media (max-width: 989px)`. JS still body-mounts + sets `data-rsvp-dock=on|fallback`; page nav is a fixed fallback when the summary dock does not paint. E2E: `tests/e2e/storefront-builder-table-rsvp.spec.ts`.

**Storefront UI parity (Dawn / Rise):** RSVP controls share site tokens (`--buttons-radius`, body ~1.5rem / 15px, control min-height ~4.5rem, square corners). Day/party/time/dialog/dock buttons match theme `.button` sizing. Mobile eligibility actions use thumb-friendly dock height + stretch layouts; dialogs stay phone-width. **Desktop (≥990px)** uses wider dialogs (~58rem prose / ~64rem confirm-flex), control-height (not dock) action buttons, hug-content right-aligned footers (eligibility: Close | Log in in one row), and a **centered intro measure** (`max-width: 76rem` ≈ 760px). Page gutters use `.page-width--ovs-rsvp` at ~2× Dawn defaults (`3rem` mobile / `10rem` ≥750px). Welcome and visit panels are open prose (no bordered gray card) on mobile and desktop. Day-card hours use `to` (not en dash). **Desktop intro** matches mobile content path (teaser + Why/How/Having trouble links → dialogs); the inline `.intro-block--full` essay stays hidden. **Desktop visit** is form left + sticky Reservation summary right (recap column stretches with the form so the card stays pinned under the header while scrolling the long visit form). **Back** / **Confirm reservation** sit under that summary on desktop; mobile keeps the fixed bottom dock.

**Customer identity:** create/update merge storefront fields with `shopify_customers` (then latest matching `shopify_orders.customer_email`). Staff reservation list enriches rows when DB columns are null.

## Admin API (external access, admin role)

| Method | Path |
| --- | --- |
| GET/PUT | `/api/v1/event-rsvp/settings` |
| GET/POST | `/api/v1/event-rsvp/openings` |
| PATCH/DELETE | `/api/v1/event-rsvp/openings/{uuid}` |
| GET | `/api/v1/event-rsvp/openings/{uuid}/reservations` |
| GET | `/api/v1/event-rsvp/openings/{uuid}/waitlist` |
| POST | `/api/v1/event-rsvp/waitlist/{uuid}/approve` |
| POST | `/api/v1/event-rsvp/waitlist/{uuid}/reject` |
| PATCH | `/api/v1/event-rsvp/reservations/{uuid}` | Staff edit confirmed reservation (party, times, identity, **`staff_notes`**). Notes are staff-only (not shown on the storefront). Day calendar blocks, legend, and List view show the note when set; Edit dialog has a Note field. |
| POST | `/api/v1/event-rsvp/reservations/{uuid}/staff-cancel` |

## Reservation alerts (Maintenance)

Staff email when a reservation is **created** or **cancelled** (customer or staff cancel). Same card pattern as Plamod stock watch alerts.

| Action | Endpoint |
| --- | --- |
| Load | `GET /api/v1/maintenance/event-rsvp-reservation-alerts` |
| Save | `PUT /api/v1/maintenance/event-rsvp-reservation-alerts` `{ enabled, notify_emails_text }` |

Runtime keys: `event_rsvp.reservation_alert_enabled`, `event_rsvp.reservation_alert_emails`. Mail: `EventRsvpReservationAlertMail`. Wired from `EventRsvpReservationService` after create / customer cancel / staff cancel (mail failures are logged and do not block the booking).

## Services

`App\Services\EventRsvp\*` — capacity (30-min blocks + buffer), availability + alternatives, rules (party, alignment, midnight lock), reservations, waitlist + mail, reservation alerts.

Spec: `docs/requirements/store-event-rsvp.md`.
