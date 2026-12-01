<?php
/**
 * Nova Poshta warehouse picker - catalog controller.
 *
 * Public AJAX routes (JSON; need a non-empty cart; rate-limited per session):
 *   extension/shipping/novaposhta/cities      GET  q=<text>
 *   extension/shipping/novaposhta/warehouses  GET  city_ref=<ref> [&q=<text> for big cities]
 *   extension/shipping/novaposhta/select      POST city_ref, warehouse_ref
 *
 * Internal (called from the OCMOD patch of checkout/shipping_method, not by URL):
 *   picker(), validateSelection(), applySelection()
 *
 * Events (registered on install):
 *   catalog/model/checkout/order/addOrder/after  -> eventAddOrderAfter
 *   catalog/controller/checkout/confirm/before   -> eventConfirmBefore
 *   catalog/model/checkout/order/addOrderHistory/before -> eventAddOrderHistoryBefore
 *   catalog/controller/checkout/success/before   -> eventCheckoutSuccess
 */
class ControllerExtensionShippingNovaposhta extends Controller {
	const RATE_LIMIT = 120;  // AJAX requests per session ...
	const RATE_WINDOW = 600; // ... per 10 minutes

	public function picker() {
		if ($this->isDirectCall('picker') || !$this->config->get('shipping_novaposhta_status')) {
			return '';
		}

		$this->load->language('extension/shipping/novaposhta');
		$this->load->model('extension/shipping/novaposhta');

		$selection = $this->model_extension_shipping_novaposhta->getSelection();

		$data['city_ref'] = $selection ? $selection['city_ref'] : '';
		$data['city_name'] = $selection ? $selection['city_name'] : '';
		$data['warehouse_ref'] = $selection ? $selection['warehouse_ref'] : '';
		$data['demo'] = $this->model_extension_shipping_novaposhta->getClient()->isDemo();

		$data['url_cities'] = $this->url->link('extension/shipping/novaposhta/cities', '', true);
		$data['url_warehouses'] = $this->url->link('extension/shipping/novaposhta/warehouses', '', true);
		$data['url_select'] = $this->url->link('extension/shipping/novaposhta/select', '', true);

		$data['script'] = 'catalog/view/javascript/novaposhta/picker.js?v=1.1.0';
		$data['style'] = 'catalog/view/javascript/novaposhta/picker.css?v=1.1.0';

		foreach (array('entry_city', 'entry_warehouse', 'text_city_placeholder', 'text_warehouse_filter', 'text_choose_city_first', 'text_loading', 'text_not_found', 'text_demo', 'text_saved', 'text_area', 'text_count', 'text_partial', 'error_request') as $key) {
			$data[$key] = $this->language->get($key);
		}

		return $this->load->view('extension/shipping/novaposhta_picker', $data);
	}

	public function cities() {
		$this->load->language('extension/shipping/novaposhta');

		$json = array('cities' => array());

		$query = isset($this->request->get['q']) ? trim((string)$this->request->get['q']) : '';
		$length = mb_strlen($query, 'UTF-8');

		if ($error = $this->guard()) {
			$json['error'] = $error;
		} elseif ($length >= 2 && $length <= 40) {
			$this->load->model('extension/shipping/novaposhta');

			$json['cities'] = $this->model_extension_shipping_novaposhta->searchCities($query);
		}

		$this->sendJson($json);
	}

	public function warehouses() {
		$this->load->language('extension/shipping/novaposhta');
		$this->load->model('extension/shipping/novaposhta');

		$json = array('warehouses' => array(), 'complete' => true, 'total' => 0);

		$city_ref = isset($this->request->get['city_ref']) ? (string)$this->request->get['city_ref'] : '';
		$query = isset($this->request->get['q']) ? trim((string)$this->request->get['q']) : '';

		if ($error = $this->guard()) {
			$json['error'] = $error;
		} elseif ($this->isRef($city_ref) && $this->model_extension_shipping_novaposhta->getCityName($city_ref) !== '' && mb_strlen($query, 'UTF-8') <= 40) {
			// Only cities this customer actually received from cities(): no cache files for arbitrary refs
			$result = $this->model_extension_shipping_novaposhta->getWarehouses($city_ref, $query);

			if ($result === false) {
				$json['error'] = $this->language->get('error_request');
			} else {
				$json['warehouses'] = $result['items'];
				$json['complete'] = $result['complete'];
				$json['total'] = $result['total'];
			}
		}

		$this->sendJson($json);
	}

	/**
	 * Stores the chosen warehouse in the session.
	 * The city name comes from the session map of cities returned to this customer, the warehouse is re-checked
	 * against the directory of that city (cache or API); nothing typed or posted by the browser ends up in the order.
	 */
	public function select() {
		$this->load->language('extension/shipping/novaposhta');
		$this->load->model('extension/shipping/novaposhta');

		$json = array();

		$city_ref = isset($this->request->post['city_ref']) ? (string)$this->request->post['city_ref'] : '';
		$warehouse_ref = isset($this->request->post['warehouse_ref']) ? (string)$this->request->post['warehouse_ref'] : '';

		// Limits and cart check first: no directory or API lookups for requests that fail them.
		$error = $this->guard();
		$city_name = '';
		$warehouse = null;

		if (!$error && $this->isRef($city_ref) && $this->isRef($warehouse_ref)) {
			$city_name = $this->model_extension_shipping_novaposhta->getCityName($city_ref);

			if ($city_name !== '') {
				$warehouse = $this->model_extension_shipping_novaposhta->findWarehouse($city_ref, $warehouse_ref);
			}
		}

		if ($error) {
			$json['error'] = $error;
		} elseif (!$warehouse || $city_name === '') {
			$json['error'] = $this->language->get('error_warehouse');
		} else {
			$this->session->data['novaposhta'] = array(
				'city_ref'       => $city_ref,
				'city_name'      => $city_name,
				'warehouse_ref'  => $warehouse['ref'],
				'warehouse_name' => $warehouse['name']
			);

			$quote = $this->model_extension_shipping_novaposhta->getQuote($this->getShippingAddress());

			if ($quote) {
				$json['success'] = true;
				$json['cost_text'] = $quote['quote']['warehouse']['text'];
			} else {
				// Geo zone does not match or the stock checkout flag is missing
				unset($this->session->data['novaposhta']);

				$json['error'] = $this->language->get('error_unavailable');
			}
		}

		$this->sendJson($json);
	}

	/**
	 * @return string error text, empty when the selection is valid
	 */
	public function validateSelection() {
		if ($this->isDirectCall('validateSelection')) {
			return '';
		}

		$this->load->language('extension/shipping/novaposhta');
		$this->load->model('extension/shipping/novaposhta');

		if (!$this->model_extension_shipping_novaposhta->getSelection()) {
			return $this->language->get('error_warehouse');
		}

		return '';
	}

	/**
	 * Re-quotes the method after a warehouse is chosen, so the order gets the final title and cost.
	 */
	public function applySelection() {
		if ($this->isDirectCall('applySelection')) {
			return;
		}

		$this->load->model('extension/shipping/novaposhta');

		$quote = $this->model_extension_shipping_novaposhta->getQuote($this->getShippingAddress());

		if ($quote) {
			$this->session->data['shipping_methods']['novaposhta'] = array(
				'title'      => $quote['title'],
				'quote'      => $quote['quote'],
				'sort_order' => $quote['sort_order'],
				'error'      => $quote['error']
			);

			$this->session->data['shipping_method'] = $quote['quote']['warehouse'];
		}
	}

	/**
	 * Event: catalog/controller/checkout/confirm/before
	 * Second line of defence: the confirm step is not rendered (so no order is created)
	 * while Nova Poshta is selected without a branch.
	 */
	public function eventConfirmBefore(&$route = '', &$args = array()) {
		if ($this->isDirectCall('eventConfirmBefore') || !$this->isNovaposhtaSelected()) {
			return null;
		}

		$this->load->language('extension/shipping/novaposhta');
		$this->load->model('extension/shipping/novaposhta');

		if (!$this->model_extension_shipping_novaposhta->getSelection()) {
			// A non-null value returned by a "before" event stops the route (startup/router), so the
			// confirm step (and addOrder) does not run; the message is written to the response directly.
			$this->response->setOutput('<div class="alert alert-danger">' . $this->language->get('error_warehouse') . '</div>');

			return true;
		}

		return null;
	}

	/**
	 * Event: catalog/model/checkout/order/addOrderHistory/before
	 * Checkout-independent guard (Simple, Journal, payment callbacks): an order whose shipping method is
	 * Nova Poshta but has no saved branch is not confirmed, it stays a "missing order" (status 0).
	 * Works from the database only, so it does not depend on the session.
	 */
	public function eventAddOrderHistoryBefore(&$route = '', &$args = array()) {
		if ($this->isDirectCall('eventAddOrderHistoryBefore') || empty($args[0]) || empty($args[1])) {
			return null;
		}

		$this->load->model('extension/shipping/novaposhta');

		if ($this->model_extension_shipping_novaposhta->isOrderMissingWarehouse((int)$args[0])) {
			$this->log->write('Nova Poshta: order #' . (int)$args[0] . ' has no branch selected, confirmation blocked');

			// a non-null value returned by a model "before" event replaces the call
			return true;
		}

		return null;
	}

	/**
	 * Event: catalog/model/checkout/order/addOrder/after
	 */
	public function eventAddOrderAfter(&$route = '', &$args = array(), &$output = 0) {
		$order_id = (int)$output;

		if ($this->isDirectCall('eventAddOrderAfter') || !$order_id || !$this->isNovaposhtaSelected()) {
			return;
		}

		$this->load->model('extension/shipping/novaposhta');

		$selection = $this->model_extension_shipping_novaposhta->getSelection();

		if ($selection) {
			$this->model_extension_shipping_novaposhta->saveOrderWarehouse($order_id, $selection);
		}
	}

	/**
	 * Event: catalog/controller/checkout/success/before
	 */
	public function eventCheckoutSuccess(&$route = '', &$args = array()) {
		if (!$this->isDirectCall('eventCheckoutSuccess') && isset($this->session->data['order_id'])) {
			unset($this->session->data['novaposhta']);
		}
	}

	/**
	 * Common checks for public AJAX routes: method enabled, cart not empty, simple per-session rate limit.
	 *
	 * @return string error text or ''
	 */
	private function guard() {
		if (!$this->config->get('shipping_novaposhta_status') || !$this->cart->hasProducts()) {
			return $this->language->get('error_unavailable');
		}

		$now = time();
		$rate = isset($this->session->data['novaposhta_rate']) ? $this->session->data['novaposhta_rate'] : array('start' => $now, 'count' => 0);

		if ($now - $rate['start'] > self::RATE_WINDOW) {
			$rate = array('start' => $now, 'count' => 0);
		}

		$rate['count']++;

		$this->session->data['novaposhta_rate'] = $rate;

		if ($rate['count'] > self::RATE_LIMIT) {
			return $this->language->get('error_rate');
		}

		return '';
	}

	/**
	 * true when an internal method is requested directly by URL (index.php?route=...), which is not allowed.
	 */
	private function isDirectCall($method) {
		return isset($this->request->get['route']) && strtolower((string)$this->request->get['route']) === strtolower('extension/shipping/novaposhta/' . $method);
	}

	private function isNovaposhtaSelected() {
		return !empty($this->session->data['shipping_method']['code']) && strpos($this->session->data['shipping_method']['code'], 'novaposhta.') === 0;
	}

	private function getShippingAddress() {
		if (isset($this->session->data['shipping_address'])) {
			return $this->session->data['shipping_address'];
		}

		return array('country_id' => (int)$this->config->get('config_country_id'), 'zone_id' => (int)$this->config->get('config_zone_id'));
	}

	private function isRef($ref) {
		return (bool)preg_match('/^[a-z0-9\-]{6,64}$/i', $ref);
	}

	private function sendJson(array $json) {
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json, JSON_UNESCAPED_UNICODE));
	}
}
