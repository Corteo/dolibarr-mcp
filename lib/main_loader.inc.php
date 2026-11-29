<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    lib/main_loader.inc.php
 * \ingroup mcp
 * \brief   Load Dolibarr from a module entry point. Include it at the top level of the script.
 *
 * Set $mcpPublic = true before including it for a public JSON endpoint (no login, no session, no CSRF check).
 */

if (!empty($mcpPublic)) {
	foreach (array('NOCSRFCHECK', 'NOTOKENRENEWAL', 'NOREQUIREMENU', 'NOREQUIREHTML', 'NOREQUIREAJAX', 'NOLOGIN', 'NOSESSION', 'NODEFAULTVALUES', 'NOBROWSERNOTIF', 'NOSCANPOSTFORINJECTION') as $mcpConst) {
		if (!defined($mcpConst)) {
			define($mcpConst, '1');
		}
	}
	if (!empty($_SERVER['HTTP_DOLAPIENTITY']) && !defined('DOLENTITY')) {
		define('DOLENTITY', (int) $_SERVER['HTTP_DOLAPIENTITY']);
	}
}

$res = 0;
if (!$res && !empty($_SERVER["CONTEXT_DOCUMENT_ROOT"])) {
	$res = @include str_replace("..", "", $_SERVER["CONTEXT_DOCUMENT_ROOT"])."/main.inc.php";
}
// Walk up from the script path (keeps symlinks, so it finds the htdocs that serves the module), then from this file.
foreach (array(empty($_SERVER['SCRIPT_FILENAME']) ? '' : dirname($_SERVER['SCRIPT_FILENAME']), __DIR__) as $mcpDir) {
	for ($mcpI = 0; !$res && $mcpDir !== '' && $mcpI < 6; $mcpI++) {
		if (file_exists($mcpDir.'/main.inc.php') && file_exists($mcpDir.'/filefunc.inc.php')) {
			$res = @include $mcpDir.'/main.inc.php';
		}
		$mcpDir = dirname($mcpDir);
	}
}
if (!$res) {
	http_response_code(500);
	header('Content-Type: application/json; charset=utf-8');
	echo json_encode(array('error' => 'server_error', 'error_description' => 'Include of main.inc.php fails'));
	exit;
}

// Create what an update of the files brought (new tables, discovery rules), once per version.
dol_include_once('/mcp/lib/mcp.lib.php');
mcp_ensure_install($db);
