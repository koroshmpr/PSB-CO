# «تجهیزات و قطعات برق» — stock items and the inquiry list

Stock items from the warehouse (miniature circuit breakers, Elektra rotary switches, DIN-rail terminals …) are sold differently from the made-to-order switchboards:

| | Switchboards | Equipment |
|---|---|---|
| Nature | made to order, per project | ready items, in the warehouse |
| Unit of a request | one board with project data | several exact models with quantities |
| Form | multi-step wizard (`/request-quote/`) | «لیست استعلام» drawer: name + mobile |
| Price | always after review | optional per model, shown when set |
| Warranty / type tests | yes | **not claimed** |

Code: `theme/inc/equipment/` (`equipment.php` core, `admin.php` dashboard, `frontend.php` templates/assets), `theme/equipment-single.php`, `theme/equipment-archive.php`, `theme/template-parts/equipment/{card,shop-band,drawer}.php`, `theme/template-parts/product/cat-nav.php` (shared category menu), `theme/css/equipment.css`, `theme/js/equipment.js` (plain, no build), illustrations `theme/images/placeholders/eq_*.{svg,webp}`.

## Data — all in the database, edited in the dashboard

Nothing about individual products is in the theme code.

- **Product** = a normal WooCommerce simple product (title, short description, description, featured image + gallery = real photos, categories) plus post meta:
  - `_psb_eq_kind` — table type: `mcb` | `rotary` | `terminal` | `breaker` | `contactor` | `overload` | `generic` (columns in `psb_eq_columns()`; a column empty in every row is hidden, sparse curve / kA / volt of MCBs go under the model name); its presence makes the product an equipment item (`psb_eq_is()`);
  - `_psb_eq_brand`, `_psb_eq_series`, `_psb_eq_condition`, `_psb_eq_delivery`;
  - `_psb_eq_ill` — line illustration key (`eq_*` file in `images/placeholders/`; empty = generic);
  - `_psb_eq_rows` — models: `key` (stable id), the kind's columns, `note`, `status` (`in` موجود در انبار / `order` تأمین با استعلام / `out` ناموجود), `price` (toman, 0 = on request), `was` (struck reference price, toman; only when higher than `price` → strike + % badge in the table, «تا N٪ تخفیف» on cards; explained by the editable text `note_sale`), `brand` (only on pages that mix brands; used by the brand filters), `images` (attachment IDs of model photos; picked per row in the product box with the media library). In the table the first photo is a thumbnail beside the model and «n عکس» opens all of them in the lightbox (no «اندازه اصلی»); every row has the box: the model's photo, or the item's line illustration when it has none;
  - `_psb_eq_src` — import slug (used only by the importer).
- **Product edit screen → box «تجهیزات: مشخصات و مدل‌ها»:** switch on/off, table type, brand, series, condition, delivery, illustration, rows (add / remove / edit every column, status, price). «افزودن کالای تازه» on the section page opens a new product with the box switched on.
- **«محصولات ← تجهیزات و قطعات»:**
  1. price + status of every model in one table;
  2. **destinations of equipment inquiries** (option `psb_eq_route`: Bale chats, Telegram chats, e-mails; default Bale `5298938833` («فروش کالا سایت»), Telegram `@psbrequests`; empty = the RFQ default) — same bots as «استعلام‌ها»;
  3. section texts (option `psb_eq_texts`: table lead, notes under the table, band label, drawer lead, default condition/delivery);
  4. one-time **package import** (ZIP: `catalog.json` + `images/*.jpg`). New products get the chosen status (draft by default). Existing products (matched by `_psb_eq_src`) are never overwritten: only new rows and, when the product has no photo yet, photos are added. With «به‌روزرسانی» on, prices of packaged models and the texts of products / categories marked `update` in `catalog.json` are refreshed too.
- Woo stock status and regular price are synced from the rows (`psb_eq_sync_product()`): `instock` when any model is in stock, regular price = lowest priced model (catalogue mode still hides Woo's price HTML; the theme prints prices itself).
- Categories: `electrical-equipment` (root) → `miniature-circuit-breakers`, `rotary-cam-switches`, `circuit-breakers`, `contactors-overload-relays`, `fuses-fuse-switches`, `push-buttons-signal-lamps`, `relays-timers`, `measuring-instruments`, `current-voltage-transformers`, `din-rail-terminals` (order in `psb_eq_child_cats()`). Their texts are the normal category descriptions.

## Front end

- **Shop `/shop/`:** the main grid lists switchboards only (`pre_get_posts` excludes the equipment root); below it the band «تجهیزات و قطعات برق» with one tile per equipment category. The side menu has two groups (switchboards · equipment).
- **Section switch (shop, switchboard and equipment categories) + side column (those pages and the item page):** two tabs «تابلو برق» | «تجهیزات و قطعات برق» above the content (`template-parts/product/cat-nav.php` part `segments`; same hero height everywhere, `.page-hero--compact` reserves two lead lines). Desktop side column `.eq-side` is sticky and never taller than the window (scrolls inside): product search on top, the active section's categories, then filters (brand with its own search when > 6 brands, «فقط موجود»; on the item page current/series/poles). Phones: one full-width bar opens a bottom sheet (`<dialog data-eq-fsheet>`) with categories, search and filters. All filtering is client-side (no URL parameters → no crawlable facet pages); search matches title, brand, series and model codes, Persian/Arabic letters and digits normalised. Filtering dims the list, then items rise in; if the visitor was below the results top the page scrolls back to it.
- **Equipment category pages:** `equipment-archive.php` — «how to ask» steps, brand filter chips, equipment cards (illustration, brand, models · current range · kA, stock badge, «از … تومان» when priced).
- **Item page:** `equipment-single.php` — hero (illustration + real-photo thumbnails, facts), «مدل‌ها و استعلام قیمت» table (filters: current/series for rotary, poles for MCB; status; price column only when a price exists; qty + «افزودن به لیست»; mobile = one card per row), «تصاویر واقعی», description, other items of the category.
- **Inquiry list:** `localStorage` `psb_eq_list_v1` (max 30 rows, synced across tabs). Bottom bar (theme `.sticky-cta`; floating box on desktop when the list has items) → drawer with the list and the RFQ quick form in parts mode (`template-parts/rfq/quick-form.php` `'parts' => true`). `js/rfq.js` reads `window.psbEqList.items()` and sends one item per row: `{type:'other', qty, part:{pid,key}}`.
- **Server:** `psb_rfq_validate()` resolves every `part` with `psb_eq_resolve_part()` (published equipment product + existing row; labels never come from the browser). The item keeps `part` (title, model label, code, status, price, url); `psb_rfq_item_label()` / `psb_rfq_item_spec_rows()` show it in the admin, CSV, webhook and bot messages. Filter `psb_rfq_channel_cfg` sends requests with equipment rows to `psb_eq_route()`.
- **SEO:** categories and products get Rank Math titles/descriptions from the package (`seo_title`, `seo_desc` → `rank_math_title`, `rank_math_description`; products also `rank_math_focus_keyword`). `/shop/` («تابلو برق صنعتی») and `/product-category/electrical-panel/` («خرید تابلو برق») keep their separate targets from `.dev/notes/keyword-map.md`.
- **Schema (`inc/seo.php`):** equipment items are third-party brands — the Product node uses the item's own brand, no PSB manufacturer; with no priced model there is **no** Product node (no invalid snippet, no fake data); with prices an `AggregateOffer` in IRR (toman × 10), `NewCondition`, availability from the rows.
- `psb_product_quote_url()` returns `<item>#models` for equipment; `template-parts/product/card/product-card.php` delegates to the equipment card.

## Source data (outside the theme, `.dev/data/equipment/`, gitignored)

- `posts/` — the Bale channel «کالاهای انبار PSB» posts as forwarded by the owner to @psbrequestsbot (a bot cannot read posts older than its membership), `images-original/` their photos, `images-studio/` the cleaned photos (EDSR super-resolution, Vision cut-out, deskew, white studio background — `tools/upscale.py`, `tools/cutout.swift`, `tools/studio.py`).
- `elektra-rotary-stock.xlsx` — owner's Elektra rotary switch stock list (quantities and Kaveh/Asam prices are internal: **not** published; only in-stock / on-request status is used).
- `tools/build_catalog.py` → `catalog.json` + `equipment-import.zip`. MCB specs follow the **labels on the products** (owner decision, 2026-12-11), not the channel captions; differences: Moeller AZ-C100 is 100 A (caption said 10 A), Merlin Gerin C32N is curve L, SCHRACK is G16, Busch S30 is 3 kA, Goldstar is BKM, one KOPP item is Kaleporselen (Turkey, Kopp licence).
- `stock-list-2026-12.xlsx` — owner's stock list (10 sheets, rial). `tools/build_stock_list.py <wp-content>` → `stock-catalog.json` + `stock-import.zip`; selling price = «فی پیشنهادی», struck price = «قیمت نوی معادل». Quantities, sale factor, bulk discount and confidence grade are **not** published. Ammeters have no range in the list → one row per brand and price, «رنج و ابعاد با استعلام» (owner). Illustrations: `tools/stock_illustrations.py` + `.dev/qa/pw/ill-webp2.js`.
- `tools/eq_illustrations.py` (uses `.dev/tools/iso-scenes.py`) → `images/placeholders/eq_*.svg`; `tools/ill-webp.js` → `.webp`.

## Deploy checklist

1. Push (theme only). 2. On live: «محصولات ← تجهیزات و قطعات» → upload `equipment-import.zip` (draft). 3. Review drafts, publish (owner approval). 4. Check `/shop/`, one item, the drawer; send one test inquiry and check @psbrequests.
