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
	define('MCP_VERSION', '0.2.0');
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

	$registry = new McpToolRegistry();
	$registry->register(new DolibarrInfoTool())
		->register(new ProduitsRechercherTool())
		->register(new ProduitLireTool())
		->register(new ProduitPrixTool())
		->register(new StockLireTool())
		->register(new CategoriesListerTool());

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

	return $head;
}
