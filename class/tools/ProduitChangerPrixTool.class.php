<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/ProduitChangerPrixTool.class.php
 * \ingroup mcp
 * \brief   Tool produit_changer_prix: change the selling price of a product.
 */

require_once __DIR__.'/McpProductHelper.class.php';

/**
 * Change the selling price (and VAT, minimum price) of a product or service. Dolibarr keeps the price history.
 */
class ProduitChangerPrixTool extends McpTool
{
	/** @return string */
	public function name()
	{
		return 'produit_changer_prix';
	}

	/** @return string */
	public function title()
	{
		return 'Change a selling price';
	}

	/** @return string */
	public function description()
	{
		return 'Changes the selling price of one product or service found by id, ref or barcode. The price is excluding tax unless '
			.'price_base is incl_tax. VAT rate and minimum price are kept unless given. With price levels (customer segments) enabled, '
			.'give level (1 to n) to change one level. Dolibarr records the change in the price history. '
			.'Ask the user to confirm before calling. Returns the previous and new prices.';
	}

	/** @return array */
	public function inputSchema()
	{
		$props = McpProductHelper::identifierProperties();
		$props['price'] = array('type' => 'number', 'minimum' => 0, 'description' => 'New selling price.');
		$props['price_base'] = array('type' => 'string', 'enum' => array('excl_tax', 'incl_tax'), 'description' => 'Whether price is excluding or including tax. Default excl_tax.');
		$props['vat_rate'] = array('type' => 'number', 'minimum' => 0, 'maximum' => 100, 'description' => 'New VAT rate in %. Default: unchanged.');
		$props['min_price'] = array('type' => 'number', 'minimum' => 0, 'description' => 'New minimum selling price, on the same base. Default: unchanged.');
		$props['level'] = array('type' => 'integer', 'minimum' => 1, 'maximum' => 99, 'description' => 'Price level (customer segment), only when price levels are enabled. Default 1.');
		return array('type' => 'object', 'properties' => $props, 'required' => array('price'), 'additionalProperties' => false);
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
		return count(McpProductHelper::writableTypes($context)) > 0;
	}

	/**
	 * @param  array      $arguments Arguments
	 * @param  McpContext $context   Caller context
	 * @return array
	 */
	public function execute(array $arguments, McpContext $context)
	{
		global $conf;

		$p = McpProductHelper::fetchWritableProduct($context, $arguments);
		$multi = getDolGlobalString('PRODUIT_MULTIPRICES') || getDolGlobalString('PRODUIT_CUSTOMER_PRICES_BY_QTY_MULTIPRICES');
		$level = isset($arguments['level']) ? (int) $arguments['level'] : 0;
		if ($level > 0 && !$multi) {
			throw new McpToolException('Price levels are not enabled in Dolibarr: do not give level.');
		}
		if ($multi) {
			$max = getDolGlobalInt('PRODUIT_MULTIPRICES_LIMIT', 5);
			if ($level === 0) {
				$level = 1;
			}
			if ($level > $max) {
				throw new McpToolException('Level must be between 1 and '.$max.'.');
			}
		}

		if ($multi) {
			$before = array(
				'excl_tax' => McpProductHelper::num($p->multiprices[$level] ?? null),
				'incl_tax' => McpProductHelper::num($p->multiprices_ttc[$level] ?? null),
				'vat_rate' => McpProductHelper::num($p->multiprices_tva_tx[$level] ?? $p->tva_tx),
				'min_excl_tax' => McpProductHelper::num($p->multiprices_min[$level] ?? null),
			);
		} else {
			$before = array(
				'excl_tax' => McpProductHelper::num($p->price),
				'incl_tax' => McpProductHelper::num($p->price_ttc),
				'vat_rate' => McpProductHelper::num($p->tva_tx),
				'min_excl_tax' => McpProductHelper::num($p->price_min),
			);
		}

		$base = (isset($arguments['price_base']) && $arguments['price_base'] === 'incl_tax') ? 'TTC' : 'HT';
		$vat = isset($arguments['vat_rate']) ? (float) $arguments['vat_rate'] : (float) $before['vat_rate'];
		if (isset($arguments['vat_rate'])) {
			McpProductHelper::checkVatRate($context, $vat);
		}
		if (isset($arguments['min_price'])) {
			$min = (float) $arguments['min_price'];
		} else {
			// Keep the current minimum price, expressed on the new base.
			$minHt = (float) $before['min_excl_tax'];
			$min = ($base === 'TTC') ? $minHt * (1 + $vat / 100) : $minHt;
		}
		if ($min > (float) $arguments['price'] + 1e-9) {
			throw new McpToolException('The price is lower than the minimum price ('.$min.'). Give a lower min_price too.');
		}

		$res = $p->updatePrice((float) $arguments['price'], $base, $context->user, $vat, $min, $level);
		if ($res <= 0) {
			throw new McpToolException('Price not changed: '.McpProductHelper::errorOf($p));
		}
		$p->fetch($p->id);

		if ($multi) {
			$after = array(
				'excl_tax' => McpProductHelper::num($p->multiprices[$level] ?? null),
				'incl_tax' => McpProductHelper::num($p->multiprices_ttc[$level] ?? null),
				'vat_rate' => McpProductHelper::num($p->multiprices_tva_tx[$level] ?? $p->tva_tx),
				'min_excl_tax' => McpProductHelper::num($p->multiprices_min[$level] ?? null),
			);
		} else {
			$after = array(
				'excl_tax' => McpProductHelper::num($p->price),
				'incl_tax' => McpProductHelper::num($p->price_ttc),
				'vat_rate' => McpProductHelper::num($p->tva_tx),
				'min_excl_tax' => McpProductHelper::num($p->price_min),
			);
		}

		$result = array(
			'id' => (int) $p->id,
			'ref' => $p->ref,
			'label' => $p->label,
			'currency' => $conf->currency,
			'before' => $before,
			'after' => $after,
		);
		if ($multi) {
			$result['level'] = $level;
		}
		$result['dolibarr_url'] = McpProductHelper::cardUrl($p->id);
		return $result;
	}
}
