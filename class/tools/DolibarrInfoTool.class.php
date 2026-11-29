<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/DolibarrInfoTool.class.php
 * \ingroup mcp
 * \brief   Tool dolibarr_info: who am I, which Dolibarr, which modules.
 */

require_once __DIR__.'/../McpTool.class.php';

/**
 * Describe the Dolibarr instance and the connected user.
 */
class DolibarrInfoTool extends McpTool
{
	/** Modules worth reporting to the model. */
	const MODULES = array('product', 'service', 'stock', 'categorie', 'societe', 'propal', 'commande', 'facture', 'fournisseur', 'projet', 'multicurrency', 'variants');

	/**
	 * @return string
	 */
	public function name()
	{
		return 'dolibarr_info';
	}

	/**
	 * @return string
	 */
	public function title()
	{
		return 'Dolibarr instance information';
	}

	/**
	 * @return string
	 */
	public function description()
	{
		return 'Returns the Dolibarr version, the company, the currency, the connected user and its main permissions, '
			.'the enabled business modules and whether the MCP server is in read-only mode. Call it first to know what you can do.';
	}

	/**
	 * @param  array      $arguments No argument
	 * @param  McpContext $context   Caller context
	 * @return array
	 */
	public function execute(array $arguments, McpContext $context)
	{
		global $conf, $mysoc;

		$modules = array();
		foreach (self::MODULES as $module) {
			$modules[$module] = isModEnabled($module);
		}

		$user = $context->user;

		return array(
			'dolibarr_version' => DOL_VERSION,
			'mcp_module_version' => defined('MCP_VERSION') ? MCP_VERSION : '',
			'read_only' => $context->readOnly,
			'entity' => (int) $conf->entity,
			'company' => array(
				'name' => is_object($mysoc) ? $mysoc->name : '',
				'country_code' => is_object($mysoc) ? $mysoc->country_code : '',
			),
			'currency' => $conf->currency,
			'user' => array(
				'id' => (int) $user->id,
				'login' => $user->login,
				'name' => trim($user->firstname.' '.$user->lastname),
				'admin' => (bool) $user->admin,
				'can_read_products' => $context->hasRight('produit', 'lire'),
				'can_write_products' => $context->hasRight('produit', 'creer'),
				'can_read_stock' => $context->hasRight('stock', 'lire'),
				'can_move_stock' => $context->hasRight('stock', 'mouvement', 'creer'),
			),
			'modules' => $modules,
		);
	}
}
