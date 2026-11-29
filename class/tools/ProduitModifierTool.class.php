<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/ProduitModifierTool.class.php
 * \ingroup mcp
 * \brief   Tool produit_modifier: change fields of a product.
 */

require_once __DIR__.'/McpProductHelper.class.php';

/**
 * Change the fields of a product or service (not the price, see produit_changer_prix).
 */
class ProduitModifierTool extends McpTool
{
	/** @return string */
	public function name()
	{
		return 'produit_modifier';
	}

	/** @return string */
	public function title()
	{
		return 'Modify a product';
	}

	/** @return string */
	public function description()
	{
		return 'Changes fields of one product or service found by id, ref or barcode: label, description, new_ref, on sale/on purchase, '
			.'barcode, cost price, stock alert, desired stock, weight, URL, notes. Only the fields given are changed. To change the selling '
			.'price use produit_changer_prix, for stock use stock_corriger, for categories produit_classer. Ask the user to confirm before calling. '
			.'Returns the previous and new values.';
	}

	/** @return array */
	public function inputSchema()
	{
		$props = McpProductHelper::identifierProperties();
		$props['new_ref'] = array('type' => 'string', 'minLength' => 1, 'maxLength' => 128, 'description' => 'New reference.');
		foreach (McpProductHelper::editableProperties() as $name => $def) {
			// "barcode" identifies the product here: the new barcode is "new_barcode".
			$props[$name === 'barcode' ? 'new_barcode' : $name] = $def;
		}
		return array('type' => 'object', 'properties' => $props, 'additionalProperties' => false);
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
		$p = McpProductHelper::fetchWritableProduct($context, $arguments);
		$fields = array_diff_key($arguments, array('id' => 1, 'ref' => 1, 'barcode' => 1));
		if (array_key_exists('new_barcode', $fields)) {
			$fields['barcode'] = $fields['new_barcode'];
			unset($fields['new_barcode']);
		}
		if (empty($fields)) {
			throw new McpToolException('Nothing to change: give at least one field.');
		}

		$watch = array('label' => 'label', 'description' => 'description', 'barcode' => 'barcode', 'url' => 'url', 'note_public' => 'note_public',
			'note_private' => 'note_private', 'cost_price' => 'cost_price', 'on_sale' => 'status', 'on_purchase' => 'status_buy',
			'stock_alert' => 'seuil_stock_alerte', 'desired_stock' => 'desiredstock', 'weight' => 'weight', 'new_ref' => 'ref');
		$before = array();
		foreach ($watch as $arg => $field) {
			$before[$arg] = $p->$field;
		}

		// Product::update() compares with oldcopy (ref rename of the documents folder, lots). Must be a Product clone taken before the changes.
		$p->oldcopy = dol_clone($p, 1);

		$changed = McpProductHelper::applyEditable($p, $fields);
		if (isset($fields['new_ref'])) {
			$p->ref = trim($fields['new_ref']);
			$changed[] = 'new_ref';
		}

		if ($p->update($p->id, $context->user) <= 0) {
			throw new McpToolException('Product not modified: '.McpProductHelper::errorOf($p));
		}

		$changes = array();
		foreach ($changed as $arg) {
			$field = $watch[$arg];
			$old = $before[$arg];
			$new = $p->$field;
			if (in_array($arg, array('on_sale', 'on_purchase'), true)) {
				$old = (bool) $old;
				$new = (bool) $new;
			}
			$changes[$arg === 'new_ref' ? 'ref' : $arg] = array('before' => $old, 'after' => $new);
		}
		$result = McpProductHelper::summary($p);
		$result['changes'] = $changes;
		return $result;
	}
}
