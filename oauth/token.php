<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    oauth/token.php
 * \ingroup mcp
 * \brief   OAuth token endpoint: authorization_code (with PKCE) and refresh_token grants.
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
	mcp_http_oauth_error(401, 'invalid_client', 'Unknown client or bad credentials', array('WWW-Authenticate: Basic realm="Dolibarr MCP"'));
}

$grant = isset($req['grant_type']) ? (string) $req['grant_type'] : '';
if ($grant === 'authorization_code') {
	$code = isset($req['code']) ? (string) $req['code'] : '';
	$redirectUri = isset($req['redirect_uri']) ? (string) $req['redirect_uri'] : '';
	$verifier = isset($req['code_verifier']) ? (string) $req['code_verifier'] : '';
	if ($code === '' || $verifier === '') {
		mcp_http_oauth_error(400, 'invalid_request', 'code and code_verifier are required');
	}
	$result = $oauth->exchangeCode($client, $code, $redirectUri, $verifier);
} elseif ($grant === 'refresh_token') {
	$refresh = isset($req['refresh_token']) ? (string) $req['refresh_token'] : '';
	if ($refresh === '') {
		mcp_http_oauth_error(400, 'invalid_request', 'refresh_token is required');
	}
	$result = $oauth->refresh($client, $refresh);
} else {
	mcp_http_oauth_error(400, 'unsupported_grant_type', 'Supported grant types: authorization_code, refresh_token');
}

if (isset($result['error'])) {
	dol_syslog('MCP OAuth token refused for client '.$client->client_id.': '.$result['error_description'], LOG_NOTICE);
	mcp_http_json($result['error'] === 'server_error' ? 500 : 400, $result);
}
mcp_http_json(200, $result);
