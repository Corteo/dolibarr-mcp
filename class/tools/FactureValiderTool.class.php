<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/FactureValiderTool.class.php
 * \ingroup mcp
 * \brief   Tool facture_valider: validate a draft customer invoice.
 */

require_once __DIR__.'/McpInvoiceHelper.class.php';

/**
 * Validate a draft invoice: final number, stock if configured, then PDF.
 */
class FactureValiderTool extends McpTool
{
	/** @return string */
	public function name()
	{
		return 'facture_valider';
	}

	/** @return string */
	public function title()
	{
		return 'Validate an invoice';
	}

	/** @return string */
	public function description()
	{
		return 'Validates a draft customer invoice (facture) or credit note (avoir): it gets its final number (legally binding, the numbering cannot have gaps), '
			.'can no longer be edited here, its due date is set and its PDF is generated as in Dolibarr. '
			.'When Dolibarr is set to move stock on invoice validation, give the warehouse_id (see stock_lire): the stock is taken from it, or for a credit note put back into it. '
			.'Show the user the totals and ask them to confirm before calling.';
	}

	/** @return array */
	public function inputSchema()
	{
		$props = McpInvoiceHelper::identifierProperties();
		$props['warehouse_id'] = array('type' => 'integer', 'minimum' => 1, 'description' => 'Warehouse the stock is taken from (or returned to, for a credit note), only when Dolibarr moves stock on invoice validation.');
		return array('type' => 'object', 'properties' => $props, 'additionalProperties' => false);
	}

	/** @return bool */
	public function isWrite()
	{
		return true;
	}

	/**
	 * @param  McpContext $context Caller context
	 * @return bool
	 */
	public function isAllowed(McpContext $context)
	{
		return McpInvoiceHelper::canValidate($context);
	}

	/**
	 * @param  array      $arguments Arguments
	 * @param  McpContext $context   Caller context
	 * @return array
	 */
	public function execute(array $arguments, McpContext $context)
	{
		global $langs;
		$db = $context->db;
		$f = McpInvoiceHelper::fetchDraft($context, $arguments);
		if (count($f->lines) === 0) {
			throw new McpToolException('Invoice '.$f->ref.' has no line. Add lines with facture_ajouter_lignes before validating it.');
		}

		$isCreditNote = (int) $f->type === Facture::TYPE_CREDIT_NOTE;
		if ($isCreditNote && $f->total_ht > 0) {
			throw new McpToolException('Credit note '.$f->ref.' has a positive total: the total of a credit note must be negative.');
		}
		if (!$isCreditNote && !getDolGlobalString('FACTURE_ENABLE_NEGATIVE') && $f->total_ttc < 0) {
			throw new McpToolException('Invoice '.$f->ref.' has a negative total: a standard invoice must be positive. For a refund, create a credit note with avoir_creer.');
		}
		if (!$isCreditNote && !getDolGlobalString('FACTURE_ENABLE_NEGATIVE_LINES')) {
			$perRate = array();
			foreach ($f->lines as $l) {
				$k = (string) (float) $l->tva_tx;
				$perRate[$k] = (isset($perRate[$k]) ? $perRate[$k] : 0) + (float) $l->total_ht;
			}
			foreach ($perRate as $rate => $total) {
				if ($total < -0.001) {
					throw new McpToolException('The lines at '.$rate.' % VAT have a negative total ('.price2num($total, 'MT').'): Dolibarr refuses it. Remove or correct the negative lines.');
				}
			}
		}
		if (getDolGlobalString('INVOICE_CHECK_POSTERIOR_DATE')) {
			$last = $f->willBeLastOfSameType(true);
			if (empty($f->date_validation) && !$last[0]) {
				throw new McpToolException('The invoice date ('.dol_print_date($f->date, '%Y-%m-%d').') is before the last validated invoice ('.dol_print_date($last[1], '%Y-%m-%d').'): Dolibarr requires invoice dates in order.');
			}
		}
		$warehouseId = isset($arguments['warehouse_id']) ? (int) $arguments['warehouse_id'] : 0;
		$movesStock = isModEnabled('stock') && getDolGlobalString('STOCK_CALCULATE_ON_BILL') && (int) $f->type !== Facture::TYPE_DEPOSIT
			&& $f->hasProductsOrServices(getDolGlobalString('STOCK_SUPPORTS_SERVICES') ? 1 : 2);
		if ($movesStock) {
			if ($warehouseId <= 0) {
				throw new McpToolException($isCreditNote
					? 'Dolibarr puts the products back in stock when a credit note is validated: give the warehouse_id to return them to (stock_lire lists the warehouses).'
					: 'Dolibarr decreases the stock when an invoice is validated: give the warehouse_id to take it from (stock_lire lists the warehouses).');
			}
			$resql = $db->query("SELECT rowid, statut FROM ".$db->prefix()."entrepot WHERE rowid = ".$warehouseId." AND entity IN (".getEntity('stock').")");
			$wh = $resql ? $db->fetch_object($resql) : null;
			if (!$wh) {
				throw new McpToolException('Warehouse '.$warehouseId.' not found. Use stock_lire to list the warehouses.');
			}
			if ((int) $wh->statut === 0) {
				throw new McpToolException('Warehouse '.$warehouseId.' is closed.');
			}
		} else {
			$warehouseId = 0;
		}

		$draftRef = $f->ref;
		$db->begin();
		$res = $f->validate($context->user, '', $warehouseId);
		if ($res < 0) {
			$db->rollback();
			throw new McpToolException('Invoice not validated: '.McpProductHelper::errorOf($f));
		}
		$db->commit();

		$f->fetch($f->id);
		$f->fetch_thirdparty();
		$warnings = array();
		if (!getDolGlobalString('MAIN_DISABLE_PDF_AUTOUPDATE')) {
			try {
				if ($f->generateDocument($f->model_pdf, $langs) <= 0) {
					$warnings[] = 'Validated, but the PDF was not generated: '.McpProductHelper::errorOf($f);
				}
			} catch (Throwable $e) {
				$warnings[] = 'Validated, but the PDF was not generated: '.$e->getMessage();
			}
		}
		$result = McpInvoiceHelper::describe($context, $f);
		$result['validated'] = true;
		$result['draft_ref'] = $draftRef;
		if ($movesStock) {
			$result['stock_warehouse_id'] = $warehouseId;
		}
		if ($warnings) {
			$result['warnings'] = $warnings;
		}
		return $result;
	}
}
