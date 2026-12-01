<?php
/**
 * Nova Poshta warehouse picker - catalog controller.
 *
 * Routes (AJAX, JSON):
 *   extension/shipping/novaposhta/cities      GET  q=<text>
 *   extension/shipping/novaposhta/warehouses  GET  city_ref=<ref>
 *   extension/shipping/novaposhta/select      POST city_ref, city_name, warehouse_ref
 *
 * Internal (called from the OCMOD patch of checkout/shipping_method):
 *   picker(), validateSelection(), applySelection()
 *
 * Events (registered on install):
 *   catalog/model/checkout/order/addOrder/after -> eventAddOrderAfter
 *   catalog/controller/checkout/success/before   -> eventCheckoutSuccess
 */
class ControllerExtensionShippingNovaposhta extends Controller {
	public function picker() {
		if (!$this->config->get('shipping_novaposhta_status')) {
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

		$data['script'] = 'catalog/view/javascript/novaposhta/picker.js?v=1.0.1';
		$data['style'] = 'catalog/view/javascript/novaposhta/picker.css?v=1.0.1';

		$data['text_city'] = $this->language->get('entry_city');
		$data['text_city_placeholder'] = $this->language->get('text_city_placeholder');
		$data['text_warehouse'] = $this->language->get('entry_warehouse');
		$data['text_warehouse_filter'] = $this->language->get('text_warehouse_filter');
		$data['text_choose_city_first'] = $this->language->get('text_choose_city_first');
		$data['text_loading'] = $this->language->get('text_loading');
		$data['text_not_found'] = $this->language->get('text_not_found');
		$data['text_demo'] = $this->language->get('text_demo');
		$data['text_saved'] = $this->language->get('text_saved');

		return $this->load->view('extension/shipping/novaposhta_picker', $data);
	}

	public function cities() {
		$json = array();

		$query = isset($this->request->get['q']) ? trim((string)$this->request->get['q']) : '';

		if (mb_strlen($query, 'UTF-8') >= 2 && $this->config->get('shipping_novaposhta_status')) {
			$this->load->model('extension/shipping/novaposhta');

			$json['cities'] = $this->model_extension_shipping_novaposhta->searchCities(mb_substr($query, 0, 64, 'UTF-8'));
		} else {
			$json['cities'] = array();
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json, JSON_UNESCAPED_UNICODE));
	}

	public function warehouses() {
		$json = array('warehouses' => array());

		$city_ref = isset($this->request->get['city_ref']) ? (string)$this->request->get['city_ref'] : '';

		if ($this->isRef($city_ref) && $this->config->get('shipping_novaposhta_status')) {
			$this->load->model('extension/shipping/novaposhta');

			$json['warehouses'] = $this->model_extension_shipping_novaposhta->getWarehouses($city_ref);
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json, JSON_UNESCAPED_UNICODE));
	}

	/**
	 * Stores the chosen warehouse in the session.
	 * The warehouse is re-checked against the directory of the city, so the client can not inject arbitrary text.
	 */
	public function select() {
		$this->load->language('extension/shipping/novaposhta');
		$this->load->model('extension/shipping/novaposhta');

		$json = array();

		$city_ref = isset($this->request->post['city_ref']) ? (string)$this->request->post['city_ref'] : '';
		$city_name = isset($this->request->post['city_name']) ? trim(strip_tags((string)$this->request->post['city_name'])) : '';
		$warehouse_ref = isset($this->request->post['warehouse_ref']) ? (string)$this->request->post['warehouse_ref'] : '';

		$warehouse = null;

		if ($this->isRef($city_ref) && $this->isRef($warehouse_ref)) {
			foreach ($this->model_extension_shipping_novaposhta->getWarehouses($city_ref) as $row) {
				if ($row['ref'] === $warehouse_ref) {
					$warehouse = $row;

					break;
				}
			}
		}

		if (!$warehouse || $city_name === '') {
			$json['error'] = $this->language->get('error_warehouse');
		} else {
			$this->session->data['novaposhta'] = array(
				'city_ref'       => $city_ref,
				'city_name'      => mb_substr($city_name, 0, 128, 'UTF-8'),
				'warehouse_ref'  => $warehouse['ref'],
				'warehouse_name' => $warehouse['name']
			);

			$quote = $this->model_extension_shipping_novaposhta->getQuote($this->getShippingAddress());

			if ($quote) {
				$json['success'] = true;
				$json['cost_text'] = $quote['quote']['warehouse']['text'];
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json, JSON_UNESCAPED_UNICODE));
	}

	/**
	 * @return string error text, empty when the selection is valid
	 */
	public function validateSelection() {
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
	 * Event: catalog/model/checkout/order/addOrder/after
	 */
	public function eventAddOrderAfter(&$route, &$args, &$output) {
		$order_id = (int)$output;

		if (!$order_id || empty($this->session->data['shipping_method']['code']) || strpos($this->session->data['shipping_method']['code'], 'novaposhta.') !== 0) {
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
	public function eventCheckoutSuccess(&$route, &$args) {
		if (isset($this->session->data['order_id'])) {
			unset($this->session->data['novaposhta']);
		}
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
}
