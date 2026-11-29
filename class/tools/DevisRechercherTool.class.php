<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/DevisRechercherTool.class.php
 * \ingroup mcp
 * \brief   Tool devis_rechercher: search commercial proposals.
 */

require_once __DIR__.'/McpProposalHelper.class.php';

/**
 * Search commercial proposals (devis).
 */
class DevisRechercherTool extends McpTool
{
	/** @return string */
	public function name()
	{
		return 'devis_rechercher';
	}

	/** @return string */
	public function title()
	{
		return 'Search proposals';
	}

	/** @return string */
	public function description()
	{
		return 'Searches commercial proposals (devis, quotes) by words in the ref, the customer ref or the thirdparty name, with optional filters '
			.'on thirdparty, status and date. Returns a compact page with id, ref, thirdparty, date, status and totals. '
			.'Use devis_lire with the id for the lines.';
	}

	/** @return array */
	public function inputSchema()
	{
		return array(
			'type' => 'object',
			'properties' => array(
				'query' => array('type' => 'string', 'description' => 'Words to find. Several words must all match. Empty: all proposals.'),
				'thirdparty_id' => array('type' => 'integer', 'minimum' => 1, 'description' => 'Only the proposals of this thirdparty.'),
				'status' => array('type' => 'string', 'enum' => array_values(McpProposalHelper::STATUSES), 'description' => 'Only this status. validated means sent to the customer and waiting for an answer.'),
				'date_from' => array('type' => 'string', 'description' => 'Proposal date from, YYYY-MM-DD.'),
				'date_to' => array('type' => 'string', 'description' => 'Proposal date to (included), YYYY-MM-DD.'),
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
		return McpProposalHelper::canRead($context);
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

		$from = " FROM ".$db->prefix()."propal as p INNER JOIN ".$db->prefix()."societe as s ON s.rowid = p.fk_soc";
		$where = " WHERE 1 = 1".McpProposalHelper::visibilitySql($context);
		if (!empty($arguments['thirdparty_id'])) {
			$where .= " AND p.fk_soc = ".((int) $arguments['thirdparty_id']);
		}
		if (isset($arguments['status'])) {
			$code = array_search($arguments['status'], McpProposalHelper::STATUSES, true);
			if ($code === false) {
				throw new McpToolException('Unknown status "'.$arguments['status'].'".');
			}
			$where .= " AND p.fk_statut = ".((int) $code);
		}
		if (!empty($arguments['date_from'])) {
			McpProposalHelper::parseDate($arguments['date_from'], 'date_from');
			$where .= " AND p.datep >= '".$db->escape($arguments['date_from'])."'";
		}
		if (!empty($arguments['date_to'])) {
			McpProposalHelper::parseDate($arguments['date_to'], 'date_to');
			$where .= " AND p.datep <= '".$db->escape($arguments['date_to'])."'";
		}
		if (isset($arguments['query']) && trim($arguments['query']) !== '') {
			$where .= natural_search(array('p.ref', 'p.ref_client', 's.nom', 's.name_alias'), trim($arguments['query']));
		}

		$resql = $db->query("SELECT COUNT(p.rowid) as nb".$from.$where);
		if (!$resql) {
			throw new RuntimeException($db->lasterror());
		}
		$obj = $db->fetch_object($resql);
		$total = $obj ? (int) $obj->nb : 0;

		$sortFields = array('date' => 'p.datep', 'ref' => 'p.ref', 'total' => 'p.total_ht', 'modified' => 'p.tms');
		$sort = isset($arguments['sort']) && isset($sortFields[$arguments['sort']]) ? $arguments['sort'] : 'date';
		$order = (isset($arguments['order']) && $arguments['order'] === 'asc') ? 'ASC' : 'DESC';
		$sql = "SELECT p.rowid, p.ref, p.ref_client, p.fk_soc, s.nom, p.datep, p.fin_validite, p.fk_statut, p.total_ht, p.total_ttc";
		$sql .= $from.$where." ORDER BY ".$sortFields[$sort]." ".$order.", p.rowid ".$order.$db->plimit($limit, $offset);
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
				'date' => $obj->datep ? dol_print_date($db->jdate($obj->datep), '%Y-%m-%d') : null,
				'valid_until' => $obj->fin_validite ? dol_print_date($db->jdate($obj->fin_validite), '%Y-%m-%d') : null,
				'status' => McpProposalHelper::statusCode($obj->fk_statut),
				'total_excl_tax' => (float) $obj->total_ht,
				'total_incl_tax' => (float) $obj->total_ttc,
			), function ($v) {
				return $v !== null && $v !== '';
			});
		}
		$result = array('total' => $total, 'offset' => $offset, 'limit' => $limit, 'has_more' => ($offset + count($items)) < $total, 'proposals' => $items);
		if (!McpThirdpartyHelper::seesAll($context)) {
			$result['note'] = 'Only the proposals of thirdparties you are sales representative of are visible to your Dolibarr user.';
		}
		return $result;
	}
}
