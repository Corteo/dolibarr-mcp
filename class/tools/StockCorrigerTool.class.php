<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/StockCorrigerTool.class.php
 * \ingroup mcp
 * \brief   Tool stock_corriger: stock correction of a product in a warehouse.
 */

require_once __DIR__.'/McpProductHelper.class.php';

/**
 * Add or remove units, or set the stock to a counted quantity, with a stock movement.
 */
class StockCorrigerTool extends McpTool
{
	/** @return string */
	public function name()
	{
		return 'stock_corriger';
	}

	/** @return string */
	public function title()
	{
		return 'Correct a stock';
	}

	/** @return string */
	public function description()
	{
		return 'Corrects the stock of one product in one warehouse by recording a stock movement, as the "Correct stock" button of Dolibarr. '
			.'Give either quantity (units to add, negative to remove) or set_to (the counted quantity: the tool computes the difference). '
			.'Find the warehouse_id with stock_lire. For a product managed in lots, give batch (and for a new lot, its dates if required). '
			.'Ask the user to confirm before calling. Returns the stock before and after.';
	}

	/** @return array */
	public function inputSchema()
	{
		$props = McpProductHelper::identifierProperties();
		$props['warehouse_id'] = array('type' => 'integer', 'minimum' => 1, 'description' => 'Warehouse id (see stock_lire).');
		$props['quantity'] = array('type' => 'number', 'description' => 'Units to add (positive) or remove (negative). Not with set_to.');
		$props['set_to'] = array('type' => 'number', 'minimum' => 0, 'description' => 'Counted quantity the stock must have after the correction. Not with quantity.');
		$props['label'] = array('type' => 'string', 'maxLength' => 255, 'description' => 'Label of the movement, e.g. "Inventory count". Default: "Correction by AI assistant".');
		$props['unit_price'] = array('type' => 'number', 'minimum' => 0, 'description' => 'Unit value of the units added, for the weighted average price. Default: none.');
		$props['batch'] = array('type' => 'string', 'minLength' => 1, 'maxLength' => 128, 'description' => 'Lot or serial number, for products managed in lots.');
		$props['eat_by'] = array('type' => 'string', 'format' => 'date', 'description' => 'Eat-by date (YYYY-MM-DD) of a new lot.');
		$props['sell_by'] = array('type' => 'string', 'format' => 'date', 'description' => 'Sell-by date (YYYY-MM-DD) of a new lot.');
		return array('type' => 'object', 'properties' => $props, 'required' => array('warehouse_id'), 'additionalProperties' => false);
	}

	/** @return bool */
	public function isWrite()
	{
		return true;
	}

	/** @return bool */
	public function isDestructive()
	{
		return true;
	}

	/**
	 * @param  McpContext $context Caller context
	 * @return bool
	 */
	public function isAllowed(McpContext $context)
	{
		return isModEnabled('stock') && $context->hasRight('stock', 'mouvement', 'creer') && $context->hasRight('stock', 'lire')
			&& in_array(0, McpProductHelper::readableTypes($context), true);
	}

	/**
	 * @param  array      $arguments Arguments
	 * @param  McpContext $context   Caller context
	 * @return array
	 */
	public function execute(array $arguments, McpContext $context)
	{
		require_once DOL_DOCUMENT_ROOT.'/product/stock/class/entrepot.class.php';
		$db = $context->db;

		$hasQty = array_key_exists('quantity', $arguments);
		$hasSet = array_key_exists('set_to', $arguments);
		if ($hasQty && $hasSet) {
			throw new McpToolException('Give either quantity or set_to, not both.');
		}
		if (!$hasQty && !$hasSet) {
			throw new McpToolException('Give quantity (units to add, negative to remove) or set_to (counted quantity).');
		}

		$p = McpProductHelper::fetchProduct($context, $arguments);
		if ((int) $p->type !== 0) {
			throw new McpToolException('Services have no stock.');
		}

		$w = new Entrepot($db);
		if ($w->fetch((int) $arguments['warehouse_id']) <= 0 || !in_array((int) $w->entity, array_map('intval', explode(',', getEntity('stock'))), true)) {
			throw new McpToolException('Warehouse '.((int) $arguments['warehouse_id']).' not found. Call stock_lire without arguments to list the warehouses.');
		}
		if ((int) $w->statut === Entrepot::STATUS_CLOSED) {
			throw new McpToolException('Warehouse '.$w->ref.' is closed: no movement allowed.');
		}

		$batch = isset($arguments['batch']) ? trim($arguments['batch']) : '';
		$withLots = isModEnabled('productbatch') && $p->hasbatch();
		if ($withLots && $batch === '') {
			throw new McpToolException('This product is managed in lots: give batch (lot or serial number). stock_lire shows the existing lots.');
		}
		if (!$withLots && $batch !== '') {
			throw new McpToolException('This product is not managed in lots: do not give batch.');
		}

		$before = $this->currentQty($db, (int) $p->id, (int) $w->id, $batch);
		$delta = $hasQty ? (float) $arguments['quantity'] : (float) $arguments['set_to'] - $before;
		if (abs($delta) < 1e-9) {
			return array('id' => (int) $p->id, 'ref' => $p->ref, 'warehouse' => $w->ref, 'batch' => $batch !== '' ? $batch : null,
				'stock_before' => $before, 'stock_after' => $before, 'moved' => 0, 'note' => 'No movement: the stock already has this quantity.');
		}
		$movement = $delta > 0 ? 0 : 1;
		$qty = abs($delta);
		$label = isset($arguments['label']) && trim($arguments['label']) !== '' ? trim($arguments['label']) : 'Correction by AI assistant (MCP)';
		$price = ($movement === 0 && isset($arguments['unit_price'])) ? (float) $arguments['unit_price'] : 0;
		$code = dol_print_date(dol_now(), '%Y%m%d%H%M%S');

		if ($withLots) {
			$eatby = $this->parseDate($arguments, 'eat_by');
			$sellby = $this->parseDate($arguments, 'sell_by');
			// Existing lot: keep its dates (Dolibarr would otherwise read them as strings).
			$lotDates = $this->lotDates($db, (int) $p->id, $batch);
			if ($lotDates) {
				if ($eatby === '') {
					$eatby = $lotDates['eatby'];
				}
				if ($sellby === '') {
					$sellby = $lotDates['sellby'];
				}
			}
			$res = $p->correct_stock_batch($context->user, (int) $w->id, $qty, $movement, $label, $price, $eatby, $sellby, $batch, $code);
		} else {
			$res = $p->correct_stock($context->user, (int) $w->id, $qty, $movement, $label, $price, $code);
		}
		if ($res <= 0) {
			throw new McpToolException('Stock not corrected: '.McpProductHelper::errorOf($p));
		}

		$after = $this->currentQty($db, (int) $p->id, (int) $w->id, $batch);
		$result = array(
			'id' => (int) $p->id,
			'ref' => $p->ref,
			'label' => $p->label,
			'warehouse_id' => (int) $w->id,
			'warehouse' => $w->ref,
			'batch' => $batch !== '' ? $batch : null,
			'stock_before' => $before,
			'moved' => $movement === 0 ? $qty : -$qty,
			'stock_after' => $after,
			'movement_label' => $label,
			'inventory_code' => $code,
		);
		if ($after < 0) {
			$result['warning'] = 'The stock is now negative.';
		}
		return $result;
	}

	/**
	 * Real stock of a product in a warehouse (and lot).
	 *
	 * @param  DoliDB $db          Database
	 * @param  int    $productId   Product
	 * @param  int    $warehouseId Warehouse
	 * @param  string $batch       Lot, '' for the whole warehouse
	 * @return float
	 */
	private function currentQty($db, $productId, $warehouseId, $batch)
	{
		if ($batch !== '') {
			$sql = "SELECT SUM(pb.qty) as qty FROM ".$db->prefix()."product_batch as pb";
			$sql .= " INNER JOIN ".$db->prefix()."product_stock as ps ON ps.rowid = pb.fk_product_stock";
			$sql .= " WHERE ps.fk_product = ".((int) $productId)." AND ps.fk_entrepot = ".((int) $warehouseId);
			$sql .= " AND pb.batch = '".$db->escape($batch)."'";
		} else {
			$sql = "SELECT SUM(ps.reel) as qty FROM ".$db->prefix()."product_stock as ps";
			$sql .= " WHERE ps.fk_product = ".((int) $productId)." AND ps.fk_entrepot = ".((int) $warehouseId);
		}
		$resql = $db->query($sql);
		$obj = $resql ? $db->fetch_object($resql) : null;
		return $obj && $obj->qty !== null ? (float) $obj->qty : 0.0;
	}

	/**
	 * Dates of an existing lot, as timestamps.
	 *
	 * @param  DoliDB $db        Database
	 * @param  int    $productId Product
	 * @param  string $batch     Lot
	 * @return array|null        array('eatby' => int|null, 'sellby' => int|null), null when the lot does not exist
	 */
	private function lotDates($db, $productId, $batch)
	{
		$sql = "SELECT eatby, sellby FROM ".$db->prefix()."product_lot WHERE fk_product = ".((int) $productId)." AND batch = '".$db->escape($batch)."'";
		$sql .= " AND entity IN (".getEntity('product_lot').")";
		$resql = $db->query($sql);
		$obj = $resql ? $db->fetch_object($resql) : null;
		if (!$obj) {
			return null;
		}
		return array(
			'eatby' => $obj->eatby ? $db->jdate($obj->eatby) : null,
			'sellby' => $obj->sellby ? $db->jdate($obj->sellby) : null,
		);
	}

	/**
	 * @param  array  $arguments Arguments
	 * @param  string $name      Argument name
	 * @return int|string         Timestamp or ''
	 */
	private function parseDate(array $arguments, $name)
	{
		if (empty($arguments[$name])) {
			return '';
		}
		if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $arguments[$name], $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
			throw new McpToolException($name.' must be a date YYYY-MM-DD.');
		}
		return dol_mktime(12, 0, 0, (int) $m[2], (int) $m[3], (int) $m[1]);
	}
}
