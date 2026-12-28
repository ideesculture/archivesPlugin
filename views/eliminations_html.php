<?php
/** Retention periods and disposal: what is due, what is on a slip, what was disposed of, what comes next */
$e = fn($text) => htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
$groups = $this->getVar('groups'); $totals = $this->getVar('totals'); $limit = (int)$this->getVar('rows');
$show_day = fn(int $d) => $d ? sprintf('%02d/%02d/%04d', $d % 100, intdiv($d, 100) % 100, intdiv($d, 10000)) : '';
$table = function(string $group, bool $tick) use ($groups, $totals, $limit, $e, $show_day) {
	if (!sizeof($groups[$group])) { print "<p>".$e(IdC::_t('No record.'))."</p>"; return; }
?>
	<div class="acScroll"><table>
		<thead><tr><?php if ($tick) { ?><th scope="col"><span class="acHidden"><?= $e(IdC::_t('Put on the slip')); ?></span></th><?php } ?><th scope="col"><?= $e(IdC::_t('Reference')); ?></th><th scope="col"><?= $e(IdC::_t('Title')); ?></th><th scope="col"><?= $e(IdC::_t('Type of document')); ?></th><th scope="col"><?= $e(IdC::_t('Years')); ?></th><th scope="col"><?= $e(IdC::_t('Due date')); ?></th><th scope="col"><?= $e(IdC::_t('Final fate')); ?></th></tr></thead>
		<tbody>
<?php	foreach($groups[$group] as $row) { ?>
			<tr>
<?php		if ($tick) { ?><td><?php if ($row['saveable']) { ?><input type="checkbox" name="ids[]" value="<?= (int)$row['id']; ?>"<?= !empty($row['confirm']) ? ' data-confirm="1"' : ''; ?> aria-label="<?= $e(IdC::_t('Put %1 on the slip', $row['idno'])); ?>"><?php } ?></td><?php } ?>
				<td><a href="<?= $e(caEditorUrl($this->request, 'ca_objects', $row['id'])); ?>"><?= $e(($row['idno'] !== '') ? $row['idno'] : '#'.$row['id']); ?></a></td>
				<td><?= $e($row['title']); ?></td><td><?= $e($row['rule']); ?></td><td><?= $e($row['years']); ?></td><td><?= $e($show_day($row['day'])); ?></td><td><?= $e($row['fate']); ?></td>
			</tr>
<?php	} ?>
		</tbody>
	</table></div>
<?php
	if ($totals[$group] > sizeof($groups[$group])) { print "<p class='acMuted'>".$e(IdC::_t('Only the first %1 are listed.', $limit))."</p>"; }
};
?>
<style>
	.acPage { padding: 6px 4px 60px 4px; font-size: 13px; line-height: 1.45; }
	.acPage h1 { font-size: 20px; margin: 4px 0 8px 0; } .acPage h2 { font-size: 15px; margin: 22px 0 8px 0; }
	.acMuted { color: #555; } .acScroll { overflow-x: auto; } .acHidden { position: absolute; left: -9999px; }
	.acPage table { border-collapse: collapse; width: 100%; } .acPage th, .acPage td { padding: 6px 8px; border-bottom: 1px solid #ddd; text-align: left; vertical-align: top; }
	.acButton { margin-top: 10px; padding: 6px 14px; border: 0; border-radius: 4px; background: #1f6f8b; color: #fff; cursor: pointer; }
</style>
<div class="acPage">
	<h1><?= $e(IdC::_t('Retention periods and disposal')); ?></h1>
	<p class="acMuted"><?= $e(IdC::_t('Due date of a record: end of its dates plus the years of its retention rule. Tick the records to dispose of, create the slip, have it signed, then mark them as disposed of from the slip. A record disposed of keeps its record.')); ?></p>

	<h2><?= $e(IdC::_t('Past their due date (%1)', (int)$totals['due'])); ?></h2>
	<?= caFormTag($this->request, 'CreateSlip', 'acCreateSlip', 'archives/Eliminations', 'post', 'multipart/form-data', '_top', ['noCSRFToken' => false, 'disableUnsavedChangesWarning' => true]); ?>
<?php $table('due', true); ?>
<?php if (sizeof($groups['due'])) { ?><input type="hidden" name="confirm_fates" value="0"><button type="submit" class="acButton"><?= $e(IdC::_t('Create the disposal slip')); ?></button><?php } ?>
	</form>
	<script>
		// A record to be sorted goes on a disposal slip only after the archivist has confirmed it
		(function () {
			var form = document.getElementById('acCreateSlip'); if (!form) { return; }
			form.addEventListener('submit', function (e) {
				var n = form.querySelectorAll('input[name="ids[]"][data-confirm]:checked').length;
				if (!n) { return; }
				var question = (n === 1) ? <?= json_encode(IdC::_t('One of the records ticked is to be sorted, not disposed of. Put it on the disposal slip all the same?')); ?> : <?= json_encode(IdC::_t('%1 of the records ticked are to be sorted, not disposed of. Put them on the disposal slip all the same?', '%1')); ?>.replace('%1', n);
				if (window.confirm(question)) { form.elements['confirm_fates'].value = '1'; }
				else { e.preventDefault(); }
			});
		})();
	</script>
<?php if ($totals['undated']) { ?><p class="acMuted"><?= $e(IdC::_t('%1 record(s) with a retention rule have no end date: their due date cannot be computed.', (int)$totals['undated'])); ?></p><?php } ?>

	<h2><?= $e(IdC::_t('On a disposal slip (%1)', (int)$totals['proposed'])); ?></h2>
<?php $table('proposed', false); ?>

	<h2><?= $e(IdC::_t('Disposed of (%1)', (int)$totals['done'])); ?></h2>
<?php $table('done', false); ?>

	<h2><?= $e(IdC::_t('Due later (%1)', (int)$totals['later'])); ?></h2>
<?php $table('later', false); ?>
</div>
