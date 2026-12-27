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

    require_once(__CA_MODELS_DIR__.'/ca_lists.php');
    require_once(__CA_MODELS_DIR__.'/ca_list_items.php');
    require_once(__CA_MODELS_DIR__.'/ca_objects.php');
    require_once(__CA_MODELS_DIR__.'/ca_object_labels.php');
	error_reporting(E_ERROR);

 	class ArchivesController extends ActionController {
 		# -------------------------------------------------------
  		protected $opo_config;		// plugin configuration file
        protected $opa_list_of_lists; // list of lists
        protected $opa_listIdsFromIdno; // list of lists
        protected $opa_locale; // locale id
		private $opo_list;
		private $opb_denied = true; // true when the current user may not use the plugin
 		# -------------------------------------------------------
 		# Constructor
 		# -------------------------------------------------------

 		public function __construct(&$po_request, &$po_response, $pa_view_paths=null) {
            parent::__construct($po_request, $po_response, $pa_view_paths);

 			$this->opo_config = Configuration::load(__CA_APP_DIR__.'/plugins/archives/conf/archives.conf');

 			// Every action of this controller requires a logged in user holding the plugin action.
 			// The constructor cannot stop the dispatch by itself: each action checks $this->opb_denied first.
 			$this->opb_denied = (
 				!archivesPlugin::setting('enabled')
 				|| !$this->request->isLoggedIn()
 				|| !$this->request->user->canDoAction('can_use_archives_plugin')
 			);
 			if ($this->opb_denied) {
 				$this->response->setRedirect($this->request->config->get('error_display_url').'/n/2320?r='.urlencode($this->request->getFullUrlPath()));
 				return;
 			}

			$this->opo_list = new ca_lists("object_types");
        }

 		# -------------------------------------------------------
 		# Access helpers
 		# -------------------------------------------------------
 		/**
 		 * Loads an object record and returns it only if the current user may read it.
 		 */
 		private function getReadableItem($id) {
 			$id = (int)$id;
 			if (!$id) { return null; }
 			$item = new ca_objects($id);
 			if (!$item->getPrimaryKey() || $item->get('deleted')) { return null; }
 			if (method_exists($item, 'isReadable') && !$item->isReadable($this->request)) { return null; }
 			return $item;
 		}

 		/**
 		 * Answers an unknown or unreadable record with a plain 404, then stops.
 		 */
 		private function notFound() {
 			header('HTTP/1.1 404 Not Found');
 			header('Content-Type: text/plain; charset=utf-8');
 			print "Not found";
 			exit();
 		}

 		/**
 		 * Root type ids from the "root_type" setting. Each value is either a type code
 		 * (idno of an item of the object_types list) or, for older configurations, a numeric item id.
 		 */
 		private function getRootTypeIds() {
 			$types = archivesPlugin::setting("root_type");
 			if (!is_array($types)) { $types = array($types); }
 			$ids = array();
 			foreach ($types as $type) {
 				$type = trim((string)$type);
 				if ($type === '') { continue; }
 				if (ctype_digit($type)) {
 					$ids[] = (int)$type;
 				} elseif ($type_id = (int)$this->opo_list->getItemIDFromList("object_types", $type)) {
 					$ids[] = $type_id;
 				}
 			}
 			return array_values(array_unique($ids));
 		}

 		/**
 		 * Locale id from the "locale" setting: a locale code (ex. fr_FR) or, for older
 		 * configurations, a numeric locale id. Null when unset or unknown: labels are not filtered.
 		 */
 		private function getLocaleId() {
 			$locale = trim((string)archivesPlugin::setting("locale"));
 			if ($locale === '') { return null; }
 			if (ctype_digit($locale)) { return (int)$locale ? (int)$locale : null; }
 			$t_locale = new ca_locales();
 			$locale_id = method_exists($t_locale, 'localeCodeToID') ? $t_locale->localeCodeToID($locale) : ca_locales::codeToID($locale);
 			return (int)$locale_id ? (int)$locale_id : null;
 		}

 		/**
 		 * Private working folder for generated files, outside of the web root.
 		 */
 		private function getWorkDir() {
 			$dir = rtrim(sys_get_temp_dir(), '/').'/archives_plugin_'.substr(md5(__CA_BASE_DIR__), 0, 12);
 			if (!is_dir($dir)) { @mkdir($dir, 0700, true); }
 			if (!is_dir($dir) || is_link($dir) || !is_writable($dir)) { return null; }
 			return $dir;
 		}

 		# -------------------------------------------------------
 		# Functions to render views
 		# -------------------------------------------------------
 		public function Index($type="") {
 			if ($this->opb_denied) { return; }
 			$id = $this->request->getParameter("id", pInteger);
 			if ($id) {
				$item = $this->getReadableItem($id);
				if (!$item) { $this->notFound(); }
				$this->view->setVar("item", $item);
				$this->view->setVar("object_id", (int)$id);
			} else {
				$this->view->setVar("object_id", false);
			}
 			$this->view->setVar("template", archivesPlugin::setting("template"));
            $this->render('index_html.php');
 		}

 		public function Fetch($type="") {
 			if ($this->opb_denied) { return; }

			$id = (int)$this->request->getParameter("id", pInteger);
			$level = (int)$this->request->getParameter("level", pInteger);

			// One row per record, whatever the language of its labels: the label in the configured locale is
			// preferred, any other preferred label is used otherwise (a record typed in another language
			// used to disappear from the tree).
			$locale_id = (int)$this->getLocaleId();
			$query = "SELECT ca_objects.object_id, ca_objects.idno, COALESCE(MIN(l1.name), MIN(l2.name)) name FROM ca_objects"
				." LEFT JOIN ca_object_labels l1 ON l1.object_id = ca_objects.object_id AND l1.is_preferred = 1 AND l1.locale_id = ?"
				." LEFT JOIN ca_object_labels l2 ON l2.object_id = ca_objects.object_id AND l2.is_preferred = 1";
			$params = array($locale_id);

			if(!$id) {
				$type_ids = $this->getRootTypeIds();
				if (!sizeof($type_ids)) { $type_ids = array(0); }
				$query .= " WHERE ca_objects.type_id in (".implode(",", array_fill(0, sizeof($type_ids), "?")).") AND ca_objects.parent_id IS null AND ca_objects.deleted=0";
				$params = array_merge($params, $type_ids);
			} else {
				if (!$this->getReadableItem($id)) { $this->notFound(); }
				$query .= " WHERE ca_objects.parent_id = ? and ca_objects.deleted=0";
				$params[] = $id;
			}
			$query .= " GROUP BY ca_objects.object_id";
			// The sort clause comes from the configuration file: only plain column lists are accepted
			$order = archivesPlugin::setting("order");
			if(isset($order) && preg_match('/^[A-Za-z0-9_., ]+$/', (string)$order)) {
				$query .= " ORDER BY ".$order;
			}

			$o_data = new Db();
			$qr_result=$o_data->query($query, $params);
			$result_rows = [];

			while($qr_result->nextRow()) {
				// Records the user may not read are left out of the tree
				$child = $this->getReadableItem($qr_result->get('object_id'));
				if (!$child) { continue; }
				$qr2_result = $o_data->query("SELECT count(object_id) as numchildren FROM ca_objects WHERE parent_id = ? AND deleted=0", array((int)$qr_result->get('object_id')));
				$qr2_result->nextRow();
				$numchildren=$qr2_result->getRow()["numchildren"];
				$result_rows[] = [
					"object_id"=>$qr_result->get('object_id'),
					"idno"=>$qr_result->get('idno'),
					"numchildren"=>$numchildren,
					"item"=>$child
				];
			}
			$this->view->setVar("result_rows", $result_rows);
			$this->view->setVar("level", $level);

			$this->view->setVar("template", $this->ConvertValuesToIdsInsideTemplate(archivesPlugin::setting("displayTemplate")));
			// Word and PDF icons of the finding aid, on every row whatever its level
			require_once(__CA_APP_DIR__.'/plugins/archives/lib/ArchivesFindingAid.php');
			$this->view->setVar("finding_aid", ArchivesFindingAid::allowed($this->request));
			print $this->render('fetch_html.php');
			exit();
		}

        /**
         * EAD export of a record and of what hangs from it: format = ead2002 or ead3.
         * The XML comes from the native data exporter; the mapping is written by the plugin (lib/ArchivesEad.php).
         */
        public function Ead() {
            if ($this->opb_denied) { return; }
            require_once(__CA_APP_DIR__.'/plugins/archives/lib/ArchivesEad.php');
            $id = (int)$this->request->getParameter("id", pInteger);
            $format = (string)$this->request->getParameter("format", pString);
            $item = $this->getReadableItem($id);
            $o_ead = new ArchivesEad(__CA_APP_DIR__.'/plugins/archives');
            if (!$item || !$o_ead->enabled() || !isset(ArchivesEad::FORMATS[$format])) { $this->notFound(); }
            // A large tree is not written while the user waits: the request is kept, the periodic task writes the document
            require_once(__CA_APP_DIR__.'/plugins/archives/lib/ArchivesEadJobs.php');
            archivesPlugin::loadTranslations(__CA_APP_DIR__.'/plugins/archives');
            $vn_records = ArchivesEadJobs::countUnder($id);
            $vn_limit = (int)archivesPlugin::setting('ead_background_over');
            if (($vn_limit > 0) && ($vn_records > $vn_limit)) {
                $va_job = ArchivesEadJobs::queue($id, $format, (int)$this->request->getUserID(), (string)$item->get('ca_objects.idno'), $vn_records);
                if (!$va_job) {
                    $this->notification->addNotification(IdC::_t('The EAD export failed: %1', 'work folder not writable'), __NOTIFICATION_TYPE_ERROR__);
                    $this->response->setRedirect(caEditorUrl($this->request, 'ca_objects', $id));
                } else {
                    $this->notification->addNotification(IdC::_t('This tree holds %1 records: the export is prepared in the background. It will be listed here when it is ready.', $vn_records), __NOTIFICATION_TYPE_INFO__);
                    $this->response->setRedirect(caNavUrl($this->request, 'archives', 'archives', 'Exports'));
                }
                return;
            }
            // The document is written to a file of the private work folder piece by piece, then sent: memory stays
            // flat whatever the size of the tree, and nothing is sent when the export fails. Records the user may not
            // read are left out, with what hangs from them.
            set_time_limit(0);
            $work_dir = $this->getWorkDir();
            $file = $work_dir ? $work_dir.'/ead_'.$id.'_'.$format.'_'.bin2hex(random_bytes(6)).'.xml' : null;
            $handle = $file ? @fopen($file, 'w') : null;
            $error = $handle ? null : 'work folder not writable';
            $o_request = $this->request;
            $count = $handle ? $o_ead->stream($format, $id, function($piece) use ($handle) { fwrite($handle, $piece); }, function($vn_id) use ($o_request) {
                $t_child = new ca_objects($vn_id);
                return $t_child->getPrimaryKey() && $t_child->isReadable($o_request);
            }, $error) : null;
            if ($handle) { fclose($handle); }
            if ($count === null) {
                if ($file) { @unlink($file); }
                archivesPlugin::loadTranslations(__CA_APP_DIR__.'/plugins/archives');
                $message = ($error === 'agency_missing') ? IdC::_t('EAD3 needs the agency that maintains the description: fill ead_agency_code or ead_repository_name in the settings of the plugin.') : IdC::_t('The EAD export failed: %1', (string)$error);
                $this->notification->addNotification($message, __NOTIFICATION_TYPE_ERROR__);
                $this->response->setRedirect(caEditorUrl($this->request, 'ca_objects', $id));
                return;
            }
            $name = preg_replace('![^A-Za-z0-9_.-]+!', '_', (string)$item->get('ca_objects.idno')) ?: ('archives_'.$id);
            header('Content-Type: application/xml; charset=utf-8');
            header('Content-Disposition: attachment; filename="'.$name.'_'.$format.'.xml"');
            header('Content-Length: '.filesize($file));
            header('Cache-Control: private, no-store');
            header('X-Content-Type-Options: nosniff');
            readfile($file);
            @unlink($file);
            exit();
        }

        /** EAD exports asked for by the user, with their state; a document that is ready is downloaded from here */
        public function Exports() {
            if ($this->opb_denied) { return; }
            require_once(__CA_APP_DIR__.'/plugins/archives/lib/ArchivesEadJobs.php');
            archivesPlugin::loadTranslations(__CA_APP_DIR__.'/plugins/archives');
            $vn_user_id = (int)$this->request->getUserID();
            $this->view->setVar('jobs', array_values(array_filter(ArchivesEadJobs::all(), function($va_job) use ($vn_user_id) { return (int)$va_job['user_id'] === $vn_user_id; })));
            $this->view->setVar('keep_hours', (int)archivesPlugin::setting('ead_keep_hours') ?: 72);
            $this->render('ead_exports_html.php');
        }

        /** Sends the document of an export produced in the background, to the user who asked for it */
        public function EadFile() {
            if ($this->opb_denied) { return; }
            require_once(__CA_APP_DIR__.'/plugins/archives/lib/ArchivesEadJobs.php');
            $va_job = ArchivesEadJobs::find((string)$this->request->getParameter('job', pString));
            $file = ($va_job && ((int)$va_job['user_id'] === (int)$this->request->getUserID())) ? ArchivesEadJobs::document($va_job) : null;
            if (!$file) { $this->notFound(); }
            $name = preg_replace('![^A-Za-z0-9_.-]+!', '_', (string)$va_job['idno']) ?: ('archives_'.(int)$va_job['object_id']);
            header('Content-Type: application/xml; charset=utf-8');
            header('Content-Disposition: attachment; filename="'.$name.'_'.$va_job['format'].'.xml"');
            header('Content-Length: '.filesize($file));
            header('Cache-Control: private, no-store');
            header('X-Content-Type-Options: nosniff');
            readfile($file);
            exit();
        }

        private function ConvertValuesToIdsInsideTemplate($template) {
            if (!is_array($template)) { return array("_default" => ""); }
            foreach($template as $key=>$template_per_id) {
            	if($key == "_default") continue;
                // keys are type codes (idno of the object_types list); the value of the item is still accepted for older configurations
                $type_id  = $this->opo_list->getItemIDFromList("object_types", $key);
                if (!$type_id) { $type_id  = $this->opo_list->getItemIDFromListByItemValue("object_types", $key); }
                if (!$type_id) { unset($template[$key]); continue; }
                $template[$type_id] = $template[$key];
                unset($template[$key]);
            }
            return $template;

        }
	/** Left column of the screen: the picture of the plugin */
	public function Info($pa_parameters) {
		return $this->render('widget_info_html.php', true);
	}
	# -------------------------------------------------------
}
 ?>
