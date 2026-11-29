<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    oauth/authorize.php
 * \ingroup mcp
 * \brief   OAuth authorization endpoint: the Dolibarr user logs in, then allows or denies the client.
 */

if (!defined('NOREQUIREMENU')) {
	define('NOREQUIREMENU', '1');
}
if (!defined('NOBROWSERNOTIF')) {
	define('NOBROWSERNOTIF', '1');
}
require __DIR__.'/../lib/main_loader.inc.php';
dol_include_once('/mcp/lib/mcp_http.lib.php');
dol_include_once('/mcp/class/McpOAuth.class.php');

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var Translate $langs
 * @var User $user
 */

$langs->loadLangs(array('main', 'mcp@mcp'));

/**
 * Show an error page (used when we cannot redirect safely to the client).
 *
 * @param  string $message Message
 * @return void
 */
function mcp_authorize_fail($message)
{
	global $langs;
	http_response_code(400);
	top_htmlhead('', $langs->trans('McpOAuthTitle'));
	print '<body class="body bodylogin"><div class="login_center center" style="max-width: 520px; margin: 60px auto;">';
	print '<div class="error">'.dol_escape_htmltag($message).'</div>';
	print '</div></body></html>';
	exit;
}

/**
 * Raw request parameter (validated by the code below, never printed without escaping).
 *
 * @param  string $name Name
 * @return string
 */
function mcp_authorize_param($name)
{
	$v = isset($_POST[$name]) ? $_POST[$name] : (isset($_GET[$name]) ? $_GET[$name] : '');
	return is_string($v) ? $v : '';
}

if (!isModEnabled('mcp') || getDolGlobalInt('MCP_OAUTH_DISABLED')) {
	mcp_authorize_fail('OAuth is not enabled on this Dolibarr instance');
}

$urls = mcp_http_urls();
$p = array();
foreach (array('client_id', 'redirect_uri', 'response_type', 'state', 'code_challenge', 'code_challenge_method', 'scope', 'resource') as $name) {
	$p[$name] = mcp_authorize_param($name);
}

// Errors before the redirect URI is trusted are shown here, never redirected (RFC 6749 section 4.1.2.1).
$oauth = new McpOAuth($db);
$client = $oauth->getClient($p['client_id']);
if (!$client || $client->entity !== (int) $conf->entity) {
	mcp_authorize_fail($langs->trans('McpOAuthUnknownClient'));
}
if ($p['redirect_uri'] === '' && count($client->redirect_uris) === 1) {
	$p['redirect_uri'] = $client->redirect_uris[0];
}
if (!McpOAuthUtil::redirectUriMatches($p['redirect_uri'], $client->redirect_uris)) {
	mcp_authorize_fail($langs->trans('McpOAuthBadRedirect'));
}

$redirectError = function ($error, $description) use ($p, $urls) {
	header('Location: '.McpOAuthUtil::appendQuery($p['redirect_uri'], array('error' => $error, 'error_description' => $description, 'state' => $p['state'], 'iss' => $urls['issuer'])));
	exit;
};
if ($p['response_type'] !== 'code') {
	$redirectError('unsupported_response_type', 'Only response_type=code is supported');
}
if ($p['code_challenge_method'] !== 'S256' || !McpOAuthUtil::isValidChallenge($p['code_challenge'])) {
	$redirectError('invalid_request', 'PKCE with code_challenge_method=S256 is required');
}
if ($p['resource'] !== '' && !McpOAuthUtil::resourceMatches($p['resource'], $urls['resource'])) {
	$redirectError('invalid_target', 'Unknown resource');
}
if ($p['scope'] !== '' && !in_array(McpOAuthUtil::SCOPE, preg_split('/\s+/', trim($p['scope'])), true)) {
	$redirectError('invalid_scope', 'Supported scope: '.McpOAuthUtil::SCOPE);
}

$action = GETPOST('action', 'aZ09');
$allowed = $user->admin || $user->hasRight('mcp', 'use');

if ($action === 'deny') {
	$redirectError('access_denied', 'The user denied the request');
}
if ($action === 'allow' && $allowed) {
	// The CSRF token of the form is checked by main.inc.php for POST requests.
	$code = $oauth->createCode($client, $user->id, $p['redirect_uri'], $p['code_challenge'], McpOAuthUtil::SCOPE, $p['resource'] !== '' ? $p['resource'] : $urls['resource']);
	if ($code === false) {
		dol_syslog('MCP OAuth code creation failed: '.$oauth->error, LOG_ERR);
		$redirectError('server_error', 'Could not create the authorization code');
	}
	dol_syslog('MCP OAuth: user '.$user->login.' allowed client '.$client->client_id, LOG_INFO);
	header('Location: '.McpOAuthUtil::appendQuery($p['redirect_uri'], array('code' => $code, 'state' => $p['state'], 'iss' => $urls['issuer'])));
	exit;
}

/*
 * View: consent page
 */

$host = (string) parse_url($p['redirect_uri'], PHP_URL_HOST);
top_htmlhead('', $langs->trans('McpOAuthTitle'));
print '<body class="body bodylogin">';
print '<div class="login_center center" style="max-width: 560px; margin: 50px auto; padding: 0 16px;">';
print '<div class="login_table_title center" style="margin-bottom: 20px;">'.dol_escape_htmltag(getDolGlobalString('MAIN_INFO_SOCIETE_NOM', 'Dolibarr')).'</div>';
print '<div class="login_table" style="padding: 24px; text-align: left;">';
print '<h2 style="margin-top: 0;">'.$langs->trans('McpOAuthTitle').'</h2>';
print '<p>'.$langs->trans('McpOAuthQuestion', '<strong>'.dol_escape_htmltag($client->client_name).'</strong>', '<strong>'.dol_escape_htmltag($host).'</strong>').'</p>';
print '<p>'.$langs->trans('McpOAuthAsUser', '<strong>'.dol_escape_htmltag($user->getFullName($langs)).' ('.dol_escape_htmltag($user->login).')</strong>').'</p>';
print '<ul>';
print '<li>'.$langs->trans('McpOAuthScopeRights').'</li>';
print '<li>'.(getDolGlobalInt('MCP_READONLY') ? $langs->trans('McpOAuthScopeReadOnly') : $langs->trans('McpOAuthScopeWrite')).'</li>';
print '<li>'.$langs->trans('McpOAuthScopeRevoke').'</li>';
print '</ul>';

if (!$allowed) {
	print '<div class="error">'.$langs->trans('McpOAuthNoRight').'</div>';
}

print '<form method="POST" action="'.dol_escape_htmltag($_SERVER['PHP_SELF']).'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
foreach ($p as $name => $value) {
	print '<input type="hidden" name="'.$name.'" value="'.dol_escape_htmltag($value).'">';
}
print '<div class="center" style="margin-top: 20px;">';
if ($allowed) {
	print '<button type="submit" name="action" value="allow" class="button">'.$langs->trans('McpOAuthAllow').'</button> ';
}
print '<button type="submit" name="action" value="deny" class="button button-cancel">'.$langs->trans('McpOAuthDeny').'</button>';
print '</div>';
print '</form>';
print '</div></div>';
print '</body></html>';
$db->close();
