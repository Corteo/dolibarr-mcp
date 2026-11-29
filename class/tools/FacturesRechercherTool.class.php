<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/FacturesRechercherTool.class.php
 * \ingroup mcp
 * \brief   Tool factures_rechercher: search customer invoices.
 */

require_once __DIR__.'/McpInvoiceHelper.class.php';

/**
 * Search customer invoices (factures).
 */
class FacturesRechercherTool extends McpTool
{
	/** @return string */
	public function name()
	{
		return 'factures_rechercher';
	}

	/** @return string */
	public function title()
	{
		return 'Search invoices';
	}

	/** @return string */
	public function description()
	{
		return 'Searches customer invoices (factures) by words in the ref, the customer ref or the thirdparty name, with optional filters '
			.'on thirdparty, status, overdue and date. Returns a compact page with id, ref, thirdparty, date, due date, status and totals. '
			.'status unpaid means validated and not fully paid yet. '
			.'Use facture_lire with the id for the lines.';
	}

	/** @return array */
	public function inputSchema()
	{
		return array(
			'type' => 'object',
			'properties' => array(
				'query' => array('type' => 'string', 'description' => 'Words to find. Several words must all match. Empty: all invoices.'),
				'thirdparty_id' => array('type' => 'integer', 'minimum' => 1, 'description' => 'Only the invoices of this thirdparty.'),
				'status' => array('type' => 'string', 'enum' => array_values(McpInvoiceHelper::STATUSES), 'description' => 'Only this status.'),
				'overdue' => array('type' => 'boolean', 'description' => 'true: only unpaid invoices past their due date; false: only unpaid invoices not yet due.'),
				'type' => array('type' => 'string', 'enum' => array_values(McpInvoiceHelper::TYPES), 'description' => 'Only this type of invoice.'),
				'date_from' => array('type' => 'string', 'description' => 'Invoice date from, YYYY-MM-DD.'),
				'date_to' => array('type' => 'string', 'description' => 'Invoice date to (included), YYYY-MM-DD.'),
				'sort' => array('type' => 'string', 'enum' => array('date', 'due_date', 'ref', 'total', 'modified'), 'description' => 'Default date.'),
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
		return McpInvoiceHelper::canRead($context);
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

		$from = " FROM ".$db->prefix()."facture as f INNER JOIN ".$db->prefix()."societe as s ON s.rowid = f.fk_soc";
		$where = " WHERE 1 = 1".McpInvoiceHelper::visibilitySql($context);
		if (!empty($arguments['thirdparty_id'])) {
			$where .= " AND f.fk_soc = ".((int) $arguments['thirdparty_id']);
		}
		if (isset($arguments['status'])) {
			$code = array_search($arguments['status'], McpInvoiceHelper::STATUSES, true);
			if ($code === false) {
				throw new McpToolException('Unknown status "'.$arguments['status'].'".');
			}
			$where .= " AND f.fk_statut = ".((int) $code);
		}
		if (isset($arguments['overdue'])) {
			$today = "'".$db->escape(dol_print_date(dol_now(), '%Y-%m-%d'))."'";
			$where .= " AND f.fk_statut = 1 AND f.paye = 0 AND ".($arguments['overdue'] ? "f.date_lim_reglement < ".$today : "(f.date_lim_reglement IS NULL OR f.date_lim_reglement >= ".$today.")");
		}
		if (isset($arguments['type'])) {
			$code = array_search($arguments['type'], McpInvoiceHelper::TYPES, true);
			if ($code === false) {
				throw new McpToolException('Unknown type "'.$arguments['type'].'".');
			}
			$where .= " AND f.type = ".((int) $code);
		}
		if (!empty($arguments['date_from'])) {
			McpSalesHelper::parseDate($arguments['date_from'], 'date_from');
			$where .= " AND f.datef >= '".$db->escape($arguments['date_from'])."'";
		}
		if (!empty($arguments['date_to'])) {
			McpSalesHelper::parseDate($arguments['date_to'], 'date_to');
			$where .= " AND f.datef <= '".$db->escape($arguments['date_to'])."'";
		}
		if (isset($arguments['query']) && trim($arguments['query']) !== '') {
			$where .= natural_search(array('f.ref', 'f.ref_client', 's.nom', 's.name_alias'), trim($arguments['query']));
		}

		$resql = $db->query("SELECT COUNT(f.rowid) as nb".$from.$where);
		if (!$resql) {
			throw new RuntimeException($db->lasterror());
		}
		$obj = $db->fetch_object($resql);
		$total = $obj ? (int) $obj->nb : 0;

		$sortFields = array('date' => 'f.datef', 'due_date' => 'f.date_lim_reglement', 'ref' => 'f.ref', 'total' => 'f.total_ht', 'modified' => 'f.tms');
		$sort = isset($arguments['sort']) && isset($sortFields[$arguments['sort']]) ? $arguments['sort'] : 'date';
		$order = (isset($arguments['order']) && $arguments['order'] === 'asc') ? 'ASC' : 'DESC';
		$sql = "SELECT f.rowid, f.ref, f.ref_client, f.fk_soc, s.nom, f.datef, f.date_lim_reglement, f.fk_statut, f.paye, f.type, f.total_ht, f.total_ttc";
		$sql .= $from.$where." ORDER BY ".$sortFields[$sort]." ".$order.", f.rowid ".$order.$db->plimit($limit, $offset);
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
				'date' => $obj->datef ? dol_print_date($db->jdate($obj->datef), '%Y-%m-%d') : null,
				'due_date' => $obj->date_lim_reglement ? dol_print_date($db->jdate($obj->date_lim_reglement), '%Y-%m-%d') : null,
				'status' => McpInvoiceHelper::statusCode($obj->fk_statut),
				'type' => McpInvoiceHelper::typeCode($obj->type),
				'total_excl_tax' => (float) $obj->total_ht,
				'total_incl_tax' => (float) $obj->total_ttc,
			), function ($v) {
				return $v !== null && $v !== '';
			});
		}
		$result = array('total' => $total, 'offset' => $offset, 'limit' => $limit, 'has_more' => ($offset + count($items)) < $total, 'invoices' => $items);
		if (!McpThirdpartyHelper::seesAll($context)) {
			$result['note'] = 'Only the invoices of thirdparties you are sales representative of are visible to your Dolibarr user.';
		}
		return $result;
	}
}
