<?php
/** EAD exports asked for in the background by the user */
$e = fn($text) => htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
$jobs = $this->getVar('jobs');
$formats = ['ead2002' => 'EAD 2002', 'ead3' => 'EAD3 1.1'];
$size = fn(int $bytes) => ($bytes >= 1048576) ? number_format($bytes / 1048576, 1, ',', ' ').' Mo' : number_format(max(1, $bytes / 1024), 0, ',', ' ').' Ko';
$duration = fn(int $seconds) => ($seconds >= 60) ? intdiv($seconds, 60).' min '.($seconds % 60).' s' : $seconds.' s';
$waiting = sizeof(array_filter($jobs, fn($job) => in_array($job['status'], ['queued', 'running'], true)));
?>
<style>
	.acPage { padding: 6px 4px 60px 4px; font-size: 13px; line-height: 1.45; }
	.acPage h1 { font-size: 20px; margin: 4px 0 8px 0; } .acMuted { color: #555; } .acScroll { overflow-x: auto; }
	.acPage table { border-collapse: collapse; width: 100%; margin-top: 10px; } .acPage th, .acPage td { padding: 6px 8px; border-bottom: 1px solid #ddd; text-align: left; vertical-align: top; }
	.acPage a.acButton, .acPage a.acButton:link, .acPage a.acButton:visited { display: inline-block; padding: 4px 12px; border-radius: 4px; background: #1f6f8b; color: #fff; text-decoration: none; }
	.acError { color: #a40000; }
</style>
<div class="acPage">
	<h1><?= $e(IdC::_t('EAD exports')); ?></h1>
	<p class="acMuted"><?= $e(IdC::_t('The exports of large trees are written in the background, one at a time. This page lists those you asked for; a document is kept %1 hours.', (int)$this->getVar('keep_hours'))); ?></p>
<?php if (!sizeof($jobs)) { ?>
	<p><?= $e(IdC::_t('You have asked for no export in the background.')); ?></p>
<?php } else { ?>
<?php 	if ($waiting) { ?><p><a class="acButton" href="<?= $e(caNavUrl($this->request, 'archives', 'archives', 'Exports')); ?>"><?= $e(IdC::_t('Refresh')); ?></a></p><?php } ?>
	<div class="acScroll"><table>
		<thead><tr><th scope="col"><?= $e(IdC::_t('Reference')); ?></th><th scope="col"><?= $e(IdC::_t('Format')); ?></th><th scope="col"><?= $e(IdC::_t('Asked on')); ?></th><th scope="col"><?= $e(IdC::_t('State')); ?></th><th scope="col"></th></tr></thead>
		<tbody>
<?php 	foreach($jobs as $job) { ?>
			<tr>
				<td><a href="<?= $e(caEditorUrl($this->request, 'ca_objects', (int)$job['object_id'])); ?>"><?= $e($job['idno'] ?: '#'.$job['object_id']); ?></a></td>
				<td><?= $e($formats[$job['format']] ?? $job['format']); ?></td>
				<td><?= $e(date('d/m/Y H:i', (int)$job['asked_on'])); ?></td>
				<td><?php
		if ($job['status'] === 'queued') { print $e(IdC::_t('Waiting')); }
		elseif ($job['status'] === 'running') { print $e(IdC::_t('Being written: %1 of %2', (int)$job['written'], (int)$job['records'])); }
		elseif ($job['status'] === 'done') { print $e(IdC::_t('Ready (%1 records, %2, written in %3)', (int)$job['written'], $size((int)$job['size']), $duration(max(0, (int)$job['finished_on'] - (int)$job['started_on'])))); }
		else { print "<span class='acError'>".$e(IdC::_t('Failed: %1', (string)$job['message']))."</span>"; }
				?></td>
				<td><?php if ($job['status'] === 'done') { ?><a class="acButton" href="<?= $e(caNavUrl($this->request, 'archives', 'archives', 'EadFile', ['job' => (string)$job['id']])); ?>"><?= $e(IdC::_t('Download')); ?></a><?php } ?></td>
			</tr>
<?php 	} ?>
		</tbody>
	</table></div>
<?php } ?>
</div>
