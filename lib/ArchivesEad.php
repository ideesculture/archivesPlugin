<?php
/**
 * EAD export of a record and of what hangs from it, by the native data exporter of CollectiveAccess.
 * This class writes the mapping of each format (EAD 2002, EAD3 1.1) from the settings of the plugin,
 * loads it as an exporter, and asks the exporter for the XML of a record.
 */
class ArchivesEad {
	# -------------------------------------------------------
	const FORMATS = ['ead2002' => ['code' => 'idc_archives_ead2002', 'name' => 'Archives : EAD 2002', 'namespace' => 'urn:isbn:1-931666-22-9'],
		'ead3' => ['code' => 'idc_archives_ead3', 'name' => 'Archives : EAD3 1.1', 'namespace' => 'http://ead3.archivists.org/schema/']];
	/** Descriptive elements written as <element><p>text</p></element>, in the order of ISAD(G) */
	const BLOCKS = ['bioghist', 'custodhist', 'acqinfo', 'scopecontent', 'appraisal', 'accruals', 'arrangement', 'accessrestrict', 'userestrict', 'phystech', 'otherfindaid', 'originalsloc', 'altformavail', 'relatedmaterial', 'bibliography', 'odd', 'processinfo'];
	/** @var array */
	protected $settings;
	/** @var array rows of the mapping being written */
	private $rows = [];
	# -------------------------------------------------------
	public function __construct(?string $plugin_path=null) {
		$get = fn($key) => archivesPlugin::setting($key, $plugin_path);
		$fields = is_array($get('ead_fields')) ? array_filter(array_map('strval', $get('ead_fields')), 'strlen') : [];
		// a field missing from the data model is left out of the mapping
		foreach($fields as $ead => $code) { if (!ca_metadata_elements::getElementID(explode('.', $code)[0])) { unset($fields[$ead]); } }
		$this->settings = [
			'enabled' => (bool)$get('ead_enabled'),
			'country' => trim((string)$get('ead_country_code')), 'agency' => trim((string)$get('ead_agency_code')), 'repository' => trim((string)$get('ead_repository_name')),
			'language_code' => trim((string)$get('ead_language_code')) ?: 'fre', 'language_name' => trim((string)$get('ead_language_name')) ?: 'français',
			'creators' => array_values(array_filter(array_map('strval', is_array($get('ead_creator_relationship_types')) ? $get('ead_creator_relationship_types') : []), 'strlen')),
			'depth' => max(1, min(12, (int)$get('ead_depth') ?: 12)),
			'fields' => $fields
		];
	}
	# -------------------------------------------------------
	public function enabled() : bool { return $this->settings['enabled']; }
	# -------------------------------------------------------
	private function row(string $id, string $parent, string $element, string $source='', array $options=[], string $mode='Mapping') : void {
		$this->rows[] = [$mode, $id, $parent, $element, $source, sizeof($options) ? json_encode($options, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : ''];
	}
	private function constant(string $id, string $parent, string $element, string $value) : void {
		if ($value !== '') { $this->row($id, $parent, $element, $value, [], 'Constant'); }
	}
	private function field(string $ead) : ?string { return isset($this->settings['fields'][$ead]) ? 'ca_objects.'.$this->settings['fields'][$ead] : null; }
	# -------------------------------------------------------
	/** <did> and the descriptive elements of one level, under the mapping row $parent; $top for the record exported itself */
	private function describe(string $format, string $parent, string $p, bool $top) : void {
		$ead3 = ($format === 'ead3');
		$this->row("$p.did", $parent, 'did');
		$this->row("$p.unitid", "$p.did", 'unitid', 'ca_objects.idno', ['skipIfEmpty' => 1]);
		$this->row("$p.unittitle", "$p.did", 'unittitle', 'ca_objects.preferred_labels.name', ['stripTags' => 1]);
		if ($date = $this->field('unitdate')) {
			$this->row("$p.unitdate", "$p.did", 'unitdate', $date, ['omitIfEmpty' => $date, 'repeat_element_for_multiple_values' => 1]);
			$this->row("$p.unitdate.n", "$p.unitdate", '@normal', $date, ['dateFormat' => 'iso8601', 'timeOmit' => 1]);
		}
		if ($extent = $this->field('extent')) {
			$this->row("$p.physdesc", "$p.did", 'physdesc', $ead3 ? $extent : '', ['omitIfEmpty' => $extent] + ($ead3 ? ['stripTags' => 1] : []));
			if (!$ead3) { $this->row("$p.extent", "$p.physdesc", 'extent', $extent, ['stripTags' => 1]); }
		}
		// creators: one <origination> per related entity
		$context = ['context' => 'ca_entities'] + (sizeof($this->settings['creators']) ? ['restrictToRelationshipTypes' => $this->settings['creators']] : []);
		$this->row("$p.origination", "$p.did", 'origination', '', $context);
		$this->row("$p.origination.name", "$p.origination", 'name', $ead3 ? '' : 'ca_entities.preferred_labels.displayname');
		if ($ead3) { $this->row("$p.origination.part", "$p.origination.name", 'part', 'ca_entities.preferred_labels.displayname'); }
		if ($language = $this->field('langmaterial')) {
			$this->row("$p.langmaterial", "$p.did", $ead3 ? 'didnote' : 'langmaterial', $language, ['omitIfEmpty' => $language, 'stripTags' => 1]);
		}
		if ($top && ($this->settings['repository'] !== '')) {
			$this->row("$p.repository", "$p.did", 'repository');
			if ($ead3) {
				$this->row("$p.repository.name", "$p.repository", 'corpname');
				$this->constant("$p.repository.part", "$p.repository.name", 'part', $this->settings['repository']);
			} else {
				$this->constant("$p.repository.name", "$p.repository", 'corpname', $this->settings['repository']);
			}
		}
		foreach(self::BLOCKS as $block) {
			if (!($source = $this->field($block))) { continue; }
			$this->row("$p.$block", $parent, $block, '', ['omitIfEmpty' => $source]);
			$this->row("$p.$block.p", "$p.$block", 'p', $source, ['stripTags' => 1, 'repeat_element_for_multiple_values' => 1]);
		}
		// date at which the record may be communicated, as a second access restriction of its own type
		if ($communicable = $this->field('communicable_date')) {
			$this->row("$p.comm", $parent, 'accessrestrict', '', ['omitIfEmpty' => $communicable]);
			$this->constant("$p.comm.type", "$p.comm", $ead3 ? '@localtype' : '@type', 'communicabilite');
			$this->row("$p.comm.p", "$p.comm", 'p', $communicable, ['dateFormat' => 'iso8601', 'timeOmit' => 1]);
		}
	}
	# -------------------------------------------------------
	/**
	 * Rows of a mapping: [mode, id, parent, element, source, options]. Two mappings by format: "top" writes
	 * the header and the description of the record exported, "component" the description of one record under
	 * it. The plugin walks the tree itself and asks the exporter for one record at a time: memory stays flat
	 * whatever the size of the tree.
	 */
	public function mapping(string $format, string $part='top') : array {
		$info = self::FORMATS[$format]; $ead3 = ($format === 'ead3'); $this->rows = [];
		if ($part === 'component') {
			$this->row('c', '', 'c');
			$this->row('c.level', 'c', '@level', 'ca_objects.type_id', ['convertCodesToIdno' => 1]);
			$this->describe($format, 'c', 'c', false);
			return $this->rows;
		}
		$this->row('ead', '', 'ead');
		$this->constant('ead.ns', 'ead', '@xmlns', $info['namespace']);
		if ($ead3) {
			$this->row('control', 'ead', 'control');
			foreach(['countryencoding' => 'iso3166-1', 'dateencoding' => 'iso8601', 'langencoding' => 'iso639-2b', 'repositoryencoding' => 'iso15511'] as $name => $value) { $this->constant("control.$name", 'control', '@'.$name, $value); }
			$this->row('recordid', 'control', 'recordid', 'ca_objects.idno');
			$this->row('filedesc', 'control', 'filedesc'); $this->row('titlestmt', 'filedesc', 'titlestmt');
			$this->row('titleproper', 'titlestmt', 'titleproper', 'ca_objects.preferred_labels.name', ['stripTags' => 1]);
			$this->row('maintenancestatus', 'control', 'maintenancestatus'); $this->constant('maintenancestatus.v', 'maintenancestatus', '@value', 'derived');
			$this->row('maintenanceagency', 'control', 'maintenanceagency'); $this->constant('maintenanceagency.c', 'maintenanceagency', '@countrycode', $this->settings['country']);
			$this->constant('agencycode', 'maintenanceagency', 'agencycode', $this->settings['agency']);
			$this->constant('agencyname', 'maintenanceagency', 'agencyname', ($this->settings['repository'] !== '') ? $this->settings['repository'] : $this->settings['agency']);
			$this->row('languagedeclaration', 'control', 'languagedeclaration');
			$this->constant('language', 'languagedeclaration', 'language', $this->settings['language_name']); $this->constant('language.c', 'language', '@langcode', $this->settings['language_code']);
			$this->constant('script', 'languagedeclaration', 'script', 'Latin'); $this->constant('script.c', 'script', '@scriptcode', 'Latn');
			$this->row('maintenancehistory', 'control', 'maintenancehistory'); $this->row('maintenanceevent', 'maintenancehistory', 'maintenanceevent');
			$this->row('eventtype', 'maintenanceevent', 'eventtype'); $this->constant('eventtype.v', 'eventtype', '@value', 'derived');
			$this->row('eventdatetime', 'maintenanceevent', 'eventdatetime', 'ca_objects.lastModified', ['dateFormat' => 'iso8601']);
			$this->row('agenttype', 'maintenanceevent', 'agenttype'); $this->constant('agenttype.v', 'agenttype', '@value', 'machine');
			$this->constant('agent', 'maintenanceevent', 'agent', 'CollectiveAccess');
		} else {
			$this->row('eadheader', 'ead', 'eadheader');
			foreach(['countryencoding' => 'iso3166-1', 'dateencoding' => 'iso8601', 'langencoding' => 'iso639-2b', 'repositoryencoding' => 'iso15511'] as $name => $value) { $this->constant("eadheader.$name", 'eadheader', '@'.$name, $value); }
			$this->row('eadid', 'eadheader', 'eadid', 'ca_objects.idno');
			$this->constant('eadid.c', 'eadid', '@countrycode', $this->settings['country']); $this->constant('eadid.a', 'eadid', '@mainagencycode', $this->settings['agency']);
			$this->row('filedesc', 'eadheader', 'filedesc'); $this->row('titlestmt', 'filedesc', 'titlestmt');
			$this->row('titleproper', 'titlestmt', 'titleproper', 'ca_objects.preferred_labels.name', ['stripTags' => 1]);
			$this->row('profiledesc', 'eadheader', 'profiledesc');
			$this->constant('creation', 'profiledesc', 'creation', 'CollectiveAccess');
			$this->row('langusage', 'profiledesc', 'langusage');
			$this->constant('language', 'langusage', 'language', $this->settings['language_name']); $this->constant('language.c', 'language', '@langcode', $this->settings['language_code']);
		}
		$this->row('archdesc', 'ead', 'archdesc');
		$this->row('archdesc.level', 'archdesc', '@level', 'ca_objects.type_id', ['convertCodesToIdno' => 1]);
		$this->describe($format, 'archdesc', 'a', true);
		return $this->rows;
	}
	# -------------------------------------------------------
	/** Makes sure the exporter of a part of a format is loaded and up to date; returns its code, or null with $error filled */
	public function exporter(string $format, string $part='top', ?string &$error=null) : ?string {
		if (!isset(self::FORMATS[$format])) { $error = 'unknown format'; return null; }
		$info = self::FORMATS[$format];
		$code = $info['code'].(($part === 'component') ? '_c' : ''); $name = $info['name'].(($part === 'component') ? ' (composant)' : '');
		$mapping = $this->mapping($format, $part);
		// the mapping is loaded again when what it is made of changes
		$signature = md5(json_encode([$mapping, $code, $name]));
		$key = 'archives_ead_signature_'.$format.'_'.$part;
		$o_vars = new ApplicationVars();
		if (($o_vars->getVar($key) === $signature) && ca_data_exporters::loadExporterByCode($code)) { return $code; }
		$rows = [['Rule type', 'ID', 'Parent ID', 'Element', 'Source', 'Options', 'Notes']];
		foreach($mapping as $row) { $rows[] = $row; }
		foreach(['code' => $code, 'name' => $name, 'table' => 'ca_objects', 'exporter_format' => 'XML'] as $setting => $value) { $rows[] = ['Setting', $setting, $value]; }
		$file = caGetTempDirPath().'/archives_'.$format.'_'.bin2hex(random_bytes(6)).'.xlsx';
		$spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
		$sheet = $spreadsheet->getActiveSheet();
		foreach($rows as $r => $row) { foreach($row as $c => $value) { $sheet->setCellValueExplicit([$c + 1, $r + 1], (string)$value, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING); } }
		(new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet))->save($file);
		$errors = [];
		$t_exporter = ca_data_exporters::loadExporterFromFile($file, $errors, ['locale_id' => (int)ca_locales::getDefaultCataloguingLocaleID()]);
		@unlink($file);
		if (!$t_exporter) { $error = join('; ', is_array($errors) ? $errors : [(string)$errors]); return null; }
		$o_vars->setVar($key, $signature); $o_vars->save();
		return $code;
	}
	# -------------------------------------------------------
	/** Children of a record, in the order of the tree: rank, identifier */
	private function children(Db $o_db, int $parent_id) : array {
		$qr = $o_db->query("SELECT object_id FROM ca_objects WHERE parent_id = ? AND deleted = 0 ORDER BY `rank`, idno_sort, object_id", [$parent_id]);
		$ids = []; while($qr->nextRow()) { $ids[] = (int)$qr->get('object_id'); }
		return $ids;
	}
	# -------------------------------------------------------
	/** Number of levels under a record (0 when nothing hangs from it) */
	public function depthUnder(int $object_id) : int {
		$o_db = new Db(); $depth = 0; $level = [$object_id];
		while(sizeof($level) && ($depth < 100)) {
			$qr = $o_db->query("SELECT object_id FROM ca_objects WHERE parent_id IN (?) AND deleted = 0", [$level]);
			$level = []; while($qr->nextRow()) { $level[] = (int)$qr->get('object_id'); }
			if (sizeof($level)) { $depth++; }
		}
		return $depth;
	}
	# -------------------------------------------------------
	/** XML of one record from an exporter, without its XML declaration */
	private function fragment(string $code, int $object_id) : string {
		$xml = ca_data_exporters::exportRecord($code, $object_id, ['singleRecord' => true]);
		return is_string($xml) ? trim((string)preg_replace('!^\s*<\?xml[^>]*\?>\s*!', '', $xml)) : '';
	}
	# -------------------------------------------------------
	/**
	 * Writes the EAD document of a record and of everything that hangs from it, piece by piece, through $write.
	 * Components are numbered (c01... c12) when the tree fits in twelve levels (or in ead_depth), unnumbered
	 * (c) otherwise, as both formats allow. $can_read, when given, says whether a record may be shown: a record
	 * refused is left out with what hangs from it. Returns the number of components written, or null with $error.
	 */
	public function stream(string $format, int $object_id, callable $write, ?callable $can_read=null, ?string &$error=null) : ?int {
		if (($format === 'ead3') && ($this->settings['agency'] === '') && ($this->settings['repository'] === '')) { $error = 'agency_missing'; return null; }
		if (!($top = $this->exporter($format, 'top', $error)) || !($component = $this->exporter($format, 'component', $error))) { return null; }
		$head = $this->fragment($top, $object_id);
		if (($head === '') || (($cut = strrpos($head, '</archdesc>')) === false)) { $error = 'empty export'; return null; }
		$o_db = new Db(); $count = 0;
		$numbered = ($this->depthUnder($object_id) <= $this->settings['depth']);
		$walk = function(int $parent_id, int $level) use (&$walk, &$count, $o_db, $component, $write, $can_read, $numbered) {
			foreach($this->children($o_db, $parent_id) as $id) {
				if ($can_read && !$can_read($id)) { continue; }
				$xml = $this->fragment($component, $id);
				if (($xml === '') || (($end = strrpos($xml, '</c>')) === false)) { continue; }
				$tag = $numbered ? sprintf('c%02d', $level) : 'c';
				$write('<'.$tag.substr($xml, 2, $end - 2));
				$count++;
				$walk($id, $level + 1);
				$write('</'.$tag.">\n");
			}
		};
		$write('<?xml version="1.0" encoding="UTF-8"?>'."\n".substr($head, 0, $cut));
		if (sizeof($this->children($o_db, $object_id))) {
			$write('<dsc'.(($format === 'ead3') ? ' dsctype="combined"' : '').">\n");
			$walk($object_id, 1);
			$write("</dsc>\n");
		}
		$write(substr($head, $cut)."\n");
		return $count;
	}
	# -------------------------------------------------------
	/** XML of a record and of what hangs from it, as one string (small trees, tests); null with $error filled when the export fails */
	public function export(string $format, int $object_id, ?string &$error=null) : ?string {
		$xml = '';
		if ($this->stream($format, $object_id, function(string $piece) use (&$xml) { $xml .= $piece; }, null, $error) === null) { return null; }
		return $xml;
	}
	# -------------------------------------------------------
}
