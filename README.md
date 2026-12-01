# Nova Poshta warehouse picker for OpenCart 3

> **Demo project.** I built this module for my portfolio and tested it on a demo store called "Глина та Дерево". It has not run on a production store yet. The code and setup are described as they are, with no claims beyond that.

This is a shipping extension for **OpenCart 3.0.x**. It adds a "Nova Poshta" delivery method to the standard checkout. The customer starts typing a city, picks it from the suggestions and then chooses a branch or parcel locker from a list. The chosen branch goes into the order, so the manager does not need to call the customer to ask where to ship.

![City autocomplete in the checkout](docs/screenshots/checkout_np_city_1440.png)

| Mobile, 360 px | Order confirmation |
|---|---|
| ![Mobile picker](docs/screenshots/checkout_np_selected_360.png) | ![Confirm step](docs/screenshots/checkout_confirm_1440.png) |

## Features

- **City autocomplete.** Uses `Address.getCities` and starts after 2 characters with a 300 ms debounce. Arrow keys, Enter and Esc work.
- **Branch / parcel locker list.** Uses `Address.getWarehouses`. A text filter appears for cities with many branches. Parcel lockers can be turned off in the settings, and then only branch types are requested from the API.
- **Server-side validation.** The customer cannot continue until a branch is chosen. The chosen branch is checked again on the server against that city's list, so the browser cannot send made-up text.
- **Order data.** The method title becomes `Нова Пошта: <city>, <branch>`. The city and branch refs are saved to `oc_novaposhta_order` so you can create waybills (TTN) later.
- **Cost.** Checked in this order: free shipping from a set order total, then the Nova Poshta tariff via `InternetDocument.getDocumentPrice` (optional, needs a key and a sender city), then a fixed cost.
- **Demo mode.** If no API key is set, a built-in offline directory is used. This is handy for a staging site or a client demo. The mode can be `auto` / `api` / `demo`.
- **Caching.** City and branch lists use the OpenCart file cache. The admin page has a "Clear cache" button.
- **Admin page** with four tabs: General, API & directory (with a "Test key" button), Cost, and Orders (the latest orders and their branches).
- **Languages:** Ukrainian and English (admin and storefront).

![Admin: API settings](docs/screenshots/admin_np_api_1440.png)
![Admin: orders shipped with Nova Poshta](docs/screenshots/admin_np_orders_1440.png)

## How it works

| Part | Where | What it does |
|---|---|---|
| API client | `system/library/novaposhta/client.php` | JSON calls to `api.novaposhta.ua/v2.0/json/`, error handling, pagination |
| Demo directory | `system/library/novaposhta/demodata.php` | Sample cities and branches that are always the same (illustrative only, not real addresses) |
| Shipping model | `catalog/model/extension/shipping/novaposhta.php` | `getQuote()`, cost rules, cache, saving the order link |
| AJAX + hooks | `catalog/controller/extension/shipping/novaposhta.php` | `cities`, `warehouses`, `select` endpoints; `picker()`, `validateSelection()`, `applySelection()`; event handlers |
| Checkout UI | `catalog/view/theme/default/template/extension/shipping/novaposhta_picker.twig`, `catalog/view/javascript/novaposhta/*` | Picker markup, jQuery logic, neutral CSS that takes on the theme's look |
| OCMOD | `install.xml` | Patches `catalog/controller/checkout/shipping_method.php` (render, validate, apply) and `checkout/shipping_method.twig` (inserts the picker under the radio button) |
| Events | registered in `install()` | `catalog/model/checkout/order/addOrder/after` saves the branch link; `catalog/controller/checkout/success/before` clears the session |
| Admin | `admin/controller|model|view|language/.../novaposhta*` | Settings form, key test, cache clear, orders tab, DB table, events |

**Why OCMOD and events together?** The default checkout posts only the radio button and the comment, and it has no hook for checking the shipping step. A small OCMOD patch is the simplest safe way to add one. Saving data after the order is created needs no core change, so an event is used there.

## Installation

1. Build the package: `./build.sh` (or download `novaposhta_picker.ocmod.zip`).
2. Admin → **Extensions → Installer** → upload `novaposhta_picker.ocmod.zip`.
3. Admin → **Extensions → Modifications** → click **Refresh** (blue button top right).
4. Admin → **Extensions → Extensions → Shipping** → **Nova Poshta: warehouse picker** → Install → Edit.
5. Set the status to Enabled. Optionally paste the API key (business cabinet → Settings → Security) and set the cost rules.

| Extension Installer | Modifications |
|---|---|
| ![Installer](docs/screenshots/admin_extension_installer_1440.png) | ![Modifications](docs/screenshots/admin_modifications_1440.png) |

Uninstalling removes the events. The `oc_novaposhta_order` table is kept on purpose, so delivery data of existing orders is not lost.

## Compatibility

- Tested on: **OpenCart 3.0.5.1**, PHP 8.2, MariaDB 11.4, stock checkout templates with a custom theme on top (the picker template lives in `default` and is picked up by any theme via fallback).
- Should work on OpenCart 3.0.2.x–3.0.5.x and ocStore 3 with the stock checkout, but this has not been tested.
- Not compatible yet: OpenCart 4.x (different extension structure). One-page checkout modules such as Simple or Journal Quick Checkout need their own small integration.
- Requires the cURL extension.

## Known limitations / roadmap

- Kyiv has thousands of branches and parcel lockers. The first load of the full list from the API is slow (about 20 s with parcel lockers, about 6 s with branches only, on the test machine). After that it comes from the cache. Planned: a DB-cached directory refreshed by cron, and server-side search for big cities.
- "Address delivery" (courier) and TTN creation (`InternetDocument.save`) are not implemented yet.
- Tariff mode needs a valid API key. It falls back to the fixed cost if the API does not answer.

## Testing done

- Installed through the real admin UI (Installer → Modifications → Shipping → Install) using a Playwright script.
- Ran a full guest checkout at 1440 px and 360 px: validation error without a branch, city search, branch selection, confirmation, order creation, and the branch saved to the DB.
- Tested live API mode with no key on directory methods: real cities, a real branch list, and paginated loading.
- Checked that a made-up branch ref in the `select` request is rejected.
- No PHP notices or warnings in `error_log`, and no JS errors in the console.

## License

GPL-3.0, the same as OpenCart. See [LICENSE](LICENSE).
