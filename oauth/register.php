<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    oauth/register.php
 * \ingroup mcp
 * \brief   OAuth dynamic client registration (RFC 7591).
 *
 * Registering a client gives no access: a Dolibarr user must still log in and approve it on authorize.php.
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
if (empty($req)) {
	mcp_http_oauth_error(400, 'invalid_client_metadata', 'The body must be a JSON object with the client metadata');
}

$redirectUris = isset($req['redirect_uris']) ? $req['redirect_uris'] : null;
if (!is_array($redirectUris) || empty($redirectUris) || count($redirectUris) > 10) {
	mcp_http_oauth_error(400, 'invalid_client_metadata', 'redirect_uris must be a non-empty array (at most 10)');
}
$allowed = array_filter(array_map('trim', explode(',', getDolGlobalString('MCP_OAUTH_ALLOWED_REDIRECTS'))));
foreach ($redirectUris as $uri) {
	if (!McpOAuthUtil::isAcceptableRedirectUri($uri, $allowed)) {
		mcp_http_oauth_error(400, 'invalid_redirect_uri', 'Redirect URI not accepted: '.(is_string($uri) ? $uri : '?'));
	}
}

$authMethod = isset($req['token_endpoint_auth_method']) ? (string) $req['token_endpoint_auth_method'] : 'none';
if (!in_array($authMethod, array('none', 'client_secret_post', 'client_secret_basic'), true)) {
	mcp_http_oauth_error(400, 'invalid_client_metadata', 'Unsupported token_endpoint_auth_method');
}
$grantTypes = isset($req['grant_types']) && is_array($req['grant_types']) ? $req['grant_types'] : array('authorization_code', 'refresh_token');
foreach ($grantTypes as $gt) {
	if (!in_array($gt, array('authorization_code', 'refresh_token'), true)) {
		mcp_http_oauth_error(400, 'invalid_client_metadata', 'Unsupported grant type: '.$gt);
	}
}
$name = isset($req['client_name']) && is_string($req['client_name']) ? trim(dol_string_nohtmltag($req['client_name'])) : '';
if ($name === '') {
	$name = (string) parse_url($redirectUris[0], PHP_URL_HOST);
}

$oauth = new McpOAuth($db);
$client = $oauth->registerClient($name, $redirectUris, $authMethod, $conf->entity);
if (!$client) {
	dol_syslog('MCP OAuth registration failed: '.$oauth->error, LOG_ERR);
	mcp_http_oauth_error(500, 'server_error', 'Could not register the client');
}
dol_syslog('MCP OAuth client registered: '.$name.' ('.$client['client_id'].')', LOG_INFO);

$response = array(
	'client_id' => $client['client_id'],
	'client_id_issued_at' => dol_now(),
	'client_name' => $name,
	'redirect_uris' => array_values($redirectUris),
	'grant_types' => array_values($grantTypes),
	'response_types' => array('code'),
	'token_endpoint_auth_method' => $authMethod,
	'scope' => McpOAuthUtil::SCOPE,
);
if ($client['client_secret'] !== null) {
	$response['client_secret'] = $client['client_secret'];
	$response['client_secret_expires_at'] = 0;
}
mcp_http_json(201, $response);
