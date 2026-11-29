<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/McpProductHelper.class.php
 * \ingroup mcp
 * \brief   Shared code of the product tools: find a product, check rights, format values.
 */

require_once __DIR__.'/../McpTool.class.php';

/**
 * Helpers for product tools.
 */
class McpProductHelper
{
	/** Product types as exposed to the model. */
	const TYPES = array(0 => 'product', 1 => 'service');

	/**
	 * JSON Schema properties to identify one product.
	 *
	 * @return array
	 */
	public static function identifierProperties()
	{
		return array(
			'id' => array('type' => 'integer', 'minimum' => 1, 'description' => 'Product id (rowid). Preferred when known.'),
			'ref' => array('type' => 'string', 'minLength' => 1, 'description' => 'Exact product reference, e.g. PROD-001.'),
			'barcode' => array('type' => 'string', 'minLength' => 1, 'description' => 'Exact barcode.'),
		);
	}

	/**
	 * Can the user read products, services, or both?
	 *
	 * @param  McpContext $context Caller context
	 * @return int[]               Allowed type codes (0 product, 1 service)
	 */
	public static function readableTypes(McpContext $context)
	{
		$types = array();
		if (isModEnabled('product') && $context->hasRight('produit', 'lire')) {
			$types[] = 0;
		}
		if (isModEnabled('service') && $context->hasRight('service', 'lire')) {
			$types[] = 1;
		}
		return $types;
	}

	/**
	 * Load a product from id, ref or barcode and check the user may read it.
	 *
	 * @param  McpContext $context   Caller context
	 * @param  array      $arguments Tool arguments with id, ref or barcode
	 * @return Product
	 * @throws McpToolException
	 */
	public static function fetchProduct(McpContext $context, array $arguments)
	{
		require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';

		$id = isset($arguments['id']) ? (int) $arguments['id'] : 0;
		$ref = isset($arguments['ref']) ? (string) $arguments['ref'] : '';
		$barcode = isset($arguments['barcode']) ? (string) $arguments['barcode'] : '';
		if ($id <= 0 && $ref === '' && $barcode === '') {
			throw new McpToolException('Give the product id, ref or barcode. Use produits_rechercher to find it.');
		}

		$product = new Product($context->db);
		$result = $product->fetch($id, $id > 0 ? '' : $ref, '', ($id > 0 || $ref !== '') ? '' : $barcode);
		if ($result <= 0) {
			throw new McpToolException('Product not found ('.self::describeIdentifier($id, $ref, $barcode).'). Use produits_rechercher to find it.');
		}
		if (($ref !== '' && $product->ref !== $ref) || ($barcode !== '' && $product->barcode !== $barcode)) {
			throw new McpToolException('The id, ref and barcode given do not designate the same product (id '.$product->id.' is '.$product->ref.'). Give only one of them.');
		}
		if (!in_array((int) $product->entity, array_map('intval', explode(',', getEntity('product'))), true)) {
			throw new McpToolException('Product not found ('.self::describeIdentifier($id, $ref, $barcode).').');
		}
		if (!in_array((int) $product->type, self::readableTypes($context), true)) {
			throw new McpToolException('Permission denied: your Dolibarr user cannot read '.(((int) $product->type === 1) ? 'services' : 'products').'.');
		}
		return $product;
	}

	/**
	 * @param  int    $id      Id
	 * @param  string $ref     Ref
	 * @param  string $barcode Barcode
	 * @return string
	 */
	private static function describeIdentifier($id, $ref, $barcode)
	{
		if ($id > 0) {
			return 'id '.$id;
		}
		if ($ref !== '') {
			return 'ref '.$ref;
		}
		return 'barcode '.$barcode;
	}

	/**
	 * A product category and all its descendants.
	 *
	 * @param  DoliDB $db         Database handler
	 * @param  int    $categoryId Root category
	 * @return int[]
	 */
	public static function categoryWithDescendants($db, $categoryId)
	{
		$ids = array($categoryId);
		$frontier = array($categoryId);
		for ($depth = 0; $depth < 20 && !empty($frontier); $depth++) {
			$sql = "SELECT rowid FROM ".$db->prefix()."categorie WHERE type = 0 AND fk_parent IN (".$db->sanitize(implode(',', $frontier)).")";
			$sql .= " AND entity IN (".getEntity('category').")";
			$resql = $db->query($sql);
			if (!$resql) {
				break;
			}
			$frontier = array();
			while ($obj = $db->fetch_object($resql)) {
				if (!in_array((int) $obj->rowid, $ids, true)) {
					$ids[] = (int) $obj->rowid;
					$frontier[] = (int) $obj->rowid;
				}
			}
		}
		return $ids;
	}

	/**
	 * Lowercase text without accents, to compare search words.
	 *
	 * @param  string $text Text
	 * @return string
	 */
	public static function fold($text)
	{
		return mb_strtolower(dol_string_unaccent((string) $text));
	}

	/**
	 * Numeric value from the database, or null.
	 *
	 * @param  mixed $value Value
	 * @return float|null
	 */
	public static function num($value)
	{
		if ($value === null || $value === '') {
			return null;
		}
		return (float) $value;
	}

	/**
	 * Date as ISO 8601, or null.
	 *
	 * @param  int|string|null $timestamp Unix timestamp
	 * @return string|null
	 */
	public static function date($timestamp)
	{
		if (empty($timestamp)) {
			return null;
		}
		return dol_print_date($timestamp, 'dayhourrfc', 'gmt');
	}

	/**
	 * Plain text from a field that may contain HTML.
	 *
	 * @param  string|null $text Text
	 * @return string
	 */
	public static function text($text)
	{
		if ($text === null || $text === '') {
			return '';
		}
		return trim(dol_string_nohtmltag($text, 0));
	}

	/**
	 * URL of the product card in Dolibarr.
	 *
	 * @param  int $id Product id
	 * @return string
	 */
	public static function cardUrl($id)
	{
		return dol_buildpath('/product/card.php', 2).'?id='.((int) $id);
	}
}
