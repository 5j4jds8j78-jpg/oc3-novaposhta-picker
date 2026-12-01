# Changelog

## 1.1.0 - 2026-12-01
- Security: the browser sends refs only; the city name comes from the session list of cities returned by the API, the branch is re-checked against the city (cache or `getWarehouses` by `Ref`).
- Public AJAX routes require a non-empty cart and are rate-limited per session; city searches are no longer written to the shared file cache; the session row stays small.
- Big cities: one API page per request, `info.totalCount` is used, the list is marked incomplete and the filter switches to server-side search. Incomplete lists (big city first page, search results) are never cached; a branch outside a complete cached list is checked by a single `getWarehouses` call by `Ref`.
- The method is offered only where the picker is rendered (stock checkout); hidden in one-page checkouts. New event `checkout/confirm/before` blocks the confirm step without a branch; new event `addOrderHistory/before` keeps any Nova Poshta order without a saved branch unconfirmed (Simple, Journal, payment callbacks).
- Order title is HTML-escaped and fits `oc_order.shipping_method` (VARCHAR 128); API strings are escaped in the admin orders tab.
- Admin: sender city autocomplete sends the API key by POST; saving the settings re-registers the events (upgrade without reinstall).
- `select()` reports an error when the method is not available (empty quote).
- Internal controller methods are not callable by URL; event handlers have default arguments.
- UI strings moved to language files; UAH availability is checked before converting the tariff; asset versions match the module version.

## 1.0.0 - 2026-12-01
- Shipping method "Nova Poshta" for OpenCart 3.0.x with city autocomplete and branch / parcel locker selection in the default checkout.
- Nova Poshta API 2.0 client (Address.getCities, Address.getWarehouses, InternetDocument.getDocumentPrice) with an offline demo directory.
- Admin settings: API key with "Test key" button, directory source (auto / API / demo), fixed cost, free shipping threshold, optional API tariff, parcel lockers on/off, geo zone, tax class.
- Orders tab with the branch chosen for each order; data kept in `oc_novaposhta_order`.
- OCMOD patch for `checkout/shipping_method` (controller + template), events for order creation and checkout success.
- Warehouses are loaded page by page and can be limited to branch types (no parcel lockers) to keep big cities fast.
