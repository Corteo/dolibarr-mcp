<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/TiersRechercherTool.class.php
 * \ingroup mcp
 * \brief   Tool tiers_rechercher: search thirdparties.
 */

require_once __DIR__.'/McpThirdpartyHelper.class.php';

/**
 * Search customers, prospects and suppliers.
 */
class TiersRechercherTool extends McpTool
{
	/** @return string */
	public function name()
	{
		return 'tiers_rechercher';
	}

	/** @return string */
	public function title()
	{
		return 'Search thirdparties';
	}

	/** @return string */
	public function description()
	{
		return 'Searches thirdparties (customers, prospects, suppliers) by words in the name, alias, customer or supplier code, email, '
			.'town, phone or professional ids, with optional filters on role and status. Returns a compact page with id, name, roles, '
			.'codes, town and email. Use tiers_lire with the id for the full card and its contacts.';
	}

	/** @return array */
	public function inputSchema()
	{
		return array(
			'type' => 'object',
			'properties' => array(
				'query' => array('type' => 'string', 'description' => 'Words to find. Several words must all match. Empty: all thirdparties.'),
				'role' => array('type' => 'string', 'enum' => array('all', 'customer', 'prospect', 'supplier'), 'description' => 'Default all.'),
				'active' => array('type' => 'boolean', 'description' => 'true: only active ones; false: only closed ones. Default: both.'),
				'sort' => array('type' => 'string', 'enum' => array('name', 'town', 'created', 'modified'), 'description' => 'Default name.'),
				'order' => array('type' => 'string', 'enum' => array('asc', 'desc'), 'description' => 'Default asc.'),
				'limit' => array('type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'description' => 'Default 20.'),
				'offset' => array('type' => 'integer', 'minimum' => 0, 'description' => 'Default 0.'),
			),
			'additionalProperties' => false,
		);
	}

	/**
	 * @param  McpContext $context Caller context
	 * @return bool
	 */
	public function isAllowed(McpContext $context)
	{
		return McpThirdpartyHelper::canRead($context);
	}

	/**
	 * @param  array      $arguments Arguments
	 * @param  McpContext $context   Caller context
	 * @return array
	 */
	public function execute(array $arguments, McpContext $context)
	{
		$db = $context->db;
		$limit = isset($arguments['limit']) ? (int) $arguments['limit'] : 20;
		$offset = isset($arguments['offset']) ? (int) $arguments['offset'] : 0;

		$from = " FROM ".$db->prefix()."societe as s LEFT JOIN ".$db->prefix()."c_country as c ON c.rowid = s.fk_pays";
		$where = " WHERE 1 = 1".McpThirdpartyHelper::visibilitySql($context);
		$role = isset($arguments['role']) ? $arguments['role'] : 'all';
		if ($role === 'customer') {
			$where .= " AND s.client IN (1, 3)";
		} elseif ($role === 'prospect') {
			$where .= " AND s.client IN (2, 3)";
		} elseif ($role === 'supplier') {
			$where .= " AND s.fournisseur = 1";
		}
		if (isset($arguments['active'])) {
			$where .= " AND s.status = ".($arguments['active'] ? 1 : 0);
		}
		if (isset($arguments['query']) && trim($arguments['query']) !== '') {
			$where .= natural_search(array('s.nom', 's.name_alias', 's.code_client', 's.code_fournisseur', 's.email', 's.town', 's.zip', 's.phone', 's.siren', 's.siret', 's.tva_intra'), trim($arguments['query']));
		}

		$resql = $db->query("SELECT COUNT(s.rowid) as nb".$from.$where);
		if (!$resql) {
			throw new RuntimeException($db->lasterror());
		}
		$obj = $db->fetch_object($resql);
		$total = $obj ? (int) $obj->nb : 0;

		$sortFields = array('name' => 's.nom', 'town' => 's.town', 'created' => 's.datec', 'modified' => 's.tms');
		$sort = isset($arguments['sort']) ? $arguments['sort'] : 'name';
		$order = (isset($arguments['order']) && $arguments['order'] === 'desc') ? 'DESC' : 'ASC';
		$sql = "SELECT s.rowid, s.nom, s.name_alias, s.client, s.fournisseur, s.code_client, s.code_fournisseur, s.status, s.town, s.zip, s.email, s.phone, c.code as country_code";
		$sql .= $from.$where." ORDER BY ".$sortFields[$sort]." ".$order.", s.rowid ASC".$db->plimit($limit, $offset);
		$resql = $db->query($sql);
		if (!$resql) {
			throw new RuntimeException($db->lasterror());
		}
		$items = array();
		while ($obj = $db->fetch_object($resql)) {
			$items[] = array_filter(array(
				'id' => (int) $obj->rowid,
				'name' => $obj->nom,
				'name_alias' => $obj->name_alias,
				'roles' => McpThirdpartyHelper::roles($obj->client, $obj->fournisseur),
				'customer_code' => $obj->code_client,
				'supplier_code' => $obj->code_fournisseur,
				'active' => (int) $obj->status === 1,
				'zip' => $obj->zip,
				'town' => $obj->town,
				'country_code' => $obj->country_code,
				'email' => $obj->email,
				'phone' => $obj->phone,
			), function ($v) {
				return $v !== null && $v !== '';
			});
		}
		$result = array('total' => $total, 'offset' => $offset, 'limit' => $limit, 'has_more' => ($offset + count($items)) < $total, 'thirdparties' => $items);
		if (!McpThirdpartyHelper::seesAll($context)) {
			$result['note'] = 'Only the thirdparties you are sales representative of are visible to your Dolibarr user.';
		}
		return $result;
	}
}
