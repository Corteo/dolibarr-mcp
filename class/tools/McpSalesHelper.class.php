<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/McpSalesHelper.class.php
 * \ingroup mcp
 * \brief   Code shared by the sales document tools (proposals, orders, invoices).
 */

require_once __DIR__.'/../McpTool.class.php';
require_once __DIR__.'/McpProductHelper.class.php';

/**
 * Dates, dictionaries and lines of sales documents.
 */
class McpSalesHelper
{
	/**
	 * Parse a YYYY-MM-DD argument.
	 *
	 * @param  string $value Value
	 * @param  string $name  Argument name, for the error
	 * @return int           Timestamp at noon, local time
	 * @throws McpToolException
	 */
	public static function parseDate($value, $name)
	{
		if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string) $value, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
			throw new McpToolException($name.' must be a date YYYY-MM-DD.');
		}
		return dol_mktime(12, 0, 0, (int) $m[2], (int) $m[3], (int) $m[1]);
	}

	/**
	 * Id of an active dictionary entry from its code.
	 *
	 * @param  DoliDB $db    Database
	 * @param  string $table c_payment_term or c_paiement
	 * @param  string $code  Code
	 * @param  string $name  Argument name, for the error
	 * @return int
	 * @throws McpToolException
	 */
	public static function dictionaryId($db, $table, $code, $name)
	{
		$idField = $table === 'c_paiement' ? 'id' : 'rowid';
		$sql = "SELECT ".$idField." as id FROM ".$db->prefix().$table." WHERE code = '".$db->escape(trim($code))."' AND active = 1 AND entity IN (".getEntity($table).")";
		$resql = $db->query($sql);
		$obj = $resql ? $db->fetch_object($resql) : null;
		if (!$obj) {
			$codes = array();
			$resql = $db->query("SELECT code FROM ".$db->prefix().$table." WHERE active = 1 AND entity IN (".getEntity($table).") ORDER BY code");
			while ($resql && ($o = $db->fetch_object($resql))) {
				$codes[] = $o->code;
			}
			throw new McpToolException('Unknown '.$name.' "'.$code.'". Active codes: '.implode(', ', $codes).'.');
		}
		return (int) $obj->id;
	}

	/**
	 * Code and label of a dictionary entry.
	 *
	 * @param  DoliDB $db    Database
	 * @param  string $table c_payment_term or c_paiement
	 * @param  int    $id    Id
	 * @return array|null
	 */
	public static function dictionaryEntry($db, $table, $id)
	{
		if (empty($id)) {
			return null;
		}
		$idField = $table === 'c_paiement' ? 'id' : 'rowid';
		$resql = $db->query("SELECT code, libelle FROM ".$db->prefix().$table." WHERE ".$idField." = ".((int) $id));
		$obj = $resql ? $db->fetch_object($resql) : null;
		if (!$obj) {
			return null;
		}
		global $langs;
		$langs->load('bills');
		$key = ($table === 'c_paiement' ? 'PaymentType' : 'PaymentConditionShort').$obj->code;
		$label = $langs->transnoentitiesnoconv($key);
		return array('code' => $obj->code, 'label' => ($label !== $key ? $label : $obj->libelle));
	}

	/**
	 * JSON Schema of one line to add.
	 *
	 * @return array
	 */
	public static function lineSchema()
	{
		return array(
			'type' => 'object',
			'properties' => array(
				'product_id' => array('type' => 'integer', 'minimum' => 1, 'description' => 'Product or service id. Its price for this customer, VAT rate and description are used unless given.'),
				'product_ref' => array('type' => 'string', 'minLength' => 1, 'description' => 'Exact product ref, instead of product_id.'),
				'description' => array('type' => 'string', 'description' => 'Text of the line. Required for a free line (no product); added after the product description otherwise.'),
				'quantity' => array('type' => 'number', 'description' => 'Default 1.'),
				'unit_price' => array('type' => 'number', 'description' => 'Unit price. Required for a free line. For a product, omit it to use its selling price for this customer.'),
				'price_base' => array('type' => 'string', 'enum' => array('excl_tax', 'incl_tax'), 'description' => 'Whether unit_price is excluding or including tax. Default excl_tax.'),
				'vat_rate' => array('type' => 'number', 'minimum' => 0, 'maximum' => 100, 'description' => 'VAT rate in %. Default: the product rate, or the company default rate.'),
				'discount_percent' => array('type' => 'number', 'minimum' => 0, 'maximum' => 100, 'description' => 'Line discount in %. Default 0.'),
				'type' => array('type' => 'string', 'enum' => array('product', 'service'), 'description' => 'For a free line only. Default service.'),
			),
			'additionalProperties' => false,
		);
	}

	/**
	 * Add lines to a draft proposal, order or invoice, the way the Dolibarr cards do.
	 *
	 * Runs inside the caller's transaction; throws on the first refused line.
	 *
	 * @param  McpContext $context Caller context
	 * @param  Propal|Commande $doc Draft proposal, order or invoice, with thirdparty loaded
	 * @param  array      $lines   Lines as described by lineSchema()
	 * @return string[]            Warnings
	 * @throws McpToolException
	 */
	public static function addLines(McpContext $context, $doc, array $lines)
	{
		global $mysoc;
		require_once DOL_DOCUMENT_ROOT.'/core/lib/price.lib.php';

		$warnings = array();
		// A credit note gives money back: the minimum selling price and the "on sale" status do not apply.
		$isCreditNote = $doc->element === 'facture' && (int) $doc->type === 2;
		$mustRespectMin = !$isCreditNote && (!getDolGlobalString('MAIN_USE_ADVANCED_PERMS') || !$context->hasRight('produit', 'ignore_price_min_advance'));
		foreach (array_values($lines) as $i => $line) {
			$n = 'lines['.$i.']';
			$qty = isset($line['quantity']) ? (float) $line['quantity'] : 1.0;
			if ($qty < 0 && !($doc->element === 'propal' && getDolGlobalString('PROPAL_ENABLE_NEGATIVE_QTY'))) {
				throw new McpToolException($n.': quantity cannot be negative.');
			}
			$discount = isset($line['discount_percent']) ? (float) $line['discount_percent'] : 0.0;
			$desc = isset($line['description']) ? trim($line['description']) : '';
			$hasProduct = !empty($line['product_id']) || (isset($line['product_ref']) && trim($line['product_ref']) !== '');
			$priceBase = (isset($line['price_base']) && $line['price_base'] === 'incl_tax') ? 'TTC' : 'HT';
			$priceMin = 0.0;
			$priceMinTtc = 0.0;
			$productId = 0;
			$unit = null;

			if ($hasProduct) {
				$prod = McpProductHelper::fetchProduct($context, array_filter(array(
					'id' => isset($line['product_id']) ? (int) $line['product_id'] : 0,
					'ref' => isset($line['product_ref']) ? trim($line['product_ref']) : '',
				)));
				if (empty($prod->status) && !$isCreditNote) {
					throw new McpToolException($n.': '.$prod->ref.' is not on sale. Put it on sale first (produit_modifier) or use another product.');
				}
				$productId = (int) $prod->id;
				$type = (int) $prod->type;
				$unit = $prod->fk_unit;
				$sell = $prod->getSellPrice($mysoc, $doc->thirdparty);
				$vat = isset($line['vat_rate']) ? (float) $line['vat_rate'] : (float) preg_replace('/\s*\(.*\)/', '', (string) $sell['tva_tx']);
				$npr = isset($line['vat_rate']) ? 0 : (int) (isset($sell['tva_npr']) ? $sell['tva_npr'] : 0);
				if (isset($line['unit_price'])) {
					$puHt = $priceBase === 'HT' ? (float) $line['unit_price'] : (float) price2num($line['unit_price'] / (1 + $vat / 100), 'MU');
					$puTtc = $priceBase === 'TTC' ? (float) $line['unit_price'] : (float) price2num($line['unit_price'] * (1 + $vat / 100), 'MU');
				} else {
					$priceBase = empty($sell['price_base_type']) ? 'HT' : $sell['price_base_type'];
					$puHt = (float) $sell['pu_ht'];
					$puTtc = (float) $sell['pu_ttc'];
					if (isset($line['vat_rate'])) {
						if ($priceBase === 'HT') {
							$puTtc = (float) price2num($puHt * (1 + $vat / 100), 'MU');
						} else {
							$puHt = (float) price2num($puTtc / (1 + $vat / 100), 'MU');
						}
					}
				}
				if (!isset($line['unit_price']) && abs($puHt) < 1e-9) {
					$warnings[] = $n.': '.$prod->ref.' has no selling price, the line is at 0.';
				}
				$priceMin = (float) $sell['price_min'];
				// price_min_ttc is only returned since Dolibarr 21
				$priceMinTtc = isset($sell['price_min_ttc']) ? (float) $sell['price_min_ttc'] : (float) price2num($priceMin * (1 + $vat / 100), 'MU');
				$productDesc = $prod->description;
				$desc = getDolGlobalInt('PRODUIT_AUTOFILL_DESC') == 0 ? dol_concatdesc($productDesc, $desc) : $desc;
			} else {
				if ($desc === '') {
					throw new McpToolException($n.': give a product_id, a product_ref or a description.');
				}
				if (!isset($line['unit_price'])) {
					throw new McpToolException($n.': unit_price is required for a free line.');
				}
				$type = (isset($line['type']) && $line['type'] === 'product') ? 0 : 1;
				$vat = isset($line['vat_rate']) ? (float) $line['vat_rate'] : (float) get_default_tva($mysoc, $doc->thirdparty);
				$npr = 0;
				$puHt = $priceBase === 'HT' ? (float) $line['unit_price'] : (float) price2num($line['unit_price'] / (1 + $vat / 100), 'MU');
				$puTtc = $priceBase === 'TTC' ? (float) $line['unit_price'] : (float) price2num($line['unit_price'] * (1 + $vat / 100), 'MU');
			}
			if (isset($line['vat_rate'])) {
				McpProductHelper::checkVatRate($context, $vat);
			}

			if ($mustRespectMin) {
				if ($priceBase === 'HT' && $priceMin > 0 && $puHt * (1 - $discount / 100) < $priceMin - 1e-9) {
					throw new McpToolException($n.': the net price ('.price2num($puHt * (1 - $discount / 100), 'MU').' excl. tax) is below the minimum price of the product ('.price2num($priceMin, 'MU').' excl. tax).');
				}
				if ($priceBase === 'TTC' && $priceMinTtc > 0 && $puTtc * (1 - $discount / 100) < $priceMinTtc - 1e-9) {
					throw new McpToolException($n.': the net price ('.price2num($puTtc * (1 - $discount / 100), 'MU').' incl. tax) is below the minimum price of the product ('.price2num($priceMinTtc, 'MU').' incl. tax).');
				}
			}

			$infoBits = $npr ? 1 : 0;
			$lt1 = get_localtax($vat, 1, $doc->thirdparty, $mysoc, $npr);
			$lt2 = get_localtax($vat, 2, $doc->thirdparty, $mysoc, $npr);
			// The buying price is passed as '' so that Dolibarr sets it from the product as configured in the Margins module (defineBuyPrice).
			if ($doc->element === 'facture') {
				$res = $doc->addline($desc, $puHt, $qty, $vat, $lt1, $lt2, $productId, $discount, '', '', 0, $infoBits, 0, $priceBase, $puTtc, $type, -1, 0, '', 0, 0, null, '', '', array(), 100, 0, $unit);
			} elseif ($doc->element === 'commande') {
				$res = $doc->addline($desc, $puHt, $qty, $vat, $lt1, $lt2, $productId, $discount, $infoBits, 0, $priceBase, $puTtc, '', '', $type, -1, 0, 0, null, '', '', array(), $unit);
			} else {
				$res = $doc->addline($desc, $puHt, $qty, $vat, $lt1, $lt2, $productId, $discount, $priceBase, $puTtc, $infoBits, $type, -1, 0, 0, 0, '', '', '', '', array(), $unit);
			}
			if ($res <= 0) {
				throw new McpToolException($n.': line not added: '.McpProductHelper::errorOf($doc));
			}
		}
		return $warnings;
	}

	/**
	 * Lines of a proposal, order or invoice.
	 *
	 * @param  CommonObject $doc Document with lines loaded
	 * @return array
	 */
	public static function describeLines($doc)
	{
		$lines = array();
		foreach ($doc->lines as $l) {
			$lines[] = array_filter(array(
				'line_id' => (int) $l->id,
				'product_id' => $l->fk_product ? (int) $l->fk_product : null,
				'product_ref' => $l->product_ref,
				'product_label' => $l->product_label,
				'label' => $l->label,
				'description' => McpProductHelper::text($l->desc),
				'type' => ((int) $l->product_type === 1) ? 'service' : (((int) $l->product_type === 0) ? 'product' : null),
				'quantity' => (float) $l->qty,
				'unit_price' => (float) $l->subprice,
				'discount_percent' => (float) $l->remise_percent ?: null,
				'vat_rate' => (float) $l->tva_tx,
				'total_excl_tax' => (float) $l->total_ht,
				'total_incl_tax' => (float) $l->total_ttc,
			), function ($v) {
				return $v !== null && $v !== '';
			});
		}
		return $lines;
	}
}
