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
			'depth' => max(1, min(12, (int)$get('ead_depth') ?: 8)),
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
	/** Rows of the mapping of a format: [mode, id, parent, element, source, options] */
	public function mapping(string $format) : array {
		$info = self::FORMATS[$format]; $ead3 = ($format === 'ead3'); $this->rows = [];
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
		// what hangs from the record: <dsc>, then one component per child, level after level
		$this->row('dsc', 'archdesc', 'dsc', '', ['omitIfNoChildren' => 1]);
		if ($ead3) { $this->constant('dsc.type', 'dsc', '@dsctype', 'combined'); }
		$parent = 'dsc';
		for($level = 1; $level <= $this->settings['depth']; $level++) {
			$p = sprintf('c%02d', $level);
			$this->row($p, $parent, $p, '', ['context' => 'children']);
			$this->row("$p.level", $p, '@level', 'ca_objects.type_id', ['convertCodesToIdno' => 1]);
			$this->describe($format, $p, $p, false);
			$parent = $p;
		}
		return $this->rows;
	}
	# -------------------------------------------------------
	/** Signature of what the mapping of a format is made of: it is loaded again when this changes */
	private function signature(string $format) : string {
		return md5(json_encode([$this->mapping($format), self::FORMATS[$format]]));
	}
	# -------------------------------------------------------
	/** Makes sure the exporter of a format is loaded and up to date; returns its code, or null with $error filled */
	public function exporter(string $format, ?string &$error=null) : ?string {
		if (!isset(self::FORMATS[$format])) { $error = 'unknown format'; return null; }
		$info = self::FORMATS[$format]; $signature = $this->signature($format);
		$key = 'archives_ead_signature_'.$format;
		$o_vars = new ApplicationVars();
		if (($o_vars->getVar($key) === $signature) && ca_data_exporters::loadExporterByCode($info['code'])) { return $info['code']; }
		$rows = [['Rule type', 'ID', 'Parent ID', 'Element', 'Source', 'Options', 'Notes']];
		foreach($this->mapping($format) as $row) { $rows[] = $row; }
		foreach(['code' => $info['code'], 'name' => $info['name'], 'table' => 'ca_objects', 'exporter_format' => 'XML'] as $name => $value) { $rows[] = ['Setting', $name, $value]; }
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
		return $info['code'];
	}
	# -------------------------------------------------------
	/** XML of a record and of what hangs from it; null with $error filled when the export fails */
	public function export(string $format, int $object_id, ?string &$error=null) : ?string {
		// EAD3 requires the agency that maintains the description
		if (($format === 'ead3') && ($this->settings['agency'] === '') && ($this->settings['repository'] === '')) { $error = 'agency_missing'; return null; }
		if (!($code = $this->exporter($format, $error))) { return null; }
		$xml = ca_data_exporters::exportRecord($code, $object_id, ['singleRecord' => true]);
		if (!is_string($xml) || ($xml === '')) { $error = 'empty export'; return null; }
		// the exporter writes one indented document; elements left without content by a missing value are dropped
		$dom = new DOMDocument('1.0', 'UTF-8'); $dom->preserveWhiteSpace = false; $dom->formatOutput = true;
		if (!@$dom->loadXML($xml)) { $error = 'the exporter did not return XML'; return null; }
		return $dom->saveXML();
	}
	# -------------------------------------------------------
}
