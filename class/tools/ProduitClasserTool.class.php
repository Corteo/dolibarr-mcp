<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/ProduitClasserTool.class.php
 * \ingroup mcp
 * \brief   Tool produit_classer: add a product to categories or remove it from them.
 */

require_once __DIR__.'/McpProductHelper.class.php';

/**
 * Add or remove product categories (tags) of a product or service.
 */
class ProduitClasserTool extends McpTool
{
	/** @return string */
	public function name()
	{
		return 'produit_classer';
	}

	/** @return string */
	public function title()
	{
		return 'Categorize a product';
	}

	/** @return string */
	public function description()
	{
		return 'Adds one product or service to product categories (tags) and/or removes it from some, without touching the other '
			.'categories. Find the category ids with categories_lister. Ask the user to confirm before calling. Returns the categories after the change.';
	}

	/** @return array */
	public function inputSchema()
	{
		$props = McpProductHelper::identifierProperties();
		$list = array('type' => 'array', 'items' => array('type' => 'integer', 'minimum' => 1), 'maxItems' => 20);
		$props['add'] = $list + array('description' => 'Category ids to add the product to.');
		$props['remove'] = $list + array('description' => 'Category ids to remove the product from.');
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
		return isModEnabled('categorie') && $context->hasRight('categorie', 'lire') && count(McpProductHelper::writableTypes($context)) > 0;
	}

	/**
	 * @param  array      $arguments Arguments
	 * @param  McpContext $context   Caller context
	 * @return array
	 */
	public function execute(array $arguments, McpContext $context)
	{
		$add = isset($arguments['add']) ? array_values(array_unique(array_map('intval', $arguments['add']))) : array();
		$remove = isset($arguments['remove']) ? array_values(array_unique(array_map('intval', $arguments['remove']))) : array();
		if (!$add && !$remove) {
			throw new McpToolException('Give add and/or remove.');
		}
		if (array_intersect($add, $remove)) {
			throw new McpToolException('A category cannot be both added and removed.');
		}

		$p = McpProductHelper::fetchWritableProduct($context, $arguments);
		$cats = McpProductHelper::checkCategories($context, array_merge($add, $remove));

		$current = array();
		foreach ($this->categoriesOf($context, $p) as $c) {
			$current[] = (int) $c['id'];
		}
		$added = array();
		$removed = array();
		foreach ($add as $cid) {
			if (in_array($cid, $current, true)) {
				continue;
			}
			if ($cats[$cid]->add_type($p, Categorie::TYPE_PRODUCT) < 0) {
				throw new McpToolException('Could not add category '.$cid.': '.McpProductHelper::errorOf($cats[$cid]));
			}
			$added[] = $cid;
		}
		foreach ($remove as $cid) {
			if (!in_array($cid, $current, true)) {
				continue;
			}
			if ($cats[$cid]->del_type($p, Categorie::TYPE_PRODUCT) < 0) {
				throw new McpToolException('Could not remove category '.$cid.': '.McpProductHelper::errorOf($cats[$cid]));
			}
			$removed[] = $cid;
		}

		return array(
			'id' => (int) $p->id,
			'ref' => $p->ref,
			'label' => $p->label,
			'added' => $added,
			'removed' => $removed,
			'categories' => $this->categoriesOf($context, $p),
		);
	}

	/**
	 * @param  McpContext $context Caller context
	 * @param  Product    $p       Product
	 * @return array
	 */
	private function categoriesOf(McpContext $context, $p)
	{
		$c = new Categorie($context->db);
		$out = array();
		$list = $c->containing($p->id, Categorie::TYPE_PRODUCT);
		if (is_array($list)) {
			foreach ($list as $cat) {
				$out[] = array('id' => (int) $cat->id, 'label' => $cat->label);
			}
		}
		return $out;
	}
}
