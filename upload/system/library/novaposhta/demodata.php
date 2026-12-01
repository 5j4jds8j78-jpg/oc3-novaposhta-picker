<?php
/**
 * Offline demo directory used when no API key is configured.
 * Addresses are illustrative only (not a real list of Nova Poshta branches).
 */
namespace Novaposhta;

class DemoData {
	private static $cities = array(
		'demo-kyiv'      => array('Київ', 'Київська'),
		'demo-lviv'      => array('Львів', 'Львівська'),
		'demo-odesa'     => array('Одеса', 'Одеська'),
		'demo-kharkiv'   => array('Харків', 'Харківська'),
		'demo-dnipro'    => array('Дніпро', 'Дніпропетровська'),
		'demo-vinnytsia' => array('Вінниця', 'Вінницька'),
		'demo-poltava'   => array('Полтава', 'Полтавська'),
		'demo-chernihiv' => array('Чернігів', 'Чернігівська'),
		'demo-ifrankivsk' => array('Івано-Франківськ', 'Івано-Франківська'),
		'demo-zhytomyr'  => array('Житомир', 'Житомирська'),
		'demo-uzhhorod'  => array('Ужгород', 'Закарпатська'),
		'demo-kyivska-irpin' => array('Ірпінь', 'Київська')
	);

	private static $streets = array(
		'вул. Шевченка', 'просп. Незалежності', 'вул. Грушевського', 'вул. Соборна', 'вул. Лесі Українки',
		'вул. Січових Стрільців', 'просп. Свободи', 'вул. Франка', 'вул. Садова',
		'вул. Київська', 'вул. Героїв Майдану', 'вул. Пушкінська', 'вул. Вокзальна', 'бульв. Миру'
	);

	public static function searchCities($query, $limit = 20) {
		$query = mb_strtolower(trim((string)$query), 'UTF-8');
		$result = array();

		foreach (self::$cities as $ref => $city) {
			if ($query === '' || mb_strpos(mb_strtolower($city[0], 'UTF-8'), $query, 0, 'UTF-8') === 0) {
				$result[] = array('ref' => $ref, 'name' => $city[0], 'area' => $city[1], 'type' => 'місто');
			}

			if (count($result) >= $limit) {
				break;
			}
		}

		return $result;
	}

	public static function getWarehouses($city_ref, $search = '') {
		if (!isset(self::$cities[$city_ref])) {
			return array();
		}

		// Deterministic pseudo-random list per city, so screenshots and tests are stable
		$seed = crc32($city_ref);
		$count = 6 + ($seed % 5);
		$streets = self::$streets;
		$list = array();

		for ($i = 1; $i <= $count; $i++) {
			$street = $streets[($seed + $i * 7) % count($streets)];
			$house = (($seed >> ($i % 16)) % 140) + 1;
			$postomat = ($i % 4 === 0);
			$number = $postomat ? 30000 + ($seed % 900) + $i : $i;

			if ($postomat) {
				$name = 'Поштомат №' . $number . ': ' . $street . ', ' . $house . ' (у супермаркеті)';
			} else {
				$limit = ($i % 3 === 0) ? 'до 30 кг' : 'до 1000 кг';
				$name = 'Відділення №' . $number . ' (' . $limit . '): ' . $street . ', ' . $house;
			}

			$list[] = array(
				'ref'      => $city_ref . '-wh-' . $i,
				'name'     => $name,
				'number'   => $number,
				'postomat' => $postomat
			);
		}

		if ($search !== '') {
			$search = mb_strtolower($search, 'UTF-8');

			$list = array_values(array_filter($list, function ($w) use ($search) {
				return mb_strpos(mb_strtolower($w['name'], 'UTF-8'), $search, 0, 'UTF-8') !== false;
			}));
		}

		return $list;
	}
}
