<?php
/**
 * Nova Poshta shipping method (catalog side).
 * - getQuote(): standard OpenCart 3 shipping quote
 * - directory helpers: shared file cache only for complete per-city lists, per-session memory for everything else
 * - order <-> warehouse link table
 */
class ModelExtensionShippingNovaposhta extends Model {
	const TITLE_MAX = 128;      // oc_order.shipping_method is VARCHAR(128)
	const SESSION_CITIES = 50;  // max city refs remembered per session (the session row must stay small)

	public function getQuote($address) {
		$this->load->language('extension/shipping/novaposhta');

		// The picker exists only in the stock checkout (the OCMOD patch sets this flag in checkout/shipping_method).
		// In one-page checkouts (Simple, Journal) the method is hidden instead of accepting orders without a branch.
		if (empty($this->session->data['novaposhta_stock_checkout'])) {
			return array();
		}

		$geo_zone_id = (int)$this->config->get('shipping_novaposhta_geo_zone_id');

		if ($geo_zone_id) {
			$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "zone_to_geo_zone WHERE geo_zone_id = '" . $geo_zone_id . "' AND country_id = '" . (int)$address['country_id'] . "' AND (zone_id = '" . (int)$address['zone_id'] . "' OR zone_id = '0')");

			if (!$query->num_rows) {
				return array();
			}
		}

		$cost = $this->getCost();
		$tax_class_id = (int)$this->config->get('shipping_novaposhta_tax_class_id');

		$selection = $this->getSelection();

		if ($selection) {
			// e.g. "Нова Пошта: Київ, Відділення №3: вул. ..." - saved into oc_order.shipping_method
			$title = $this->buildTitle($selection['city_name'], $selection['warehouse_name']);
		} else {
			$title = $this->language->get('text_description');
		}

		$quote_data = array();

		$quote_data['warehouse'] = array(
			'code'         => 'novaposhta.warehouse',
			'title'        => $title,
			'cost'         => $cost,
			'tax_class_id' => $tax_class_id,
			'text'         => $cost > 0 ? $this->currency->format($this->tax->calculate($cost, $tax_class_id, $this->config->get('config_tax')), $this->session->data['currency']) : $this->language->get('text_free')
		);

		return array(
			'code'       => 'novaposhta',
			'title'      => $this->language->get('text_title'),
			'quote'      => $quote_data,
			'sort_order' => $this->config->get('shipping_novaposhta_sort_order'),
			'error'      => false
		);
	}

	/**
	 * HTML-escaped title (OpenCart stores and prints order titles as HTML) that fits VARCHAR(128).
	 * The full address is always kept in oc_novaposhta_order.
	 */
	public function buildTitle($city, $warehouse) {
		$raw = $this->language->get('text_title') . ': ' . $city . ', ' . $warehouse;

		$title = htmlspecialchars($raw, ENT_QUOTES, 'UTF-8');

		while (mb_strlen($title, 'UTF-8') > self::TITLE_MAX && mb_strlen($raw, 'UTF-8') > 10) {
			$raw = mb_substr($raw, 0, mb_strlen($raw, 'UTF-8') - 4, 'UTF-8');
			$title = htmlspecialchars(rtrim($raw) . '…', ENT_QUOTES, 'UTF-8');
		}

		return $title;
	}

	/**
	 * Shipping cost in the store default currency.
	 * Priority: free threshold -> API tariff (if enabled and a warehouse is chosen) -> fixed cost.
	 */
	public function getCost() {
		$subtotal = $this->cart->getSubTotal();
		$free_from = (float)$this->config->get('shipping_novaposhta_free_total');

		if ($free_from > 0 && $subtotal >= $free_from) {
			return 0.0;
		}

		$fixed = (float)$this->config->get('shipping_novaposhta_cost');

		if ($this->config->get('shipping_novaposhta_tariff') && ($selection = $this->getSelection())) {
			$sender = (string)$this->config->get('shipping_novaposhta_sender_city_ref');
			$cache_key = 'novaposhta.price.' . md5($sender . '|' . $selection['city_ref'] . '|' . $this->cart->getWeight() . '|' . round($subtotal));
			$price = $this->cache->get($cache_key);

			if (!is_numeric($price)) {
				$weight_kg = $this->weight->convert($this->cart->getWeight(), $this->config->get('config_weight_class_id'), $this->getKgClassId());

				$price = $this->getClient()->getDeliveryPrice($sender, $selection['city_ref'], $weight_kg, $subtotal);

				if ($price !== null) {
					$this->cache->set($cache_key, $price);
				}
			}

			if (is_numeric($price)) {
				// The API answers in UAH
				if ($this->config->get('config_currency') === 'UAH') {
					return (float)$price;
				}

				if ($this->currency->has('UAH')) {
					return (float)$this->currency->convert((float)$price, 'UAH', $this->config->get('config_currency'));
				}

				$this->log->write('Nova Poshta: currency UAH is not configured, tariff ignored, fixed cost used');
			}
		}

		return $fixed;
	}

	public function getClient() {
		$key = (string)$this->config->get('shipping_novaposhta_api_key');
		$mode = (string)$this->config->get('shipping_novaposhta_mode');

		if ($mode === 'api') {
			$demo = false;
		} elseif ($mode === 'demo') {
			$demo = true;
		} else {
			// auto: live API only when a key is configured
			$demo = ($key === '');
		}

		return new \Novaposhta\Client($key, $demo);
	}

	/**
	 * City search. Nothing is written to the shared cache (no file per arbitrary query);
	 * only the returned ref -> name pairs are remembered in the session, so the server never trusts a city name from POST.
	 */
	public function searchCities($query) {
		$client = $this->getClient();
		$cities = $client->searchCities(mb_strtolower(trim($query), 'UTF-8'), 20);

		if (!$cities && $client->getLastError()) {
			$this->log->write('Nova Poshta getCities: ' . $client->getLastError());
		}

		$this->rememberCities($cities);

		return $cities;
	}

	/**
	 * City name for a ref previously returned to this customer by searchCities(); '' if unknown.
	 */
	public function getCityName($city_ref) {
		return isset($this->session->data['novaposhta_city_names'][$city_ref]) ? $this->session->data['novaposhta_city_names'][$city_ref] : '';
	}

	/**
	 * Warehouses of a city.
	 * - without $search: one page per warehouse type; cached only when complete (city refs come only from cities());
	 * - with $search: API FindByString (used for big cities), never cached.
	 *
	 * @return array|false ['items' => [...], 'complete' => bool, 'total' => int], false on API error
	 */
	public function getWarehouses($city_ref, $search = '') {
		$client = $this->getClient();
		$postomat = (bool)$this->config->get('shipping_novaposhta_postomat');
		$types = $postomat ? array() : \Novaposhta\Client::$branch_types;
		$search = trim($search);

		$result = false;
		$cache_key = 'novaposhta.wh.' . ($client->isDemo() ? 'demo.' : '') . ($postomat ? 'all.' : 'branch.') . preg_replace('/[^a-z0-9\-]/i', '', $city_ref);

		if ($search === '') {
			$cached = $this->cache->get($cache_key);

			if (is_array($cached) && isset($cached['items'])) {
				$result = $cached;
			}
		}

		if ($result === false) {
			$items = $client->getWarehouses($city_ref, $search, 500, $types);

			if ($items === false) {
				$this->log->write('Nova Poshta getWarehouses: ' . $client->getLastError());

				return false;
			}

			$result = array(
				'items'    => $items,
				'complete' => $client->isLastComplete(),
				'total'    => $client->getLastTotal()
			);

			// Only complete lists are cached. A big city's first page ("N of M") is never cached,
			// so a partial list can not be mistaken for the whole directory later.
			if ($search === '' && $result['complete']) {
				$this->cache->set($cache_key, $result);
			}
		}

		return $result;
	}

	/**
	 * Validates the customer's choice: the warehouse must belong to the city.
	 * Uses the cached list only if it is complete, otherwise asks the API for this single ref.
	 *
	 * @return array|null ['ref', 'name'] or null
	 */
	public function findWarehouse($city_ref, $warehouse_ref) {
		$client = $this->getClient();
		$postomat = (bool)$this->config->get('shipping_novaposhta_postomat');
		$cached = $this->cache->get('novaposhta.wh.' . ($client->isDemo() ? 'demo.' : '') . ($postomat ? 'all.' : 'branch.') . preg_replace('/[^a-z0-9\-]/i', '', $city_ref));

		if (is_array($cached) && !empty($cached['complete']) && isset($cached['items'])) {
			foreach ($cached['items'] as $w) {
				if ($w['ref'] === $warehouse_ref) {
					return array('ref' => $w['ref'], 'name' => $w['name']);
				}
			}

			return null;
		}

		$w = $client->getWarehouseByRef($city_ref, $warehouse_ref);

		if ($w === false) {
			$this->log->write('Nova Poshta getWarehouses(Ref): ' . $client->getLastError());
		}

		if (!$w || (!$postomat && $w['postomat'])) {
			return null;
		}

		return array('ref' => $w['ref'], 'name' => $w['name']);
	}

	public function getSelection() {
		if (!empty($this->session->data['novaposhta']['warehouse_ref'])) {
			return $this->session->data['novaposhta'];
		}

		return array();
	}

	public function saveOrderWarehouse($order_id, array $selection) {
		// Raw values; they are escaped on output (the admin template uses |e)
		$this->db->query("INSERT INTO `" . DB_PREFIX . "novaposhta_order` SET
			order_id = '" . (int)$order_id . "',
			city_ref = '" . $this->db->escape($selection['city_ref']) . "',
			city_name = '" . $this->db->escape(mb_substr($selection['city_name'], 0, 128, 'UTF-8')) . "',
			warehouse_ref = '" . $this->db->escape($selection['warehouse_ref']) . "',
			warehouse_name = '" . $this->db->escape(mb_substr($selection['warehouse_name'], 0, 255, 'UTF-8')) . "',
			date_added = NOW()
			ON DUPLICATE KEY UPDATE
			city_ref = VALUES(city_ref), city_name = VALUES(city_name),
			warehouse_ref = VALUES(warehouse_ref), warehouse_name = VALUES(warehouse_name)");
	}

	/**
	 * true when the order uses Nova Poshta and the order -> branch link was never saved.
	 * Only orders that are still unconfirmed (status 0) are checked: history of existing orders is never blocked.
	 */
	public function isOrderMissingWarehouse($order_id) {
		$query = $this->db->query("SELECT o.order_status_id, o.shipping_code, n.warehouse_ref FROM `" . DB_PREFIX . "order` o LEFT JOIN `" . DB_PREFIX . "novaposhta_order` n ON (n.order_id = o.order_id) WHERE o.order_id = '" . (int)$order_id . "'");

		if (!$query->num_rows || (int)$query->row['order_status_id'] !== 0 || strpos((string)$query->row['shipping_code'], 'novaposhta.') !== 0) {
			return false;
		}

		return empty($query->row['warehouse_ref']);
	}

	private function rememberCities(array $cities) {
		$map = isset($this->session->data['novaposhta_city_names']) && is_array($this->session->data['novaposhta_city_names']) ? $this->session->data['novaposhta_city_names'] : array();

		foreach ($cities as $city) {
			$map[$city['ref']] = $city['name'];
		}

		$this->session->data['novaposhta_city_names'] = array_slice($map, -self::SESSION_CITIES, null, true);
	}

	private function getKgClassId() {
		$query = $this->db->query("SELECT weight_class_id FROM " . DB_PREFIX . "weight_class_description WHERE unit IN ('kg', 'кг') LIMIT 1");

		if (!$query->num_rows) {
			// stock install: the class with value 1.0 is the kilogram
			$query = $this->db->query("SELECT weight_class_id FROM " . DB_PREFIX . "weight_class WHERE value = '1.00000000' LIMIT 1");
		}

		return $query->num_rows ? (int)$query->row['weight_class_id'] : (int)$this->config->get('config_weight_class_id');
	}
}
