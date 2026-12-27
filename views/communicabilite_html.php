<?php
/** Communicability of archives: what the archivist has to decide, what is missing, what comes next */
$e = fn($text) => htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
$groups = $this->getVar('groups'); $totals = $this->getVar('totals'); $limit = (int)$this->getVar('rows');
$pages = $this->getVar('pages'); $filter = $this->getVar('filter'); $levels = $this->getVar('levels');
$filtered = (($filter['q'] !== '') || ($filter['level'] !== ''));
// address of a page of one list, the filter and the pages of the other lists kept
$page_url = function(string $group, int $page) use ($pages, $filter) {
	$params = array_filter(['q' => $filter['q'], 'level' => $filter['level']], fn($v) => $v !== '');
	foreach($pages as $g => $p) { $n = ($g === $group) ? $page : $p; if ($n > 1) { $params['p_'.$g] = $n; } }
	return caNavUrl($this->request, 'archives', 'Communicabilite', 'Index').(sizeof($params) ? '?'.http_build_query($params) : '').'#ac_'.$group;
};
$show_day = fn(int $d) => $d ? sprintf('%02d/%02d/%04d', $d % 100, intdiv($d, 100) % 100, intdiv($d, 10000)) : '';
$table = function(string $group, bool $decide) use ($groups, $totals, $limit, $e, $show_day, $pages, $page_url) {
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
	$last = max(1, (int)ceil($totals[$group] / $limit)); $page = min($pages[$group], $last);
	if ($last > 1) {
		print "<p class='acPager'>";
		if ($page > 1) { print "<a href='".$e($page_url($group, $page - 1))."'>‹ ".$e(IdC::_t('Previous page'))."</a> "; }
		print "<span class='acMuted'>".$e(IdC::_t('Page %1 of %2 (%3 per page)', $page, $last, $limit))."</span>";
		if ($page < $last) { print " <a href='".$e($page_url($group, $page + 1))."'>".$e(IdC::_t('Next page'))." ›</a>"; }
		print "</p>";
	}
};
?>
<style>
	.acPage { padding: 6px 4px 60px 4px; font-size: 13px; line-height: 1.45; }
	.acPage h1 { font-size: 20px; margin: 4px 0 8px 0; } .acPage h2 { font-size: 15px; margin: 22px 0 8px 0; }
	.acMuted { color: #555; } .acScroll { overflow-x: auto; }
	.acPage table { border-collapse: collapse; width: 100%; } .acPage th, .acPage td { padding: 6px 8px; border-bottom: 1px solid #ddd; text-align: left; vertical-align: top; }
	.acButton { padding: 4px 12px; border: 0; border-radius: 4px; background: #1f6f8b; color: #fff; cursor: pointer; }
	.acPage form { margin: 0; }
	.acFilter { display: flex; flex-wrap: wrap; gap: 8px 12px; align-items: end; margin: 12px 0 4px 0; padding: 10px 12px; background: #f4f4f4; border-radius: 4px; }
	.acFilter label { display: flex; flex-direction: column; gap: 2px; font-weight: bold; } .acFilter input[type=text] { width: 260px; padding: 4px 6px; box-sizing: border-box !important; } .acFilter select { padding: 4px 6px; }
	.acPager { margin: 8px 0; } .acPager a { margin: 0 8px; }
</style>
<div class="acPage">
	<h1><?= $e(IdC::_t('Communicability of archives')); ?></h1>
	<p class="acMuted"><?= $e(IdC::_t('Date at which a record may be communicated: end of its dates plus the delay chosen on the record, unless a corrected date is filled.')); ?>
	<?= $e($this->getVar('auto_publish') ? IdC::_t('Automatic publication is on: records that become communicable are published by the periodic task, except those to be determined or carrying a restriction.') : IdC::_t('Automatic publication is off: the archivist decides for each record.')); ?></p>

	<form class="acFilter" method="get" action="<?= $e(caNavUrl($this->request, 'archives', 'Communicabilite', 'Index')); ?>">
		<label><?= $e(IdC::_t('Reference or title')); ?><input type="text" name="q" value="<?= $e($filter['q']); ?>" placeholder="<?= $e(IdC::_t('start of a reference, or words of a title')); ?>"></label>
		<label><?= $e(IdC::_t('Level')); ?><select name="level"><option value=""><?= $e(IdC::_t('All levels')); ?></option>
<?php	foreach($levels as $code => $label) { ?>			<option value="<?= $e($code); ?>"<?= ($filter['level'] === $code) ? ' selected' : ''; ?>><?= $e($label); ?></option>
<?php	} ?>		</select></label>
		<button type="submit" class="acButton"><?= $e(IdC::_t('Filter')); ?></button>
<?php	if ($filtered) { ?>		<a href="<?= $e(caNavUrl($this->request, 'archives', 'Communicabilite', 'Index')); ?>"><?= $e(IdC::_t('Show everything')); ?></a>
<?php	} ?>	</form>

	<h2 id="ac_to_publish"><?= $e(IdC::_t('Communicable and not published (%1)', (int)$totals['to_publish'])); ?></h2>
<?php $table('to_publish', true); ?>

	<h2 id="ac_undetermined"><?= $e(IdC::_t('To be determined (%1)', (int)$totals['undetermined'])); ?></h2>
	<p class="acMuted"><?= $e(IdC::_t('These records have a delay but no end date: fill their dates, or a corrected date with its reason.')); ?></p>
<?php $table('undetermined', false); ?>

	<h2 id="ac_closed"><?= $e(IdC::_t('Not communicable yet (%1)', (int)$totals['closed'])); ?></h2>
<?php $table('closed', false); ?>
</div>
