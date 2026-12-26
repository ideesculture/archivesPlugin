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
            }

            return $pa_menu_bar;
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
	}
?>