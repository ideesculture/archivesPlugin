<?php
/**
 * EAD exports produced in the background, for the trees too large to be written while the user waits.
 * A request is a small file of a private folder; the periodic task of CollectiveAccess (command line, no page
 * time limit) writes the document, then the user downloads it from the list of his or her exports.
 */
require_once(__DIR__.'/ArchivesEad.php');

class ArchivesEadJobs {
	# -------------------------------------------------------
	/** A request left "running" for longer than this was cut short: it is reported as failed */
	const STALE_SECONDS = 3600;
	# -------------------------------------------------------
	/** Private folder of the requests and of the documents; null when it cannot be written */
	public static function dir() : ?string {
		$dir = __CA_APP_DIR__.'/tmp/archives_ead';
		if (!is_dir($dir)) { @mkdir($dir, 0770, true); }
		if (!is_dir($dir) || is_link($dir) || !is_writable($dir)) { return null; }
		if (!file_exists($dir.'/.htaccess')) { @file_put_contents($dir.'/.htaccess', "Require all denied\n"); }
		return $dir;
	}
	# -------------------------------------------------------
	/** Number of records under a record */
	public static function countUnder(int $object_id) : int {
		$o_db = new Db(); $count = 0; $level = [$object_id];
		for($depth = 0; sizeof($level) && ($depth < 100); $depth++) {
			$next = [];
			foreach(array_chunk($level, 2000) as $chunk) {
				$qr = $o_db->query("SELECT object_id FROM ca_objects WHERE parent_id IN (?) AND deleted = 0", [$chunk]);
				while($qr->nextRow()) { $next[] = (int)$qr->get('object_id'); }
			}
			$count += sizeof($next); $level = $next;
		}
		return $count;
	}
	# -------------------------------------------------------
	private static function path(string $id, string $extension='json') : ?string {
		if (!preg_match('!^[a-f0-9]{24}$!', $id) || !($dir = self::dir())) { return null; }
		return $dir.'/'.$id.'.'.$extension;
	}
	# -------------------------------------------------------
	public static function save(array $job) : bool {
		if (!($path = self::path((string)$job['id']))) { return false; }
		return (@file_put_contents($path.'.tmp', json_encode($job)) !== false) && @rename($path.'.tmp', $path);
	}
	# -------------------------------------------------------
	public static function find(string $id) : ?array {
		if (!($path = self::path($id)) || !is_file($path)) { return null; }
		$job = json_decode((string)@file_get_contents($path), true);
		return (is_array($job) && (($job['id'] ?? '') === $id)) ? $job : null;
	}
	# -------------------------------------------------------
	/** Every request, the latest first */
	public static function all() : array {
		if (!($dir = self::dir())) { return []; }
		$jobs = [];
		foreach(glob($dir.'/*.json') ?: [] as $file) { if ($job = self::find(basename($file, '.json'))) { $jobs[] = $job; } }
		usort($jobs, fn($a, $b) => (int)$b['asked_on'] <=> (int)$a['asked_on']);
		return $jobs;
	}
	# -------------------------------------------------------
	/** Path of the document of a request that is done; null otherwise */
	public static function document(array $job) : ?string {
		$path = self::path((string)$job['id'], 'xml');
		return (($job['status'] ?? '') === 'done') && $path && is_file($path) ? $path : null;
	}
	# -------------------------------------------------------
	/** Asks for an export; a request of the same user for the same record and format that is still waiting or running is returned instead */
	public static function queue(int $object_id, string $format, int $user_id, string $idno, int $records) : ?array {
		foreach(self::all() as $job) {
			if (((int)$job['object_id'] === $object_id) && ($job['format'] === $format) && ((int)$job['user_id'] === $user_id) && in_array($job['status'], ['queued', 'running'], true)) { return $job; }
		}
		$job = ['id' => bin2hex(random_bytes(12)), 'object_id' => $object_id, 'format' => $format, 'user_id' => $user_id, 'idno' => $idno, 'records' => $records,
			'status' => 'queued', 'asked_on' => time(), 'started_on' => null, 'finished_on' => null, 'written' => 0, 'size' => 0, 'message' => ''];
		return self::save($job) ? $job : null;
	}
	# -------------------------------------------------------
	/**
	 * Called by the periodic task: reports the requests cut short, removes the documents kept long enough,
	 * then writes the document of the oldest request waiting. Returns the request handled, or null.
	 */
	public static function runNext(ArchivesEad $o_ead, int $keep_hours) : ?array {
		$next = null;
		foreach(array_reverse(self::all()) as $job) {
			if (($job['status'] === 'running') && ((time() - (int)$job['started_on']) > self::STALE_SECONDS)) {
				$job['status'] = 'error'; $job['message'] = 'interrupted'; $job['finished_on'] = time(); self::save($job);
				@unlink((string)self::path($job['id'], 'xml.part'));
			}
			if (in_array($job['status'], ['done', 'error'], true) && ((time() - (int)($job['finished_on'] ?: $job['asked_on'])) > ($keep_hours * 3600))) {
				foreach(['json', 'xml', 'xml.part'] as $extension) { @unlink((string)self::path($job['id'], $extension)); }
				continue;
			}
			if (!$next && ($job['status'] === 'queued')) { $next = $job; }
		}
		if (!$next) { return null; }
		$job = $next;
		$job['status'] = 'running'; $job['started_on'] = time(); self::save($job);
		$part = self::path($job['id'], 'xml.part'); $final = self::path($job['id'], 'xml');
		$handle = $part ? @fopen($part, 'w') : null;
		if (!$handle) { $job['status'] = 'error'; $job['message'] = 'work folder not writable'; $job['finished_on'] = time(); self::save($job); return $job; }
		// what the user who asked may not read is left out, as in the export sent at once
		$t_user = new ca_users((int)$job['user_id']);
		$written = 0; $error = null;
		$count = $o_ead->stream((string)$job['format'], (int)$job['object_id'], function(string $piece) use ($handle, &$written, &$job) {
			fwrite($handle, $piece);
			if ((strncmp($piece, '<c', 2) === 0) && ((++$written % 250) === 0)) { $job['written'] = $written; self::save($job); }
		}, function(int $id) use ($t_user) {
			$t_child = new ca_objects($id);
			return $t_child->getPrimaryKey() && $t_user->getPrimaryKey() && $t_child->isReadable($t_user);
		}, $error);
		fclose($handle);
		$job['finished_on'] = time();
		if (($count === null) || !@rename($part, $final)) {
			@unlink($part);
			$job['status'] = 'error'; $job['message'] = (string)($error ?: 'the document could not be written');
		} else {
			$job['status'] = 'done'; $job['written'] = (int)$count; $job['size'] = (int)filesize($final);
		}
		self::save($job);
		caLogEvent(($job['status'] === 'done') ? 'INFO' : 'ERR', 'archives: EAD export '.$job['idno'].' ('.$job['format'].'), '.$job['status'].', '.$job['written'].' components, '.($job['finished_on'] - $job['started_on']).' s', 'ArchivesEadJobs::runNext');
		return $job;
	}
	# -------------------------------------------------------
}
