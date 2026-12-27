<?php
/**
 * Index       (GET)   records past their due date, by final fate; records proposed, records disposed of
 * CreateSlip  (POST)  puts the records ticked on a new disposal slip
 * MarkDisposed (POST) marks the records of a signed slip as disposed of
 */
require_once(__CA_APP_DIR__.'/plugins/archives/lib/ArchivesEliminations.php');

class EliminationsController extends ActionController {
	# -------------------------------------------------------
	const ROWS = 100;
	/** @var ArchivesEliminations */
	protected $engine;
	# -------------------------------------------------------
	public function __construct(&$po_request, &$po_response, $pa_view_paths=null) {
		parent::__construct($po_request, $po_response, $pa_view_paths);
		$plugin_path = __CA_APP_DIR__.'/plugins/archives';
		archivesPlugin::loadTranslations($plugin_path);
		$this->engine = new ArchivesEliminations($plugin_path);
		if (!archivesPlugin::setting('enabled') || !$this->engine->enabled()) { throw new ApplicationException(_t('The disposal module of the archives is not enabled'), 404); }
	}
	# -------------------------------------------------------
	private function allowed(bool $post=false) : bool {
		if (!$this->request->isLoggedIn() || !$this->request->user->canDoAction('can_use_archives_plugin')) {
			$this->response->setRedirect($this->request->config->get('error_display_url').'/n/2320?r='.urlencode($this->request->getFullUrlPath()));
			return false;
		}
		if ($post && ((strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') || !caValidateCSRFToken($this->request))) { throw new ApplicationException(_t('Access denied'), 403); }
		return true;
	}
	# -------------------------------------------------------
	public function Index() {
		if (!$this->allowed()) { return; }
		// a record taken off its slip, or whose slip was deleted, comes back among the due dates
		$this->engine->releaseOrphans();
		// the lists are read from the values stored on the records; only the records shown are loaded
		$groups = ['due' => [], 'proposed' => [], 'done' => [], 'later' => []]; $totals = ['undated' => $this->engine->listed('undated', 0)['total']];
		foreach(array_keys($groups) as $group) {
			$listed = $this->engine->listed($group, self::ROWS);
			$totals[$group] = $listed['total'];
			foreach($listed['ids'] as $id) {
				$t_object = new ca_objects($id);
				if (!$this->engine->concerns($t_object) || !$t_object->isReadable($this->request)) { continue; }
				$computed = $this->engine->compute($t_object);
				$groups[$group][] = ['id' => $id, 'idno' => (string)$t_object->get('ca_objects.idno'), 'title' => (string)$t_object->get('ca_objects.preferred_labels.name'),
					'rule' => (string)($computed['rule']['name'] ?? ''), 'years' => $computed['rule']['years'] ?? null, 'day' => (int)$computed['day'],
					'fate' => (string)$t_object->get('ca_objects.'.$this->engine->setting('fate'), ['convertCodesToDisplayText' => true]),
					'confirm' => in_array((string)$computed['fate'], (array)$this->engine->setting('fates_to_confirm'), true), 'saveable' => $t_object->isSaveable($this->request)];
			}
		}
		$this->view->setVar('groups', $groups);
		$this->view->setVar('totals', $totals);
		$this->view->setVar('rows', self::ROWS);
		return $this->render('eliminations_html.php');
	}
	# -------------------------------------------------------
	public function CreateSlip() {
		if (!$this->allowed(true)) { return; }
		$ids = $this->request->getParameter('ids', pArray);
		[$slip_id, $count, $error] = $this->engine->createSlip(is_array($ids) ? $ids : [], $this->request, (bool)$this->request->getParameter('confirm_fates', pInteger));
		if (!$slip_id) {
			$this->notification->addNotification($error ? IdC::_t('The disposal slip could not be created: %1', $error) : IdC::_t('No record was ticked, or none of them can go on a slip.'), __NOTIFICATION_TYPE_ERROR__);
			$this->response->setRedirect(caNavUrl($this->request, 'archives', 'Eliminations', 'Index'));
			return;
		}
		$this->notification->addNotification(IdC::_t('Disposal slip created with %1 record(s). Have it signed, fill the signature, then mark the records as disposed of.', $count), __NOTIFICATION_TYPE_INFO__);
		$this->response->setRedirect(caEditorUrl($this->request, 'ca_occurrences', $slip_id));
	}
	# -------------------------------------------------------
	public function MarkDisposed() {
		if (!$this->allowed(true)) { return; }
		$t_slip = new ca_occurrences($this->request->getParameter('id', pInteger));
		if (!$this->engine->isSlip($t_slip) || !$t_slip->isReadable($this->request)) { throw new ApplicationException(_t('Access denied'), 403); }
		if (!$this->engine->signed($t_slip)) {
			$this->notification->addNotification(IdC::_t('The slip is not signed: fill its signature first.'), __NOTIFICATION_TYPE_ERROR__);
		} else {
			$this->notification->addNotification(IdC::_t('%1 record(s) marked as disposed of. Their records are kept.', $this->engine->markDisposed($t_slip, $this->request)), __NOTIFICATION_TYPE_INFO__);
		}
		$this->response->setRedirect(caEditorUrl($this->request, 'ca_occurrences', (int)$t_slip->getPrimaryKey()));
	}
	# -------------------------------------------------------
	/** Left column of the screen: the picture of the plugin */
	public function Info($pa_parameters) {
		return $this->render('widget_info_html.php', true);
	}
	# -------------------------------------------------------
}
