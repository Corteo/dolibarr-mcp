<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    admin/setup.php
 * \ingroup mcp
 * \brief   Setup page of the module MCP: options and access keys.
 */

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
if (!$res && file_exists("../../main.inc.php")) {
	$res = @include "../../main.inc.php";
}
if (!$res && file_exists("../../../main.inc.php")) {
	$res = @include "../../../main.inc.php";
}
if (!$res) {
	die("Include of main fails");
}

require_once DOL_DOCUMENT_ROOT."/core/lib/admin.lib.php";
dol_include_once('/mcp/lib/mcp.lib.php');
mcp_ensure_install($db);
dol_include_once('/mcp/class/McpKey.class.php');
dol_include_once('/mcp/class/McpOAuth.class.php');
dol_include_once('/mcp/class/McpCallLog.class.php');
dol_include_once('/mcp/lib/mcp_http.lib.php');

/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var Translate $langs
 * @var User $user
 */

$langs->loadLangs(array("admin", "users", "mcp@mcp"));

if (!$user->admin) {
	accessforbidden();
}

$action = GETPOST('action', 'aZ09');
$keyManager = new McpKey($db);
$oauth = new McpOAuth($db);
$newClearKey = '';

/*
 * Actions
 */

if ($action == 'setoptions') {
	$error = 0;
	if (dolibarr_set_const($db, 'MCP_READONLY', GETPOSTINT('MCP_READONLY') ? '1' : '0', 'chaine', 0, '', $conf->entity) < 0) {
		$error++;
	}
	if (dolibarr_set_const($db, 'MCP_ALLOWED_ORIGINS', GETPOST('MCP_ALLOWED_ORIGINS', 'alphanohtml'), 'chaine', 0, '', $conf->entity) < 0) {
		$error++;
	}
	if (dolibarr_set_const($db, 'MCP_OAUTH_DISABLED', GETPOSTINT('MCP_OAUTH_ENABLED') ? '0' : '1', 'chaine', 0, '', $conf->entity) < 0) {
		$error++;
	}
	if (dolibarr_set_const($db, 'MCP_OAUTH_ALLOWED_REDIRECTS', GETPOST('MCP_OAUTH_ALLOWED_REDIRECTS', 'alphanohtml'), 'chaine', 0, '', $conf->entity) < 0) {
		$error++;
	}
	if (dolibarr_set_const($db, 'MCP_LOG_DISABLED', GETPOSTINT('MCP_LOG_ENABLED') ? '0' : '1', 'chaine', 0, '', $conf->entity) < 0) {
		$error++;
	}
	$retention = GETPOSTINT('MCP_LOG_RETENTION_DAYS');
	if (dolibarr_set_const($db, 'MCP_LOG_RETENTION_DAYS', (string) max(1, $retention), 'chaine', 0, '', $conf->entity) < 0) {
		$error++;
	}
	if ($error) {
		setEventMessages($langs->trans("Error"), null, 'errors');
	} else {
		setEventMessages($langs->trans("SetupSaved"), null, 'mesgs');
	}
	$action = '';
}

if ($action == 'createkey') {
	$fkUser = GETPOSTINT('fk_user');
	$label = GETPOST('label', 'alphanohtml');
	if ($fkUser <= 0) {
		setEventMessages($langs->trans("ErrorFieldRequired", $langs->transnoentitiesnoconv("User")), null, 'errors');
	} else {
		$newClearKey = $keyManager->create($fkUser, $label, $user, $conf->entity);
		if ($newClearKey === false) {
			setEventMessages($keyManager->error, null, 'errors');
			$newClearKey = '';
		}
	}
	$action = '';
}

if ($action == 'revokekey') {
	if ($keyManager->revoke(GETPOSTINT('id'), $conf->entity)) {
		setEventMessages($langs->trans("McpKeyRevoked"), null, 'mesgs');
	} else {
		setEventMessages($keyManager->error, null, 'errors');
	}
	$action = '';
}

if ($action == 'revokeoauth') {
	if ($oauth->revokeUserClient(GETPOSTINT('fk_user'), GETPOSTINT('fk_client'))) {
		setEventMessages($langs->trans("McpOAuthConnectionRevoked"), null, 'mesgs');
	} else {
		setEventMessages($oauth->error, null, 'errors');
	}
	$action = '';
}

/*
 * View
 */

$form = new Form($db);
$mcpUrls = mcp_http_urls();
$endpoint = $mcpUrls['resource'];

llxHeader('', $langs->trans("McpSetup"), '', '', 0, 0, '', '', '', 'mod-mcp page-admin_setup');

$linkback = '<a href="'.DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1">'.$langs->trans("BackToModuleList").'</a>';
print load_fiche_titre($langs->trans("McpSetup"), $linkback, 'title_setup');

$head = mcpAdminPrepareHead();
print dol_get_fiche_head($head, 'settings', $langs->trans("ModuleMcpName"), -1, 'technic');

print '<span class="opacitymedium">'.$langs->trans("McpSetupIntro").'</span><br><br>';

// Endpoint
print '<div class="div-table-responsive-no-min">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre"><td>'.$langs->trans("McpEndpoint").'</td></tr>';
print '<tr class="oddeven"><td>';
print '<input type="text" class="quatrevingtpercent" readonly value="'.dol_escape_htmltag($endpoint).'" onclick="this.select()"> ';
print '<br><span class="opacitymedium small">'.$langs->trans("McpEndpointHelp").'</span>';
if (!getDolGlobalInt('MCP_OAUTH_DISABLED')) {
	print '<br><span class="opacitymedium small">'.$langs->trans("McpEndpointOAuthHelp").'</span>';
}
print '</td></tr>';
print '</table>';
print '</div><br>';

// Options
print '<form method="POST" action="'.$_SERVER["PHP_SELF"].'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" value="setoptions">';
print '<div class="div-table-responsive-no-min">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre"><td>'.$langs->trans("Parameter").'</td><td>'.$langs->trans("Value").'</td></tr>';

print '<tr class="oddeven"><td>'.$langs->trans("McpReadOnly").'<br><span class="opacitymedium small">'.$langs->trans("McpReadOnlyHelp").'</span></td>';
print '<td>'.$form->selectyesno('MCP_READONLY', getDolGlobalInt('MCP_READONLY'), 1).'</td></tr>';

print '<tr class="oddeven"><td>'.$langs->trans("McpOAuthEnabled").'<br><span class="opacitymedium small">'.$langs->trans("McpOAuthEnabledHelp").'</span></td>';
print '<td>'.$form->selectyesno('MCP_OAUTH_ENABLED', getDolGlobalInt('MCP_OAUTH_DISABLED') ? 0 : 1, 1).'</td></tr>';

print '<tr class="oddeven"><td>'.$langs->trans("McpOAuthAllowedRedirects").'<br><span class="opacitymedium small">'.$langs->trans("McpOAuthAllowedRedirectsHelp").'</span></td>';
print '<td><input type="text" class="minwidth300" name="MCP_OAUTH_ALLOWED_REDIRECTS" value="'.dol_escape_htmltag(getDolGlobalString('MCP_OAUTH_ALLOWED_REDIRECTS')).'"></td></tr>';

print '<tr class="oddeven"><td>'.$langs->trans("McpAllowedOrigins").'<br><span class="opacitymedium small">'.$langs->trans("McpAllowedOriginsHelp").'</span></td>';
print '<td><input type="text" class="minwidth300" name="MCP_ALLOWED_ORIGINS" value="'.dol_escape_htmltag(getDolGlobalString('MCP_ALLOWED_ORIGINS')).'"></td></tr>';

print '<tr class="oddeven"><td>'.$langs->trans("McpLogEnabled").'<br><span class="opacitymedium small">'.$langs->trans("McpLogEnabledHelp").'</span></td>';
print '<td>'.$form->selectyesno('MCP_LOG_ENABLED', getDolGlobalInt('MCP_LOG_DISABLED') ? 0 : 1, 1).'</td></tr>';

print '<tr class="oddeven"><td>'.$langs->trans("McpLogRetention").'<br><span class="opacitymedium small">'.$langs->trans("McpLogRetentionHelp").'</span></td>';
print '<td><input type="number" min="1" class="width75" name="MCP_LOG_RETENTION_DAYS" value="'.((int) getDolGlobalInt('MCP_LOG_RETENTION_DAYS', McpCallLog::DEFAULT_RETENTION_DAYS)).'"> '.$langs->trans("days").'</td></tr>';

print '</table>';
print '</div>';
print '<div class="center"><input type="submit" class="button button-save" value="'.$langs->trans("Save").'"></div>';
print '</form><br>';

// New key shown once
if ($newClearKey !== '') {
	print '<div class="warning">';
	print '<strong>'.$langs->trans("McpKeyCreated").'</strong><br>';
	print '<input type="text" class="quatrevingtpercent" readonly value="'.dol_escape_htmltag($newClearKey).'" onclick="this.select()">';
	print '</div><br>';
}

// Keys
print load_fiche_titre($langs->trans("McpKeys"), '', '');

print '<form method="POST" action="'.$_SERVER["PHP_SELF"].'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" value="createkey">';
print '<div class="div-table-responsive-no-min">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre"><td>'.$langs->trans("Label").'</td><td>'.$langs->trans("User").'</td><td>'.$langs->trans("McpKeyPrefix").'</td>';
print '<td class="center">'.$langs->trans("DateCreation").'</td><td class="center">'.$langs->trans("McpLastUse").'</td><td class="center">'.$langs->trans("Status").'</td><td></td></tr>';

// Creation line
print '<tr class="oddeven">';
print '<td><input type="text" name="label" class="minwidth200" placeholder="'.dol_escape_htmltag($langs->trans("McpKeyLabelPlaceholder")).'"></td>';
print '<td>'.$form->select_dolusers($user->id, 'fk_user', 0, null, 0, '', '', (string) $conf->entity, 0, 0, '', 0, '', 'minwidth150').'</td>';
print '<td colspan="4"></td>';
print '<td class="right"><input type="submit" class="button small" value="'.$langs->trans("McpCreateKey").'"></td>';
print '</tr>';

$keys = $keyManager->fetchAll($conf->entity);
foreach ($keys as $k) {
	print '<tr class="oddeven">';
	print '<td>'.dol_escape_htmltag($k->label).'</td>';
	print '<td>'.dol_escape_htmltag($k->login).'</td>';
	print '<td><code>dmcp_'.dol_escape_htmltag($k->key_prefix).'_…</code></td>';
	print '<td class="center">'.dol_print_date($k->datec, 'dayhour').'</td>';
	print '<td class="center">'.($k->date_last_use ? dol_print_date($k->date_last_use, 'dayhour') : '').'</td>';
	print '<td class="center">'.($k->status == McpKey::STATUS_ACTIVE ? dolGetStatus($langs->trans("Enabled"), '', '', 'status4', 3) : dolGetStatus($langs->trans("McpRevoked"), '', '', 'status8', 3)).'</td>';
	print '<td class="right">';
	if ($k->status == McpKey::STATUS_ACTIVE) {
		print '<a class="reposition" href="'.$_SERVER["PHP_SELF"].'?action=revokekey&id='.((int) $k->rowid).'&token='.newToken().'">'.$langs->trans("McpRevoke").'</a>';
	}
	print '</td>';
	print '</tr>';
}
if (empty($keys)) {
	print '<tr class="oddeven"><td colspan="7"><span class="opacitymedium">'.$langs->trans("McpNoKey").'</span></td></tr>';
}

print '</table>';
print '</div>';
print '</form>';

// OAuth connections
print '<br>';
print load_fiche_titre($langs->trans("McpOAuthConnections"), '', '');
print '<div class="div-table-responsive-no-min">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre"><td>'.$langs->trans("McpOAuthClient").'</td><td>'.$langs->trans("User").'</td>';
print '<td class="center">'.$langs->trans("DateCreation").'</td><td class="center">'.$langs->trans("McpLastUse").'</td><td></td></tr>';
$connections = $oauth->fetchConnections($conf->entity);
foreach ($connections as $c) {
	print '<tr class="oddeven">';
	print '<td>'.dol_escape_htmltag($c->client_name).'</td>';
	print '<td>'.dol_escape_htmltag($c->login).'</td>';
	print '<td class="center">'.dol_print_date($c->datec, 'dayhour').'</td>';
	print '<td class="center">'.($c->date_last_use ? dol_print_date($c->date_last_use, 'dayhour') : '').'</td>';
	print '<td class="right"><a class="reposition" href="'.$_SERVER["PHP_SELF"].'?action=revokeoauth&fk_user='.((int) $c->fk_user).'&fk_client='.((int) $c->fk_client).'&token='.newToken().'">'.$langs->trans("McpRevoke").'</a></td>';
	print '</tr>';
}
if (empty($connections)) {
	print '<tr class="oddeven"><td colspan="5"><span class="opacitymedium">'.$langs->trans("McpOAuthNoConnection").'</span></td></tr>';
}
print '</table>';
print '</div>';

print dol_get_fiche_end();

llxFooter();
$db->close();
