<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/StockLireTool.class.php
 * \ingroup mcp
 * \brief   Tool stock_lire: stock of a product per warehouse, content of a warehouse, or list of warehouses.
 */

require_once __DIR__.'/McpProductHelper.class.php';

/**
 * Read stock levels.
 */
class StockLireTool extends McpTool
{
	/** Warehouse status codes. */
	const WAREHOUSE_STATUS = array(0 => 'closed', 1 => 'open', 2 => 'open_internal_only');

	/**
	 * @return string
	 */
	public function name()
	{
		return 'stock_lire';
	}

	/**
	 * @return string
	 */
	public function title()
	{
		return 'Read stock';
	}

	/**
	 * @return string
	 */
	public function description()
	{
		return 'Reads stock levels. Three uses: with a product (id, ref or barcode), the real stock per warehouse plus the virtual stock; '
			.'with warehouse_id only, the products stored in that warehouse; with no argument, the list of warehouses with their total quantity.';
	}

	/**
	 * @return array
	 */
	public function inputSchema()
	{
		$props = McpProductHelper::identifierProperties();
		$props['warehouse_id'] = array('type' => 'integer', 'minimum' => 1, 'description' => 'Warehouse id. With a product: only that warehouse. Alone: list its products.');
		$props['limit'] = array('type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'description' => 'For the content of a warehouse. Default 50.');
		$props['offset'] = array('type' => 'integer', 'minimum' => 0, 'description' => 'For the content of a warehouse. Default 0.');
		return array('type' => 'object', 'properties' => $props, 'additionalProperties' => false);
	}

	/**
	 * @param  McpContext $context Caller context
	 * @return bool
	 */
	public function isAllowed(McpContext $context)
	{
		return isModEnabled('stock') && $context->hasRight('stock', 'lire');
	}

	/**
	 * @param  array      $arguments Arguments
	 * @param  McpContext $context   Caller context
	 * @return array
	 */
	public function execute(array $arguments, McpContext $context)
	{
		$hasProduct = !empty($arguments['id']) || !empty($arguments['ref']) || !empty($arguments['barcode']);
		$warehouseId = isset($arguments['warehouse_id']) ? (int) $arguments['warehouse_id'] : 0;

		if ($hasProduct) {
			return $this->productStock($arguments, $context, $warehouseId);
		}
		if ($warehouseId) {
			return $this->warehouseContent($context, $warehouseId, isset($arguments['limit']) ? (int) $arguments['limit'] : 50, isset($arguments['offset']) ? (int) $arguments['offset'] : 0);
		}
		return $this->warehouses($context);
	}

	/**
	 * Load warehouses of the entity, indexed by id.
	 *
	 * @param  McpContext $context Caller context
	 * @return array
	 */
	private function loadWarehouses(McpContext $context)
	{
		$db = $context->db;
		$sql = "SELECT e.rowid, e.ref, e.lieu, e.statut, e.fk_parent FROM ".$db->prefix()."entrepot as e";
		$sql .= " WHERE e.entity IN (".getEntity('stock').") ORDER BY e.ref";
		$resql = $db->query($sql);
		if (!$resql) {
			throw new RuntimeException($db->lasterror());
		}
		$list = array();
		while ($obj = $db->fetch_object($resql)) {
			$list[(int) $obj->rowid] = array(
				'id' => (int) $obj->rowid,
				'ref' => $obj->ref,
				'location' => $obj->lieu ? $obj->lieu : null,
				'status' => isset(self::WAREHOUSE_STATUS[(int) $obj->statut]) ? self::WAREHOUSE_STATUS[(int) $obj->statut] : (string) $obj->statut,
				'parent_id' => $obj->fk_parent ? (int) $obj->fk_parent : null,
			);
		}
		return $list;
	}

	/**
	 * @param  array      $arguments   Arguments
	 * @param  McpContext $context     Caller context
	 * @param  int        $warehouseId Optional warehouse filter
	 * @return array
	 */
	private function productStock(array $arguments, McpContext $context, $warehouseId)
	{
		$p = McpProductHelper::fetchProduct($context, $arguments);
		if ((int) $p->type !== 0 && !getDolGlobalString('STOCK_SUPPORTS_SERVICES')) {
			throw new McpToolException($p->ref.' is a service: its stock is not managed.');
		}

		$p->load_stock();
		$warehouses = $this->loadWarehouses($context);

		$rows = array();
		foreach ($p->stock_warehouse as $fkWarehouse => $sw) {
			if ($warehouseId && (int) $fkWarehouse !== $warehouseId) {
				continue;
			}
			$w = isset($warehouses[(int) $fkWarehouse]) ? $warehouses[(int) $fkWarehouse] : array('id' => (int) $fkWarehouse);
			$w['quantity'] = (float) $sw->real;
			if (!empty($sw->detail_batch) && is_array($sw->detail_batch)) {
				$w['lots'] = array();
				foreach ($sw->detail_batch as $batch) {
					$w['lots'][] = array(
						'lot' => $batch->batch,
						'quantity' => (float) $batch->qty,
						'eat_by' => !empty($batch->eatby) ? dol_print_date($batch->eatby, '%Y-%m-%d', 'gmt') : null,
						'sell_by' => !empty($batch->sellby) ? dol_print_date($batch->sellby, '%Y-%m-%d', 'gmt') : null,
					);
				}
			}
			$rows[] = $w;
		}

		return array(
			'product' => array('id' => (int) $p->id, 'ref' => $p->ref, 'label' => $p->label),
			'real_total' => (float) $p->stock_reel,
			'virtual_total' => McpProductHelper::num($p->stock_theorique),
			'alert_threshold' => McpProductHelper::num($p->seuil_stock_alerte),
			'desired' => McpProductHelper::num($p->desiredstock),
			'below_alert' => ($p->seuil_stock_alerte !== null && $p->seuil_stock_alerte !== '' && (float) $p->seuil_stock_alerte > 0 && (float) $p->stock_reel < (float) $p->seuil_stock_alerte),
			'warehouses' => $rows,
			'note' => 'virtual_total = real stock + pending customer/supplier orders, shipments and manufacturing, as computed by Dolibarr.',
		);
	}

	/**
	 * @param  McpContext $context     Caller context
	 * @param  int        $warehouseId Warehouse
	 * @param  int        $limit       Limit
	 * @param  int        $offset      Offset
	 * @return array
	 */
	private function warehouseContent(McpContext $context, $warehouseId, $limit, $offset)
	{
		$db = $context->db;
		$warehouses = $this->loadWarehouses($context);
		if (!isset($warehouses[$warehouseId])) {
			throw new McpToolException('Warehouse not found (id '.$warehouseId.'). Call stock_lire without argument to list warehouses.');
		}

		$types = McpProductHelper::readableTypes($context);
		if (empty($types)) {
			throw new McpToolException('Permission denied: your Dolibarr user cannot read products.');
		}

		$from = " FROM ".$db->prefix()."product_stock as ps";
		$from .= " INNER JOIN ".$db->prefix()."product as p ON p.rowid = ps.fk_product";
		$where = " WHERE ps.fk_entrepot = ".((int) $warehouseId)." AND ps.reel <> 0";
		$where .= " AND p.entity IN (".getEntity('product').")";
		$where .= " AND p.fk_product_type IN (".$db->sanitize(implode(',', array_map('intval', $types))).")";

		$resql = $db->query("SELECT COUNT(ps.rowid) as nb".$from.$where);
		if (!$resql) {
			throw new RuntimeException($db->lasterror());
		}
		$obj = $db->fetch_object($resql);
		$total = $obj ? (int) $obj->nb : 0;

		$sql = "SELECT p.rowid, p.ref, p.label, ps.reel, p.seuil_stock_alerte".$from.$where;
		$sql .= " ORDER BY p.ref ASC".$db->plimit($limit, $offset);
		$resql = $db->query($sql);
		if (!$resql) {
			throw new RuntimeException($db->lasterror());
		}
		$items = array();
		while ($obj = $db->fetch_object($resql)) {
			$items[] = array(
				'id' => (int) $obj->rowid,
				'ref' => $obj->ref,
				'label' => $obj->label,
				'quantity' => (float) $obj->reel,
			);
		}

		return array(
			'warehouse' => $warehouses[$warehouseId],
			'total' => $total,
			'offset' => $offset,
			'limit' => $limit,
			'has_more' => ($offset + count($items)) < $total,
			'products' => $items,
		);
	}

	/**
	 * @param  McpContext $context Caller context
	 * @return array
	 */
	private function warehouses(McpContext $context)
	{
		$db = $context->db;
		$warehouses = $this->loadWarehouses($context);

		$sql = "SELECT ps.fk_entrepot, SUM(ps.reel) as qty, COUNT(DISTINCT ps.fk_product) as nb";
		$sql .= " FROM ".$db->prefix()."product_stock as ps";
		$sql .= " WHERE ps.reel <> 0 GROUP BY ps.fk_entrepot";
		$resql = $db->query($sql);
		if (!$resql) {
			throw new RuntimeException($db->lasterror());
		}
		while ($obj = $db->fetch_object($resql)) {
			if (isset($warehouses[(int) $obj->fk_entrepot])) {
				$warehouses[(int) $obj->fk_entrepot]['total_quantity'] = (float) $obj->qty;
				$warehouses[(int) $obj->fk_entrepot]['products_in_stock'] = (int) $obj->nb;
			}
		}
		foreach ($warehouses as $id => $w) {
			if (!isset($w['total_quantity'])) {
				$warehouses[$id]['total_quantity'] = 0.0;
				$warehouses[$id]['products_in_stock'] = 0;
			}
		}

		return array('warehouses' => array_values($warehouses));
	}
}
