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

	/**
	 * Can the user create/modify products, services, or both?
	 *
	 * @param  McpContext $context Caller context
	 * @return int[]               Allowed type codes (0 product, 1 service)
	 */
	public static function writableTypes(McpContext $context)
	{
		$types = array();
		if (isModEnabled('product') && $context->hasRight('produit', 'creer')) {
			$types[] = 0;
		}
		if (isModEnabled('service') && $context->hasRight('service', 'creer')) {
			$types[] = 1;
		}
		return $types;
	}

	/**
	 * Load a product the user may modify.
	 *
	 * @param  McpContext $context   Caller context
	 * @param  array      $arguments Tool arguments with id, ref or barcode
	 * @return Product
	 * @throws McpToolException
	 */
	public static function fetchWritableProduct(McpContext $context, array $arguments)
	{
		$product = self::fetchProduct($context, $arguments);
		if (!in_array((int) $product->type, self::writableTypes($context), true)) {
			throw new McpToolException('Permission denied: your Dolibarr user cannot modify '.(((int) $product->type === 1) ? 'services' : 'products').'.');
		}
		return $product;
	}

	/**
	 * Readable message from the errors of a Dolibarr object.
	 *
	 * @param  CommonObject $object  Object
	 * @param  string       $default Message when the object gives none
	 * @return string
	 */
	public static function errorOf($object, $default = 'Dolibarr refused the operation')
	{
		global $langs;
		$langs->loadLangs(array('errors', 'products', 'stocks'));
		$messages = array();
		if (!empty($object->error)) {
			$messages[] = $object->error;
		}
		if (!empty($object->errors) && is_array($object->errors)) {
			$messages = array_merge($messages, $object->errors);
		}
		$out = array();
		foreach (array_unique(array_filter($messages)) as $m) {
			$out[] = dol_string_nohtmltag($langs->transnoentitiesnoconv($m));
		}
		return $out ? implode(' ', $out) : $default;
	}

	/**
	 * JSON Schema properties of the editable fields shared by produit_creer and produit_modifier.
	 *
	 * @return array
	 */
	public static function editableProperties()
	{
		return array(
			'label' => array('type' => 'string', 'minLength' => 1, 'maxLength' => 255, 'description' => 'Label (name).'),
			'description' => array('type' => 'string', 'description' => 'Description (plain text).'),
			'on_sale' => array('type' => 'boolean', 'description' => 'Can be sold.'),
			'on_purchase' => array('type' => 'boolean', 'description' => 'Can be purchased.'),
			'barcode' => array('type' => 'string', 'maxLength' => 180, 'description' => 'Barcode value. Empty string to remove it.'),
			'cost_price' => array('type' => 'number', 'minimum' => 0, 'description' => 'Cost price excluding tax, used for margins.'),
			'stock_alert' => array('type' => 'number', 'minimum' => 0, 'description' => 'Stock alert threshold (products only).'),
			'desired_stock' => array('type' => 'number', 'minimum' => 0, 'description' => 'Desired stock (products only).'),
			'weight' => array('type' => 'number', 'minimum' => 0, 'description' => 'Weight in kg (products only).'),
			'url' => array('type' => 'string', 'maxLength' => 255, 'description' => 'Public URL of the product.'),
			'note_public' => array('type' => 'string', 'description' => 'Public note.'),
			'note_private' => array('type' => 'string', 'description' => 'Private note.'),
		);
	}

	/**
	 * Copy the editable fields given in the arguments to the product.
	 *
	 * @param  Product $product   Product
	 * @param  array   $arguments Arguments
	 * @return string[]           Names of the fields changed
	 */
	public static function applyEditable($product, array $arguments)
	{
		$isProduct = ((int) $product->type === 0);
		$changed = array();
		$map = array(
			'label' => 'label', 'description' => 'description', 'barcode' => 'barcode', 'url' => 'url',
			'note_public' => 'note_public', 'note_private' => 'note_private', 'cost_price' => 'cost_price',
		);
		foreach ($map as $arg => $field) {
			if (array_key_exists($arg, $arguments)) {
				$product->$field = is_string($arguments[$arg]) ? trim($arguments[$arg]) : $arguments[$arg];
				$changed[] = $arg;
			}
		}
		if (array_key_exists('on_sale', $arguments)) {
			$product->status = $arguments['on_sale'] ? 1 : 0;
			$changed[] = 'on_sale';
		}
		if (array_key_exists('on_purchase', $arguments)) {
			$product->status_buy = $arguments['on_purchase'] ? 1 : 0;
			$changed[] = 'on_purchase';
		}
		foreach (array('stock_alert' => 'seuil_stock_alerte', 'desired_stock' => 'desiredstock', 'weight' => 'weight') as $arg => $field) {
			if (array_key_exists($arg, $arguments)) {
				if (!$isProduct) {
					throw new McpToolException('"'.$arg.'" only applies to products, not to services.');
				}
				$product->$field = $arguments[$arg];
				if ($arg === 'weight') {
					$product->weight_units = 0; // kg
				}
				$changed[] = $arg;
			}
		}
		if (in_array('barcode', $changed, true) && $product->barcode !== '' && empty($product->barcode_type)) {
			$product->barcode_type = getDolGlobalInt('PRODUIT_DEFAULT_BARCODE_TYPE');
		}
		return $changed;
	}

	/**
	 * Short summary of a product returned by the write tools.
	 *
	 * @param  Product $product Product
	 * @return array
	 */
	public static function summary($product)
	{
		global $conf;
		return array(
			'id' => (int) $product->id,
			'ref' => $product->ref,
			'label' => $product->label,
			'type' => self::TYPES[(int) $product->type],
			'on_sale' => (bool) $product->status,
			'on_purchase' => (bool) $product->status_buy,
			'currency' => $conf->currency,
			'price_excl_tax' => self::num($product->price),
			'price_incl_tax' => self::num($product->price_ttc),
			'vat_rate' => self::num($product->tva_tx),
			'dolibarr_url' => self::cardUrl($product->id),
		);
	}

	/**
	 * Check that product categories exist and that the user may read them.
	 *
	 * @param  McpContext $context     Caller context
	 * @param  int[]      $categoryIds Category ids
	 * @return Categorie[]             Loaded categories, by id
	 * @throws McpToolException
	 */
	public static function checkCategories(McpContext $context, array $categoryIds)
	{
		if (!isModEnabled('categorie')) {
			throw new McpToolException('The Categories module is disabled in Dolibarr.');
		}
		require_once DOL_DOCUMENT_ROOT.'/categories/class/categorie.class.php';
		$out = array();
		foreach ($categoryIds as $cid) {
			$c = new Categorie($context->db);
			if ($c->fetch((int) $cid) <= 0 || !in_array((string) $c->type, array('0', Categorie::TYPE_PRODUCT), true)) {
				throw new McpToolException('Product category '.$cid.' not found. Use categories_lister.');
			}
			if (!in_array((int) $c->entity, array_map('intval', explode(',', getEntity('category'))), true)) {
				throw new McpToolException('Product category '.$cid.' not found. Use categories_lister.');
			}
			$out[(int) $cid] = $c;
		}
		return $out;
	}

	/**
	 * Check a VAT rate is one of the active rates of the company country.
	 *
	 * @param  McpContext $context Caller context
	 * @param  float      $rate    Rate in %
	 * @return void
	 * @throws McpToolException
	 */
	public static function checkVatRate(McpContext $context, $rate)
	{
		global $mysoc;
		$db = $context->db;
		if (empty($mysoc->country_id)) {
			return;
		}
		$rates = array();
		$sql = "SELECT DISTINCT taux FROM ".$db->prefix()."c_tva WHERE fk_pays = ".((int) $mysoc->country_id)." AND active = 1 ORDER BY taux";
		$resql = $db->query($sql);
		if (!$resql) {
			return;
		}
		while ($obj = $db->fetch_object($resql)) {
			$rates[] = (float) $obj->taux;
		}
		if (empty($rates)) {
			return;
		}
		foreach ($rates as $r) {
			if (abs($r - (float) $rate) < 0.0001) {
				return;
			}
		}
		throw new McpToolException('VAT rate '.$rate.' % is not an active rate for the company country. Valid rates: '.implode(', ', $rates).'.');
	}
}
