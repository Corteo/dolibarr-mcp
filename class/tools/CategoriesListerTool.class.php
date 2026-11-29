<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/CategoriesListerTool.class.php
 * \ingroup mcp
 * \brief   Tool categories_lister: tree of product categories.
 */

require_once __DIR__.'/McpProductHelper.class.php';

/**
 * List product categories with their full path and number of products.
 */
class CategoriesListerTool extends McpTool
{
	/**
	 * @return string
	 */
	public function name()
	{
		return 'categories_lister';
	}

	/**
	 * @return string
	 */
	public function title()
	{
		return 'List product categories';
	}

	/**
	 * @return string
	 */
	public function description()
	{
		return 'Lists the product categories (tags) with their id, label, full path in the tree, parent and number of products directly in each. '
			.'Use the id with produits_rechercher to filter products by category.';
	}

	/**
	 * @return array
	 */
	public function inputSchema()
	{
		return array(
			'type' => 'object',
			'properties' => array(
				'query' => array('type' => 'string', 'description' => 'Optional words to find in the label or full path.'),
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
		return isModEnabled('categorie') && $context->hasRight('categorie', 'lire');
	}

	/**
	 * @param  array      $arguments Arguments
	 * @param  McpContext $context   Caller context
	 * @return array
	 */
	public function execute(array $arguments, McpContext $context)
	{
		require_once DOL_DOCUMENT_ROOT.'/categories/class/categorie.class.php';
		$db = $context->db;

		$counts = array();
		$sql = "SELECT cp.fk_categorie, COUNT(cp.fk_product) as nb FROM ".$db->prefix()."categorie_product as cp GROUP BY cp.fk_categorie";
		$resql = $db->query($sql);
		if ($resql) {
			while ($obj = $db->fetch_object($resql)) {
				$counts[(int) $obj->fk_categorie] = (int) $obj->nb;
			}
		}

		$cat = new Categorie($db);
		$tree = $cat->get_full_arbo(Categorie::TYPE_PRODUCT);
		if (!is_array($tree)) {
			throw new RuntimeException($cat->error);
		}

		$query = isset($arguments['query']) ? McpProductHelper::fold(trim($arguments['query'])) : '';
		$items = array();
		foreach ($tree as $c) {
			$path = isset($c['fulllabel']) ? dol_string_nohtmltag($c['fulllabel'], 1) : $c['label'];
			if ($query !== '' && mb_strpos(McpProductHelper::fold($path), $query) === false) {
				continue;
			}
			$items[] = array(
				'id' => (int) $c['id'],
				'label' => $c['label'],
				'path' => $path,
				'parent_id' => !empty($c['fk_parent']) ? (int) $c['fk_parent'] : null,
				'level' => isset($c['level']) ? (int) $c['level'] : null,
				'products' => isset($counts[(int) $c['id']]) ? $counts[(int) $c['id']] : 0,
			);
		}

		return array('total' => count($items), 'categories' => $items);
	}
}
