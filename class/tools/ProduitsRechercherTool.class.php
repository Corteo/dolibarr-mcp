<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/ProduitsRechercherTool.class.php
 * \ingroup mcp
 * \brief   Tool produits_rechercher: search products and services.
 */

require_once __DIR__.'/McpProductHelper.class.php';

/**
 * Search products and services with filters and pagination.
 */
class ProduitsRechercherTool extends McpTool
{
	/**
	 * @return string
	 */
	public function name()
	{
		return 'produits_rechercher';
	}

	/**
	 * @return string
	 */
	public function title()
	{
		return 'Search products';
	}

	/**
	 * @return string
	 */
	public function description()
	{
		return 'Search products and services in Dolibarr by words in the reference, label or barcode, with optional filters '
			.'(type, category, on sale, on purchase, stock below alert). Returns a compact page of results with id, ref, label, '
			.'selling price and total stock, plus the total number of matches. Use produit_lire with the id for the full card.';
	}

	/**
	 * @return array
	 */
	public function inputSchema()
	{
		return array(
			'type' => 'object',
			'properties' => array(
				'query' => array('type' => 'string', 'description' => 'Words to find in ref, label or barcode. Several words must all match. Empty: all products.'),
				'type' => array('type' => 'string', 'enum' => array('all', 'product', 'service'), 'description' => 'Default all.'),
				'category_id' => array('type' => 'integer', 'minimum' => 1, 'description' => 'Only products in this category (see categories_lister).'),
				'include_subcategories' => array('type' => 'boolean', 'description' => 'With category_id: also products of its sub-categories. Default true.'),
				'on_sale' => array('type' => 'boolean', 'description' => 'true: only products on sale; false: only products not on sale.'),
				'on_purchase' => array('type' => 'boolean', 'description' => 'true: only products on purchase; false: only products not on purchase.'),
				'below_stock_alert' => array('type' => 'boolean', 'description' => 'true: only products whose stock is below their alert threshold.'),
				'sort' => array('type' => 'string', 'enum' => array('ref', 'label', 'price', 'stock', 'created', 'modified'), 'description' => 'Default ref.'),
				'order' => array('type' => 'string', 'enum' => array('asc', 'desc'), 'description' => 'Default asc.'),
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
		return count(McpProductHelper::readableTypes($context)) > 0;
	}

	/**
	 * @param  array      $arguments Arguments
	 * @param  McpContext $context   Caller context
	 * @return array
	 */
	public function execute(array $arguments, McpContext $context)
	{
		$db = $context->db;

		$types = McpProductHelper::readableTypes($context);
		$type = isset($arguments['type']) ? $arguments['type'] : 'all';
		if ($type === 'product') {
			$types = array_intersect($types, array(0));
		} elseif ($type === 'service') {
			$types = array_intersect($types, array(1));
		}
		if (empty($types)) {
			throw new McpToolException('Permission denied: your Dolibarr user cannot read '.($type === 'service' ? 'services' : 'products').'.');
		}

		$withStock = isModEnabled('stock') && $context->hasRight('stock', 'lire');
		if (isset($arguments['sort']) && $arguments['sort'] === 'stock' && !$withStock) {
			throw new McpToolException('sort=stock needs the Stocks module and the permission to read stocks.');
		}
		if (!empty($arguments['category_id']) && !(isModEnabled('categorie') && $context->hasRight('categorie', 'lire'))) {
			throw new McpToolException('category_id needs the Categories module and the permission to read categories.');
		}
		if (!empty($arguments['below_stock_alert']) && !$withStock) {
			throw new McpToolException('below_stock_alert needs the Stocks module and the permission to read stocks.');
		}

		$limit = isset($arguments['limit']) ? (int) $arguments['limit'] : 20;
		$offset = isset($arguments['offset']) ? (int) $arguments['offset'] : 0;

		$from = " FROM ".$db->prefix()."product as p";
		$where = " WHERE p.entity IN (".getEntity('product').")";
		$where .= " AND p.fk_product_type IN (".$db->sanitize(implode(',', array_map('intval', $types))).")";
		if (!empty($arguments['category_id'])) {
			$categoryIds = array((int) $arguments['category_id']);
			if (!isset($arguments['include_subcategories']) || $arguments['include_subcategories']) {
				$categoryIds = McpProductHelper::categoryWithDescendants($db, (int) $arguments['category_id']);
			}
			$where .= " AND EXISTS (SELECT 1 FROM ".$db->prefix()."categorie_product as cp WHERE cp.fk_product = p.rowid";
			$where .= " AND cp.fk_categorie IN (".$db->sanitize(implode(',', $categoryIds))."))";
		}
		if (isset($arguments['on_sale'])) {
			$where .= " AND p.tosell = ".($arguments['on_sale'] ? 1 : 0);
		}
		if (isset($arguments['on_purchase'])) {
			$where .= " AND p.tobuy = ".($arguments['on_purchase'] ? 1 : 0);
		}
		if (!empty($arguments['below_stock_alert'])) {
			$where .= " AND p.fk_product_type = 0 AND p.seuil_stock_alerte IS NOT NULL AND p.seuil_stock_alerte > 0 AND COALESCE(p.stock, 0) < p.seuil_stock_alerte";
		}
		if (isset($arguments['query']) && trim($arguments['query']) !== '') {
			$where .= natural_search(array('p.ref', 'p.label', 'p.barcode'), trim($arguments['query']));
		}

		$total = 0;
		$resql = $db->query("SELECT COUNT(p.rowid) as nb".$from.$where);
		if (!$resql) {
			throw new RuntimeException($db->lasterror());
		}
		$obj = $db->fetch_object($resql);
		$total = $obj ? (int) $obj->nb : 0;

		$sortFields = array('ref' => 'p.ref', 'label' => 'p.label', 'price' => 'p.price', 'stock' => 'p.stock', 'created' => 'p.datec', 'modified' => 'p.tms');
		$sort = isset($arguments['sort']) ? $arguments['sort'] : 'ref';
		$order = (isset($arguments['order']) && $arguments['order'] === 'desc') ? 'DESC' : 'ASC';

		$sql = "SELECT p.rowid, p.ref, p.label, p.fk_product_type, p.price, p.price_ttc, p.price_base_type, p.tva_tx,";
		$sql .= " p.tosell, p.tobuy, p.barcode, p.stock, p.seuil_stock_alerte";
		$sql .= $from.$where;
		$sql .= " ORDER BY ".$sortFields[$sort]." ".$order.", p.rowid ASC";
		$sql .= $db->plimit($limit, $offset);

		$resql = $db->query($sql);
		if (!$resql) {
			throw new RuntimeException($db->lasterror());
		}

		$items = array();
		while ($obj = $db->fetch_object($resql)) {
			$item = array(
				'id' => (int) $obj->rowid,
				'ref' => $obj->ref,
				'label' => $obj->label,
				'type' => McpProductHelper::TYPES[(int) $obj->fk_product_type],
				'price_excl_tax' => McpProductHelper::num($obj->price),
				'price_incl_tax' => McpProductHelper::num($obj->price_ttc),
				'vat_rate' => McpProductHelper::num($obj->tva_tx),
				'on_sale' => (bool) $obj->tosell,
				'on_purchase' => (bool) $obj->tobuy,
			);
			if (!empty($obj->barcode)) {
				$item['barcode'] = $obj->barcode;
			}
			if ($withStock && (int) $obj->fk_product_type === 0) {
				$item['stock'] = (float) $obj->stock;
				if ($obj->seuil_stock_alerte !== null && $obj->seuil_stock_alerte !== '') {
					$item['stock_alert'] = (float) $obj->seuil_stock_alerte;
				}
			}
			$items[] = $item;
		}

		return array(
			'total' => $total,
			'offset' => $offset,
			'limit' => $limit,
			'has_more' => ($offset + count($items)) < $total,
			'currency' => $GLOBALS['conf']->currency,
			'products' => $items,
		);
	}
}
