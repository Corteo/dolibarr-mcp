<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/ProduitLireTool.class.php
 * \ingroup mcp
 * \brief   Tool produit_lire: full card of one product.
 */

require_once __DIR__.'/McpProductHelper.class.php';

/**
 * Read the full card of a product or service.
 */
class ProduitLireTool extends McpTool
{
	/**
	 * @return string
	 */
	public function name()
	{
		return 'produit_lire';
	}

	/**
	 * @return string
	 */
	public function title()
	{
		return 'Read a product';
	}

	/**
	 * @return string
	 */
	public function description()
	{
		return 'Returns the full card of one product or service, found by id, ref or barcode: labels and description, status, '
			.'selling price and VAT, cost price, weight and size, stock summary, categories, extra fields and the link to the card in Dolibarr. '
			.'For price lists use produit_prix, for stock per warehouse use stock_lire.';
	}

	/**
	 * @return array
	 */
	public function inputSchema()
	{
		return array(
			'type' => 'object',
			'properties' => McpProductHelper::identifierProperties(),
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
		global $conf;

		$p = McpProductHelper::fetchProduct($context, $arguments);
		$isProduct = ((int) $p->type === 0);

		$data = array(
			'id' => (int) $p->id,
			'ref' => $p->ref,
			'label' => $p->label,
			'type' => McpProductHelper::TYPES[(int) $p->type],
			'description' => McpProductHelper::text($p->description),
			'on_sale' => (bool) $p->status,
			'on_purchase' => (bool) $p->status_buy,
			'barcode' => $p->barcode ? $p->barcode : null,
			'url' => $p->url ? $p->url : null,
			'currency' => $conf->currency,
			'price' => array(
				'excl_tax' => McpProductHelper::num($p->price),
				'incl_tax' => McpProductHelper::num($p->price_ttc),
				'base' => $p->price_base_type === 'TTC' ? 'incl_tax' : 'excl_tax',
				'vat_rate' => McpProductHelper::num($p->tva_tx),
				'min_excl_tax' => McpProductHelper::num($p->price_min),
			),
			'cost_price' => McpProductHelper::num($p->cost_price),
			'weighted_average_price' => McpProductHelper::num($p->pmp),
		);

		if (!$isProduct && $p->duration_value) {
			$data['duration'] = array('value' => (float) $p->duration_value, 'unit' => $p->duration_unit);
		}
		if ($isProduct) {
			$data['physical'] = array_filter(array(
				'weight' => McpProductHelper::num($p->weight),
				'weight_unit_scale' => $p->weight ? (int) $p->weight_units : null,
				'length' => McpProductHelper::num($p->length),
				'width' => McpProductHelper::num($p->width),
				'height' => McpProductHelper::num($p->height),
				'size_unit_scale' => $p->length ? (int) $p->length_units : null,
			), function ($v) {
				return $v !== null;
			});
			$data['managed_in_lots'] = (bool) $p->status_batch;
		}

		if ($isProduct && isModEnabled('stock') && $context->hasRight('stock', 'lire')) {
			$p->load_stock('nobatch');
			$data['stock'] = array(
				'real' => (float) $p->stock_reel,
				'virtual' => McpProductHelper::num($p->stock_theorique),
				'alert_threshold' => McpProductHelper::num($p->seuil_stock_alerte),
				'desired' => McpProductHelper::num($p->desiredstock),
				'warehouses_count' => count($p->stock_warehouse),
			);
		}

		if (isModEnabled('categorie') && $context->hasRight('categorie', 'lire')) {
			require_once DOL_DOCUMENT_ROOT.'/categories/class/categorie.class.php';
			$cat = new Categorie($context->db);
			$cats = $cat->containing($p->id, Categorie::TYPE_PRODUCT);
			$data['categories'] = array();
			if (is_array($cats)) {
				foreach ($cats as $c) {
					$data['categories'][] = array('id' => (int) $c->id, 'label' => $c->label);
				}
			}
		}

		$extra = array();
		if (!empty($p->array_options)) {
			foreach ($p->array_options as $key => $value) {
				if ($value !== null && $value !== '') {
					$extra[preg_replace('/^options_/', '', $key)] = $value;
				}
			}
		}
		if ($extra) {
			$data['extra_fields'] = $extra;
		}

		$data['note_public'] = McpProductHelper::text($p->note_public);
		$data['created_at'] = McpProductHelper::date($p->date_creation);
		$data['modified_at'] = McpProductHelper::date($p->date_modification);
		$data['dolibarr_url'] = McpProductHelper::cardUrl($p->id);

		return $data;
	}
}
