<?php
/** Communicability of archives: what the archivist has to decide, what is missing, what comes next */
$e = fn($text) => htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
$groups = $this->getVar('groups'); $totals = $this->getVar('totals'); $limit = (int)$this->getVar('rows');
$show_day = fn(int $d) => $d ? sprintf('%02d/%02d/%04d', $d % 100, intdiv($d, 100) % 100, intdiv($d, 10000)) : '';
$table = function(string $group, bool $decide) use ($groups, $totals, $limit, $e, $show_day) {
	if (!sizeof($groups[$group])) { print "<p>".$e(IdC::_t('No record.'))."</p>"; return; }
?>
	<div class="acScroll"><table>
		<thead><tr><th scope="col"><?= $e(IdC::_t('Reference')); ?></th><th scope="col"><?= $e(IdC::_t('Title')); ?></th><th scope="col"><?= $e(IdC::_t('Level')); ?></th><th scope="col"><?= $e(IdC::_t('Delay')); ?></th><th scope="col"><?= $e(IdC::_t('Communicable on')); ?></th><?php if ($decide) { ?><th scope="col"><?= $e(IdC::_t('Decision')); ?></th><?php } ?></tr></thead>
		<tbody>
<?php	foreach($groups[$group] as $row) { ?>
			<tr>
				<td><a href="<?= $e(caEditorUrl($this->request, 'ca_objects', $row['id'])); ?>"><?= $e(($row['idno'] !== '') ? $row['idno'] : '#'.$row['id']); ?></a></td>
				<td><?= $e($row['title']); ?></td><td><?= $e($row['level']); ?></td><td><?= $e($row['delay']); ?></td>
				<td><?= $e($show_day($row['day'])); ?><?= $row['corrected'] ? ' <span class="acMuted">('.$e(IdC::_t('corrected')).')</span>' : ''; ?></td>
<?php		if ($decide) { ?>
				<td>
<?php			if ($row['restricted']) { ?>
					<span class="acMuted"><?= $e(IdC::_t('Carries a restriction: open the record to decide.')); ?></span>
<?php			} elseif ($row['saveable']) { ?>
					<?= caFormTag($this->request, 'Publish', 'acPublish'.(int)$row['id'], 'archives/Communicabilite', 'post', 'multipart/form-data', '_top', ['noCSRFToken' => false, 'disableUnsavedChangesWarning' => true]); ?>
						<input type="hidden" name="id" value="<?= (int)$row['id']; ?>"><button type="submit" class="acButton"><?= $e(IdC::_t('Publish')); ?></button>
					</form>
<?php			} ?>
				</td>
<?php		} ?>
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
	.acMuted { color: #555; } .acScroll { overflow-x: auto; }
	.acPage table { border-collapse: collapse; width: 100%; } .acPage th, .acPage td { padding: 6px 8px; border-bottom: 1px solid #ddd; text-align: left; vertical-align: top; }
	.acButton { padding: 4px 12px; border: 0; border-radius: 4px; background: #1f6f8b; color: #fff; cursor: pointer; }
	.acPage form { margin: 0; }
</style>
<div class="acPage">
	<h1><?= $e(IdC::_t('Communicability of archives')); ?></h1>
	<p class="acMuted"><?= $e(IdC::_t('Date at which a record may be communicated: end of its dates plus the delay chosen on the record, unless a corrected date is filled.')); ?>
	<?= $e($this->getVar('auto_publish') ? IdC::_t('Automatic publication is on: records that become communicable are published by the periodic task, except those to be determined or carrying a restriction.') : IdC::_t('Automatic publication is off: the archivist decides for each record.')); ?></p>

	<h2><?= $e(IdC::_t('Communicable and not published (%1)', (int)$totals['to_publish'])); ?></h2>
<?php $table('to_publish', true); ?>

	<h2><?= $e(IdC::_t('To be determined (%1)', (int)$totals['undetermined'])); ?></h2>
	<p class="acMuted"><?= $e(IdC::_t('These records have a delay but no end date: fill their dates, or a corrected date with its reason.')); ?></p>
<?php $table('undetermined', false); ?>

	<h2><?= $e(IdC::_t('Not communicable yet (%1)', (int)$totals['closed'])); ?></h2>
<?php $table('closed', false); ?>
</div>
