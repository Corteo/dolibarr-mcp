<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/CommandeValiderTool.class.php
 * \ingroup mcp
 * \brief   Tool commande_valider: validate a draft customer order.
 */

require_once __DIR__.'/McpOrderHelper.class.php';

/**
 * Validate a draft order: final ref, stock if configured, then PDF.
 */
class CommandeValiderTool extends McpTool
{
	/** @return string */
	public function name()
	{
		return 'commande_valider';
	}

	/** @return string */
	public function title()
	{
		return 'Validate an order';
	}

	/** @return string */
	public function description()
	{
		return 'Validates a draft customer order (commande): it gets its final ref, can no longer be edited here, and its PDF is generated '
			.'as in Dolibarr. When Dolibarr is set to decrease stock on order validation, give the warehouse_id (see stock_lire). '
			.'Show the user the totals and ask them to confirm before calling.';
	}

	/** @return array */
	public function inputSchema()
	{
		$props = McpOrderHelper::identifierProperties();
		$props['warehouse_id'] = array('type' => 'integer', 'minimum' => 1, 'description' => 'Warehouse the stock is taken from, only when Dolibarr decreases stock on order validation.');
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
		return McpOrderHelper::canValidate($context);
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
		$o = McpOrderHelper::fetchDraft($context, $arguments);
		if (count($o->lines) === 0) {
			throw new McpToolException('Order '.$o->ref.' has no line. Add lines with commande_ajouter_lignes before validating it.');
		}

		$warehouseId = isset($arguments['warehouse_id']) ? (int) $arguments['warehouse_id'] : 0;
		$movesStock = isModEnabled('stock') && getDolGlobalString('STOCK_CALCULATE_ON_VALIDATE_ORDER')
			&& $o->hasProductsOrServices(getDolGlobalString('STOCK_SUPPORTS_SERVICES') ? 1 : 2);
		if ($movesStock) {
			if ($warehouseId <= 0) {
				throw new McpToolException('Dolibarr decreases the stock when an order is validated: give the warehouse_id to take it from (stock_lire lists the warehouses).');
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

		$draftRef = $o->ref;
		$db->begin();
		$res = $o->valid($context->user, $warehouseId);
		if ($res < 0) {
			$db->rollback();
			throw new McpToolException('Order not validated: '.McpProductHelper::errorOf($o));
		}
		$db->commit();

		$o->fetch($o->id);
		$o->fetch_thirdparty();
		$warnings = array();
		if (!getDolGlobalString('MAIN_DISABLE_PDF_AUTOUPDATE')) {
			try {
				if ($o->generateDocument($o->model_pdf, $langs) <= 0) {
					$warnings[] = 'Validated, but the PDF was not generated: '.McpProductHelper::errorOf($o);
				}
			} catch (Throwable $e) {
				$warnings[] = 'Validated, but the PDF was not generated: '.$e->getMessage();
			}
		}
		$result = McpOrderHelper::describe($context, $o);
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
