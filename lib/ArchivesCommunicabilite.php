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
	/** SQL join giving, as {alias}.item_id or {alias}.value_decimal1, the value a record carries in a field */
	public static function valueJoin(string $alias, string $element_code, bool $inner=false) : string {
		$element_id = (int)ca_metadata_elements::getElementID($element_code);
		$table_num = (int)Datamodel::getTableNum('ca_objects');
		return ($inner ? 'INNER' : 'LEFT')." JOIN (SELECT a.row_id, MAX(v.item_id) AS item_id, MAX(v.value_decimal1) AS value_decimal1 FROM ca_attributes a INNER JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id
			WHERE a.table_num = {$table_num} AND a.element_id = {$element_id} AND v.element_id = {$element_id} AND (v.item_id IS NOT NULL OR v.value_decimal1 IS NOT NULL) GROUP BY a.row_id) {$alias} ON {$alias}.row_id = o.object_id";
	}
	# -------------------------------------------------------
	/** item_id of a value of the list of a list element; 0 when unknown */
	public static function itemId(string $element_code, string $idno) : int {
		$t_element = ca_metadata_elements::getInstance($element_code);
		if (!$t_element || ($idno === '')) { return 0; }
		$t_list = new ca_lists();
		return (int)$t_list->getItemIDFromList((int)$t_element->get('list_id'), $idno);
	}
	# -------------------------------------------------------
	/** Today as a historic timestamp, end of the day: what a stored date is compared to */
	public static function todayValue() : string { return date('Y').'.'.date('md').'235959'; }
	# -------------------------------------------------------
	private function typeIds() : array {
		$t_list = new ca_lists(); $type_ids = [];
		foreach($this->settings['types'] as $code) { if ($id = (int)$t_list->getItemIDFromList('object_types', $code)) { $type_ids[] = $id; } }
		return $type_ids;
	}
	# -------------------------------------------------------
	/**
	 * Ids of the records whose stored state may be out of date without anybody having saved them: those that
	 * carry a delay or a corrected date and no state yet, and those not communicable whose date is reached.
	 */
	public function staleIds() : array {
		if (!$this->settings['enabled'] || !sizeof($type_ids = $this->typeIds())) { return []; }
		$o_db = new Db(); $ids = [];
		$corrected = ($this->settings['corrected'] !== '') ? self::valueJoin('c', $this->settings['corrected']) : '';
		$qr = $o_db->query("SELECT o.object_id FROM ca_objects o ".self::valueJoin('d', $this->settings['delay'])." {$corrected} ".self::valueJoin('s', $this->settings['state'])."
			WHERE o.deleted = 0 AND o.type_id IN (?) AND s.item_id IS NULL AND (d.item_id IS NOT NULL".($corrected ? ' OR c.value_decimal1 IS NOT NULL' : '').")", [$type_ids]);
		while($qr->nextRow()) { $ids[(int)$qr->get('object_id')] = true; }
		if ($closed = self::itemId($this->settings['state'], $this->settings['closed'])) {
			$qr = $o_db->query("SELECT o.object_id FROM ca_objects o ".self::valueJoin('s', $this->settings['state'], true)." ".self::valueJoin('x', $this->settings['computed'], true)."
				WHERE o.deleted = 0 AND o.type_id IN (?) AND s.item_id = ? AND x.value_decimal1 <= ?", [$type_ids, $closed, self::todayValue()]);
			while($qr->nextRow()) { $ids[(int)$qr->get('object_id')] = true; }
		}
		return array_keys($ids);
	}
	# -------------------------------------------------------
	/**
	 * Records by stored state, for the lists: ['total' => n, 'ids' => first ids]. $group is to_publish
	 * (communicable and not published), undetermined or closed (soonest date first).
	 * $filter narrows the list: 'q' (start of a reference, or words of a title), 'level' (type code), 'offset'.
	 */
	public function listed(string $group, int $limit, array $filter=[]) : array {
		$out = ['total' => 0, 'ids' => []];
		if (!$this->settings['enabled'] || !sizeof($type_ids = $this->typeIds())) { return $out; }
		$state = ['to_publish' => $this->settings['open'], 'undetermined' => $this->settings['undetermined'], 'closed' => $this->settings['closed']][$group] ?? '';
		if (!($item_id = self::itemId($this->settings['state'], $state))) { return $out; }
		$where = "o.deleted = 0 AND o.type_id IN (?) AND s.item_id = ?"; $params = [$type_ids, $item_id];
		if ($group === 'to_publish') { $where .= " AND o.access <> ?"; $params[] = (int)$this->settings['public_access']; }
		$joins = self::valueJoin('s', $this->settings['state'], true)." ".self::valueJoin('x', $this->settings['computed']);
		if (($q = trim((string)($filter['q'] ?? ''))) !== '') {
			$like = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q);
			$where .= " AND (o.idno LIKE ? OR EXISTS (SELECT 1 FROM ca_object_labels l WHERE l.object_id = o.object_id AND l.is_preferred = 1 AND l.name LIKE ?))";
			$params[] = $like.'%'; $params[] = '%'.$like.'%';
		}
		if ((($level = (string)($filter['level'] ?? '')) !== '') && in_array($level, $this->settings['types'], true)) {
			$where .= " AND o.type_id = ?"; $params[] = (int)(new ca_lists())->getItemIDFromList('object_types', $level);
		}
		// column filters of the screen: each one keeps the records whose column contains the text typed
		$like = fn(string $text) => '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $text).'%';
		$labels = ['level' => $this->levelLabels(), 'delay' => $this->delayLabels()];
		if (in_array((string)($filter['sort'] ?? ''), ['delay'], true) || (trim((string)($filter['delay_text'] ?? '')) !== '')) { $joins .= " ".self::valueJoin('d', $this->settings['delay']); }
		if (($text = trim((string)($filter['idno'] ?? ''))) !== '') { $where .= " AND o.idno LIKE ?"; $params[] = $like($text); }
		if (($text = trim((string)($filter['title'] ?? ''))) !== '') {
			$where .= " AND EXISTS (SELECT 1 FROM ca_object_labels l WHERE l.object_id = o.object_id AND l.is_preferred = 1 AND l.name LIKE ?)"; $params[] = $like($text);
		}
		foreach(['level' => 'o.type_id', 'delay' => 'd.item_id'] as $column => $field) {
			if (($text = trim((string)($filter[$column.'_text'] ?? ''))) === '') { continue; }
			$ids = array_keys(array_filter($labels[$column], fn($label) => mb_stripos($label, $text) !== false));
			$where .= " AND {$field} IN (?)"; $params[] = sizeof($ids) ? $ids : [0];
		}
		if (($text = trim((string)($filter['day_text'] ?? ''))) !== '') {
			// the date is stored as yyyy.mmdd and shown as dd/mm/yyyy
			$day = "ROUND(x.value_decimal1 * 10000)";
			$where .= " AND CONCAT(LPAD(MOD({$day}, 100), 2, '0'), '/', LPAD(MOD(FLOOR({$day} / 100), 100), 2, '0'), '/', FLOOR({$day} / 10000)) LIKE ?"; $params[] = $like($text);
		}
		// order: the one asked for by the screen, else by date for the records not communicable yet, then by reference
		$dir = (strtolower((string)($filter['dir'] ?? '')) === 'desc') ? 'DESC' : 'ASC';
		$by_label = function(string $field, array $map) use ($dir) : string {
			asort($map, SORT_NATURAL | SORT_FLAG_CASE); $ids = array_map('intval', array_keys($map));
			return sizeof($ids) ? "FIELD({$field}, ".join(', ', $ids).") {$dir}, " : '';
		};
		$order = match((string)($filter['sort'] ?? '')) {
			'idno' => "o.idno_sort {$dir}, ",
			'title' => "(SELECT MIN(l.name_sort) FROM ca_object_labels l WHERE l.object_id = o.object_id AND l.is_preferred = 1) {$dir}, ",
			'level' => $by_label('o.type_id', $labels['level']),
			'delay' => $by_label('d.item_id', $labels['delay']),
			'day' => "x.value_decimal1 {$dir}, ",
			default => (($group === 'closed') ? 'x.value_decimal1, ' : '')
		};
		$offset = max(0, (int)($filter['offset'] ?? 0));
		$o_db = new Db();
		$qr = $o_db->query("SELECT COUNT(*) AS n FROM ca_objects o {$joins} WHERE {$where}", $params);
		if ($qr->nextRow()) { $out['total'] = (int)$qr->get('n'); }
		$qr = $o_db->query("SELECT o.object_id FROM ca_objects o {$joins} WHERE {$where} ORDER BY {$order}o.idno_sort, o.object_id LIMIT ".max(1, $limit)." OFFSET ".$offset, $params);
		while($qr->nextRow()) { $out['ids'][] = (int)$qr->get('object_id'); }
		return $out;
	}
	# -------------------------------------------------------
	/** type_id => name shown, for the levels concerned */
	public function levelLabels() : array {
		$out = [];
		foreach($this->typeIds() as $id) { $out[$id] = (string)caGetListItemByIDForDisplay($id); }
		return $out;
	}
	# -------------------------------------------------------
	/** item_id => name shown, for the delays of the list of the delay field */
	public function delayLabels() : array {
		$t_element = ca_metadata_elements::getInstance($this->settings['delay']);
		if (!$t_element || !($list_id = (int)$t_element->get('list_id'))) { return []; }
		$out = [];
		foreach(array_keys((array)(new ca_lists())->getItemsForList($list_id, ['returnHierarchyLevels' => false])) as $id) { $out[(int)$id] = (string)caGetListItemByIDForDisplay((int)$id); }
		return $out;
	}
	# -------------------------------------------------------
	/**
	 * Brings the stored states up to date (a date reached since the last run changes a state) and, when the
	 * instance asks for it, publishes the records that became communicable. Returns [changed, published].
	 */
	public function refresh(bool $everything=false) : array {
		$changed = 0; $published = 0;
		// the periodic task only looks at the records that may have changed by themselves; $everything is for maintenance
		$ids = $everything ? $this->candidateIds() : $this->staleIds();
		if (!$everything && $this->settings['auto_publish']) { $ids = array_values(array_unique(array_merge($ids, $this->listed('to_publish', 5000)['ids']))); }
		foreach($ids as $id) {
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
