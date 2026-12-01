<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/FactureFournisseurValiderTool.class.php
 * \ingroup mcp
 * \brief   Tool facture_fournisseur_valider: validate a draft supplier invoice.
 */

require_once __DIR__.'/McpSupplierInvoiceHelper.class.php';

/**
 * Validate a draft supplier invoice: final number, stock if configured, then PDF.
 */
class FactureFournisseurValiderTool extends McpTool
{
	/** @return string */
	public function name()
	{
		return 'facture_fournisseur_valider';
	}

	/** @return string */
	public function title()
	{
		return 'Validate a supplier invoice';
	}

	/** @return string */
	public function description()
	{
		return 'Validates a draft supplier invoice (facture fournisseur): it gets its final Dolibarr ref, can no longer be edited here and becomes payable. '
			.'When Dolibarr is set to increase stock on supplier invoice validation, give the warehouse_id that receives the goods (see stock_lire). '
			.'Show the user the totals and ask them to confirm before calling.';
	}

	/** @return array */
	public function inputSchema()
	{
		$props = McpSupplierInvoiceHelper::identifierProperties();
		$props['warehouse_id'] = array('type' => 'integer', 'minimum' => 1, 'description' => 'Warehouse receiving the goods, only when Dolibarr increases stock on supplier invoice validation.');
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
		return McpSupplierInvoiceHelper::canValidate($context);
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
		$f = McpSupplierInvoiceHelper::fetchDraft($context, $arguments);
		if (count($f->lines) === 0) {
			throw new McpToolException('Supplier invoice '.$f->ref.' has no line. Add lines with facture_fournisseur_ajouter_lignes before validating it.');
		}
		if ((int) $f->type === FactureFournisseur::TYPE_STANDARD && $f->total_ttc < 0) {
			throw new McpToolException('Supplier invoice '.$f->ref.' has a negative total: a standard invoice must be positive. Record a supplier credit note in Dolibarr instead.');
		}

		$warehouseId = isset($arguments['warehouse_id']) ? (int) $arguments['warehouse_id'] : 0;
		$movesStock = isModEnabled('stock') && getDolGlobalString('STOCK_CALCULATE_ON_SUPPLIER_BILL')
			&& $f->hasProductsOrServices(getDolGlobalString('STOCK_SUPPORTS_SERVICES') ? 1 : 2);
		if ($movesStock) {
			if ($warehouseId <= 0) {
				throw new McpToolException('Dolibarr increases the stock when a supplier invoice is validated: give the warehouse_id receiving the goods (stock_lire lists the warehouses).');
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
		if ($res <= 0) {
			$db->rollback();
			throw new McpToolException('Supplier invoice not validated: '.McpProductHelper::errorOf($f));
		}
		$db->commit();

		$f->fetch($f->id);
		$f->fetch_thirdparty();
		$warnings = array();
		if (!getDolGlobalString('MAIN_DISABLE_PDF_AUTOUPDATE') && !empty($f->model_pdf)) {
			try {
				if ($f->generateDocument($f->model_pdf, $langs) <= 0) {
					$warnings[] = 'Validated, but the PDF was not generated: '.McpProductHelper::errorOf($f);
				}
			} catch (Throwable $e) {
				$warnings[] = 'Validated, but the PDF was not generated: '.$e->getMessage();
			}
		}
		$result = McpSupplierInvoiceHelper::describe($context, $f);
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
