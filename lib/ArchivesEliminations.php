<?php
/**
 * Retention periods and disposal: due date and final fate of a record from the retention rule it is
 * related to, list of the records past their due date, disposal slip, records marked as disposed of.
 */
require_once(__DIR__.'/ArchivesCommunicabilite.php');

class ArchivesEliminations {
	# -------------------------------------------------------
	/** @var array */
	protected $settings;
	/** @var ArchivesCommunicabilite used for the end date of a record */
	protected $dates;
	# -------------------------------------------------------
	public function __construct(?string $plugin_path=null) {
		$get = fn($key) => archivesPlugin::setting($key, $plugin_path);
		$text = fn($key) => trim((string)$get($key));
		$list = fn($key) => array_values(array_map('strval', is_array($get($key)) ? $get($key) : []));
		$this->settings = [
			'enabled' => (bool)$get('elim_enabled'), 'types' => $list('elim_types'),
			'rule_type' => $text('elim_rule_type'), 'rule_relation' => $text('elim_rule_relationship_type'), 'rule_years' => $text('elim_rule_years_element'), 'rule_fate' => $text('elim_rule_fate_element'),
			'fates_listed' => $list('elim_fates_listed'),
			'due' => $text('elim_due_date_element'), 'fate' => $text('elim_fate_element'), 'state' => $text('elim_state_element'),
			'proposed' => $text('elim_state_proposed'), 'done' => $text('elim_state_done'),
			'slip_type' => $text('elim_slip_type'), 'slip_relation' => $text('elim_slip_relationship_type'),
			'slip_date' => $text('elim_slip_date_element'), 'slip_signature' => $text('elim_slip_signature_element'), 'slip_disposal_date' => $text('elim_slip_disposal_date_element')
		];
		// the module is off when one of its elements is missing from the data model
		foreach(['rule_years', 'rule_fate', 'due', 'fate', 'state'] as $key) {
			if (($this->settings[$key] === '') || !ca_metadata_elements::getElementID($this->settings[$key])) { $this->settings['enabled'] = false; }
		}
		$this->dates = new ArchivesCommunicabilite($plugin_path);
	}
	# -------------------------------------------------------
	public function enabled() : bool { return $this->settings['enabled']; }
	public function setting(string $key) { return $this->settings[$key] ?? null; }
	# -------------------------------------------------------
	public function concerns($t_object) : bool {
		return $this->settings['enabled'] && ($t_object instanceof ca_objects) && $t_object->getPrimaryKey() && in_array((string)$t_object->getTypeCode(), $this->settings['types'], true);
	}
	# -------------------------------------------------------
	/** Retention rule of a record: ['id', 'name', 'years' (int or null), 'fate' (idno)]; null when it has none */
	public function rule($t_object) : ?array {
		$related = $t_object->getRelatedItems('ca_occurrences', ['restrictToTypes' => [$this->settings['rule_type']], 'restrictToRelationshipTypes' => [$this->settings['rule_relation']], 'returnAs' => 'ids']);
		if (!is_array($related) || !sizeof($related)) { return null; }
		$t_rule = new ca_occurrences((int)reset($related));
		if (!$t_rule->getPrimaryKey()) { return null; }
		$years = trim((string)$t_rule->get('ca_occurrences.'.$this->settings['rule_years']));
		return ['id' => (int)$t_rule->getPrimaryKey(), 'name' => (string)$t_rule->get('ca_occurrences.preferred_labels.name'),
			'years' => is_numeric($years) ? (int)$years : null, 'fate' => (string)$t_rule->get('ca_occurrences.'.$this->settings['rule_fate'], ['convertCodesToIdno' => true])];
	}
	# -------------------------------------------------------
	/** What the record should carry: ['day' => due date Ymd or 0, 'fate' => idno or '', 'rule' => array or null] */
	public function compute($t_object) : array {
		$out = ['day' => 0, 'fate' => '', 'rule' => $this->rule($t_object)];
		if (!$out['rule']) { return $out; }
		$out['fate'] = $out['rule']['fate'];
		$end = $this->dates->endDay($t_object);
		if ($end && ($out['rule']['years'] !== null)) {
			$out['day'] = (int)date('Ymd', strtotime(sprintf('%04d-%02d-%02d +%d years +1 day', intdiv($end, 10000), intdiv($end, 100) % 100, $end % 100, $out['rule']['years'])));
		}
		return $out;
	}
	# -------------------------------------------------------
	private function dayOf($t_object, string $element) : int {
		$day = 0;
		$walk = function($value) use (&$walk, &$day) {
			if (!is_array($value)) { return; }
			if (array_key_exists('start', $value)) { if (is_numeric($value['start']) && ((float)$value['start'] > 0)) { $text = number_format((float)$value['start'], 10, '.', ''); [$y, $r] = explode('.', $text); $day = ((int)$y * 10000) + ((int)substr($r, 0, 2) * 100) + (int)substr($r, 2, 2); } return; }
			foreach($value as $child) { $walk($child); }
		};
		$walk($t_object->get('ca_objects.'.$element, ['returnWithStructure' => true, 'rawDate' => true]));
		return $day;
	}
	# -------------------------------------------------------
	/** Writes the due date and the fate on the record when they differ from what it carries. True when the record was changed. */
	public function apply($t_object) : bool {
		if (!$this->concerns($t_object)) { return false; }
		$wanted = $this->compute($t_object);
		$fate = (string)$t_object->get('ca_objects.'.$this->settings['fate'], ['convertCodesToIdno' => true]);
		if (($fate === $wanted['fate']) && ($this->dayOf($t_object, $this->settings['due']) === (int)$wanted['day'])) { return false; }
		$t_object->removeAttributes($this->settings['fate']);
		if ($wanted['fate'] !== '') { $t_object->addAttribute([$this->settings['fate'] => $wanted['fate']], $this->settings['fate']); }
		$t_object->removeAttributes($this->settings['due']);
		if ($wanted['day']) { $t_object->addAttribute([$this->settings['due'] => sprintf('%04d-%02d-%02d', intdiv($wanted['day'], 10000), intdiv($wanted['day'], 100) % 100, $wanted['day'] % 100)], $this->settings['due']); }
		$t_object->update();
		if ($t_object->numErrors()) { caLogEvent('ERR', 'archives: '.join('; ', $t_object->getErrors()), 'ArchivesEliminations::apply'); return false; }
		return true;
	}
	# -------------------------------------------------------
	/** Ids of the records related to a retention rule */
	public function candidateIds() : array {
		if (!$this->settings['enabled']) { return []; }
		$t_list = new ca_lists(); $type_ids = [];
		foreach($this->settings['types'] as $code) { if ($id = (int)$t_list->getItemIDFromList('object_types', $code)) { $type_ids[] = $id; } }
		$t_rel = new ca_relationship_types();
		$relation_id = (int)$t_rel->getRelationshipTypeID('ca_objects_x_occurrences', $this->settings['rule_relation']);
		if (!sizeof($type_ids) || !$relation_id) { return []; }
		$o_db = new Db(); $ids = [];
		$qr = $o_db->query("SELECT DISTINCT o.object_id FROM ca_objects o INNER JOIN ca_objects_x_occurrences x ON x.object_id = o.object_id WHERE o.deleted = 0 AND o.type_id IN (?) AND x.type_id = ? ORDER BY o.idno_sort, o.object_id", [$type_ids, $relation_id]);
		while($qr->nextRow()) { $ids[] = (int)$qr->get('object_id'); }
		return $ids;
	}
	# -------------------------------------------------------
	/** Computes every candidate again (a rule may have changed). Returns the number of records updated. */
	public function refresh() : int {
		$changed = 0;
		foreach($this->candidateIds() as $id) { $t_object = new ca_objects($id); if ($this->apply($t_object)) { $changed++; } }
		return $changed;
	}
	# -------------------------------------------------------
	/**
	 * Puts records on a new disposal slip and marks them as proposed. Only records past their due date, whose
	 * fate is listed, not proposed nor disposed of yet, and that the user may edit, are taken.
	 * Returns [slip id or null, number of records taken, error text].
	 */
	public function createSlip(array $object_ids, $o_request) : array {
		$taken = [];
		foreach(array_unique(array_map('intval', $object_ids)) as $id) {
			$t_object = new ca_objects($id);
			if (!$this->concerns($t_object) || !$t_object->isSaveable($o_request)) { continue; }
			$computed = $this->compute($t_object);
			if (!$computed['day'] || ($computed['day'] > (int)date('Ymd')) || !in_array($computed['fate'], $this->settings['fates_listed'], true)) { continue; }
			if ((string)$t_object->get('ca_objects.'.$this->settings['state'], ['convertCodesToIdno' => true]) !== '') { continue; }
			$taken[] = $id;
		}
		if (!sizeof($taken)) { return [null, 0, '']; }
		$t_list = new ca_lists();
		$t_slip = new ca_occurrences();
		$t_slip->set(['type_id' => (int)$t_list->getItemIDFromList('occurrence_types', $this->settings['slip_type']), 'access' => 0, 'status' => 0]);
		$t_slip->setIdnoWithTemplate(null);
		$t_slip->insert();
		if ($t_slip->numErrors()) { return [null, 0, join('; ', $t_slip->getErrors())]; }
		$t_slip->addLabel(['name' => IdC::_t('Disposal slip of %1', date('d/m/Y'))], ca_locales::getDefaultCataloguingLocaleID(), null, true);
		if ($this->settings['slip_date'] !== '') { $t_slip->addAttribute([$this->settings['slip_date'] => date('Y-m-d')], $this->settings['slip_date']); $t_slip->update(); }
		foreach($taken as $id) {
			$t_slip->addRelationship('ca_objects', $id, $this->settings['slip_relation']);
			$t_object = new ca_objects($id);
			$t_object->removeAttributes($this->settings['state']);
			$t_object->addAttribute([$this->settings['state'] => $this->settings['proposed']], $this->settings['state']);
			$t_object->update();
		}
		return [(int)$t_slip->getPrimaryKey(), sizeof($taken), $t_slip->numErrors() ? join('; ', $t_slip->getErrors()) : ''];
	}
	# -------------------------------------------------------
	/** Ids of the records of a slip */
	public function recordsOfSlip($t_slip) : array {
		$ids = $t_slip->getRelatedItems('ca_objects', ['restrictToRelationshipTypes' => [$this->settings['slip_relation']], 'returnAs' => 'ids']);
		return is_array($ids) ? array_values(array_map('intval', $ids)) : [];
	}
	# -------------------------------------------------------
	public function isSlip($t_item) : bool {
		return $this->settings['enabled'] && ($t_item instanceof ca_occurrences) && $t_item->getPrimaryKey() && ((string)$t_item->getTypeCode() === $this->settings['slip_type']);
	}
	# -------------------------------------------------------
	/** Has the slip been signed? */
	public function signed($t_slip) : bool {
		return ($this->settings['slip_signature'] !== '') && (trim(strip_tags((string)$t_slip->get('ca_occurrences.'.$this->settings['slip_signature']))) !== '');
	}
	# -------------------------------------------------------
	/** Marks the records of a signed slip as disposed of; their records are kept. Returns the number of records marked. */
	public function markDisposed($t_slip, $o_request) : int {
		if (!$this->isSlip($t_slip) || !$this->signed($t_slip) || !$t_slip->isSaveable($o_request)) { return 0; }
		$marked = 0;
		foreach($this->recordsOfSlip($t_slip) as $id) {
			$t_object = new ca_objects($id);
			if (!$t_object->getPrimaryKey() || !$t_object->isSaveable($o_request)) { continue; }
			if ((string)$t_object->get('ca_objects.'.$this->settings['state'], ['convertCodesToIdno' => true]) === $this->settings['done']) { continue; }
			$t_object->removeAttributes($this->settings['state']);
			$t_object->addAttribute([$this->settings['state'] => $this->settings['done']], $this->settings['state']);
			$t_object->update();
			if (!$t_object->numErrors()) { $marked++; }
		}
		if (($this->settings['slip_disposal_date'] !== '') && (trim((string)$t_slip->get('ca_occurrences.'.$this->settings['slip_disposal_date'])) === '')) {
			$t_slip->removeAttributes($this->settings['slip_disposal_date']);
			$t_slip->addAttribute([$this->settings['slip_disposal_date'] => date('Y-m-d')], $this->settings['slip_disposal_date']); $t_slip->update();
		}
		return $marked;
	}
	# -------------------------------------------------------
}
