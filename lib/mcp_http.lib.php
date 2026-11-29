<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    lib/mcp_http.lib.php
 * \ingroup mcp
 * \brief   HTTP helpers of the public endpoints.
 */

/**
 * Send a JSON response and stop.
 *
 * @param  int        $status  HTTP status
 * @param  array|null $payload Body (null: empty body)
 * @param  string[]   $headers Extra headers
 * @return void
 */
function mcp_http_json($status, $payload = null, $headers = array())
{
	http_response_code($status);
	header('Cache-Control: no-store');
	header('Pragma: no-cache');
	foreach ($headers as $h) {
		header($h);
	}
	if ($payload === null) {
		header('Content-Type: text/plain; charset=utf-8');
	} else {
		header('Content-Type: application/json; charset=utf-8');
		echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	}
	exit;
}

/**
 * OAuth error response (RFC 6749 section 5.2).
 *
 * @param  int      $status      HTTP status
 * @param  string   $error       Error code
 * @param  string   $description Description
 * @param  string[] $headers     Extra headers
 * @return void
 */
function mcp_http_oauth_error($status, $error, $description, $headers = array())
{
	mcp_http_json($status, array('error' => $error, 'error_description' => $description), $headers);
}

/**
 * CORS headers for endpoints called from a browser (no cookies are used). Answers preflight requests.
 *
 * @param  string $methods Allowed methods
 * @return void
 */
function mcp_http_cors($methods = 'GET, POST, OPTIONS')
{
	header('Access-Control-Allow-Origin: *');
	header('Access-Control-Allow-Methods: '.$methods);
	header('Access-Control-Allow-Headers: Authorization, Content-Type, MCP-Protocol-Version, Mcp-Session-Id');
	header('Access-Control-Max-Age: 86400');
	if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
		http_response_code(204);
		exit;
	}
}

/**
 * Parameters of a POST request, form-encoded or JSON.
 *
 * @return array
 */
function mcp_http_post_params()
{
	$type = isset($_SERVER['CONTENT_TYPE']) ? strtolower($_SERVER['CONTENT_TYPE']) : '';
	$raw = file_get_contents('php://input');
	if (strpos($type, 'application/json') !== false) {
		$data = json_decode($raw, true);
		return is_array($data) ? $data : array();
	}
	$data = array();
	parse_str((string) $raw, $data);
	return $data;
}

/**
 * Client credentials from HTTP Basic auth, if any.
 *
 * @return array|null array(client_id, client_secret)
 */
function mcp_http_basic_credentials()
{
	$auth = '';
	if (!empty($_SERVER['HTTP_AUTHORIZATION'])) {
		$auth = $_SERVER['HTTP_AUTHORIZATION'];
	} elseif (!empty($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
		$auth = $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
	} elseif (!empty($_SERVER['PHP_AUTH_USER'])) {
		return array($_SERVER['PHP_AUTH_USER'], isset($_SERVER['PHP_AUTH_PW']) ? $_SERVER['PHP_AUTH_PW'] : '');
	}
	if (preg_match('/^Basic\s+(\S+)$/i', trim($auth), $m)) {
		$decoded = base64_decode($m[1], true);
		if ($decoded !== false && strpos($decoded, ':') !== false) {
			list($id, $secret) = explode(':', $decoded, 2);
			return array(urldecode($id), urldecode($secret));
		}
	}
	return null;
}

/**
 * URLs of the module.
 *
 * @return array{issuer:string,oauth:string,resource:string,resource_metadata:string}
 */
function mcp_http_urls()
{
	// Remove a default port (some hosts, e.g. OVH, make Dolibarr build "https://host:443/..."):
	// the URLs must match exactly the one typed in the client.
	$issuer = rtrim(preg_replace(array('#^(https://[^/:]+):443(?=/|$)#i', '#^(http://[^/:]+):80(?=/|$)#i'), '$1', dol_buildpath('/mcp', 2)), '/');
	return array(
		'issuer' => $issuer,
		'oauth' => $issuer.'/oauth',
		'resource' => $issuer.'/mcp.php',
		'resource_metadata' => $issuer.'/oauth/resource.php',
	);
}
