<?php
/**
 * Finding aid of a record, at any level of the tree: the Word template "Instrument de recherche" of this
 * plugin, produced by the documentTemplates plugin in Word or in PDF. The template is stored the first time it
 * is needed; an establishment then changes it as any other template, and its version is never overwritten.
 */
class ArchivesFindingAid {
	# -------------------------------------------------------
	/** Path of the documentTemplates plugin when it is installed and enabled; null otherwise */
	private static function documentTemplates() : ?string {
		$path = __CA_APP_DIR__.'/plugins/documentTemplates';
		if (!file_exists($path.'/documentTemplatesPlugin.php')) { return null; }
		require_once($path.'/documentTemplatesPlugin.php');
		if (!class_exists('DocumentTemplatesStore', false) || !class_exists('DocumentTemplatesConfig', false)) { return null; }
		$config = new DocumentTemplatesConfig($path);
		return ($config->enabled() && DocumentTemplatesStore::installed()) ? $path : null;
	}
	# -------------------------------------------------------
	/** Id of the finding aid template, stored from the file of this plugin when the instance has none; null when it cannot be offered */
	public static function templateId(?string $plugin_path=null) : ?int {
		static $id = false;
		if ($id !== false) { return $id; }
		$id = null;
		$name = trim((string)archivesPlugin::setting('finding_aid_template', $plugin_path));
		if (($name === '') || !self::documentTemplates()) { return null; }
		$table_num = (int)Datamodel::getTableNum('ca_objects');
		foreach(DocumentTemplatesStore::templates($table_num) as $template_id => $template) {
			if ((string)$template['name'] === $name) { return $id = ((int)($template['version_id'] ?? 0) ? (int)$template_id : null); }
		}
		$file = rtrim($plugin_path ?: dirname(__DIR__), '/').'/modeles/instrument_de_recherche.docx';
		if (!is_readable($file)) { return null; }
		$types = archivesPlugin::setting('finding_aid_types', $plugin_path);
		$new_id = DocumentTemplatesStore::saveTemplate(null, ['name' => $name, 'table_num' => $table_num, 'type_codes' => is_array($types) ? array_values(array_map('strval', $types)) : [], 'formats' => ['pdf', 'docx'], 'background' => 0], null);
		if (!$new_id) { return null; }
		DocumentTemplatesStore::addVersion($new_id, basename($file), (string)file_get_contents($file), null, 'archives');
		return $id = (int)$new_id;
	}
	# -------------------------------------------------------
	/** May the user ask for the finding aid? */
	public static function allowed($o_request, ?string $plugin_path=null) : bool {
		return $o_request && $o_request->isLoggedIn() && $o_request->user->canDoAction('can_use_document_templates') && (bool)self::templateId($plugin_path);
	}
	# -------------------------------------------------------
	/** Address producing the finding aid of a record: $format is docx or pdf */
	public static function url($o_request, int $object_id, string $format, ?string $plugin_path=null) : ?string {
		if (!($template_id = self::templateId($plugin_path))) { return null; }
		return caNavUrl($o_request, 'documentTemplates', 'Templates', 'Generate', ['template_id' => $template_id, 'id' => $object_id, 'format' => ($format === 'pdf') ? 'pdf' : 'docx']);
	}
	# -------------------------------------------------------
}
