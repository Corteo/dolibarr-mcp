<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/ProduitCreerTool.class.php
 * \ingroup mcp
 * \brief   Tool produit_creer: create a product or a service.
 */

require_once __DIR__.'/McpProductHelper.class.php';

/**
 * Create a product or a service.
 */
class ProduitCreerTool extends McpTool
{
	/** @return string */
	public function name()
	{
		return 'produit_creer';
	}

	/** @return string */
	public function title()
	{
		return 'Create a product';
	}

	/** @return string */
	public function description()
	{
		return 'Creates a product or a service in Dolibarr. Required: type and label. The ref is generated when Dolibarr has an automatic '
			.'numbering, otherwise give it. The selling price is excluding tax unless price_base is incl_tax; the VAT rate defaults to the '
			.'company default rate. Check with produits_rechercher that it does not exist yet, and ask the user to confirm before calling.';
	}

	/** @return array */
	public function inputSchema()
	{
		$props = array(
			'type' => array('type' => 'string', 'enum' => array('product', 'service'), 'description' => 'product (physical, can have stock) or service.'),
			'ref' => array('type' => 'string', 'minLength' => 1, 'maxLength' => 128, 'description' => 'Unique reference. Omit to use the automatic numbering, if Dolibarr has one.'),
			'price' => array('type' => 'number', 'minimum' => 0, 'description' => 'Selling price. Default 0.'),
			'price_base' => array('type' => 'string', 'enum' => array('excl_tax', 'incl_tax'), 'description' => 'Whether price is excluding or including tax. Default excl_tax.'),
			'vat_rate' => array('type' => 'number', 'minimum' => 0, 'maximum' => 100, 'description' => 'VAT rate in %, e.g. 20. Default: the company default rate.'),
			'min_price' => array('type' => 'number', 'minimum' => 0, 'description' => 'Minimum selling price, on the same base as price.'),
			'category_ids' => array('type' => 'array', 'items' => array('type' => 'integer', 'minimum' => 1), 'maxItems' => 20, 'description' => 'Product categories to put it in (see categories_lister).'),
		);
		$props = array_merge($props, McpProductHelper::editableProperties());
		$props['on_sale']['description'] .= ' Default true.';
		$props['on_purchase']['description'] .= ' Default true.';
		return array('type' => 'object', 'properties' => $props, 'required' => array('type', 'label'), 'additionalProperties' => false);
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
		return count(McpProductHelper::writableTypes($context)) > 0;
	}

	/**
	 * @param  array      $arguments Arguments
	 * @param  McpContext $context   Caller context
	 * @return array
	 */
	public function execute(array $arguments, McpContext $context)
	{
		global $mysoc;
		require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';

		$type = ($arguments['type'] === 'service') ? 1 : 0;
		if (!in_array($type, McpProductHelper::writableTypes($context), true)) {
			throw new McpToolException('Permission denied: your Dolibarr user cannot create '.($type ? 'services' : 'products').', or the module is disabled.');
		}

		$p = new Product($context->db);
		$p->type = $type;
		$p->ref = isset($arguments['ref']) ? trim($arguments['ref']) : '';
		$p->status = 1;
		$p->status_buy = 1;
		McpProductHelper::applyEditable($p, $arguments);

		$base = (isset($arguments['price_base']) && $arguments['price_base'] === 'incl_tax') ? 'TTC' : 'HT';
		$p->price_base_type = $base;
		$p->tva_tx = isset($arguments['vat_rate']) ? (float) $arguments['vat_rate'] : (float) get_default_tva($mysoc, $mysoc);
		if (isset($arguments['vat_rate'])) {
			McpProductHelper::checkVatRate($context, $p->tva_tx);
		}
		$price = isset($arguments['price']) ? (float) $arguments['price'] : 0;
		$min = isset($arguments['min_price']) ? (float) $arguments['min_price'] : 0;
		if ($min > $price + 1e-9) {
			throw new McpToolException('min_price ('.$min.') cannot be higher than price ('.$price.').');
		}
		if ($base === 'TTC') {
			$p->price_ttc = $price;
			$p->price_min_ttc = $min;
		} else {
			$p->price = $price;
			$p->price_min = $min;
		}

		$categoryIds = isset($arguments['category_ids']) ? array_values(array_unique(array_map('intval', $arguments['category_ids']))) : array();
		if ($categoryIds) {
			McpProductHelper::checkCategories($context, $categoryIds);
		}

		$id = $p->create($context->user);
		if ($id <= 0) {
			if ($p->error === 'ProductModuleNotSetupForAutoRef') {
				throw new McpToolException('Dolibarr has no automatic numbering for products: give a ref.');
			}
			throw new McpToolException('Product not created: '.McpProductHelper::errorOf($p));
		}

		$p->fetch($id);
		$warnings = array();
		if ($categoryIds && $p->setCategories($categoryIds) < 0) {
			$warnings[] = 'Created, but could not set the categories: '.McpProductHelper::errorOf($p);
		}

		$result = McpProductHelper::summary($p);
		$result['created'] = true;
		$requestedRef = isset($arguments['ref']) ? trim($arguments['ref']) : '';
		if ($requestedRef !== '' && $requestedRef !== $p->ref) {
			$result['note'] = 'Dolibarr changed the ref "'.$requestedRef.'" to "'.$p->ref.'" (special characters and spaces are not allowed).';
		}
		if ($categoryIds) {
			$result['category_ids'] = $categoryIds;
		}
		if ($warnings) {
			$result['warnings'] = $warnings;
		}
		return $result;
	}
}
