<?php
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/../bootstrap_aspen.php';
require_once ROOT_DIR . '/sys/CronLogEntry.php';
require_once ROOT_DIR . '/sys/Covers/CloudFlareCachePurger.php';

/**
 * Purges the Cloudflare cache for covers changed by background processes.
 * A row in cover_purge_queue means "needs a purge"; it is deleted once purge.
 */
global $aspen_db;

$cronLogEntry = new CronLogEntry();
$cronLogEntry->startTime = time();
$cronLogEntry->name = 'Purge Cover Cache';
$cronLogEntry->insert();

$batchSize = CloudFlareCachePurger::MAX_TAGS_PER_CALL;
$cacheLifetime = 14 * 24 * 60 * 60; //14 days 

// Any rows that are older than 14 days are already expired, can be deleted directly
$aspen_db->exec('DELETE FROM cover_purge_queue WHERE dateAdded < ' . (time() - $cacheLifetime));

$selectStmt = $aspen_db->prepare("SELECT id, recordType, recordId, dateAdded FROM cover_purge_queue ORDER BY id LIMIT $batchSize");
$deleteStmt = $aspen_db->prepare('DELETE FROM cover_purge_queue WHERE id = ? AND dateAdded <= ?');

$numPurged = 0;
$failed = false;

while (true) {
	$selectStmt->execute();
	$rows = $selectStmt->fetchAll(PDO::FETCH_ASSOC);
	if (empty($rows)) {
		break;
	}

	$covers = [];
	foreach ($rows as $row) {
		$covers[] = [$row['recordType'], $row['recordId']];
	}
	if (!CloudFlareCachePurger::purgeCovers($covers)) {
		$failed = true;
		break;
	}

	foreach ($rows as $row) {
		$deleteStmt->execute([$row['id'], $row['dateAdded']]);
	}
	$numPurged += count($rows);
}

$cronLogEntry->notes = "Purged $numPurged covers.";
if ($failed) {
	$cronLogEntry->numErrors = 1;
	$cronLogEntry->notes .= ' Cloudflare purge failed, remaining covers will be retried on the next run.';
}
$cronLogEntry->endTime = time();
$cronLogEntry->update();