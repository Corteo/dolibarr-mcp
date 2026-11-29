<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/CommandesRechercherTool.class.php
 * \ingroup mcp
 * \brief   Tool commandes_rechercher: search customer orders.
 */

require_once __DIR__.'/McpOrderHelper.class.php';

/**
 * Search customer orders (commandes).
 */
class CommandesRechercherTool extends McpTool
{
	/** @return string */
	public function name()
	{
		return 'commandes_rechercher';
	}

	/** @return string */
	public function title()
	{
		return 'Search orders';
	}

	/** @return string */
	public function description()
	{
		return 'Searches customer orders (commandes, sales orders) by words in the ref, the customer ref or the thirdparty name, with optional filters '
			.'on thirdparty, status, billed and date. Returns a compact page with id, ref, thirdparty, date, status and totals. '
			.'Use commande_lire with the id for the lines.';
	}

	/** @return array */
	public function inputSchema()
	{
		return array(
			'type' => 'object',
			'properties' => array(
				'query' => array('type' => 'string', 'description' => 'Words to find. Several words must all match. Empty: all orders.'),
				'thirdparty_id' => array('type' => 'integer', 'minimum' => 1, 'description' => 'Only the orders of this thirdparty.'),
				'status' => array('type' => 'string', 'enum' => array_values(McpOrderHelper::STATUSES), 'description' => 'Only this status.'),
				'billed' => array('type' => 'boolean', 'description' => 'true: only billed orders; false: only orders not billed yet.'),
				'date_from' => array('type' => 'string', 'description' => 'Order date from, YYYY-MM-DD.'),
				'date_to' => array('type' => 'string', 'description' => 'Order date to (included), YYYY-MM-DD.'),
				'sort' => array('type' => 'string', 'enum' => array('date', 'ref', 'total', 'modified'), 'description' => 'Default date.'),
				'order' => array('type' => 'string', 'enum' => array('asc', 'desc'), 'description' => 'Default desc.'),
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
		return McpOrderHelper::canRead($context);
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

		$from = " FROM ".$db->prefix()."commande as c INNER JOIN ".$db->prefix()."societe as s ON s.rowid = c.fk_soc";
		$where = " WHERE 1 = 1".McpOrderHelper::visibilitySql($context);
		if (!empty($arguments['thirdparty_id'])) {
			$where .= " AND c.fk_soc = ".((int) $arguments['thirdparty_id']);
		}
		if (isset($arguments['status'])) {
			$code = array_search($arguments['status'], McpOrderHelper::STATUSES, true);
			if ($code === false) {
				throw new McpToolException('Unknown status "'.$arguments['status'].'".');
			}
			$where .= " AND c.fk_statut = ".((int) $code);
		}
		if (isset($arguments['billed'])) {
			$where .= " AND c.facture = ".($arguments['billed'] ? 1 : 0);
		}
		if (!empty($arguments['date_from'])) {
			McpSalesHelper::parseDate($arguments['date_from'], 'date_from');
			$where .= " AND c.date_commande >= '".$db->escape($arguments['date_from'])."'";
		}
		if (!empty($arguments['date_to'])) {
			McpSalesHelper::parseDate($arguments['date_to'], 'date_to');
			$where .= " AND c.date_commande <= '".$db->escape($arguments['date_to'])."'";
		}
		if (isset($arguments['query']) && trim($arguments['query']) !== '') {
			$where .= natural_search(array('c.ref', 'c.ref_client', 's.nom', 's.name_alias'), trim($arguments['query']));
		}

		$resql = $db->query("SELECT COUNT(c.rowid) as nb".$from.$where);
		if (!$resql) {
			throw new RuntimeException($db->lasterror());
		}
		$obj = $db->fetch_object($resql);
		$total = $obj ? (int) $obj->nb : 0;

		$sortFields = array('date' => 'c.date_commande', 'ref' => 'c.ref', 'total' => 'c.total_ht', 'modified' => 'c.tms');
		$sort = isset($arguments['sort']) && isset($sortFields[$arguments['sort']]) ? $arguments['sort'] : 'date';
		$order = (isset($arguments['order']) && $arguments['order'] === 'asc') ? 'ASC' : 'DESC';
		$sql = "SELECT c.rowid, c.ref, c.ref_client, c.fk_soc, s.nom, c.date_commande, c.date_livraison, c.fk_statut, c.facture, c.total_ht, c.total_ttc";
		$sql .= $from.$where." ORDER BY ".$sortFields[$sort]." ".$order.", c.rowid ".$order.$db->plimit($limit, $offset);
		$resql = $db->query($sql);
		if (!$resql) {
			throw new RuntimeException($db->lasterror());
		}
		$items = array();
		while ($obj = $db->fetch_object($resql)) {
			$items[] = array_filter(array(
				'id' => (int) $obj->rowid,
				'ref' => $obj->ref,
				'customer_ref' => $obj->ref_client,
				'thirdparty_id' => (int) $obj->fk_soc,
				'thirdparty_name' => $obj->nom,
				'date' => $obj->date_commande ? dol_print_date($db->jdate($obj->date_commande), '%Y-%m-%d') : null,
				'delivery_date' => $obj->date_livraison ? dol_print_date($db->jdate($obj->date_livraison), '%Y-%m-%d') : null,
				'status' => McpOrderHelper::statusCode($obj->fk_statut),
				'billed' => (bool) $obj->facture,
				'total_excl_tax' => (float) $obj->total_ht,
				'total_incl_tax' => (float) $obj->total_ttc,
			), function ($v) {
				return $v !== null && $v !== '';
			});
		}
		$result = array('total' => $total, 'offset' => $offset, 'limit' => $limit, 'has_more' => ($offset + count($items)) < $total, 'orders' => $items);
		if (!McpThirdpartyHelper::seesAll($context)) {
			$result['note'] = 'Only the orders of thirdparties you are sales representative of are visible to your Dolibarr user.';
		}
		return $result;
	}
}
