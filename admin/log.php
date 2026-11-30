<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    admin/log.php
 * \ingroup mcp
 * \brief   Journal of the MCP tool calls (tab "Call log" of the module setup).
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

require_once DOL_DOCUMENT_ROOT."/core/lib/admin.lib.php";
dol_include_once('/mcp/lib/mcp.lib.php');
mcp_ensure_install($db);
dol_include_once('/mcp/class/McpCallLog.class.php');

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
$filterUser = GETPOSTINT('search_user');
$filterTool = GETPOST('search_tool', 'aZ09');
$filterOutcome = GETPOST('search_outcome', 'aZ09');
$filterWrite = GETPOSTINT('search_write');
$limit = GETPOSTINT('limit') > 0 ? min(500, GETPOSTINT('limit')) : 50;
$page = max(0, GETPOSTINT('page'));
$offset = $limit * $page;
$log = new McpCallLog($db);

/*
 * Actions
 */

if ($action == 'purge') {
	$n = $log->purge($conf->entity, getDolGlobalInt('MCP_LOG_RETENTION_DAYS', McpCallLog::DEFAULT_RETENTION_DAYS));
	if ($n < 0) {
		setEventMessages($log->error, null, 'errors');
	} else {
		setEventMessages($langs->trans("McpLogPurged", $n), null, 'mesgs');
	}
	$action = '';
}
if ($action == 'confirm_clear' && GETPOST('confirm', 'alpha') == 'yes') {
	if ($log->clear($conf->entity)) {
		setEventMessages($langs->trans("McpLogCleared"), null, 'mesgs');
	} else {
		setEventMessages($log->error, null, 'errors');
	}
	$action = '';
}

/*
 * View
 */

$form = new Form($db);
llxHeader('', $langs->trans("McpCallLog"), '', '', 0, 0, '', '', '', 'mod-mcp page-admin_log');

$linkback = '<a href="'.DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1">'.$langs->trans("BackToModuleList").'</a>';
print load_fiche_titre($langs->trans("McpSetup"), $linkback, 'title_setup');

$head = mcpAdminPrepareHead();
print dol_get_fiche_head($head, 'log', $langs->trans("ModuleMcpName"), -1, 'technic');

if ($action == 'clear') {
	print $form->formconfirm($_SERVER["PHP_SELF"], $langs->trans("McpLogClear"), $langs->trans("McpLogClearConfirm"), 'confirm_clear', '', 0, 1);
}

if (getDolGlobalInt('MCP_LOG_DISABLED')) {
	print '<div class="warning">'.$langs->trans("McpLogDisabledWarning").'</div><br>';
} else {
	print '<span class="opacitymedium">'.$langs->trans("McpLogIntro", getDolGlobalInt('MCP_LOG_RETENTION_DAYS', McpCallLog::DEFAULT_RETENTION_DAYS)).'</span><br><br>';
}

$filters = array('fk_user' => $filterUser, 'tool' => $filterTool, 'outcome' => $filterOutcome, 'write_only' => $filterWrite);
$data = $log->fetchPage($conf->entity, $filters, $limit, $offset);
$param = '&limit='.$limit;
foreach (array('search_user' => $filterUser, 'search_tool' => $filterTool, 'search_outcome' => $filterOutcome, 'search_write' => $filterWrite) as $k => $v) {
	if (!empty($v)) {
		$param .= '&'.$k.'='.urlencode((string) $v);
	}
}

print '<form method="GET" action="'.$_SERVER["PHP_SELF"].'">';
print_barre_liste($langs->trans("McpCallLog"), $page, $_SERVER["PHP_SELF"], $param, '', '', '', count($data['rows']), $data['total'], 'technic', 0, '', '', $limit);

print '<div class="div-table-responsive">';
print '<table class="noborder centpercent">';

// Filters
print '<tr class="liste_titre_filter">';
print '<td></td>';
print '<td>'.$form->select_dolusers($filterUser ?: '', 'search_user', 1, null, 0, '', '', (string) $conf->entity, 0, 0, '', 0, '', 'maxwidth150').'</td>';
$tools = array();
foreach ($log->toolNames($conf->entity) as $t) {
	$tools[$t] = $t;
}
print '<td>'.$form->selectarray('search_tool', $tools, $filterTool, 1, 0, 0, '', 0, 0, 0, '', 'maxwidth200').'</td>';
$outcomes = array();
foreach (McpCallLog::OUTCOMES as $o) {
	$outcomes[$o] = $langs->trans('McpLogOutcome_'.$o);
}
print '<td>'.$form->selectarray('search_outcome', $outcomes, $filterOutcome, 1).'</td>';
print '<td><label><input type="checkbox" name="search_write" value="1"'.($filterWrite ? ' checked' : '').'> '.$langs->trans("McpLogWritesOnly").'</label></td>';
print '<td></td><td class="right">';
print '<input type="submit" class="button small" value="'.$langs->trans("Search").'"> ';
print '<a class="button small" href="'.$_SERVER["PHP_SELF"].'">'.$langs->trans("Reset").'</a>';
print '</td>';
print '</tr>';

print '<tr class="liste_titre">';
print '<td>'.$langs->trans("Date").'</td>';
print '<td>'.$langs->trans("User").'</td>';
print '<td>'.$langs->trans("McpLogTool").'</td>';
print '<td>'.$langs->trans("McpLogOutcome").'</td>';
print '<td>'.$langs->trans("McpLogArguments").'</td>';
print '<td>'.$langs->trans("McpLogVia").'</td>';
print '<td class="right">'.$langs->trans("McpLogDuration").'</td>';
print '</tr>';

if (empty($data['rows'])) {
	print '<tr class="oddeven"><td colspan="7"><span class="opacitymedium">'.$langs->trans("McpLogEmpty").'</span></td></tr>';
}
$badges = array('ok' => 'status4', 'error' => 'status8', 'failure' => 'status8', 'denied' => 'status1', 'invalid' => 'status1');
foreach ($data['rows'] as $row) {
	print '<tr class="oddeven">';
	print '<td class="nowraponall">'.dol_print_date($db->jdate($row->datec), 'dayhoursec', 'tzuserrel').'</td>';
	print '<td class="tdoverflowmax150">'.dol_escape_htmltag((string) $row->login).'</td>';
	print '<td class="nowraponall">'.dol_escape_htmltag($row->tool).($row->is_write ? ' <span class="badge badge-status1" title="'.dol_escape_htmltag($langs->trans("McpLogWrite")).'">✏️</span>' : '').'</td>';
	$badge = isset($badges[$row->outcome]) ? $badges[$row->outcome] : 'status0';
	print '<td>'.dolGetBadge($langs->trans('McpLogOutcome_'.$row->outcome), '', $badge);
	if ($row->message !== null && $row->message !== '') {
		print '<br><span class="small opacitymedium">'.dol_escape_htmltag(dol_trunc($row->message, 160)).'</span>';
	}
	print '</td>';
	$args = (string) $row->arguments;
	print '<td class="small" style="word-break: break-all; max-width: 420px;" title="'.dol_escape_htmltag($args).'">'.dol_escape_htmltag(dol_trunc($args, 200)).'</td>';
	$via = $row->auth_type === 'oauth' ? 'OAuth'.($row->client_name ? ' · '.$row->client_name : '') : $langs->trans("McpKeyPrefix").($row->fk_key ? ' #'.((int) $row->fk_key) : '');
	print '<td class="small nowraponall">'.dol_escape_htmltag($via).($row->ip ? '<br><span class="opacitymedium">'.dol_escape_htmltag($row->ip).'</span>' : '').'</td>';
	print '<td class="right nowraponall">'.($row->duration_ms !== null ? ((int) $row->duration_ms).' ms' : '').'</td>';
	print '</tr>';
}
print '</table>';
print '</div>';
print '</form>';

print '<div class="tabsAction">';
print '<a class="butAction" href="'.$_SERVER["PHP_SELF"].'?action=purge&token='.newToken().'">'.$langs->trans("McpLogPurge").'</a>';
print '<a class="butActionDelete" href="'.$_SERVER["PHP_SELF"].'?action=clear&token='.newToken().'">'.$langs->trans("McpLogClear").'</a>';
print '</div>';

print dol_get_fiche_end();

llxFooter();
$db->close();
