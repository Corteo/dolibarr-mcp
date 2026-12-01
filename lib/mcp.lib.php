<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    lib/mcp.lib.php
 * \ingroup mcp
 * \brief   Shared functions of the module MCP.
 */

if (!defined('MCP_VERSION')) {
	define('MCP_VERSION', '0.10.0');
}

/**
 * Build the registry with every tool of the module.
 * New tools are added here.
 *
 * @return McpToolRegistry
 */
function mcp_build_registry()
{
	require_once __DIR__.'/../class/McpToolRegistry.class.php';
	require_once __DIR__.'/../class/tools/DolibarrInfoTool.class.php';
	require_once __DIR__.'/../class/tools/ProduitsRechercherTool.class.php';
	require_once __DIR__.'/../class/tools/ProduitLireTool.class.php';
	require_once __DIR__.'/../class/tools/ProduitPrixTool.class.php';
	require_once __DIR__.'/../class/tools/StockLireTool.class.php';
	require_once __DIR__.'/../class/tools/CategoriesListerTool.class.php';
	require_once __DIR__.'/../class/tools/ProduitCreerTool.class.php';
	require_once __DIR__.'/../class/tools/ProduitModifierTool.class.php';
	require_once __DIR__.'/../class/tools/ProduitChangerPrixTool.class.php';
	require_once __DIR__.'/../class/tools/StockCorrigerTool.class.php';
	require_once __DIR__.'/../class/tools/ProduitClasserTool.class.php';
	require_once __DIR__.'/../class/tools/ProduitSupprimerTool.class.php';
	require_once __DIR__.'/../class/tools/TiersRechercherTool.class.php';
	require_once __DIR__.'/../class/tools/TiersLireTool.class.php';
	require_once __DIR__.'/../class/tools/TiersCreerTool.class.php';
	require_once __DIR__.'/../class/tools/TiersModifierTool.class.php';
	require_once __DIR__.'/../class/tools/ContactCreerTool.class.php';
	require_once __DIR__.'/../class/tools/ContactModifierTool.class.php';
	require_once __DIR__.'/../class/tools/DevisRechercherTool.class.php';
	require_once __DIR__.'/../class/tools/DevisLireTool.class.php';
	require_once __DIR__.'/../class/tools/DevisCreerTool.class.php';
	require_once __DIR__.'/../class/tools/DevisAjouterLignesTool.class.php';
	require_once __DIR__.'/../class/tools/DevisSupprimerLigneTool.class.php';
	require_once __DIR__.'/../class/tools/DevisValiderTool.class.php';
	require_once __DIR__.'/../class/tools/DevisCloturerTool.class.php';
	require_once __DIR__.'/../class/tools/CommandesRechercherTool.class.php';
	require_once __DIR__.'/../class/tools/CommandeLireTool.class.php';
	require_once __DIR__.'/../class/tools/CommandeCreerTool.class.php';
	require_once __DIR__.'/../class/tools/CommandeAjouterLignesTool.class.php';
	require_once __DIR__.'/../class/tools/CommandeSupprimerLigneTool.class.php';
	require_once __DIR__.'/../class/tools/CommandeValiderTool.class.php';
	require_once __DIR__.'/../class/tools/FacturesRechercherTool.class.php';
	require_once __DIR__.'/../class/tools/FactureLireTool.class.php';
	require_once __DIR__.'/../class/tools/FactureCreerTool.class.php';
	require_once __DIR__.'/../class/tools/FactureAjouterLignesTool.class.php';
	require_once __DIR__.'/../class/tools/FactureSupprimerLigneTool.class.php';
	require_once __DIR__.'/../class/tools/FactureValiderTool.class.php';
	require_once __DIR__.'/../class/tools/FactureEnregistrerPaiementTool.class.php';
	require_once __DIR__.'/../class/tools/FacturesFournisseursRechercherTool.class.php';
	require_once __DIR__.'/../class/tools/FactureFournisseurLireTool.class.php';
	require_once __DIR__.'/../class/tools/FactureFournisseurCreerTool.class.php';
	require_once __DIR__.'/../class/tools/FactureFournisseurAjouterLignesTool.class.php';
	require_once __DIR__.'/../class/tools/FactureFournisseurSupprimerLigneTool.class.php';
	require_once __DIR__.'/../class/tools/FactureFournisseurValiderTool.class.php';
	require_once __DIR__.'/../class/tools/FactureFournisseurEnregistrerPaiementTool.class.php';
	require_once __DIR__.'/../class/tools/VentesAnalyserTool.class.php';
	require_once __DIR__.'/../class/tools/ImpayesAnalyserTool.class.php';
	require_once __DIR__.'/../class/tools/DocumentsListerTool.class.php';
	require_once __DIR__.'/../class/tools/DocumentGenererTool.class.php';
	require_once __DIR__.'/../class/tools/DocumentEnvoyerTool.class.php';
	require_once __DIR__.'/../class/tools/AvoirCreerTool.class.php';
	require_once __DIR__.'/../class/tools/AvoirImputerTool.class.php';

	$registry = new McpToolRegistry();
	$registry->register(new DolibarrInfoTool())
		->register(new ProduitsRechercherTool())
		->register(new ProduitLireTool())
		->register(new ProduitPrixTool())
		->register(new StockLireTool())
		->register(new CategoriesListerTool())
		->register(new ProduitCreerTool())
		->register(new ProduitModifierTool())
		->register(new ProduitChangerPrixTool())
		->register(new StockCorrigerTool())
		->register(new ProduitClasserTool())
		->register(new ProduitSupprimerTool())
		->register(new TiersRechercherTool())
		->register(new TiersLireTool())
		->register(new TiersCreerTool())
		->register(new TiersModifierTool())
		->register(new ContactCreerTool())
		->register(new ContactModifierTool())
		->register(new DevisRechercherTool())
		->register(new DevisLireTool())
		->register(new DevisCreerTool())
		->register(new DevisAjouterLignesTool())
		->register(new DevisSupprimerLigneTool())
		->register(new DevisValiderTool())
		->register(new DevisCloturerTool())
		->register(new CommandesRechercherTool())
		->register(new CommandeLireTool())
		->register(new CommandeCreerTool())
		->register(new CommandeAjouterLignesTool())
		->register(new CommandeSupprimerLigneTool())
		->register(new CommandeValiderTool())
		->register(new FacturesRechercherTool())
		->register(new FactureLireTool())
		->register(new FactureCreerTool())
		->register(new FactureAjouterLignesTool())
		->register(new FactureSupprimerLigneTool())
		->register(new FactureValiderTool())
		->register(new FactureEnregistrerPaiementTool())
		->register(new FacturesFournisseursRechercherTool())
		->register(new FactureFournisseurLireTool())
		->register(new FactureFournisseurCreerTool())
		->register(new FactureFournisseurAjouterLignesTool())
		->register(new FactureFournisseurSupprimerLigneTool())
		->register(new FactureFournisseurValiderTool())
		->register(new FactureFournisseurEnregistrerPaiementTool())
		->register(new VentesAnalyserTool())
		->register(new ImpayesAnalyserTool())
		->register(new DocumentsListerTool())
		->register(new DocumentGenererTool())
		->register(new DocumentEnvoyerTool())
		->register(new AvoirCreerTool())
		->register(new AvoirImputerTool());

	return $registry;
}

/**
 * Instructions sent to the client at initialization.
 *
 * @return string
 */
function mcp_instructions()
{
	return "This server gives access to a Dolibarr ERP/CRM instance on behalf of one Dolibarr user. "
		."Call dolibarr_info first to learn the Dolibarr version, the enabled modules, the user's permissions and whether writing is allowed. "
		."Amounts are in the company currency unless stated otherwise. Ask the user to confirm before any tool that changes data.";
}

/**
 * Tabs of the admin page.
 *
 * @return array<array{0:string,1:string,2:string}>
 */
function mcpAdminPrepareHead()
{
	global $langs;

	$h = 0;
	$head = array();
	$head[$h][0] = dol_buildpath("/mcp/admin/setup.php", 1);
	$head[$h][1] = $langs->trans("Settings");
	$head[$h][2] = 'settings';
	$h++;

	$head[$h][0] = dol_buildpath("/mcp/admin/log.php", 1);
	$head[$h][1] = $langs->trans("McpCallLog");
	$head[$h][2] = 'log';
	$h++;

	return $head;
}

/**
 * Finish the installation after an update of the files (deployment by FTP, git pull...).
 *
 * Dolibarr creates the tables of a module only when the module is enabled. When the files of an
 * already enabled module are replaced by a newer version, the new tables do not exist until the
 * module is disabled and enabled again. This function runs once per version of the module:
 * it creates the missing tables and the discovery rules at the root of the domain.
 *
 * @param  DoliDB $db Database handler
 * @return void
 */
function mcp_ensure_install($db)
{
	if (!isModEnabled('mcp') || getDolGlobalString('MCP_INSTALL_VERSION') === MCP_VERSION) {
		return;
	}
	require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';

	$ok = mcp_ensure_tables($db);
	mcp_ensure_root_wellknown();

	if ($ok) {
		dolibarr_set_const($db, 'MCP_INSTALL_VERSION', MCP_VERSION, 'chaine', 0, 'Version of the MCP module whose tables are installed', 0);
	}
}

/**
 * Create the tables of the module that do not exist yet (files sql/llx_*.sql and their .key.sql).
 *
 * @param  DoliDB $db Database handler
 * @return bool       false when a table could not be created
 */
function mcp_ensure_tables($db)
{
	$ok = true;
	foreach (glob(__DIR__.'/../sql/llx_*.sql') as $file) {
		if (substr($file, -8) === '.key.sql') {
			continue;
		}
		$table = $db->prefix().substr(basename($file, '.sql'), 4);
		$resql = $db->query("SHOW TABLES LIKE '".$db->escape($table)."'");
		if ($resql && $db->num_rows($resql) > 0) {
			continue;
		}
		dol_syslog('MCP: creating the missing table '.$table, LOG_NOTICE);
		if (run_sql($file, 1, 0, 1, '', 'default', 32768, 0, 0, 0, 0) <= 0) {
			dol_syslog('MCP: could not create the table '.$table, LOG_ERR);
			$ok = false;
			continue;
		}
		$keyFile = substr($file, 0, -4).'.key.sql';
		if (file_exists($keyFile)) {
			run_sql($keyFile, 1, 0, 1, '', 'default', 32768, 0, 0, 0, 0);
		}
	}
	return $ok;
}

/**
 * Write the OAuth discovery rules in DOL_DOCUMENT_ROOT/.well-known/.htaccess.
 *
 * MCP clients look for the authorization server metadata at the root of the domain first
 * (RFC 8414: /.well-known/oauth-authorization-server/custom/mcp), which is outside the module.
 * Only done when Dolibarr is served at the root of the domain, and never when the constant
 * MCP_NO_ROOT_WELLKNOWN is set. Rules of other applications in that file are kept.
 *
 * @return bool true when the rules are in place
 */
function mcp_ensure_root_wellknown()
{
	if (getDolGlobalInt('MCP_NO_ROOT_WELLKNOWN') || DOL_URL_ROOT !== '') {
		return false;
	}
	$modulePath = rtrim(dol_buildpath('/mcp', 1), '/'); // e.g. /custom/mcp
	if (!preg_match('#^/[A-Za-z0-9_./-]+$#', $modulePath)) {
		return false;
	}
	$quoted = preg_quote($modulePath, '#');
	$block = "# BEGIN Dolibarr MCP (written by the MCP module, do not edit between these lines)\n"
		."<IfModule mod_rewrite.c>\n"
		."\tRewriteEngine On\n"
		."\tRewriteRule ^(oauth-authorization-server|openid-configuration)(".$quoted.")?/?$ ".$modulePath."/oauth/metadata.php [L]\n"
		."\tRewriteRule ^oauth-protected-resource(".$quoted."(/mcp\\.php)?)?/?$ ".$modulePath."/oauth/resource.php [L]\n"
		."</IfModule>\n"
		."# END Dolibarr MCP\n";

	$dir = DOL_DOCUMENT_ROOT.'/.well-known';
	$file = $dir.'/.htaccess';
	if (!is_dir($dir) && !@mkdir($dir, 0755)) {
		dol_syslog('MCP: cannot create '.$dir, LOG_WARNING);
		return false;
	}
	$current = file_exists($file) ? (string) @file_get_contents($file) : '';
	if (strpos($current, $block) !== false) {
		return true;
	}
	$pattern = '/# BEGIN Dolibarr MCP.*?# END Dolibarr MCP\n?/s';
	if (preg_match($pattern, $current)) {
		$new = preg_replace($pattern, $block, $current);
	} else {
		$new = ($current === '' ? '' : rtrim($current, "\n")."\n\n").$block;
	}
	if (@file_put_contents($file, $new) === false) {
		dol_syslog('MCP: cannot write '.$file, LOG_WARNING);
		return false;
	}
	dol_syslog('MCP: OAuth discovery rules written in '.$file, LOG_NOTICE);
	return true;
}
