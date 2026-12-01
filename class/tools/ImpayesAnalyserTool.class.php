<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/ImpayesAnalyserTool.class.php
 * \ingroup mcp
 * \brief   Tool impayes_analyser: aged balance of unpaid customer or supplier invoices.
 */

require_once __DIR__.'/McpInvoiceHelper.class.php';
require_once __DIR__.'/McpSupplierInvoiceHelper.class.php';

/**
 * Aged balance: what remains to be paid, by thirdparty and by lateness.
 */
class ImpayesAnalyserTool extends McpTool
{
	/** Lateness buckets, in days past the due date */
	const BUCKETS = array('not_due' => null, 'late_1_30' => 30, 'late_31_60' => 60, 'late_61_90' => 90, 'late_over_90' => PHP_INT_MAX);

	/** @return string */
	public function name()
	{
		return 'impayes_analyser';
	}

	/** @return string */
	public function title()
	{
		return 'Analyse unpaid invoices';
	}

	/** @return string */
	public function description()
	{
		return 'Aged balance of what remains to be paid on validated invoices: by customers to you (side customer, default) or by you to suppliers (side supplier). '
			.'Amounts including tax, after payments, credit notes and deposits used, split by lateness from the due date (not yet due, 1-30, 31-60, 61-90, over 90 days), '
			.'with a row per thirdparty (largest first) and the most overdue invoices. Use it for "who owes me money", "what do I have to pay" or "overdue invoices".';
	}

	/** @return array */
	public function inputSchema()
	{
		return array(
			'type' => 'object',
			'properties' => array(
				'side' => array('type' => 'string', 'enum' => array('customer', 'supplier'), 'description' => 'customer: money owed to you (default); supplier: money you owe.'),
				'thirdparty_id' => array('type' => 'integer', 'minimum' => 1, 'description' => 'Only this thirdparty.'),
				'overdue_only' => array('type' => 'boolean', 'description' => 'Only invoices past their due date. Default false.'),
				'limit' => array('type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'description' => 'Number of thirdparty rows and of invoices listed. Default 20.'),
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
		return McpInvoiceHelper::canRead($context) || McpSupplierInvoiceHelper::canRead($context);
	}

	/**
	 * @param  array      $arguments Arguments
	 * @param  McpContext $context   Caller context
	 * @return array
	 */
	public function execute(array $arguments, McpContext $context)
	{
		require_once DOL_DOCUMENT_ROOT.'/core/lib/date.lib.php';
		$db = $context->db;
		$side = isset($arguments['side']) ? $arguments['side'] : 'customer';
		$limit = isset($arguments['limit']) ? (int) $arguments['limit'] : 20;
		if ($side === 'supplier') {
			if (!McpSupplierInvoiceHelper::canRead($context)) {
				throw new McpToolException('Permission denied: your Dolibarr user cannot read supplier invoices, or the module is disabled.');
			}
			$table = 'facture_fourn';
			$paid = "SELECT SUM(pf.amount) FROM ".$db->prefix()."paiementfourn_facturefourn as pf WHERE pf.fk_facturefourn = f.rowid";
			$credits = "SELECT SUM(rc.amount_ttc) FROM ".$db->prefix()."societe_remise_except as rc WHERE rc.fk_invoice_supplier = f.rowid";
			$visibility = McpSupplierInvoiceHelper::visibilitySql($context);
			$types = "0, 1, 3";
		} elseif ($side === 'customer') {
			if (!McpInvoiceHelper::canRead($context)) {
				throw new McpToolException('Permission denied: your Dolibarr user cannot read customer invoices, or the module is disabled.');
			}
			$table = 'facture';
			$paid = "SELECT SUM(pf.amount) FROM ".$db->prefix()."paiement_facture as pf WHERE pf.fk_facture = f.rowid";
			$credits = "SELECT SUM(rc.amount_ttc) FROM ".$db->prefix()."societe_remise_except as rc WHERE rc.fk_facture = f.rowid";
			$visibility = McpInvoiceHelper::visibilitySql($context);
			$types = "0, 1, 3, 5";
		} else {
			throw new McpToolException('Unknown side "'.$side.'".');
		}

		$sql = "SELECT f.rowid, f.ref, f.fk_soc, s.nom, f.datef, f.date_lim_reglement, f.total_ttc, (".$paid.") as paid, (".$credits.") as credits";
		$sql .= ($side === 'supplier' ? ", f.ref_supplier as other_ref" : ", f.ref_client as other_ref");
		$sql .= " FROM ".$db->prefix().$table." as f INNER JOIN ".$db->prefix()."societe as s ON s.rowid = f.fk_soc";
		$sql .= " WHERE f.fk_statut = 1 AND f.paye = 0 AND f.type IN (".$types.")".$visibility;
		if (!empty($arguments['thirdparty_id'])) {
			$sql .= " AND f.fk_soc = ".((int) $arguments['thirdparty_id']);
		}
		$resql = $db->query($sql);
		if (!$resql) {
			throw new RuntimeException($db->lasterror());
		}

		$today = dol_get_first_hour(dol_now());
		$overdueOnly = !empty($arguments['overdue_only']);
		$totals = array_fill_keys(array_keys(self::BUCKETS), 0.0);
		$byThirdparty = array();
		$invoices = array();
		while ($obj = $db->fetch_object($resql)) {
			$remain = (float) price2num((float) $obj->total_ttc - (float) $obj->paid - (float) $obj->credits, 'MT');
			if ($remain <= 0) {
				continue;
			}
			$due = $obj->date_lim_reglement ? $db->jdate($obj->date_lim_reglement) : $db->jdate($obj->datef);
			$late = $due < $today ? (int) floor(($today - dol_get_first_hour($due)) / 86400) : 0;
			if ($overdueOnly && $late <= 0) {
				continue;
			}
			$bucket = $this->bucket($late);
			$totals[$bucket] += $remain;
			$id = (int) $obj->fk_soc;
			if (!isset($byThirdparty[$id])) {
				$byThirdparty[$id] = array('thirdparty_id' => $id, 'thirdparty_name' => $obj->nom, 'remain' => 0.0, 'invoices' => 0, 'max_days_late' => 0) + array_fill_keys(array_keys(self::BUCKETS), 0.0);
			}
			$byThirdparty[$id]['remain'] += $remain;
			$byThirdparty[$id][$bucket] += $remain;
			$byThirdparty[$id]['invoices']++;
			$byThirdparty[$id]['max_days_late'] = max($byThirdparty[$id]['max_days_late'], $late);
			$invoices[] = array_filter(array(
				'id' => (int) $obj->rowid,
				'ref' => $obj->ref,
				($side === 'supplier' ? 'supplier_ref' : 'customer_ref') => $obj->other_ref,
				'thirdparty_id' => $id,
				'thirdparty_name' => $obj->nom,
				'date' => dol_print_date($db->jdate($obj->datef), '%Y-%m-%d'),
				'due_date' => dol_print_date($due, '%Y-%m-%d'),
				'days_late' => $late,
				'total_incl_tax' => (float) $obj->total_ttc,
				'remain_to_pay' => $remain,
			), function ($v) {
				return $v !== null && $v !== '';
			});
		}

		$round = function ($v) {
			return is_float($v) ? (float) price2num($v, 'MT') : $v;
		};
		usort($byThirdparty, function ($a, $b) {
			return $b['remain'] <=> $a['remain'];
		});
		usort($invoices, function ($a, $b) {
			return $b['days_late'] <=> $a['days_late'] ?: $b['remain_to_pay'] <=> $a['remain_to_pay'];
		});
		$rows = array();
		foreach (array_slice($byThirdparty, 0, $limit) as $r) {
			$rows[] = array_map($round, $r);
		}
		$result = array(
			'side' => $side,
			'as_of' => dol_print_date($today, '%Y-%m-%d'),
			'currency' => getDolCurrency(),
			'total' => array('remain' => $round(array_sum($totals)), 'invoices' => count($invoices), 'thirdparties' => count($byThirdparty)) + array_map($round, $totals),
			'thirdparties' => $rows,
			'has_more_thirdparties' => count($byThirdparty) > $limit,
			'invoices' => array_slice($invoices, 0, $limit),
			'has_more_invoices' => count($invoices) > $limit,
		);
		$notes = array('Amounts include tax. Credit notes not yet used are not deducted.');
		if (!McpThirdpartyHelper::seesAll($context)) {
			$notes[] = 'Only the invoices of thirdparties you are sales representative of are counted.';
		}
		$result['notes'] = $notes;
		return $result;
	}

	/**
	 * @param  int $late Days past the due date
	 * @return string
	 */
	private function bucket($late)
	{
		foreach (self::BUCKETS as $name => $max) {
			if ($max === null) {
				if ($late <= 0) {
					return $name;
				}
			} elseif ($late <= $max) {
				return $name;
			}
		}
		return 'late_over_90';
	}
}
