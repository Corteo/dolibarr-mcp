<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/VentesAnalyserTool.class.php
 * \ingroup mcp
 * \brief   Tool ventes_analyser: turnover by period, customer or product, with margin.
 */

require_once __DIR__.'/McpInvoiceHelper.class.php';

/**
 * Sales figures computed in the database from the validated customer invoices.
 */
class VentesAnalyserTool extends McpTool
{
	/** @var string[] */
	const GROUPS = array('month', 'quarter', 'year', 'customer', 'product');

	/** @return string */
	public function name()
	{
		return 'ventes_analyser';
	}

	/** @return string */
	public function title()
	{
		return 'Analyse sales';
	}

	/** @return string */
	public function description()
	{
		return 'Computes sales (turnover) from the validated customer invoices (unpaid or paid; credit notes count negative; drafts and abandoned invoices are left out), '
			.'grouped by month, quarter, year, customer or product, over a date range (default: the current year), with the total of the same range one year earlier. '
			.'Amounts excluding and including tax, number of invoices, and the margin when the Margins module is on and the user may see margins. '
			.'Use it for questions like "turnover this month", "best customers this year" or "best selling products", instead of adding up invoice lists.';
	}

	/** @return array */
	public function inputSchema()
	{
		return array(
			'type' => 'object',
			'properties' => array(
				'group_by' => array('type' => 'string', 'enum' => self::GROUPS, 'description' => 'Default month.'),
				'date_from' => array('type' => 'string', 'description' => 'Invoice date from, YYYY-MM-DD. Default: January 1st of the current year.'),
				'date_to' => array('type' => 'string', 'description' => 'Invoice date to (included), YYYY-MM-DD. Default today.'),
				'thirdparty_id' => array('type' => 'integer', 'minimum' => 1, 'description' => 'Only this customer.'),
				'product_id' => array('type' => 'integer', 'minimum' => 1, 'description' => 'Only the lines of this product or service.'),
				'limit' => array('type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'description' => 'For customer and product: number of rows, best first. Default 20.'),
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
	 * @param  McpContext $context Caller context
	 * @return bool
	 */
	private function seesMargins(McpContext $context)
	{
		return isModEnabled('margin') && $context->hasRight('margins', 'liretous');
	}

	/**
	 * @param  array      $arguments Arguments
	 * @param  McpContext $context   Caller context
	 * @return array
	 */
	public function execute(array $arguments, McpContext $context)
	{
		require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
		$db = $context->db;
		$group = isset($arguments['group_by']) ? $arguments['group_by'] : 'month';
		if (!in_array($group, self::GROUPS, true)) {
			throw new McpToolException('Unknown group_by "'.$group.'".');
		}
		$limit = isset($arguments['limit']) ? (int) $arguments['limit'] : 20;
		$today = dol_print_date(dol_now(), '%Y-%m-%d');
		$from = !empty($arguments['date_from']) ? $arguments['date_from'] : substr($today, 0, 4).'-01-01';
		$to = !empty($arguments['date_to']) ? $arguments['date_to'] : $today;
		McpSalesHelper::parseDate($from, 'date_from');
		McpSalesHelper::parseDate($to, 'date_to');
		if ($from > $to) {
			throw new McpToolException('date_from is after date_to.');
		}
		$productId = !empty($arguments['product_id']) ? (int) $arguments['product_id'] : 0;
		$byLine = $productId > 0 || $group === 'product';
		$margins = $this->seesMargins($context);

		$types = array(Facture::TYPE_STANDARD, Facture::TYPE_REPLACEMENT, Facture::TYPE_CREDIT_NOTE, Facture::TYPE_DEPOSIT, Facture::TYPE_SITUATION);
		if (getDolGlobalString('FACTURE_DEPOSITS_ARE_JUST_PAYMENTS')) {
			$types = array_diff($types, array(Facture::TYPE_DEPOSIT));
		}
		$base = " FROM ".$db->prefix()."facture as f INNER JOIN ".$db->prefix()."societe as s ON s.rowid = f.fk_soc";
		if ($byLine) {
			$base .= " INNER JOIN ".$db->prefix()."facturedet as d ON d.fk_facture = f.rowid";
			$base .= " LEFT JOIN ".$db->prefix()."product as p ON p.rowid = d.fk_product";
		} elseif ($margins) {
			// Cost of each invoice, as in margin/customerMargins.php (credit note lines count negative).
			$cost = $db->ifsql('(d.total_ht < 0 OR (d.total_ht = 0 AND ff.type = 2))', '-1 * d.qty * d.buy_price_ht', 'd.qty * d.buy_price_ht');
			$base .= " LEFT JOIN (SELECT d.fk_facture, SUM(".$cost.") as cost FROM ".$db->prefix()."facturedet as d INNER JOIN ".$db->prefix()."facture as ff ON ff.rowid = d.fk_facture";
			$base .= " WHERE d.product_type IN (0, 1) AND ff.fk_statut IN (1, 2) AND ff.entity IN (".getEntity('invoice').") GROUP BY d.fk_facture) as mc ON mc.fk_facture = f.rowid";
		}
		$base .= " WHERE f.fk_statut IN (1, 2) AND f.type IN (".implode(',', array_map('intval', $types)).")".McpInvoiceHelper::visibilitySql($context);
		if (!empty($arguments['thirdparty_id'])) {
			$base .= " AND f.fk_soc = ".((int) $arguments['thirdparty_id']);
		}
		if ($byLine) {
			$base .= " AND d.product_type IN (0, 1)";
			if ($productId > 0) {
				$base .= " AND d.fk_product = ".$productId;
			}
		}

		$ht = $byLine ? 'd.total_ht' : 'f.total_ht';
		$ttc = $byLine ? 'd.total_ttc' : 'f.total_ttc';
		$select = "SUM(".$ht.") as total_ht, SUM(".$ttc.") as total_ttc, COUNT(DISTINCT f.rowid) as nb";
		if ($margins) {
			$lineCost = $db->ifsql('(d.total_ht < 0 OR (d.total_ht = 0 AND f.type = 2))', '-1 * d.qty * d.buy_price_ht', 'd.qty * d.buy_price_ht');
			$select .= $byLine ? ", SUM(".$lineCost.") as cost" : ", SUM(COALESCE(mc.cost, 0)) as cost";
		}
		if ($byLine) {
			$select .= ", SUM(d.qty * ".$db->ifsql('f.type = 2', '-1', '1').") as qty";
		}

		$range = function ($f, $t) use ($db) {
			return " AND f.datef >= '".$db->escape($f)."' AND f.datef <= '".$db->escape($t)."'";
		};

		$keys = array(
			'month' => array("EXTRACT(YEAR FROM f.datef)", "EXTRACT(MONTH FROM f.datef)"),
			'quarter' => array("EXTRACT(YEAR FROM f.datef)", "EXTRACT(QUARTER FROM f.datef)"),
			'year' => array("EXTRACT(YEAR FROM f.datef)"),
			'customer' => array("s.rowid", "s.nom"),
			'product' => array("d.fk_product", "p.ref", "p.label"),
		);
		$cols = array();
		foreach ($keys[$group] as $i => $expr) {
			$cols[] = $expr." as k".$i;
		}
		$sql = "SELECT ".implode(', ', $cols).", ".$select.$base.$range($from, $to)." GROUP BY ".implode(', ', $keys[$group]);
		if (in_array($group, array('customer', 'product'), true)) {
			$sql .= " ORDER BY total_ht DESC".$db->plimit($limit, 0);
		} else {
			$sql .= " ORDER BY ".implode(', ', array_map(function ($i) {
				return 'k'.$i;
			}, array_keys($keys[$group])));
		}
		$resql = $db->query($sql);
		if (!$resql) {
			throw new RuntimeException($db->lasterror());
		}
		$rows = array();
		while ($obj = $db->fetch_object($resql)) {
			$row = array();
			switch ($group) {
				case 'month':
					$row['period'] = sprintf('%04d-%02d', $obj->k0, $obj->k1);
					break;
				case 'quarter':
					$row['period'] = sprintf('%04d-Q%d', $obj->k0, $obj->k1);
					break;
				case 'year':
					$row['period'] = sprintf('%04d', $obj->k0);
					break;
				case 'customer':
					$row['thirdparty_id'] = (int) $obj->k0;
					$row['thirdparty_name'] = $obj->k1;
					break;
				case 'product':
					if ((int) $obj->k0 > 0) {
						$row['product_id'] = (int) $obj->k0;
						$row['product_ref'] = $obj->k1;
						$row['product_label'] = $obj->k2;
					} else {
						$row['product_ref'] = null;
						$row['product_label'] = '(free lines)';
					}
					break;
			}
			$rows[] = $row + $this->figures($obj, $margins, $byLine);
		}

		$totals = $this->totals($db, $select, $base.$range($from, $to), $margins, $byLine);
		$prevFrom = $this->yearBefore($from);
		$prevTo = $this->yearBefore($to);
		$previous = $this->totals($db, $select, $base.$range($prevFrom, $prevTo), $margins, $byLine);

		$result = array(
			'date_from' => $from,
			'date_to' => $to,
			'group_by' => $group,
			'currency' => getDolCurrency(),
			'total' => $totals,
			'previous_year' => array('date_from' => $prevFrom, 'date_to' => $prevTo) + $previous,
			'rows' => $rows,
		);
		if ($totals['excl_tax'] != 0 && $previous['excl_tax'] != 0) {
			$result['change_percent'] = round(($totals['excl_tax'] - $previous['excl_tax']) / abs($previous['excl_tax']) * 100, 1);
		}
		$notes = array();
		if ($byLine) {
			$notes[] = 'Computed from the invoice lines: invoice-level discounts given as separate lines are included, quantities of credit notes count negative.';
		}
		if ($margins) {
			$sql = "SELECT COUNT(d.rowid) as nb FROM ".$db->prefix()."facture as f INNER JOIN ".$db->prefix()."societe as s ON s.rowid = f.fk_soc";
			$sql .= " INNER JOIN ".$db->prefix()."facturedet as d ON d.fk_facture = f.rowid";
			$sql .= " WHERE f.fk_statut IN (1, 2) AND f.type IN (".implode(',', array_map('intval', $types)).")".McpInvoiceHelper::visibilitySql($context);
			$sql .= " AND d.product_type IN (0, 1) AND d.total_ht <> 0 AND (d.buy_price_ht IS NULL OR d.buy_price_ht = 0)";
			$sql .= !empty($arguments['thirdparty_id']) ? " AND f.fk_soc = ".((int) $arguments['thirdparty_id']) : '';
			$sql .= $productId > 0 ? " AND d.fk_product = ".$productId : '';
			$resql = $db->query($sql.$range($from, $to));
			$obj = $resql ? $db->fetch_object($resql) : null;
			if ($obj && (int) $obj->nb > 0) {
				$notes[] = ((int) $obj->nb).' invoice line(s) have no buying price: their whole amount counts as margin. Set the cost price of the products, or the buying price on the lines.';
			}
		}
		if (!$margins) {
			$notes[] = isModEnabled('margin') ? 'Margins are hidden: your Dolibarr user may not see them.' : 'Margins need the Margins module.';
		}
		if (!McpThirdpartyHelper::seesAll($context)) {
			$notes[] = 'Only the invoices of thirdparties you are sales representative of are counted.';
		}
		if ($notes) {
			$result['notes'] = $notes;
		}
		return $result;
	}

	/**
	 * @param  object $obj     Row
	 * @param  bool   $margins With margins
	 * @param  bool   $byLine  From lines (with quantity)
	 * @return array
	 */
	private function figures($obj, $margins, $byLine)
	{
		$out = array(
			'excl_tax' => (float) price2num($obj->total_ht, 'MT'),
			'incl_tax' => (float) price2num($obj->total_ttc, 'MT'),
			'invoices' => (int) $obj->nb,
		);
		if ($byLine) {
			$out['quantity'] = (float) $obj->qty;
		}
		if ($margins) {
			$out['margin'] = (float) price2num((float) $obj->total_ht - (float) $obj->cost, 'MT');
			$out['margin_rate_percent'] = (float) $obj->total_ht != 0 ? round(((float) $obj->total_ht - (float) $obj->cost) / (float) $obj->total_ht * 100, 1) : null;
		}
		return array_filter($out, function ($v) {
			return $v !== null;
		});
	}

	/**
	 * @param  DoliDB $db      Database
	 * @param  string $select  Aggregates
	 * @param  string $from    FROM and WHERE
	 * @param  bool   $margins With margins
	 * @param  bool   $byLine  From lines
	 * @return array
	 */
	private function totals($db, $select, $from, $margins, $byLine)
	{
		$resql = $db->query("SELECT ".$select.$from);
		if (!$resql) {
			throw new RuntimeException($db->lasterror());
		}
		$obj = $db->fetch_object($resql);
		return $this->figures($obj, $margins, $byLine);
	}

	/**
	 * Same date one year earlier (Feb 29 becomes Feb 28).
	 *
	 * @param  string $date YYYY-MM-DD
	 * @return string
	 */
	private function yearBefore($date)
	{
		$y = (int) substr($date, 0, 4) - 1;
		$m = (int) substr($date, 5, 2);
		$d = (int) substr($date, 8, 2);
		if (!checkdate($m, $d, $y)) {
			$d = 28;
		}
		return sprintf('%04d-%02d-%02d', $y, $m, $d);
	}
}
