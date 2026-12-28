<?php
/** Communicability of archives: what the archivist has to decide, what is missing, what comes next */
$e = fn($text) => htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
$totals = $this->getVar('totals'); $limit = (int)$this->getVar('rows');
$assets = $this->request->getBaseUrlPath().'/app/plugins/archives/assets/datatables';
$version = (string)@filemtime(__CA_APP_DIR__.'/plugins/archives/assets/datatables/dataTables.min.js');
$columns = ['idno' => IdC::_t('Reference'), 'title' => IdC::_t('Title of the unit'), 'level' => IdC::_t('Level'), 'delay' => IdC::_t('Delay'), 'day' => IdC::_t('Communicable on')];
// an empty table: its rows come from Communicabilite/Rows, one page at a time
$table = function(string $group, bool $decide) use ($e, $columns) {
?>
	<div class="acScroll"><table class="acTable display" id="acTable_<?= $e($group); ?>" data-group="<?= $e($group); ?>" style="width: 100%;">
		<thead><tr>
<?php	foreach($columns as $code => $label) { ?>
			<th scope="col"><span class="acColTitle"><?= $e($label); ?></span><input type="text" class="acColFilter" name="f_<?= $e($group.'_'.$code); ?>" aria-label="<?= $e(IdC::_t('Filter the column %1', $label)); ?>" placeholder="<?= $e(IdC::_t('contains…')); ?>"></th>
<?php	}
		if ($decide) { ?>
			<th scope="col"><span class="acColTitle"><?= $e(IdC::_t('Decision')); ?></span></th>
<?php	} ?>
		</tr></thead>
		<tbody></tbody>
	</table></div>
<?php
};
?>
<link rel="stylesheet" href="<?= $e($assets); ?>/dataTables.dataTables.min.css?v=<?= $e($version); ?>">
<style>
	.acPage { padding: 6px 4px 60px 4px; font-size: 13px; line-height: 1.45; }
	.acPage h1 { font-size: 20px; margin: 4px 0 8px 0; } .acPage h2 { font-size: 15px; margin: 22px 0 8px 0; }
	.acMuted { color: #555; } .acScroll { overflow-x: auto; }
	.acPage table.acTable { border-collapse: collapse; width: 100%; } .acPage table.acTable th, .acPage table.acTable td { padding: 6px 8px; border-bottom: 1px solid #ddd; text-align: left; vertical-align: top; }
	.acPage table.acTable thead th { white-space: nowrap; }
	.acColTitle { display: block; cursor: pointer; }
	.acColFilter { display: block; width: 100%; min-width: 90px; margin-top: 4px; padding: 3px 5px; font-weight: normal; box-sizing: border-box !important; }
	.acButton { padding: 4px 12px; border: 0; border-radius: 4px; background: #1f6f8b; color: #fff; cursor: pointer; }
	.acPage form { margin: 0; }
	.acPage .dt-container .dt-length, .acPage .dt-container .dt-info, .acPage .dt-container .dt-paging { margin: 6px 0; }
	.acPage .dt-container select.dt-input { padding: 2px 4px; }
</style>
<div class="acPage">
	<h1><?= $e(IdC::_t('Communicability of archives')); ?></h1>
	<p class="acMuted"><?= $e(IdC::_t('Date at which a record may be communicated: end of its dates plus the delay chosen on the record, unless a corrected date is filled.')); ?>
	<?= $e($this->getVar('auto_publish') ? IdC::_t('Automatic publication is on: records that become communicable are published by the periodic task, except those to be determined or carrying a restriction.') : IdC::_t('Automatic publication is off: the archivist decides for each record.')); ?></p>
	<p class="acMuted"><?= $e(IdC::_t('Click a column heading to sort the list; type in the box under it to keep the records whose column contains what you typed.')); ?></p>

	<h2 id="ac_to_publish"><?= $e(IdC::_t('Communicable and not published (%1)', (int)$totals['to_publish'])); ?></h2>
<?php $table('to_publish', true); ?>

	<h2 id="ac_undetermined"><?= $e(IdC::_t('To be determined (%1)', (int)$totals['undetermined'])); ?></h2>
	<p class="acMuted"><?= $e(IdC::_t('These records have a delay but no end date: fill their dates, or a corrected date with its reason.')); ?></p>
<?php $table('undetermined', false); ?>

	<h2 id="ac_closed"><?= $e(IdC::_t('Not communicable yet (%1)', (int)$totals['closed'])); ?></h2>
<?php $table('closed', false); ?>

	<?= caFormTag($this->request, 'Publish', 'acPublishForm', 'archives/Communicabilite', 'post', 'multipart/form-data', '_top', ['noCSRFToken' => false, 'disableUnsavedChangesWarning' => true]); ?>
		<input type="hidden" name="id" value="">
	</form>
</div>
<script src="<?= $e($assets); ?>/dataTables.min.js?v=<?= $e($version); ?>"></script>
<script>
(function() {
	var texts = <?= json_encode([
		'corrected' => IdC::_t('corrected'), 'restricted' => IdC::_t('Carries a restriction: open the record to decide.'), 'publish' => IdC::_t('Publish'),
		'language' => [
			'lengthMenu' => IdC::_t('Show _MENU_ records per page'), 'info' => IdC::_t('Records _START_ to _END_ of _TOTAL_'), 'infoEmpty' => IdC::_t('No record.'),
			'infoFiltered' => IdC::_t('(filtered from _MAX_ records)'), 'zeroRecords' => IdC::_t('No record matches.'), 'emptyTable' => IdC::_t('No record.'),
			'loadingRecords' => IdC::_t('Loading…'), 'processing' => IdC::_t('Loading…'),
			'paginate' => ['first' => '«', 'previous' => '‹ '.IdC::_t('Previous page'), 'next' => IdC::_t('Next page').' ›', 'last' => '»'],
			'entries' => ['_' => '', '1' => ''], 'thousands' => "\u{202F}", 'decimal' => ','
		]
	], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?>;
	var rowsUrl = <?= json_encode(caNavUrl($this->request, 'archives', 'Communicabilite', 'Rows')); ?>;
	var esc = function(text) { var d = document.createElement('div'); d.textContent = (text === null || text === undefined) ? '' : String(text); return d.innerHTML; };
	document.querySelectorAll('table.acTable').forEach(function(el) {
		var group = el.getAttribute('data-group'), decide = el.querySelectorAll('thead th').length > 5;
		var columns = [
			{ data: 'idno', render: function(v, type, row) { return '<a href="' + esc(row.url) + '">' + esc(v) + '</a>'; } },
			{ data: 'title', render: function(v) { return esc(v); } },
			{ data: 'level', render: function(v) { return esc(v); } },
			{ data: 'delay', render: function(v) { return esc(v); } },
			{ data: 'day', render: function(v, type, row) { return esc(v) + (row.corrected ? ' <span class="acMuted">(' + esc(texts.corrected) + ')</span>' : ''); } }
		];
		if (decide) {
			columns.push({ data: 'decision', orderable: false, searchable: false, render: function(v, type, row) {
				if (v === 'restricted') { return '<span class="acMuted">' + esc(texts.restricted) + '</span>'; }
				if (v === 'publish') { return '<button type="button" class="acButton acPublish" data-id="' + parseInt(row.id, 10) + '">' + esc(texts.publish) + '</button>'; }
				return '';
			} });
		}
		var table = new DataTable(el, {
			serverSide: true, processing: true, searching: true, ordering: true, order: [], autoWidth: false,
			pageLength: <?= (int)$limit; ?>, lengthMenu: [10, 25, 50, 100],
			ajax: { url: rowsUrl, type: 'GET', data: function(d) { d.group = group; } },
			columns: columns, language: texts.language,
			layout: { topStart: null, topEnd: null, bottomStart: ['pageLength', 'info'], bottomEnd: 'paging' }
		});
		// one box per column: the list is narrowed a moment after the last keystroke, without reloading the screen
		el.querySelectorAll('thead input.acColFilter').forEach(function(input, n) {
			var timer = null;
			['click', 'keydown', 'keypress', 'mousedown'].forEach(function(name) { input.addEventListener(name, function(ev) { ev.stopPropagation(); }); });
			input.addEventListener('input', function() {
				window.clearTimeout(timer);
				timer = window.setTimeout(function() { if (table.column(n).search() !== input.value) { table.column(n).search(input.value).draw(); } }, 300);
			});
		});
		el.addEventListener('click', function(ev) {
			var button = ev.target.closest ? ev.target.closest('button.acPublish') : null;
			if (!button) { return; }
			var form = document.getElementById('acPublishForm');
			form.querySelector('input[name=id]').value = button.getAttribute('data-id');
			form.submit();
		});
	});
})();
</script>
