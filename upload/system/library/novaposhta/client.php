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
	 * Warehouses (branches + parcel lockers) of a city.
	 *
	 * @param array $types  optional TypeOfWarehouseRef filter (e.g. self::$branch_types)
	 * @return array list of ['ref', 'name', 'number', 'postomat']
	 */
	public function getWarehouses($city_ref, $search = '', $limit = 500, array $types = array()) {
		if ($this->demo) {
			$list = DemoData::getWarehouses($city_ref, $search);

			if ($types) {
				$list = array_values(array_filter($list, function ($w) {
					return !$w['postomat'];
				}));
			}

			return $list;
		}

		$data = array();

		// One request set per warehouse type, or one without a type filter
		foreach ($types ? $types : array('') as $type) {
			$props = array(
				'CityRef'  => (string)$city_ref,
				'Limit'    => (string)(int)$limit,
				'Language' => 'UA'
			);

			if ($type !== '') {
				$props['TypeOfWarehouseRef'] = $type;
			}

			if ($search !== '') {
				$props['FindByString'] = (string)$search;
			}

			// Big cities have thousands of branches and parcel lockers: read page by page
			for ($page = 1; $page <= 10; $page++) {
				$props['Page'] = (string)$page;

				$chunk = $this->call('Address', 'getWarehouses', $props);

				if (!is_array($chunk)) {
					if (!$data) {
						return array();
					}

					break;
				}

				$data = array_merge($data, $chunk);

				if (count($chunk) < (int)$limit) {
					break;
				}
			}
		}

		$warehouses = array();

		foreach ($data as $row) {
			$warehouses[] = array(
				'ref'      => $row['Ref'],
				'name'     => $row['Description'],
				'number'   => isset($row['Number']) ? (int)$row['Number'] : 0,
				'postomat' => in_array($row['TypeOfWarehouse'], array(self::TYPE_POSTOMAT, self::TYPE_POSTOMAT_PB), true)
			);
		}

		usort($warehouses, function ($a, $b) {
			return $a['number'] - $b['number'];
		});

		return $warehouses;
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

		curl_close($ch);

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

		return isset($json['data']) ? $json['data'] : array();
	}
}
