<?php
/**
 * Index   (GET)   records that became communicable and are not published, records to be determined, records not communicable yet
 * Rows    (GET)   one page of one of these lists, as JSON
 * Publish (POST)  publishes one communicable record without restriction
 */
require_once(__CA_APP_DIR__.'/plugins/archives/lib/ArchivesCommunicabilite.php');

class CommunicabiliteController extends ActionController {
	# -------------------------------------------------------
	/** Rows shown per page by default, and the most a page may ask for */
	const ROWS = 10;
	const MAX_ROWS = 100;
	const GROUPS = ['to_publish', 'undetermined', 'closed'];
	/** Columns of the tables, in the order of the screen */
	const COLUMNS = ['idno', 'title', 'level', 'delay', 'day'];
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
		// the screen only carries the number of records of each list; the rows are fetched by Rows, page by page
		$totals = [];
		foreach(self::GROUPS as $group) { $totals[$group] = $this->engine->listed($group, 1)['total']; }
		$this->view->setVar('totals', $totals);
		$this->view->setVar('rows', self::ROWS);
		$this->view->setVar('auto_publish', (bool)$this->engine->setting('auto_publish'));
		return $this->render('communicabilite_html.php');
	}
	# -------------------------------------------------------
	/**
	 * Rows (GET, JSON)  one page of one list, for the table of the screen (server-side protocol of DataTables):
	 * group, draw, start, length, order[0][column|dir], columns[n][search][value]
	 */
	public function Rows() {
		if (!$this->allowed()) { return; }
		$group = (string)$this->request->getParameter('group', pString);
		if (!in_array($group, self::GROUPS, true)) { throw new ApplicationException(_t('Invalid request'), 400); }
		$length = (int)$this->request->getParameter('length', pInteger); if (($length < 1) || ($length > self::MAX_ROWS)) { $length = self::ROWS; }
		$order = (array)($_GET['order'] ?? []); $columns = (array)($_GET['columns'] ?? []);
		$typed = fn(int $n) => mb_substr(trim((string)($columns[$n]['search']['value'] ?? '')), 0, 200);
		$filter = [
			'idno' => $typed(0), 'title' => $typed(1), 'level_text' => $typed(2), 'delay_text' => $typed(3), 'day_text' => $typed(4),
			'sort' => self::COLUMNS[(int)($order[0]['column'] ?? -1)] ?? '', 'dir' => (string)($order[0]['dir'] ?? 'asc'),
			'offset' => max(0, (int)$this->request->getParameter('start', pInteger))
		];
		$listed = $this->engine->listed($group, $length, $filter);
		$show_day = fn(int $d) => $d ? sprintf('%02d/%02d/%04d', $d % 100, intdiv($d, 100) % 100, intdiv($d, 10000)) : '';
		$data = [];
		foreach($listed['ids'] as $id) {
			$t_object = new ca_objects($id);
			// a record the user may not read is left out of the list
			if (!$this->engine->concerns($t_object) || !$t_object->isReadable($this->request)) { continue; }
			$computed = $this->engine->compute($t_object);
			$idno = (string)$t_object->get('ca_objects.idno');
			$data[] = [
				'id' => $id, 'url' => caEditorUrl($this->request, 'ca_objects', $id), 'idno' => ($idno !== '') ? $idno : '#'.$id,
				'title' => (string)$t_object->get('ca_objects.preferred_labels.name'),
				'level' => (string)$t_object->get('ca_objects.type_id', ['convertCodesToDisplayText' => true]),
				'delay' => (string)$t_object->get('ca_objects.'.$this->engine->setting('delay'), ['convertCodesToDisplayText' => true]),
				'day' => $show_day((int)$computed['day']), 'corrected' => (bool)$computed['corrected'],
				'decision' => ($group !== 'to_publish') ? '' : ($computed['restricted'] ? 'restricted' : ($t_object->isSaveable($this->request) ? 'publish' : ''))
			];
		}
		$this->request->isDownload(true);
		$this->response->addHeader('Content-Type', 'application/json; charset=utf-8', true);
		$this->response->addHeader('Cache-Control', 'no-store', true);
		$this->response->addContent(json_encode([
			'draw' => (int)$this->request->getParameter('draw', pInteger),
			'recordsTotal' => $this->engine->listed($group, 1)['total'], 'recordsFiltered' => $listed['total'], 'data' => $data
		], JSON_UNESCAPED_UNICODE));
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
