<?php
/* ----------------------------------------------------------------------
 * simpleListEditor
 * ----------------------------------------------------------------------
 * List & list values editor plugin for Providence - CollectiveAccess
 * Open-source collections management software
 * ----------------------------------------------------------------------
 *
 * Plugin by idéesculture (www.ideesculture.com)
 * This plugin is published under GPL v.3. Please do not remove this header
 * and add your credits thereafter.
 *
 * File modified by :
 * ----------------------------------------------------------------------
 */
 
	class archivesPlugin extends BaseApplicationPlugin {
		# -------------------------------------------------------
		protected $description = 'SimpleListEditor for CollectiveAccess';
		# -------------------------------------------------------
		private $opo_config;
		private $ops_plugin_path;
		# -------------------------------------------------------
		public function __construct($ps_plugin_path) {
			$this->ops_plugin_path = $ps_plugin_path;
			$this->description = _t('Archives plugin');
			parent::__construct();
			$this->opo_config = Configuration::load($ps_plugin_path.'/conf/archives.conf');
			self::loadTranslations($ps_plugin_path);
		}
		# -------------------------------------------------------
		public static function loadTranslations($ps_plugin_path) {
			if (!class_exists('IdC', false)) { require_once($ps_plugin_path.'/lib/IdC.php'); }
			if (!IdC::registered('archives')) { IdC::registerFile('archives', $ps_plugin_path.'/conf/archives_translations.conf'); }
		}
		# -------------------------------------------------------
		/**
		 * A setting of the plugin: conf/local/archives.conf (not versioned) overrides conf/archives.conf
		 * key by key; a block (displayTemplate, printTemplate) or a list is replaced as a whole.
		 */
		public static function setting($ps_key, $ps_plugin_path=null) {
			static $s_config = array();
			$vs_path = rtrim($ps_plugin_path ? $ps_plugin_path : __DIR__, '/');
			if (!isset($s_config[$vs_path])) {
				$s_config[$vs_path] = array(
					'base' => Configuration::load($vs_path.'/conf/archives.conf'),
					'local' => file_exists($vs_path.'/conf/local/archives.conf') ? Configuration::load($vs_path.'/conf/local/archives.conf') : null
				);
			}
			$o_local = $s_config[$vs_path]['local'];
			if ($o_local) {
				// a key is taken from the local file only when it is written there (the key lists of Configuration fail on an empty kind)
				if (in_array($ps_key, $o_local->getScalarKeys() ?: array(), true)) { return $o_local->get($ps_key); }
				if (is_array($va_list = $o_local->getList($ps_key)) && sizeof($va_list)) { return $va_list; }
				if (is_array($va_assoc = $o_local->getAssoc($ps_key)) && sizeof($va_assoc)) { return $va_assoc; }
			}
			return $s_config[$vs_path]['base']->get($ps_key);
		}
		# -------------------------------------------------------
		/**
		 * Override checkStatus() to return true - the statisticsViewerPlugin always initializes ok... (part to complete)
		 */
		public function checkStatus() {
			return array(
				'description' => $this->getDescription(),
				'errors' => array(),
				'warnings' => array(),
				'available' => ((bool)self::setting('enabled', $this->ops_plugin_path))
			);
		}
		# -------------------------------------------------------
		/**
		 * Add plugin user actions
		 */
		static function getRoleActionList() {
			return array(
				'can_use_archives_plugin' => array(
						'label' => _t('Can use archives functions'),
						'description' => _t('User can use all archives plugin functionality.')
					)
			);
		}
        # -------------------------------------------------------
        /**
         * Insert activity menu
         */
        public function hookRenderMenuBar($pa_menu_bar) {
            if ($o_req = $this->getRequest()) {
                // The menu entry is only shown to users allowed to use the plugin
                if (!self::setting('enabled', $this->ops_plugin_path)) { return $pa_menu_bar; }
                if (!$o_req->isLoggedIn() || !$o_req->user->canDoAction('can_use_archives_plugin')) { return $pa_menu_bar; }
                $pa_menu_bar["find"]["navigation"]['archives_menu'] = array(
                    'displayName' => _t('Archives'),
                    "default" => array(
                        'module' => 'archives',
                        'controller' => 'archives',
                        'action' => 'Index'
                    ),
                    'requires' => array('action:can_use_archives_plugin' => 'AND')
                );
                // "Archives" entry of the shared "Outils" menu, with one line per function that is turned on
                require_once($this->ops_plugin_path.'/lib/ArchivesCommunicabilite.php');
                require_once($this->ops_plugin_path.'/lib/ArchivesEliminations.php');
                $va_entries = array();
                $o_comm = new ArchivesCommunicabilite($this->ops_plugin_path);
                if ($o_comm->enabled()) {
                    $va_entries['archives_communicabilite'] = array('displayName' => IdC::_t('Communicability'), 'default' => array('module' => 'archives', 'controller' => 'Communicabilite', 'action' => 'Index'), 'is_enabled' => 1);
                }
                $o_elim = new ArchivesEliminations($this->ops_plugin_path);
                if ($o_elim->enabled()) {
                    $va_entries['archives_eliminations'] = array('displayName' => IdC::_t('Retention periods and disposal'), 'default' => array('module' => 'archives', 'controller' => 'Eliminations', 'action' => 'Index'), 'is_enabled' => 1);
                }
                if (self::setting('ead_enabled', $this->ops_plugin_path)) {
                    $va_entries['archives_ead_exports'] = array('displayName' => IdC::_t('EAD exports'), 'default' => array('module' => 'archives', 'controller' => 'archives', 'action' => 'Exports'), 'is_enabled' => 1);
                }
                if (sizeof($va_entries)) {
                    if (!isset($pa_menu_bar['idc_tools'])) { $pa_menu_bar['idc_tools'] = array('displayName' => IdC::_t('Tools'), 'navigation' => array()); }
                    if (!is_array($pa_menu_bar['idc_tools']['navigation'] ?? null)) { $pa_menu_bar['idc_tools']['navigation'] = array(); }
                    // another plugin may have put its own lines under "Archives" already: they are kept, after ours
                    $va_others = $pa_menu_bar['idc_tools']['navigation']['idc_archives']['submenu']['navigation'] ?? array();
                    $va_first = reset($va_entries);
                    $pa_menu_bar['idc_tools']['navigation']['idc_archives'] = array(
                        'displayName' => _t('Archives'),
                        'default' => $va_first['default'],
                        'submenu' => array('navigation' => array_merge($va_entries, is_array($va_others) ? $va_others : array()))
                    );
                }
            }

            return $pa_menu_bar;
        }
		# -------------------------------------------------------
		/** Left column of an archive record: EAD export of the record and of what hangs from it. Added to what other plugins put there. */
		public function hookAppendToEditorInspector(array $pa_params = array()) {
			$t_item = $pa_params['t_item'] ?? null;
			try {
				if (!self::setting('enabled', $this->ops_plugin_path) || !($t_item instanceof BaseModel) || !($vn_id = (int)$t_item->getPrimaryKey())) { return $pa_params; }
				if (!($o_req = $this->getRequest()) || !$o_req->isLoggedIn() || !$o_req->user->canDoAction('can_use_archives_plugin')) { return $pa_params; }
				if ($t_item instanceof ca_occurrences) {
					// disposal slip: once signed, its records can be marked as disposed of
					require_once($this->ops_plugin_path.'/lib/ArchivesEliminations.php');
					$o_elim = new ArchivesEliminations($this->ops_plugin_path);
					if ($o_elim->isSlip($t_item) && $t_item->isSaveable($o_req)) {
						$vs_buf = "<div style='margin:8px 10px;font-size:12px;'>";
						if ($o_elim->signed($t_item)) {
							$vs_buf .= caFormTag($o_req, 'MarkDisposed', 'acMarkDisposed', 'archives/Eliminations', 'post', 'multipart/form-data', '_top', array('noCSRFToken' => false, 'disableUnsavedChangesWarning' => true))
								."<input type='hidden' name='id' value='".$vn_id."'><button type='submit' style='padding:5px 10px;border:0;border-radius:4px;background:#1f6f8b;color:#fff;cursor:pointer;'>".htmlspecialchars(IdC::_t('Mark the records as disposed of'))."</button></form>";
						} else {
							$vs_buf .= htmlspecialchars(IdC::_t('Fill the signature of the slip to mark its records as disposed of.'));
						}
						$pa_params['caEditorInspectorAppend'] = (string)($pa_params['caEditorInspectorAppend'] ?? '').$vs_buf."</div>";
					}
					return $pa_params;
				}
				if (!($t_item instanceof ca_objects)) { return $pa_params; }
				$va_types = self::setting('comm_types', $this->ops_plugin_path);
				if (!self::setting('ead_enabled', $this->ops_plugin_path) || !is_array($va_types) || !in_array((string)$t_item->getTypeCode(), $va_types, true)) { return $pa_params; }
				$vs_buf = "<div style='margin:8px 10px;font-size:12px;'><strong>".htmlspecialchars(IdC::_t('Finding aid in EAD'))."</strong><br>";
				foreach(array('ead2002' => 'EAD 2002', 'ead3' => 'EAD3 1.1') as $vs_format => $vs_label) {
					$vs_buf .= "<a href='".htmlspecialchars(caNavUrl($o_req, 'archives', 'archives', 'Ead', array('id' => $vn_id, 'format' => $vs_format)), ENT_QUOTES)."' style='display:inline-block;margin:4px 6px 0 0;padding:3px 10px;border-radius:4px;background:#1f6f8b;color:#fff;text-decoration:none;'>".$vs_label."</a>";
				}
				$pa_params['caEditorInspectorAppend'] = (string)($pa_params['caEditorInspectorAppend'] ?? '').$vs_buf."</div>";
			} catch (Throwable $e) {
				caLogEvent('ERR', 'archives: '.$e->getMessage(), 'archivesPlugin::hookAppendToEditorInspector');
			}
			return $pa_params;
		}
		# -------------------------------------------------------
		/** State and date of communicability are computed again each time a record is saved in the editor */
		public function hookSaveItem(array $pa_params = array()) {
			try {
				// a retention rule that changes moves the due date of every record it applies to
				if (self::setting('enabled', $this->ops_plugin_path) && (($pa_params['instance'] ?? null) instanceof ca_occurrences)) {
					require_once($this->ops_plugin_path.'/lib/ArchivesEliminations.php');
					$o_elim = new ArchivesEliminations($this->ops_plugin_path);
					if ($o_elim->isRule($pa_params['instance'])) {
						foreach($o_elim->recordsOfRule((int)$pa_params['instance']->getPrimaryKey()) as $vn_object_id) { $o_elim->apply(new ca_objects($vn_object_id)); }
					}
				}
				if (self::setting('enabled', $this->ops_plugin_path) && (($pa_params['instance'] ?? null) instanceof ca_objects)) {
					require_once($this->ops_plugin_path.'/lib/ArchivesCommunicabilite.php');
					$o_comm = new ArchivesCommunicabilite($this->ops_plugin_path);
					$o_comm->apply($pa_params['instance']);
					require_once($this->ops_plugin_path.'/lib/ArchivesEliminations.php');
					$o_elim = new ArchivesEliminations($this->ops_plugin_path);
					if ($o_elim->enabled()) { $o_elim->apply($pa_params['instance']); }
				}
			} catch (Throwable $e) {
				caLogEvent('ERR', 'archives: '.$e->getMessage(), 'archivesPlugin::hookSaveItem');
			}
			return $pa_params;
		}
		# -------------------------------------------------------
		/** A disposal slip that is deleted gives its records back to the list of due dates */
		public function hookDeleteItem(array $pa_params = array()) {
			try {
				if (self::setting('enabled', $this->ops_plugin_path) && (($pa_params['instance'] ?? null) instanceof ca_occurrences)) {
					require_once($this->ops_plugin_path.'/lib/ArchivesCommunicabilite.php');
					require_once($this->ops_plugin_path.'/lib/ArchivesEliminations.php');
					(new ArchivesEliminations($this->ops_plugin_path))->releaseOrphans();
				}
			} catch (Throwable $e) {
				caLogEvent('ERR', 'archives: '.$e->getMessage(), 'archivesPlugin::hookDeleteItem');
			}
			return $pa_params;
		}
		# -------------------------------------------------------
		/** A date reached changes a state without anybody saving the record: every record with a delay is computed again */
		public function hookPeriodicTask(&$pa_params) {
			try {
				if (self::setting('enabled', $this->ops_plugin_path)) {
					require_once($this->ops_plugin_path.'/lib/ArchivesCommunicabilite.php');
					$o_comm = new ArchivesCommunicabilite($this->ops_plugin_path);
					if ($o_comm->enabled()) { $o_comm->refresh(); }
					require_once($this->ops_plugin_path.'/lib/ArchivesEliminations.php');
					$o_elim = new ArchivesEliminations($this->ops_plugin_path);
					if ($o_elim->enabled()) { $o_elim->refresh(); }
					// one EAD export asked for in the background is written at each run
					if (self::setting('ead_enabled', $this->ops_plugin_path)) {
						require_once($this->ops_plugin_path.'/lib/ArchivesEadJobs.php');
						ArchivesEadJobs::runNext(new ArchivesEad($this->ops_plugin_path), (int)self::setting('ead_keep_hours', $this->ops_plugin_path) ?: 72);
					}
				}
			} catch (Throwable $e) {
				caLogEvent('ERR', 'archives: '.$e->getMessage(), 'archivesPlugin::hookPeriodicTask');
			}
			return $pa_params;
		}
		# -------------------------------------------------------
		/**
		 * Declare the plugin user actions to the role editor
		 */
		public function hookGetRoleActionList($pa_role_list) {
			$pa_role_list['plugin_archives'] = array(
				'label' => _t('Archives plugin'),
				'description' => _t('Actions for archives plugin'),
				'actions' => archivesPlugin::getRoleActionList()
			);
			return $pa_role_list;
		}
	/** Left column of the screens of the plugin (action Info of their controller) */
	public function hookRenderWidgets($pa_widgets_config) {
		$pa_widgets_config['archivesInfoarchives'] = [
			'domain' => ['module' => 'archives', 'controller' => 'archives'],
			'handler' => ['module' => 'archives', 'controller' => 'archives', 'action' => 'Info', 'isplugin' => true],
			'requires' => [], 'parameters' => []
		];
		$pa_widgets_config['archivesInfoCommunicabilite'] = [
			'domain' => ['module' => 'archives', 'controller' => 'Communicabilite'],
			'handler' => ['module' => 'archives', 'controller' => 'Communicabilite', 'action' => 'Info', 'isplugin' => true],
			'requires' => [], 'parameters' => []
		];
		$pa_widgets_config['archivesInfoEliminations'] = [
			'domain' => ['module' => 'archives', 'controller' => 'Eliminations'],
			'handler' => ['module' => 'archives', 'controller' => 'Eliminations', 'action' => 'Info', 'isplugin' => true],
			'requires' => [], 'parameters' => []
		];
		return $pa_widgets_config;
	}
	# -------------------------------------------------------
}
?>