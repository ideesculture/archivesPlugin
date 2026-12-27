<?php
/**
 * Communicability of archive records: date = end of the dates of the record + delay, unless a corrected
 * date is filled. The state and the computed date are stored on the record, so that they can be searched,
 * listed and printed like any other field.
 */
class ArchivesCommunicabilite {
	# -------------------------------------------------------
	/** @var array */
	protected $settings;
	# -------------------------------------------------------
	public function __construct(?string $plugin_path=null) {
		$get = fn($key) => archivesPlugin::setting($key, $plugin_path);
		$this->settings = [
			'enabled' => (bool)$get('comm_enabled'),
			'types' => array_values(array_map('strval', is_array($get('comm_types')) ? $get('comm_types') : [])),
			'date' => trim((string)$get('comm_date_element')), 'delay' => trim((string)$get('comm_delay_element')), 'state' => trim((string)$get('comm_state_element')),
			'computed' => trim((string)$get('comm_computed_date_element')), 'corrected' => trim((string)$get('comm_corrected_date_element')), 'restriction' => trim((string)$get('comm_restriction_element')),
			'delays' => is_array($get('comm_delays')) ? $get('comm_delays') : [],
			'undetermined' => trim((string)$get('comm_state_undetermined')), 'closed' => trim((string)$get('comm_state_closed')), 'open' => trim((string)$get('comm_state_open')),
			'auto_publish' => (bool)$get('comm_auto_publish'), 'public_access' => (int)$get('comm_public_access')
		];
		// the function is off when one of its elements is missing from the data model
		foreach(['delay', 'state', 'computed'] as $key) {
			if (($this->settings[$key] === '') || !ca_metadata_elements::getElementID($this->settings[$key])) { $this->settings['enabled'] = false; }
		}
	}
	# -------------------------------------------------------
	public function enabled() : bool { return $this->settings['enabled']; }
	public function setting(string $key) { return $this->settings[$key] ?? null; }
	# -------------------------------------------------------
	public function concerns($t_object) : bool {
		return $this->settings['enabled'] && ($t_object instanceof ca_objects) && $t_object->getPrimaryKey() && in_array((string)$t_object->getTypeCode(), $this->settings['types'], true);
	}
	# -------------------------------------------------------
	/** Years of a delay idno; null when the idno says nothing */
	public function years(string $idno) : ?int {
		if ($idno === '') { return null; }
		if (isset($this->settings['delays'][$idno]) && is_numeric($this->settings['delays'][$idno])) { return (int)$this->settings['delays'][$idno]; }
		return preg_match('!(\d+)!', $idno, $m) ? (int)$m[1] : null;
	}
	# -------------------------------------------------------
	/** "Ymd" of a historic timestamp (2026.1231235959 = 31/12/2026); 0 when it is not a usable date */
	private static function day($historic) : int {
		if (!is_numeric($historic) || ((float)$historic <= -2000000000) || ((float)$historic >= 2000000000)) { return 0; }
		$text = number_format((float)$historic, 10, '.', '');
		[$year, $rest] = explode('.', $text);
		$month = (int)substr($rest, 0, 2); $day = (int)substr($rest, 2, 2);
		if (((int)$year < 1) || !checkdate($month ?: 12, $day ?: 31, (int)$year)) { return 0; }
		return ((int)$year * 10000) + (($month ?: 12) * 100) + ($day ?: 31);
	}
	# -------------------------------------------------------
	/** Date ranges of a field of the record, as [start, end] historic timestamps */
	private static function ranges($t_object, string $field) : array {
		$out = [];
		$walk = function($value) use (&$walk, &$out) {
			if (!is_array($value)) { return; }
			if (array_key_exists('start', $value) && array_key_exists('end', $value)) { $out[] = [$value['start'], $value['end']]; return; }
			foreach($value as $child) { $walk($child); }
		};
		$walk($t_object->get('ca_objects.'.$field, ['returnWithStructure' => true, 'rawDate' => true]));
		return $out;
	}
	# -------------------------------------------------------
	/** Latest end date of the record, "Ymd"; 0 when it has none */
	public function endDay($t_object) : int {
		if ($this->settings['date'] === '') { return 0; }
		$latest = 0;
		foreach(self::ranges($t_object, $this->settings['date']) as [$start, $end]) { $latest = max($latest, self::day($end)); }
		return $latest;
	}
	# -------------------------------------------------------
	/**
	 * What the record should carry: ['state' => idno or '', 'day' => Ymd or 0, 'corrected' => bool, 'restricted' => bool].
	 * Without a delay nothing is said: state and date stay empty.
	 */
	public function compute($t_object) : array {
		$out = ['state' => '', 'day' => 0, 'corrected' => false, 'restricted' => false];
		if ($this->settings['restriction'] !== '') { $out['restricted'] = (trim(strip_tags((string)$t_object->get('ca_objects.'.$this->settings['restriction']))) !== ''); }
		$years = $this->years((string)$t_object->get('ca_objects.'.$this->settings['delay'], ['convertCodesToIdno' => true]));
		if ($this->settings['corrected'] !== '') {
			foreach(self::ranges($t_object, $this->settings['corrected']) as [$start, $end]) { if ($day = self::day($start)) { $out['day'] = $day; $out['corrected'] = true; } }
		}
		if (!$out['corrected']) {
			if ($years === null) { return $out; }
			if (!($end = $this->endDay($t_object))) { $out['state'] = $this->settings['undetermined']; return $out; }
			// communicable the day after the delay has run: end 31/12/1950 + 75 years => 01/01/2026
			$out['day'] = (int)date('Ymd', strtotime(sprintf('%04d-%02d-%02d +%d years +1 day', intdiv($end, 10000), intdiv($end, 100) % 100, $end % 100, $years)));
		}
		$out['state'] = ($out['day'] <= (int)date('Ymd')) ? $this->settings['open'] : $this->settings['closed'];
		return $out;
	}
	# -------------------------------------------------------
	/** Writes the computed state and date on the record when they differ from what it carries. True when the record was changed. */
	public function apply($t_object) : bool {
		if (!$this->concerns($t_object)) { return false; }
		$wanted = $this->compute($t_object);
		$wanted_date = $wanted['day'] ? sprintf('%04d-%02d-%02d', intdiv($wanted['day'], 10000), intdiv($wanted['day'], 100) % 100, $wanted['day'] % 100) : '';
		$state = (string)$t_object->get('ca_objects.'.$this->settings['state'], ['convertCodesToIdno' => true]);
		$current_day = 0; foreach(self::ranges($t_object, $this->settings['computed']) as [$start, $end]) { $current_day = self::day($start); }
		if (($state === $wanted['state']) && ($current_day === (int)$wanted['day'])) { return false; }
		$t_object->removeAttributes($this->settings['state']);
		if ($wanted['state'] !== '') { $t_object->addAttribute([$this->settings['state'] => $wanted['state']], $this->settings['state']); }
		$t_object->removeAttributes($this->settings['computed']);
		if ($wanted_date !== '') { $t_object->addAttribute([$this->settings['computed'] => $wanted_date], $this->settings['computed']); }
		$t_object->update();
		if ($t_object->numErrors()) { caLogEvent('ERR', 'archives: '.join('; ', $t_object->getErrors()), 'ArchivesCommunicabilite::apply'); return false; }
		return true;
	}
	# -------------------------------------------------------
	/** Ids of the records of the types concerned that carry a delay, a corrected date or a computed state */
	public function candidateIds() : array {
		if (!$this->settings['enabled']) { return []; }
		$t_list = new ca_lists(); $type_ids = [];
		foreach($this->settings['types'] as $code) { if ($id = (int)$t_list->getItemIDFromList('object_types', $code)) { $type_ids[] = $id; } }
		$element_ids = array_values(array_filter(array_map(fn($code) => ($code !== '') ? (int)ca_metadata_elements::getElementID($code) : 0, [$this->settings['delay'], $this->settings['corrected'], $this->settings['state']])));
		if (!sizeof($type_ids) || !sizeof($element_ids)) { return []; }
		$o_db = new Db(); $ids = [];
		$qr = $o_db->query("SELECT DISTINCT o.object_id FROM ca_objects o INNER JOIN ca_attributes a ON a.row_id = o.object_id AND a.table_num = ? WHERE o.deleted = 0 AND o.type_id IN (?) AND a.element_id IN (?) ORDER BY o.idno_sort, o.object_id", [(int)Datamodel::getTableNum('ca_objects'), $type_ids, $element_ids]);
		while($qr->nextRow()) { $ids[] = (int)$qr->get('object_id'); }
		return $ids;
	}
	# -------------------------------------------------------
	/**
	 * Computes every candidate again (a date reached since the last run changes a state) and, when the
	 * instance asks for it, publishes the records that became communicable. Returns [changed, published].
	 */
	public function refresh() : array {
		$changed = 0; $published = 0;
		foreach($this->candidateIds() as $id) {
			$t_object = new ca_objects($id);
			if (!$this->concerns($t_object)) { continue; }
			if ($this->apply($t_object)) { $changed++; }
			if ($this->settings['auto_publish'] && $this->publishable($t_object) && ((int)$t_object->get('access') !== $this->settings['public_access'])) {
				$t_object->set('access', $this->settings['public_access']); $t_object->update();
				if (!$t_object->numErrors()) { $published++; }
			}
		}
		if ($changed || $published) { caLogEvent('INFO', "archives: communicability, $changed record(s) updated, $published published", 'ArchivesCommunicabilite::refresh'); }
		return [$changed, $published];
	}
	# -------------------------------------------------------
	/** Communicable, with a known date and without restriction: the only records the automatic publication may touch */
	public function publishable($t_object) : bool {
		$computed = $this->compute($t_object);
		return ($computed['state'] === $this->settings['open']) && !$computed['restricted'];
	}
	# -------------------------------------------------------
}
