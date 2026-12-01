<?php
/**
 * Nova Poshta warehouse picker - admin controller (OpenCart 3.0.x).
 */
class ControllerExtensionShippingNovaposhta extends Controller {
	private $error = array();

	private $fields = array(
		'status'           => 0,
		'sort_order'       => 1,
		'geo_zone_id'      => 0,
		'tax_class_id'     => 0,
		'api_key'          => '',
		'mode'             => 'auto',
		'postomat'         => 0,
		'cost'             => '80',
		'free_total'       => '',
		'tariff'           => 0,
		'sender_city_ref'  => '',
		'sender_city_name' => ''
	);

	public function index() {
		$this->load->language('extension/shipping/novaposhta');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('setting/setting');
		$this->load->model('extension/shipping/novaposhta');

		if (($this->request->server['REQUEST_METHOD'] == 'POST') && $this->validate()) {
			$this->model_setting_setting->editSetting('shipping_novaposhta', $this->request->post);

			// Idempotent: (re)creates the table and events, so an upgrade only needs "Save" here, not reinstall
			$this->model_extension_shipping_novaposhta->install();

			$this->session->data['success'] = $this->language->get('text_success');

			$this->response->redirect($this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=shipping', true));
		}

		$data['error_warning'] = isset($this->error['warning']) ? $this->error['warning'] : '';
		$data['error_api_key'] = isset($this->error['api_key']) ? $this->error['api_key'] : '';
		$data['error_cost'] = isset($this->error['cost']) ? $this->error['cost'] : '';
		$data['error_sender_city'] = isset($this->error['sender_city']) ? $this->error['sender_city'] : '';

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=shipping', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/shipping/novaposhta', $token, true))
		);

		$data['action'] = $this->url->link('extension/shipping/novaposhta', $token, true);
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=shipping', true);
		$data['url_test'] = html_entity_decode($this->url->link('extension/shipping/novaposhta/test', $token, true), ENT_QUOTES, 'UTF-8');
		$data['url_cache'] = html_entity_decode($this->url->link('extension/shipping/novaposhta/clearcache', $token, true), ENT_QUOTES, 'UTF-8');
		$data['url_city'] = html_entity_decode($this->url->link('extension/shipping/novaposhta/city', $token, true), ENT_QUOTES, 'UTF-8');

		foreach ($this->fields as $field => $default) {
			$key = 'shipping_novaposhta_' . $field;

			if (isset($this->request->post[$key])) {
				$data[$key] = $this->request->post[$key];
			} elseif ($this->config->has($key)) {
				$data[$key] = $this->config->get($key);
			} else {
				$data[$key] = $default;
			}
		}

		$this->load->model('localisation/tax_class');
		$data['tax_classes'] = $this->model_localisation_tax_class->getTaxClasses();

		$this->load->model('localisation/geo_zone');
		$data['geo_zones'] = $this->model_localisation_geo_zone->getGeoZones();

		$data['currency'] = $this->config->get('config_currency');

		// Recent orders shipped with this method
		$data['orders'] = array();

		foreach ($this->model_extension_shipping_novaposhta->getOrders(20) as $order) {
			$data['orders'][] = array(
				'order_id'  => $order['order_id'],
				'customer'  => $order['customer'],
				'telephone' => $order['telephone'],
				'city'      => $order['city_name'],
				'warehouse' => $order['warehouse_name'],
				'status'    => $order['status'],
				'total'     => $this->currency->format($order['total'], $order['currency_code'], $order['currency_value']),
				'date'      => date($this->language->get('datetime_format'), strtotime($order['date_added'])),
				'href'      => $this->url->link('sale/order/info', $token . '&order_id=' . $order['order_id'], true)
			);
		}

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/shipping/novaposhta', $data));
	}

	/**
	 * AJAX: checks the API key typed in the form (not yet saved).
	 */
	public function test() {
		$this->load->language('extension/shipping/novaposhta');

		$json = array();

		if (!$this->user->hasPermission('modify', 'extension/shipping/novaposhta')) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$key = isset($this->request->post['api_key']) ? trim($this->request->post['api_key']) : '';

			$client = new \Novaposhta\Client($key, false);

			if ($client->testKey()) {
				$json['success'] = $this->language->get('text_test_ok');
			} else {
				$json['error'] = sprintf($this->language->get('error_test'), $client->getLastError());
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json, JSON_UNESCAPED_UNICODE));
	}

	/**
	 * AJAX: sender city autocomplete (uses the key typed in the form, or demo data without a key).
	 */
	public function city() {
		$json = array();

		// POST, so the API key typed in the form never lands in access logs
		$q = isset($this->request->post['q']) ? trim((string)$this->request->post['q']) : '';

		if ($this->user->hasPermission('access', 'extension/shipping/novaposhta') && mb_strlen($q, 'UTF-8') >= 2 && mb_strlen($q, 'UTF-8') <= 40) {
			$key = isset($this->request->post['api_key']) ? trim((string)$this->request->post['api_key']) : (string)$this->config->get('shipping_novaposhta_api_key');

			$client = new \Novaposhta\Client($key, $key === '');

			foreach ($client->searchCities($q, 10) as $city) {
				$json[] = array('ref' => $city['ref'], 'name' => $city['name'] . ($city['area'] ? ' (' . $city['area'] . ')' : ''));
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json, JSON_UNESCAPED_UNICODE));
	}

	public function clearcache() {
		$this->load->language('extension/shipping/novaposhta');

		$json = array();

		if (!$this->user->hasPermission('modify', 'extension/shipping/novaposhta')) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$this->cache->delete('novaposhta');

			$json['success'] = $this->language->get('text_cache_cleared');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json, JSON_UNESCAPED_UNICODE));
	}

	public function install() {
		$this->load->model('extension/shipping/novaposhta');

		$this->model_extension_shipping_novaposhta->install();
	}

	public function uninstall() {
		$this->load->model('extension/shipping/novaposhta');

		$this->model_extension_shipping_novaposhta->uninstall();
	}

	protected function validate() {
		if (!$this->user->hasPermission('modify', 'extension/shipping/novaposhta')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		$post = $this->request->post;

		$key = isset($post['shipping_novaposhta_api_key']) ? trim($post['shipping_novaposhta_api_key']) : '';

		if ($key !== '' && !preg_match('/^[a-f0-9]{32}$/i', $key)) {
			$this->error['api_key'] = $this->language->get('error_api_key');
		}

		if (isset($post['shipping_novaposhta_cost']) && $post['shipping_novaposhta_cost'] !== '' && !is_numeric($post['shipping_novaposhta_cost'])) {
			$this->error['cost'] = $this->language->get('error_cost');
		}

		if (!empty($post['shipping_novaposhta_tariff']) && ($key === '' || empty($post['shipping_novaposhta_sender_city_ref']))) {
			$this->error['sender_city'] = $this->language->get('error_sender_city');
		}

		if ($this->error && !isset($this->error['warning'])) {
			$this->error['warning'] = $this->language->get('error_form');
		}

		return !$this->error;
	}
}
