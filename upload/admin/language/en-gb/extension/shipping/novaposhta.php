<?php
// Heading
$_['heading_title']       = 'Nova Poshta: warehouse picker';

// Tabs
$_['tab_general']         = 'General';
$_['tab_api']             = 'API & directory';
$_['tab_cost']            = 'Cost';
$_['tab_orders']          = 'Orders';

// Text
$_['text_extension']      = 'Extensions';
$_['text_success']        = 'Success: Nova Poshta settings saved.';
$_['text_edit']           = 'Edit Nova Poshta shipping';
$_['text_mode_auto']      = 'Auto: API when a key is set, otherwise demo';
$_['text_mode_api']       = 'Always Nova Poshta API';
$_['text_mode_demo']      = 'Always demo directory (offline)';
$_['text_test_ok']        = 'Connection OK, the key is valid.';
$_['text_cache_cleared']  = 'Directory cache cleared.';
$_['text_no_orders']      = 'No Nova Poshta orders yet.';
$_['text_api_help']       = 'Create the key in the Nova Poshta business cabinet: Settings → Security → API key. Without a key the module uses a demo directory, handy for a staging site.';
$_['text_cost_help']      = 'Cost priority: free shipping threshold → Nova Poshta tariff via API (if enabled) → fixed cost.';
$_['text_demo_active']    = 'Demo directory is active: customers see sample cities and branches.';
$_['text_live_active']    = 'Directory is loaded from the Nova Poshta API (cached for 1 hour).';

// Column
$_['column_order']        = 'Order';
$_['column_customer']     = 'Customer';
$_['column_city']         = 'City';
$_['column_warehouse']    = 'Branch';
$_['column_status']       = 'Status';
$_['column_total']        = 'Total';
$_['column_date']         = 'Date';

// Entry
$_['entry_status']        = 'Status';
$_['entry_sort_order']    = 'Sort order';
$_['entry_geo_zone']      = 'Geo zone';
$_['entry_tax_class']     = 'Tax class';
$_['entry_api_key']       = 'API key';
$_['entry_mode']          = 'Directory source';
$_['entry_postomat']      = 'Show parcel lockers';
$_['entry_cost']          = 'Fixed cost';
$_['entry_free_total']    = 'Free shipping from';
$_['entry_tariff']        = 'Use Nova Poshta tariff (API)';
$_['entry_sender_city']   = 'Sender city';

// Help
$_['help_free_total']     = 'Leave empty to disable free shipping.';
$_['help_tariff']         = 'Warehouse-to-warehouse price via InternetDocument.getDocumentPrice. Requires an API key and the sender city.';

// Button
$_['button_test']         = 'Test key';
$_['button_clear_cache']  = 'Clear cache';

// Error
$_['error_permission']    = 'Warning: You do not have permission to modify Nova Poshta shipping!';
$_['error_form']          = 'Please check the form for errors.';
$_['error_api_key']       = 'The key must be 32 hexadecimal characters.';
$_['error_cost']          = 'Cost must be a number.';
$_['error_sender_city']   = 'Tariff calculation needs an API key and a sender city.';
$_['error_test']          = 'Connection error: %s';
