<?php
/**
 * Nova Poshta shipping method (catalog side).
 * - getQuote(): standard OpenCart 3 shipping quote
 * - directory helpers with file cache
 * - order <-> warehouse link table
 */
class ModelExtensionShippingNovaposhta extends Model {
	public function getQuote($address) {
		$this->load->language('extension/shipping/novaposhta');

		$geo_zone_id = (int)$this->config->get('shipping_novaposhta_geo_zone_id');

		if ($geo_zone_id) {
			$query = $this->db->query("SELECT * FROM " . DB_PREFIX . "zone_to_geo_zone WHERE geo_zone_id = '" . $geo_zone_id . "' AND country_id = '" . (int)$address['country_id'] . "' AND (zone_id = '" . (int)$address['zone_id'] . "' OR zone_id = '0')");

			$status = (bool)$query->num_rows;
		} else {
			$status = true;
		}

		if (!$status) {
			return array();
		}

		$cost = $this->getCost();
		$tax_class_id = (int)$this->config->get('shipping_novaposhta_tax_class_id');

		$title = $this->language->get('text_description');
		$selection = $this->getSelection();

		if ($selection) {
			// e.g. "Нова Пошта: Київ, Відділення №3: вул. ..." - this text is saved into the order
			$title = $this->language->get('text_title') . ': ' . $selection['city_name'] . ', ' . $selection['warehouse_name'];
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
			$cache_key = 'novaposhta.price.' . md5($selection['city_ref'] . '|' . $this->cart->getWeight() . '|' . round($subtotal));
			$price = $this->cache->get($cache_key);

			if ($price === false || $price === null) {
				$weight_kg = $this->weight->convert($this->cart->getWeight(), $this->config->get('config_weight_class_id'), $this->getKgClassId());

				$price = $this->getClient()->getDeliveryPrice($this->config->get('shipping_novaposhta_sender_city_ref'), $selection['city_ref'], $weight_kg, $subtotal);

				if ($price !== null) {
					$this->cache->set($cache_key, $price);
				}
			}

			if ($price !== null && $price !== false) {
				// API returns UAH; convert to the store default currency if it differs
				return (float)$this->currency->convert((float)$price, 'UAH', $this->config->get('config_currency'));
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

	public function searchCities($query) {
		$client = $this->getClient();
		$key = 'novaposhta.cities.' . ($client->isDemo() ? 'demo.' : '') . md5(mb_strtolower(trim($query), 'UTF-8'));

		$cities = $this->cache->get($key);

		if (!is_array($cities)) {
			$cities = $client->searchCities($query, 20);

			if ($cities || !$client->getLastError()) {
				$this->cache->set($key, $cities);
			} else {
				$this->log->write('Nova Poshta getCities: ' . $client->getLastError());
			}
		}

		return $cities;
	}

	public function getWarehouses($city_ref) {
		$client = $this->getClient();
		$postomat = (bool)$this->config->get('shipping_novaposhta_postomat');
		$key = 'novaposhta.wh.' . ($client->isDemo() ? 'demo.' : '') . ($postomat ? 'all.' : 'branch.') . preg_replace('/[^a-z0-9\-]/i', '', $city_ref);

		$warehouses = $this->cache->get($key);

		if (!is_array($warehouses)) {
			// Without parcel lockers we ask the API only for branch types: ~10x less data for Kyiv
			$warehouses = $client->getWarehouses($city_ref, '', 500, $postomat ? array() : \Novaposhta\Client::$branch_types);

			if ($warehouses || !$client->getLastError()) {
				$this->cache->set($key, $warehouses);
			} else {
				$this->log->write('Nova Poshta getWarehouses: ' . $client->getLastError());
			}
		}

		return $warehouses;
	}

	public function getSelection() {
		if (!empty($this->session->data['novaposhta']['warehouse_ref'])) {
			return $this->session->data['novaposhta'];
		}

		return array();
	}

	public function saveOrderWarehouse($order_id, array $selection) {
		$this->db->query("INSERT INTO `" . DB_PREFIX . "novaposhta_order` SET
			order_id = '" . (int)$order_id . "',
			city_ref = '" . $this->db->escape($selection['city_ref']) . "',
			city_name = '" . $this->db->escape($selection['city_name']) . "',
			warehouse_ref = '" . $this->db->escape($selection['warehouse_ref']) . "',
			warehouse_name = '" . $this->db->escape($selection['warehouse_name']) . "',
			date_added = NOW()
			ON DUPLICATE KEY UPDATE
			city_ref = VALUES(city_ref), city_name = VALUES(city_name),
			warehouse_ref = VALUES(warehouse_ref), warehouse_name = VALUES(warehouse_name)");
	}

	private function getKgClassId() {
		$query = $this->db->query("SELECT weight_class_id FROM " . DB_PREFIX . "weight_class_description WHERE unit IN ('kg', 'кг') LIMIT 1");

		return $query->num_rows ? (int)$query->row['weight_class_id'] : (int)$this->config->get('config_weight_class_id');
	}
}
