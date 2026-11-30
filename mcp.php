<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    mcp.php
 * \ingroup mcp
 * \brief   MCP endpoint (Streamable HTTP transport, JSON responses).
 *
 * URL: https://your-dolibarr/custom/mcp/mcp.php
 * Auth: header "Authorization: Bearer <token>", with a key created in the setup (dmcp_...) or an OAuth access token (dmcpat_...).
 *       "X-Mcp-Key: dmcp_..." also works when the web server strips Authorization.
 * Multi-company: send the header "DOLAPIENTITY: <id>" to work in another entity, as with the REST API.
 */

if (!defined('NOCSRFCHECK')) {
	define('NOCSRFCHECK', '1');
}
if (!defined('NOTOKENRENEWAL')) {
	define('NOTOKENRENEWAL', '1');
}
if (!defined('NOREQUIREMENU')) {
	define('NOREQUIREMENU', '1');
}
if (!defined('NOREQUIREHTML')) {
	define('NOREQUIREHTML', '1');
}
if (!defined('NOREQUIREAJAX')) {
	define('NOREQUIREAJAX', '1');
}
if (!defined('NOLOGIN')) {
	define('NOLOGIN', '1');
}
if (!defined('NOSESSION')) {
	define('NOSESSION', '1');
}
if (!defined('NODEFAULTVALUES')) {
	define('NODEFAULTVALUES', '1');
}
if (!defined('NOSCANPOSTFORINJECTION')) {
	define('NOSCANPOSTFORINJECTION', '1'); // The body is JSON read from php://input, $_POST is never used
}
if (!defined('NOBROWSERNOTIF')) {
	define('NOBROWSERNOTIF', '1');
}
if (!empty($_SERVER['HTTP_DOLAPIENTITY'])) {
	define('DOLENTITY', (int) $_SERVER['HTTP_DOLAPIENTITY']);
}

// Load Dolibarr environment
$res = 0;
if (!$res && !empty($_SERVER["CONTEXT_DOCUMENT_ROOT"])) {
	$res = @include str_replace("..", "", $_SERVER["CONTEXT_DOCUMENT_ROOT"])."/main.inc.php";
}
$tmp = empty($_SERVER['SCRIPT_FILENAME']) ? '' : $_SERVER['SCRIPT_FILENAME'];
$tmp2 = realpath(__FILE__);
$i = strlen($tmp) - 1;
$j = strlen($tmp2) - 1;
while ($i > 0 && $j > 0 && isset($tmp[$i]) && isset($tmp2[$j]) && $tmp[$i] == $tmp2[$j]) {
	$i--;
	$j--;
}
if (!$res && $i > 0 && file_exists(substr($tmp, 0, ($i + 1))."/main.inc.php")) {
	$res = @include substr($tmp, 0, ($i + 1))."/main.inc.php";
}
if (!$res && $i > 0 && file_exists(dirname(substr($tmp, 0, ($i + 1)))."/main.inc.php")) {
	$res = @include dirname(substr($tmp, 0, ($i + 1)))."/main.inc.php";
}
if (!$res && file_exists("../main.inc.php")) {
	$res = @include "../main.inc.php";
}
if (!$res && file_exists("../../main.inc.php")) {
	$res = @include "../../main.inc.php";
}
if (!$res) {
	http_response_code(500);
	header('Content-Type: application/json; charset=utf-8');
	echo json_encode(array('jsonrpc' => '2.0', 'id' => null, 'error' => array('code' => -32603, 'message' => 'Include of main.inc.php fails')));
	exit;
}

require_once DOL_DOCUMENT_ROOT.'/user/class/user.class.php';
dol_include_once('/mcp/lib/mcp.lib.php');
dol_include_once('/mcp/class/McpServer.class.php');
dol_include_once('/mcp/class/McpKey.class.php');
dol_include_once('/mcp/class/McpOAuth.class.php');
dol_include_once('/mcp/class/McpCallLog.class.php');
dol_include_once('/mcp/lib/mcp_http.lib.php');

mcp_ensure_install($db);

/**
 * Send a JSON response and stop.
 *
 * @param  int        $status  HTTP status
 * @param  array|null $payload Body (null for an empty body)
 * @param  array      $headers Extra headers
 * @return void
 */
function mcp_send($status, $payload = null, $headers = array())
{
	http_response_code($status);
	if ($payload === null) {
		header('Content-Type: text/plain; charset=utf-8');
	}
	foreach ($headers as $h) {
		header($h);
	}
	if ($payload !== null) {
		header('Content-Type: application/json; charset=utf-8');
		echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	}
	exit;
}

/**
 * Send a JSON-RPC error outside of the protocol handler (auth, transport).
 *
 * @param  int    $status  HTTP status
 * @param  int    $code    JSON-RPC error code
 * @param  string $message Message
 * @param  array  $headers Extra headers
 * @return void
 */
function mcp_fail($status, $code, $message, $headers = array())
{
	mcp_send($status, array('jsonrpc' => '2.0', 'id' => null, 'error' => array('code' => $code, 'message' => $message)), $headers);
}

/**
 * Read the access key from the request headers.
 *
 * @return string
 */
function mcp_read_key()
{
	$auth = '';
	if (!empty($_SERVER['HTTP_AUTHORIZATION'])) {
		$auth = $_SERVER['HTTP_AUTHORIZATION'];
	} elseif (!empty($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
		$auth = $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
	} elseif (function_exists('getallheaders')) {
		foreach (getallheaders() as $name => $value) {
			if (strtolower($name) === 'authorization') {
				$auth = $value;
			}
		}
	}
	if (preg_match('/^Bearer\s+(\S+)$/i', trim($auth), $m)) {
		return $m[1];
	}
	if (!empty($_SERVER['HTTP_X_MCP_KEY'])) {
		return trim($_SERVER['HTTP_X_MCP_KEY']);
	}
	return '';
}

if (!isModEnabled('mcp')) {
	mcp_fail(404, -32601, 'The MCP module is not enabled on this Dolibarr instance');
}

// Browser based clients (e.g. MCP inspector) need CORS. No cookie is used, the token is in a header.
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Authorization, Content-Type, MCP-Protocol-Version, Mcp-Session-Id, X-Mcp-Key, DOLAPIENTITY');
header('Access-Control-Expose-Headers: WWW-Authenticate, Mcp-Session-Id');
header('Access-Control-Allow-Methods: POST, OPTIONS');

// Transport: only POST carries messages. We do not open SSE streams (GET) nor manage sessions (DELETE).
$method = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '';
if ($method === 'OPTIONS') {
	mcp_send(204);
}
if ($method !== 'POST') {
	mcp_send(405, null, array('Allow: POST'));
}

// Optional Origin allowlist (protection against DNS rebinding from a browser).
$allowedOrigins = array_filter(array_map('trim', explode(',', getDolGlobalString('MCP_ALLOWED_ORIGINS'))));
if (!empty($_SERVER['HTTP_ORIGIN']) && !empty($allowedOrigins) && !in_array($_SERVER['HTTP_ORIGIN'], $allowedOrigins, true)) {
	mcp_fail(403, -32600, 'Origin not allowed');
}

$protocolHeader = isset($_SERVER['HTTP_MCP_PROTOCOL_VERSION']) ? trim($_SERVER['HTTP_MCP_PROTOCOL_VERSION']) : '';
if ($protocolHeader !== '' && !in_array($protocolHeader, McpServer::SUPPORTED_PROTOCOL_VERSIONS, true)) {
	mcp_fail(400, -32600, 'Unsupported MCP-Protocol-Version: '.$protocolHeader);
}

// Authentication: OAuth access token (claude.ai connectors) or access key (Claude Code, Claude Desktop...).
$oauthEnabled = !getDolGlobalInt('MCP_OAUTH_DISABLED');
if ($oauthEnabled) {
	$urls = mcp_http_urls();
	$wwwAuth = array('WWW-Authenticate: Bearer realm="Dolibarr MCP", resource_metadata="'.$urls['resource_metadata'].'", scope="'.McpOAuthUtil::SCOPE.'"');
	$wwwAuthInvalid = array('WWW-Authenticate: Bearer realm="Dolibarr MCP", error="invalid_token", resource_metadata="'.$urls['resource_metadata'].'"');
} else {
	$wwwAuth = array('WWW-Authenticate: Bearer realm="Dolibarr MCP"');
	$wwwAuthInvalid = $wwwAuth;
}
$clearKey = mcp_read_key();
if ($clearKey === '') {
	mcp_fail(401, -32001, 'Missing access key. Send the header "Authorization: Bearer <key>". Keys are created in the MCP module setup.', $wwwAuth);
}

if (strpos($clearKey, McpOAuth::ACCESS_PREFIX) === 0) {
	$oauth = new McpOAuth($db);
	$key = $oauthEnabled ? $oauth->authenticate($clearKey) : false;
	if (!$key) {
		dol_syslog('MCP authentication failed (unknown, expired or revoked OAuth token)', LOG_NOTICE);
		mcp_fail(401, -32001, 'Invalid, expired or revoked access token', $wwwAuthInvalid);
	}
} else {
	$keyManager = new McpKey($db);
	$key = $keyManager->authenticate($clearKey);
	if (!$key) {
		dol_syslog('MCP authentication failed (unknown or revoked key)', LOG_NOTICE);
		mcp_fail(401, -32001, 'Invalid or revoked access key', $wwwAuthInvalid);
	}
}
if ($key['entity'] !== (int) $conf->entity) {
	mcp_fail(401, -32001, 'This key belongs to entity '.$key['entity'].'. Send the header "DOLAPIENTITY: '.$key['entity'].'".', $wwwAuthInvalid);
}

$fuser = new User($db);
if ($fuser->fetch($key['fk_user']) <= 0) {
	mcp_fail(401, -32001, 'The user of this key does not exist anymore', $wwwAuth);
}
$userStatus = isset($fuser->status) ? $fuser->status : $fuser->statut;
if ((int) $userStatus !== 1) {
	mcp_fail(401, -32001, 'The user of this key is disabled', $wwwAuth);
}
$now = dol_now();
if ((!empty($fuser->datestartvalidity) && $fuser->datestartvalidity > $now) || (!empty($fuser->dateendvalidity) && $fuser->dateendvalidity < $now)) {
	mcp_fail(401, -32001, 'The user of this key is outside its validity dates', $wwwAuth);
}
$fuser->loadRights();
if (!$fuser->admin && !$fuser->hasRight('mcp', 'use')) {
	mcp_fail(403, -32001, 'The user of this key does not have the permission "Use the MCP server"');
}

// From here, Dolibarr code runs as this user.
$user = $fuser;
$langs->setDefaultLang(empty($user->conf->MAIN_LANG_DEFAULT) ? getDolGlobalString('MAIN_LANG_DEFAULT', 'auto') : $user->conf->MAIN_LANG_DEFAULT);
$langs->loadLangs(array('main', 'products', 'stocks'));

$context = new McpContext($db, $user, getDolGlobalInt('MCP_READONLY') == 1);

// Journal of the tool calls, shown in the module setup (tab "Call log").
$recorder = null;
if (!getDolGlobalInt('MCP_LOG_DISABLED')) {
	$callLog = new McpCallLog($db);
	$authType = isset($key['fk_client']) ? 'oauth' : 'key';
	$recorder = function ($call) use ($callLog, $user, $key, $authType, $conf) {
		$callLog->record(array_merge($call, array(
			'entity' => $conf->entity,
			'fk_user' => $user->id,
			'login' => $user->login,
			'auth_type' => $authType,
			'fk_key' => $authType === 'key' ? $key['rowid'] : null,
			'fk_oauth_client' => $authType === 'oauth' ? $key['fk_client'] : null,
			'ip' => getUserRemoteIP(),
		)));
		if (mt_rand(1, 100) === 1) {
			$callLog->purge($conf->entity, getDolGlobalInt('MCP_LOG_RETENTION_DAYS', McpCallLog::DEFAULT_RETENTION_DAYS));
		}
	};
}

$server = new McpServer(
	mcp_build_registry(),
	$context,
	MCP_VERSION,
	mcp_instructions(),
	function ($level, $message) {
		dol_syslog($message, $level === 'error' ? LOG_ERR : LOG_INFO);
	},
	$recorder
);

$response = $server->handleRaw(file_get_contents('php://input'));

if ($response === null) {
	mcp_send(202);
}
mcp_send(200, $response);
