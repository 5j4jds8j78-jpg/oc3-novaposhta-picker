<?php
/**
 * Nova Poshta warehouse picker - admin model: schema, events, order list.
 */
class ModelExtensionShippingNovaposhta extends Model {
	const EVENT_CODE = 'novaposhta_picker';

	public function install() {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "novaposhta_order` (
			`order_id` INT(11) NOT NULL,
			`city_ref` VARCHAR(64) NOT NULL,
			`city_name` VARCHAR(128) NOT NULL,
			`warehouse_ref` VARCHAR(64) NOT NULL,
			`warehouse_name` VARCHAR(255) NOT NULL,
			`date_added` DATETIME NOT NULL,
			PRIMARY KEY (`order_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode(self::EVENT_CODE);
		$this->model_setting_event->deleteEventByCode(self::EVENT_CODE . '_success');
		$this->model_setting_event->deleteEventByCode(self::EVENT_CODE . '_confirm');
		$this->model_setting_event->deleteEventByCode(self::EVENT_CODE . '_history');

		$this->model_setting_event->addEvent(self::EVENT_CODE, 'catalog/model/checkout/order/addOrder/after', 'extension/shipping/novaposhta/eventAddOrderAfter');
		$this->model_setting_event->addEvent(self::EVENT_CODE . '_success', 'catalog/controller/checkout/success/before', 'extension/shipping/novaposhta/eventCheckoutSuccess');
		$this->model_setting_event->addEvent(self::EVENT_CODE . '_confirm', 'catalog/controller/checkout/confirm/before', 'extension/shipping/novaposhta/eventConfirmBefore');
		$this->model_setting_event->addEvent(self::EVENT_CODE . '_history', 'catalog/model/checkout/order/addOrderHistory/before', 'extension/shipping/novaposhta/eventAddOrderHistoryBefore');
	}

	public function uninstall() {
		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode(self::EVENT_CODE);
		$this->model_setting_event->deleteEventByCode(self::EVENT_CODE . '_success');
		$this->model_setting_event->deleteEventByCode(self::EVENT_CODE . '_confirm');
		$this->model_setting_event->deleteEventByCode(self::EVENT_CODE . '_history');

		// Order <-> warehouse links are kept on purpose: uninstalling a shipping method
		// should not erase delivery data of existing orders.
	}

	public function getOrders($limit = 20) {
		$exists = $this->db->query("SHOW TABLES LIKE '" . $this->db->escape(DB_PREFIX . "novaposhta_order") . "'");

		if (!$exists->num_rows) {
			return array();
		}

		$query = $this->db->query("SELECT np.*, o.total, o.currency_code, o.currency_value, o.telephone, o.date_added,
				CONCAT(o.firstname, ' ', o.lastname) AS customer,
				(SELECT os.name FROM " . DB_PREFIX . "order_status os WHERE os.order_status_id = o.order_status_id AND os.language_id = '" . (int)$this->config->get('config_language_id') . "') AS status
			FROM `" . DB_PREFIX . "novaposhta_order` np
			INNER JOIN `" . DB_PREFIX . "order` o ON (o.order_id = np.order_id)
			WHERE o.order_status_id > '0'
			ORDER BY np.order_id DESC
			LIMIT " . (int)$limit);

		return $query->rows;
	}
}
