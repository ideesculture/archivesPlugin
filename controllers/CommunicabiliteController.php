<?php
/**
 * Index   (GET)   records that became communicable and are not published, records to be determined, records not communicable yet
 * Publish (POST)  publishes one communicable record without restriction
 */
require_once(__CA_APP_DIR__.'/plugins/archives/lib/ArchivesCommunicabilite.php');

class CommunicabiliteController extends ActionController {
	# -------------------------------------------------------
	const ROWS = 100;
	/** @var ArchivesCommunicabilite */
	protected $engine;
	# -------------------------------------------------------
	public function __construct(&$po_request, &$po_response, $pa_view_paths=null) {
		parent::__construct($po_request, $po_response, $pa_view_paths);
		$plugin_path = __CA_APP_DIR__.'/plugins/archives';
		archivesPlugin::loadTranslations($plugin_path);
		$this->engine = new ArchivesCommunicabilite($plugin_path);
		if (!archivesPlugin::setting('enabled') || !$this->engine->enabled()) { throw new ApplicationException(_t('The communicability of archives is not enabled'), 404); }
	}
	# -------------------------------------------------------
	/** False when the user lacks the right: the usual "access denied" screen is shown, the action stops there */
	private function allowed() : bool {
		if ($this->request->isLoggedIn() && $this->request->user->canDoAction('can_use_archives_plugin')) { return true; }
		$this->response->setRedirect($this->request->config->get('error_display_url').'/n/2320?r='.urlencode($this->request->getFullUrlPath()));
		return false;
	}
	# -------------------------------------------------------
	public function Index() {
		if (!$this->allowed()) { return; }
		$open = $this->engine->setting('open'); $undetermined = $this->engine->setting('undetermined'); $public = (int)$this->engine->setting('public_access');
		// the lists are read from the state stored on the records (kept up to date at each save and by the
		// periodic task); only the records shown are loaded
		$groups = ['to_publish' => [], 'undetermined' => [], 'closed' => []]; $totals = []; $pages = [];
		// the lists may be narrowed (reference or title, level) and are read page by page
		$filter = ['q' => trim((string)$this->request->getParameter('q', pString)), 'level' => (string)$this->request->getParameter('level', pString)];
		foreach(array_keys($groups) as $group) {
			$pages[$group] = max(1, (int)$this->request->getParameter('p_'.$group, pInteger));
			$listed = $this->engine->listed($group, self::ROWS, $filter + ['offset' => ($pages[$group] - 1) * self::ROWS]);
			$totals[$group] = $listed['total'];
			foreach($listed['ids'] as $id) {
				$t_object = new ca_objects($id);
				// a record the user may not read is left out of the list
				if (!$this->engine->concerns($t_object) || !$t_object->isReadable($this->request)) { continue; }
				$computed = $this->engine->compute($t_object);
				$groups[$group][] = [
					'id' => $id, 'idno' => (string)$t_object->get('ca_objects.idno'), 'title' => (string)$t_object->get('ca_objects.preferred_labels.name'),
					'level' => (string)$t_object->get('ca_objects.type_id', ['convertCodesToDisplayText' => true]),
					'delay' => (string)$t_object->get('ca_objects.'.$this->engine->setting('delay'), ['convertCodesToDisplayText' => true]),
					'day' => (int)$computed['day'], 'corrected' => $computed['corrected'], 'restricted' => $computed['restricted'], 'saveable' => $t_object->isSaveable($this->request)
				];
			}
		}
		$this->view->setVar('groups', $groups);
		$this->view->setVar('totals', $totals);
		$this->view->setVar('rows', self::ROWS);
		$this->view->setVar('pages', $pages);
		$this->view->setVar('filter', $filter);
		$levels = [];
		foreach((array)$this->engine->setting('types') as $code) { if ($item = (new ca_lists())->getItemFromList('object_types', $code)) { $levels[$code] = (string)caGetListItemByIDForDisplay((int)$item['item_id']); } }
		$this->view->setVar('levels', $levels);
		$this->view->setVar('auto_publish', (bool)$this->engine->setting('auto_publish'));
		return $this->render('communicabilite_html.php');
	}
	# -------------------------------------------------------
	public function Publish() {
		if (!$this->allowed()) { return; }
		if ((strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') || !caValidateCSRFToken($this->request)) { throw new ApplicationException(_t('Access denied'), 403); }
		$t_object = new ca_objects($this->request->getParameter('id', pInteger));
		if ($this->engine->concerns($t_object) && $t_object->isSaveable($this->request) && $this->engine->publishable($t_object)) {
			$t_object->set('access', (int)$this->engine->setting('public_access'));
			$t_object->update();
		}
		if ($t_object->getPrimaryKey() && !$t_object->numErrors() && ((int)$t_object->get('access') === (int)$this->engine->setting('public_access'))) {
			$this->notification->addNotification(IdC::_t('%1 was published.', (string)$t_object->get('ca_objects.idno')), __NOTIFICATION_TYPE_INFO__);
		} else {
			$this->notification->addNotification(IdC::_t('This record cannot be published from this list.'), __NOTIFICATION_TYPE_ERROR__);
		}
		$this->response->setRedirect(caNavUrl($this->request, 'archives', 'Communicabilite', 'Index'));
	}
	# -------------------------------------------------------
	/** Left column of the screen: the picture of the plugin */
	public function Info($pa_parameters) {
		return $this->render('widget_info_html.php', true);
	}
	# -------------------------------------------------------
}
