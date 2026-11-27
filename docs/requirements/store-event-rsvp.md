# Table space RSVP (store event)

Capacity-based reservations for in-store table space. Times are **America/Toronto (Montreal)**.

## Rules (v1)

| Topic | Behavior |
| --- | --- |
| Capacity | **Concurrent table space seats** per 30-minute block (default **40**). Party size counts seats (`Alex +2` = **3**). |
| Tables | **No table number** at booking; staff assign day-of (post-its). Walk-ins are **not** booked in ERP. |
| Blocks | Internal **30-minute** grid; customer UI is a wizard (day → party → arrival → duration). |
| Hold buffer | Occupancy includes `ends_at` + **hold buffer** (default 15 min) for capacity checks. |
| Min stay | **None** (no default minimum duration). |
| Max party | Default **4**; overridable per opening and in global ERP defaults. |
| Max duration | **Unlimited** by default (`null`); optional per opening. |
| Reservations per customer | **Unlimited** by default (`null`); optional cap per opening. Operator helper emails in `EVENT_RSVP_UNLIMITED_RESERVATION_EMAILS` bypass the cap. |
| Online changes | **Locked at midnight** on the opening’s `event_date` (Toronto). Staff can still cancel/approve waitlist. |
| Storefront day list | Only **future** event dates (Montreal). On the event day the opening is **hidden**. Accepting=Off openings still appear but are **disabled** (not bookable). |
| Waitlist | Customer submits when full; **email admins**; staff **approve** with times → reservation + customer email. |
| Storefront auth (interim) | Headers `X-Storefront-Event-Rsvp-Key` + `X-Shopify-Customer-Gid` until Shopify customer session / app proxy. |
| Beta | Unlisted page slug (default `reserve-your-seats`; legacy `builder-table-rsvp` redirects), `noindex`, EN-only, no deposit. |

## Storefront wizard (customer layout)

Template: `ovs-shopify-theme/templates/page.builder-table-rsvp.json` → section `ovs-builder-table-rsvp`.

| Step | UI |
| --- | --- |
| 1 Welcome | Intro (why RSVP, walk-ins separate, multi-book) + pick day |
| 2 Your visit | Day → **Reservation for…** (editable; default name → phone → email) → group + arrival + duration; ±15 min / stay-if-space note; **Flexible** → dialog of 30‑min end slots |
| 3 Confirm | Summary; full → fit recovery (group/stay/arrivals/ends) + waitlist |
| 4 Done | Confirmation + book another |

Sidebar: compact (login line + collapsible reservations); **hidden on step 1** so intro is full width.

Sidebar: **Account** (Shopify login) + **Your reservations** (list placeholder until API wired).

Beta: unlisted slug `reserve-your-seats`, `noindex` on that page handle in `layout/theme.liquid`, no nav link until go-live. Legacy `/pages/builder-table-rsvp` redirects to the new handle.

Section setting **Layout preview only** uses mock openings JSON until `api_base` + storefront public key are set in theme settings.

## HTTP

See `docs/features/screens/event-rsvp.md` and `docs/features/backend/system-catalog-services-and-http.md`.

## Config

`config/event_rsvp.php` and `.env.example` (`EVENT_RSVP_*`).
