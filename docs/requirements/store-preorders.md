# Store preorders (v1 admin slice)

## Goal

Let operators open customer **store preorders** from the Plamod pick list **or Add offer** (other shops) and close them later. ERP product is created only when an offer is opened.

## Terms

- **Plamod preorders** (`/preorders`): distributor buy-side snapshot.
- **Store preorder** (ERP): offer on a normal product.
- **Pre-order** (storefront, later): customer-facing label.

## v1 includes

- Rename nav **Preorders** → **Plamod preorders**; add **Store preorders**.
- Pick-list checkboxes + **Open & push to Shopify** confirm (per kit: sell $, landed from PO cost + restock shipping estimate, live sell/landed multiplier, deposit %, cap, closing pre-filled as Plamod due − 1 day). Confirm queues Shopify publish immediately; photos update when the Plamod crawl finishes.
- **On-demand** store preorders from `/restocking/plamod` **New on PLAMOD**: required cap, no calendar close (`close_mode=until_sold`, ETA ~21 days) when the SKU has no live Plamod due date. If Plamod still has a preorder due date, restock suggests closing as due − 1 day and opens a factory-window offer instead. Daily full Plamod in-stock sync closes until-sold offers (qty 0, stay Closed) after two successful checks miss the SKU. Factory-window pick-list offers stay on `close_mode=window`.
- `/store-preorders` **Add offer**: optional URL crawl (Plamod `/retailer/products/{sku}` or Fuwa Fuwa Shopify). Plamod prefills the Bandai SKU from the URL and **suggested sell $** from PO/preorder cost via the same catalog formula as pick-list / PO set-prices (`StorePreorderSuggestedSellService` → `OpvStandardCatalogPrice`). Fuwa Fuwa prefills `OVS-{slug}`; operator enters sell $. Unique SKU check on save.
- `/store-preorders` **Ordered** column: type how many units you already ordered from the vendor (0–9999). Saved on the offer; not pushed to Shopify.
- Each reopening creates a new offer-cycle row. Closed rows retain their original deposit, cap, ordered quantity, dates, and order/unit totals; the database permits only one open row per SKU.
- Maintenance **OPV catalog margin** (1.5× estimated landed + default deposit).
- Store preorders list: Open/Closed, editable cap, deposit, closing (**Until sold** when `close_mode=until_sold`), Plamod ETA; **Close** confirm (qty 0, no product delete); daily **00:15 America/Toronto** auto-close of open offers whose closing date is before today (same close path, Shopify qty 0 first; blank closing dates stay open); on-demand offers also auto-close after two successful daily in-stock misses (`store-preorders:close-missing-instock`, after full `plamod:instock-sync` plus 08:30 catch-up); **Delete** confirm (remove offer; delete unused ERP product); bulk edit (cap / deposit / sell $ / closing) and bulk delete of selected rows.
- Filters: already opened vs not; closing-soon sort.
- Manufacturer include/exclude panel collapsed (not used by kits-hub sync).
- Sync status copy names kits hub New Preorders + Offer Sheets.

## Storefront (this slice)

- Products grid hides store preorders by default (`store_preorder=exclude`): open offers, and closed shells never received on a PO.
- Opening a store preorder queues a Shopify listing push (tag `sp:store-preorder`, deposit price) and Plamod photos onto the ERP product (pick-list file when present; otherwise a Plamod PDP zip crawl). HLJ / other catalog scrapers do not attach images to store-preorder products. Plamod hub/PDP **“No image”** graphics are not treated as product photos. When real images exist, Shopify is updated (images-only on later photo follow-up; image-only `productSet` does not send tags). Open **and closed** offers that still have no real images are recrawled from Plamod once a day.
- **Push to store** remains a retry. Checkout price = deposit; qty = remaining cap when capped, or untracked / continue selling when there is no cap; tag `sp:store-preorder` only. Metafields carry full price, deposit, remaining, closing date, and Plamod ETA. Cap edits push Shopify when the product is already mirrored.
- Deleting an offer on `/store-preorders` removes `sp:store-preorder` on Shopify when the ERP product is kept. If the ERP product is also gone and the SKU has no Shopify order, the Shopify product is deleted. Closed **never-received** shells stay tagged (pre-orders shelf history). Closed offers that have been **received on a PO** graduate: catalog/info push and shelf-sync drop `sp:store-preorder` so Shopify inventory sells as normal stock (not Preorder closed).
- Customer shelf: `/collections/pre-orders`. Default sort is **Close date** (soonest first; Shopify collection positions, 16 per page). Main nav **Preorders** sits before Miscellaneous. Shows full catalog price like a normal product, then “Deposit $X by {close date}” (or **Deposit $X until sold** when `close_mode` is until-sold) and “ETA {date}” when known. Homepage featured-collection cards show catalog price only. PDP shows a **Pre-order** label under the title. Button is **Pre-order** while units remain; **Preorder full** when qty is 0 but the close date has not passed (still listed under Opened, not addable); **Preorder closed** after the close date or operator Close. Cap is not shown.
- Shopify line: title suffix `(PO)`, line properties `(PO)` / `Pre-order` (deposit), order tag `preorder` after sync. ERP `/orders` badges matching lines.

## Later

- `/orders` **Pre-order → Has pre-order item** lists sales with at least one store-preorder line. A dedicated balance-due workbench is still later.
- Live Rise theme publish of the Preorders nav item (AI Dev has it).
- Shopify selling plans / automatic balance invoices.

## Still out

- PO receive / holds / flip to normal stock.
