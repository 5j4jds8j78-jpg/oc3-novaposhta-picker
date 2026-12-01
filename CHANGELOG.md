# Changelog

## 1.0.0 - 2026-12-01
- Shipping method "Nova Poshta" for OpenCart 3.0.x with city autocomplete and branch / parcel locker selection in the default checkout.
- Nova Poshta API 2.0 client (Address.getCities, Address.getWarehouses, InternetDocument.getDocumentPrice) with an offline demo directory.
- Admin settings: API key with "Test key" button, directory source (auto / API / demo), fixed cost, free shipping threshold, optional API tariff, parcel lockers on/off, geo zone, tax class.
- Orders tab with the branch chosen for each order; data kept in `oc_novaposhta_order`.
- OCMOD patch for `checkout/shipping_method` (controller + template), events for order creation and checkout success.
- Warehouses are loaded page by page and can be limited to branch types (no parcel lockers) to keep big cities fast.
