<?php
/**
 * Nova Poshta API 2.0 client (JSON endpoint) with a built-in demo directory.
 *
 * Docs: https://developers.novaposhta.ua/ (models Address, InternetDocument)
 *
 * Autoloaded by OpenCart 3 as \Novaposhta\Client (system/library/novaposhta/client.php).
 */
namespace Novaposhta;

class Client {
	const ENDPOINT = 'https://api.novaposhta.ua/v2.0/json/';

	// Warehouse type refs returned by Address.getWarehouseTypes
	const TYPE_POSTOMAT = 'f9316480-5f2d-425d-bc2c-ac7cd29decf0';
	const TYPE_POSTOMAT_PB = '95dc212d-479c-4ffb-a8ab-8c1b9073d0bc';

	// Branch types (no parcel lockers): post branch, cargo branch, branch with limits
	public static $branch_types = array('841339c7-591a-42e2-8233-7a0a00f0ed6f', '9a68df70-0267-42a8-bb5c-37f427e36ee4', '6f8c7162-4b72-4b0a-88e5-906948c6a92f');

	private $api_key;
	private $demo;
	private $timeout;
	private $last_error = '';
	private $last_info = array();
	private $last_total = 0;
	private $last_complete = true;

	/**
	 * @param string $api_key  API key from the Nova Poshta business cabinet
	 * @param bool   $demo     true = never call the network, use the bundled demo directory
	 * @param int    $timeout  request timeout, seconds
	 */
	public function __construct($api_key = '', $demo = false, $timeout = 8) {
		$this->api_key = trim((string)$api_key);
		$this->demo = (bool)$demo;
		$this->timeout = max(2, (int)$timeout);
	}

	public function isDemo() {
		return $this->demo;
	}

	public function getLastError() {
		return $this->last_error;
	}

	/**
	 * Total number of warehouses reported by the API for the last getWarehouses() call.
	 */
	public function getLastTotal() {
		return $this->last_total;
	}

	/**
	 * false when the API has more warehouses than were returned (big cities): use search instead.
	 */
	public function isLastComplete() {
		return $this->last_complete;
	}

	/**
	 * Search settlements served by Nova Poshta branches.
	 *
	 * @return array list of ['ref', 'name', 'area']
	 */
	public function searchCities($query, $limit = 20) {
		$query = trim((string)$query);

		if ($this->demo) {
			return DemoData::searchCities($query, $limit);
		}

		$data = $this->call('Address', 'getCities', array(
			'FindByString' => $query,
			'Limit'        => (string)(int)$limit,
			'Page'         => '1'
		));

		$cities = array();

		if (is_array($data)) {
			foreach ($data as $row) {
				$cities[] = array(
					'ref'  => $row['Ref'],
					'name' => $row['Description'],
					'area' => isset($row['AreaDescription']) ? $row['AreaDescription'] : '',
					'type' => isset($row['SettlementTypeDescription']) ? $row['SettlementTypeDescription'] : ''
				);
			}
		}

		return $cities;
	}

	/**
	 * Warehouses (branches + parcel lockers) of a city: ONE page per warehouse type, never a long paging loop.
	 * For big cities the list is incomplete (see isLastComplete()) and the caller should search with $search.
	 *
	 * @param array $types  optional TypeOfWarehouseRef filter (e.g. self::$branch_types)
	 * @return array|false list of ['ref', 'name', 'number', 'postomat'], false on API error
	 */
	public function getWarehouses($city_ref, $search = '', $limit = 500, array $types = array()) {
		$this->last_total = 0;
		$this->last_complete = true;

		if ($this->demo) {
			$list = DemoData::getWarehouses($city_ref, $search);

			if ($types) {
				$list = array_values(array_filter($list, function ($w) {
					return !$w['postomat'];
				}));
			}

			$this->last_total = count($list);

			return $list;
		}

		$data = array();

		foreach ($types ? $types : array('') as $type) {
			$props = array(
				'CityRef'  => (string)$city_ref,
				'Limit'    => (string)(int)$limit,
				'Page'     => '1',
				'Language' => 'UA'
			);

			if ($type !== '') {
				$props['TypeOfWarehouseRef'] = $type;
			}

			if ($search !== '') {
				$props['FindByString'] = (string)$search;
			}

			$chunk = $this->call('Address', 'getWarehouses', $props);

			if (!is_array($chunk)) {
				return false;
			}

			$data = array_merge($data, $chunk);

			$total = isset($this->last_info['totalCount']) ? (int)$this->last_info['totalCount'] : count($chunk);

			$this->last_total += max($total, count($chunk));

			if ($total > count($chunk)) {
				$this->last_complete = false;
			}
		}

		$warehouses = array();

		foreach ($data as $row) {
			if (!isset($row['Ref'], $row['Description'])) {
				continue;
			}

			$type = isset($row['TypeOfWarehouse']) ? $row['TypeOfWarehouse'] : '';

			$warehouses[] = array(
				'ref'      => $row['Ref'],
				'name'     => $row['Description'],
				'number'   => isset($row['Number']) ? (int)$row['Number'] : 0,
				'postomat' => in_array($type, array(self::TYPE_POSTOMAT, self::TYPE_POSTOMAT_PB), true)
			);
		}

		usort($warehouses, function ($a, $b) {
			return $a['number'] - $b['number'];
		});

		return $warehouses;
	}

	/**
	 * One warehouse by its ref, only if it belongs to the given city (used to validate the customer's choice).
	 *
	 * @return array|null|false warehouse, null if not found, false on API error
	 */
	public function getWarehouseByRef($city_ref, $warehouse_ref) {
		if ($this->demo) {
			foreach (DemoData::getWarehouses($city_ref) as $w) {
				if ($w['ref'] === $warehouse_ref) {
					return $w;
				}
			}

			return null;
		}

		$data = $this->call('Address', 'getWarehouses', array(
			'CityRef' => (string)$city_ref,
			'Ref'     => (string)$warehouse_ref,
			'Limit'   => '1',
			'Page'    => '1'
		));

		if (!is_array($data)) {
			return false;
		}

		foreach ($data as $row) {
			if (isset($row['Ref'], $row['Description']) && $row['Ref'] === $warehouse_ref) {
				$type = isset($row['TypeOfWarehouse']) ? $row['TypeOfWarehouse'] : '';

				return array(
					'ref'      => $row['Ref'],
					'name'     => $row['Description'],
					'number'   => isset($row['Number']) ? (int)$row['Number'] : 0,
					'postomat' => in_array($type, array(self::TYPE_POSTOMAT, self::TYPE_POSTOMAT_PB), true)
				);
			}
		}

		return null;
	}

	/**
	 * Delivery price "warehouse -> warehouse" (needs a valid API key).
	 *
	 * @return float|null null when the price can not be calculated
	 */
	public function getDeliveryPrice($city_sender_ref, $city_recipient_ref, $weight_kg, $declared_cost) {
		if ($this->demo || $this->api_key === '' || !$city_sender_ref || !$city_recipient_ref) {
			return null;
		}

		$data = $this->call('InternetDocument', 'getDocumentPrice', array(
			'CitySender'    => (string)$city_sender_ref,
			'CityRecipient' => (string)$city_recipient_ref,
			'Weight'        => (string)max(0.1, round((float)$weight_kg, 2)),
			'ServiceType'   => 'WarehouseWarehouse',
			'Cost'          => (string)max(1, (int)ceil($declared_cost)),
			'CargoType'     => 'Parcel',
			'SeatsAmount'   => '1'
		));

		if (is_array($data) && isset($data[0]['Cost'])) {
			return (float)$data[0]['Cost'];
		}

		return null;
	}

	/**
	 * Lightweight key check used by the admin "Test connection" button.
	 */
	public function testKey() {
		if ($this->api_key === '') {
			$this->last_error = 'empty key';

			return false;
		}

		$data = $this->call('Address', 'getAreas', array());

		return is_array($data) && count($data) > 0;
	}

	/**
	 * Raw API call. Returns the "data" array or false on any error.
	 */
	public function call($model, $method, array $props) {
		$this->last_error = '';
		$this->last_info = array();

		if (!function_exists('curl_init')) {
			$this->last_error = 'cURL extension is not available';

			return false;
		}

		$payload = json_encode(array(
			'apiKey'           => $this->api_key,
			'modelName'        => $model,
			'calledMethod'     => $method,
			'methodProperties' => $props ? $props : new \stdClass()
		), JSON_UNESCAPED_UNICODE);

		$ch = curl_init(self::ENDPOINT);

		curl_setopt_array($ch, array(
			CURLOPT_POST           => true,
			CURLOPT_POSTFIELDS     => $payload,
			CURLOPT_HTTPHEADER     => array('Content-Type: application/json'),
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_CONNECTTIMEOUT => 4,
			CURLOPT_TIMEOUT        => $this->timeout
		));

		$body = curl_exec($ch);
		$errno = curl_errno($ch);
		$error = curl_error($ch);
		$status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);

		if (PHP_VERSION_ID < 80000) {
			curl_close($ch); // no-op since PHP 8.0, deprecated in 8.5
		}

		if ($errno) {
			$this->last_error = 'cURL: ' . $error;

			return false;
		}

		if ($status !== 200) {
			$this->last_error = 'HTTP ' . $status;

			return false;
		}

		$json = json_decode($body, true);

		if (!is_array($json)) {
			$this->last_error = 'Invalid JSON response';

			return false;
		}

		if (empty($json['success'])) {
			$this->last_error = !empty($json['errors']) ? implode('; ', (array)$json['errors']) : 'Unknown API error';

			return false;
		}

		$this->last_info = isset($json['info']) && is_array($json['info']) ? $json['info'] : array();

		return isset($json['data']) ? $json['data'] : array();
	}
}
