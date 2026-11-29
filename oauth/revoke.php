<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    oauth/revoke.php
 * \ingroup mcp
 * \brief   OAuth token revocation (RFC 7009).
 */

$mcpPublic = true;
require __DIR__.'/../lib/main_loader.inc.php';
dol_include_once('/mcp/lib/mcp_http.lib.php');
dol_include_once('/mcp/class/McpOAuth.class.php');

mcp_http_cors('POST, OPTIONS');
if (!isModEnabled('mcp') || getDolGlobalInt('MCP_OAUTH_DISABLED')) {
	mcp_http_oauth_error(404, 'not_found', 'OAuth is not enabled on this Dolibarr instance');
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
	mcp_http_json(405, null, array('Allow: POST'));
}

$req = mcp_http_post_params();
$basic = mcp_http_basic_credentials();
$clientId = $basic ? $basic[0] : (isset($req['client_id']) ? (string) $req['client_id'] : '');
$secret = $basic ? $basic[1] : (isset($req['client_secret']) ? (string) $req['client_secret'] : null);

$oauth = new McpOAuth($db);
$client = $oauth->getClient($clientId);
if (!$client || !$oauth->checkClientSecret($client, $secret)) {
	mcp_http_oauth_error(401, 'invalid_client', 'Unknown client or bad credentials');
}
if (!empty($req['token'])) {
	$oauth->revokeToken($client, (string) $req['token']);
}
mcp_http_json(200, array());
