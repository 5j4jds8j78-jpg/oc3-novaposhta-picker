# Nova Poshta warehouse picker for OpenCart 3

> **Demo project by Eduard Tsapenko.** Built with an AI-assisted workflow, then reviewed and tested on a demo store ("Глина та Дерево"). It has not run on a production store yet.

This is a shipping extension for **OpenCart 3.0.x**. It adds a "Nova Poshta" delivery method to the standard checkout. The customer starts typing a city, picks it from the suggestions and then chooses a branch or parcel locker from a list. The chosen branch goes into the order, so the manager does not need to call the customer to ask where to ship.

![City autocomplete in the checkout](docs/screenshots/checkout_np_city_1440.png)

| Mobile, 360 px | Order confirmation |
|---|---|
| ![Mobile picker](docs/screenshots/checkout_np_selected_360.png) | ![Confirm step](docs/screenshots/checkout_confirm_1440.png) |

| Live API, big city: first page + server-side search | Clean install, stock theme |
|---|---|
| ![Kyiv, live API](docs/screenshots/checkout_np_live_api_1440.png) | ![Default theme](docs/screenshots/cleaninstall_default_theme_np_1440.png) |

## Features

- **City autocomplete.** Uses `Address.getCities` and starts after 2 characters with a 300 ms debounce. Arrow keys, Enter and Esc work.
- **Branch / parcel locker list.** Uses `Address.getWarehouses`, one page per request. Small and medium cities get the full list and a client-side filter. For big cities (Kyiv, Lviv…) the API reports more points than one page holds (`info.totalCount`); the picker then says "showing N of M" and the filter becomes a server-side search (`FindByString`). Parcel lockers can be turned off; then only branch types are requested.
- **Server-side validation.** The customer cannot continue until a branch is chosen, the confirm step is blocked by an event if the branch is missing, and a second event refuses to confirm (first order status) any Nova Poshta order that has no saved branch, whatever checkout or payment callback created it. The browser only sends refs: the city name comes from the session list of cities the API returned to this customer, and the branch is re-checked against that city (cached list or a single `getWarehouses` call by `Ref`).
- **Safe outside the stock checkout.** The method is offered only where the picker is rendered (the OCMOD patch sets a flag). In one-page checkouts (Simple, Journal) it is hidden instead of accepting orders without a branch.
- **Order data.** The method title becomes `Нова Пошта: <city>, <branch>`. The city and branch refs are saved to `oc_novaposhta_order` so you can create waybills (TTN) later.
- **Cost.** Checked in this order: free shipping from a set order total, then the Nova Poshta tariff via `InternetDocument.getDocumentPrice` (optional, needs a key and a sender city), then a fixed cost.
- **Demo mode.** If no API key is set, a built-in offline directory is used. This is handy for a staging site or a client demo. The mode can be `auto` / `api` / `demo`.
- **Caching and limits.** Only complete per-city branch lists go to the OpenCart file cache; a big city's partial first page and search results are never cached, and city searches are not cached either (no cache file per arbitrary query). Only small ref → name pairs are kept in the session. Public AJAX routes need a non-empty cart and are rate-limited per session. The admin page has a "Clear cache" button.
- **Admin page** with four tabs: General, API & directory (with a "Test key" button), Cost, and Orders (the latest orders and their branches).
- **Languages:** Ukrainian and English (admin and storefront).

![Admin: API settings](docs/screenshots/admin_np_api_1440.png)
![Admin: orders shipped with Nova Poshta](docs/screenshots/admin_np_orders_1440.png)

## How it works

| Part | Where | What it does |
|---|---|---|
| API client | `system/library/novaposhta/client.php` | JSON calls to `api.novaposhta.ua/v2.0/json/`, error handling, `info.totalCount` to detect incomplete lists |
| Demo directory | `system/library/novaposhta/demodata.php` | Sample cities and branches that are always the same (illustrative only, not real addresses) |
| Shipping model | `catalog/model/extension/shipping/novaposhta.php` | `getQuote()`, cost rules, cache, saving the order link |
| AJAX + hooks | `catalog/controller/extension/shipping/novaposhta.php` | `cities`, `warehouses`, `select` endpoints (cart + rate-limit guard); `picker()`, `validateSelection()`, `applySelection()` (not callable by URL); event handlers |
| Checkout UI | `catalog/view/theme/default/template/extension/shipping/novaposhta_picker.twig`, `catalog/view/javascript/novaposhta/*` | Picker markup, jQuery logic, neutral CSS that takes on the theme's look |
| OCMOD | `install.xml` | Patches `catalog/controller/checkout/shipping_method.php` (stock-checkout flag, render, validate, apply) and `checkout/shipping_method.twig` (inserts the picker under the radio button) |
| Events | registered in `install()` | `addOrder/after` saves the branch link; `checkout/confirm/before` blocks the confirm step without a branch; `addOrderHistory/before` keeps a Nova Poshta order without a branch unconfirmed (any checkout); `checkout/success/before` clears the session |
| Admin | `admin/controller|model|view|language/.../novaposhta*` | Settings form, key test, cache clear, orders tab, DB table, events |

**Why OCMOD and events together?** The default checkout posts only the radio button and the comment, and it has no hook for checking the shipping step. A small OCMOD patch is the simplest safe way to add one. Saving data after the order is created needs no core change, so an event is used there.

## Installation

1. Build the package: `./build.sh` (creates `dist/novaposhta_picker.ocmod.zip`).
2. Admin → **Extensions → Installer** → upload `novaposhta_picker.ocmod.zip`.
3. Admin → **Extensions → Modifications** → click **Refresh** (blue button top right).
4. Admin → **Extensions → Extensions → Shipping** → **Nova Poshta: warehouse picker** → Install → Edit.
5. Set the status to Enabled. Optionally paste the API key (business cabinet → Settings → Security) and set the cost rules.

| Extension Installer | Modifications |
|---|---|
| ![Installer](docs/screenshots/admin_extension_installer_1440.png) | ![Modifications](docs/screenshots/admin_modifications_1440.png) |

Upgrading from 1.0.0: upload the new zip, click **Refresh** in Modifications, then open the module settings and click **Save** (this registers the new events).

Uninstalling removes the events. The `oc_novaposhta_order` table is kept on purpose, so delivery data of existing orders is not lost.

## Compatibility

- Tested on: **OpenCart 3.0.5.1**, PHP 8.2, MariaDB 11.4, stock checkout templates with a custom theme on top (the picker template lives in `default` and is picked up by any theme via fallback).
- Should work on OpenCart 3.0.2.x–3.0.5.x and ocStore 3 with the stock checkout, but this has not been tested.
- Not compatible yet: OpenCart 4.x (different extension structure). One-page checkouts such as Simple or Journal Quick Checkout need their own small integration; until then the method is hidden there.
- Requires the cURL extension.

## Known limitations / roadmap

- Big cities are served as "first page + server-side search", so each request is at most one API call per warehouse type. A DB copy of the directory refreshed by cron would make the first page instant and is the next step for production use.
- "Address delivery" (courier) and TTN creation (`InternetDocument.save`) are not implemented yet.
- Tariff mode needs a valid API key. It falls back to the fixed cost if the API does not answer.

## Testing done

- Installed through the real admin UI (Installer → Modifications → Shipping → Install) with a Playwright script, on the demo store and on a **fresh OpenCart 3.0.5.1** (stock theme, English, USD).
- Full guest checkout at 1440 px and 360 px: error without a branch, city search, branch selection, confirmation, order created, branch saved to the DB; free shipping threshold.
- Live API with no key (directory methods): Kyiv returns the first page (1057 of 1261 branches, ~5 s; partial, so not cached), server-side search by street works, a branch found by search passes the `Ref` check; Lviv returns a complete list (328).
- Negative checks: city ref never returned to the session → empty list; branch ref of another city → rejected; AJAX without a cart → error; direct URL calls to internal methods → empty response, no PHP error; long title trimmed to 126 characters and HTML-escaped.
- No PHP notices or warnings in `error_log`, no JS errors in the console.
- Guards checked with plain HTTP requests on a fresh store: a forged `city_name` is ignored, the confirm step without a branch returns an error and creates no order, an order whose branch link is missing stays at status 0 until the link exists.
- Not tested: `InternetDocument.getDocumentPrice` (needs a real key), ocStore 3, Simple / Journal checkouts (only the generic order-history guard covers them).

## License

GPL-3.0, the same as OpenCart. See [LICENSE](LICENSE).
