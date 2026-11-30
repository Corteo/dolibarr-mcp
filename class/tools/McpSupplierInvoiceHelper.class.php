<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/McpSupplierInvoiceHelper.class.php
 * \ingroup mcp
 * \brief   Shared code of the supplier invoice tools.
 */

require_once __DIR__.'/../McpTool.class.php';
require_once __DIR__.'/McpProductHelper.class.php';
require_once __DIR__.'/McpThirdpartyHelper.class.php';
require_once __DIR__.'/McpSalesHelper.class.php';
require_once __DIR__.'/McpInvoiceHelper.class.php';

/**
 * Helpers for the supplier invoice tools.
 */
class McpSupplierInvoiceHelper
{
	/** Status codes, as FactureFournisseur::STATUS_* */
	const STATUSES = array(0 => 'draft', 1 => 'unpaid', 2 => 'paid', 3 => 'abandoned');

	/** Type codes, as FactureFournisseur::TYPE_* */
	const TYPES = array(0 => 'standard', 1 => 'replacement', 2 => 'credit_note', 3 => 'deposit');

	/**
	 * @param  McpContext $context Caller context
	 * @return bool
	 */
	public static function canRead(McpContext $context)
	{
		return isModEnabled('supplier_invoice')
			&& ($context->hasRight('fournisseur', 'facture', 'lire') || $context->hasRight('supplier_invoice', 'lire'))
			&& McpThirdpartyHelper::canRead($context);
	}

	/**
	 * Create and edit drafts; also record payments, as in fourn/facture/paiement.php.
	 *
	 * @param  McpContext $context Caller context
	 * @return bool
	 */
	public static function canWrite(McpContext $context)
	{
		return self::canRead($context)
			&& ($context->hasRight('fournisseur', 'facture', 'creer') || $context->hasRight('supplier_invoice', 'creer'));
	}

	/**
	 * Same rule as fourn/facture/card.php ($usercanvalidate).
	 *
	 * @param  McpContext $context Caller context
	 * @return bool
	 */
	public static function canValidate(McpContext $context)
	{
		if (!self::canRead($context)) {
			return false;
		}
		if (getDolGlobalString('MAIN_USE_ADVANCED_PERMS')) {
			return $context->hasRight('fournisseur', 'supplier_invoice_advance', 'validate');
		}
		return self::canWrite($context);
	}

	/**
	 * SQL restriction to the supplier invoices the user may see.
	 *
	 * @param  McpContext $context Caller context
	 * @return string              Needs aliases f (facture_fourn) and s (societe)
	 */
	public static function visibilitySql(McpContext $context)
	{
		return " AND f.entity IN (".getEntity('supplier_invoice').")".McpThirdpartyHelper::visibilitySql($context, 's');
	}

	/**
	 * JSON Schema properties to identify one supplier invoice.
	 *
	 * @return array
	 */
	public static function identifierProperties()
	{
		return array(
			'id' => array('type' => 'integer', 'minimum' => 1, 'description' => 'Supplier invoice id (rowid). Preferred when known.'),
			'ref' => array('type' => 'string', 'minLength' => 1, 'description' => 'Exact Dolibarr ref, e.g. SI2611-0004 or (PROV12) for a draft. Not the supplier\'s own number: search that with factures_fournisseurs_rechercher.'),
		);
	}

	/**
	 * Load a supplier invoice the user may see, with its lines and thirdparty.
	 *
	 * @param  McpContext $context   Caller context
	 * @param  array      $arguments Arguments with id or ref
	 * @return FactureFournisseur
	 * @throws McpToolException
	 */
	public static function fetchInvoice(McpContext $context, array $arguments)
	{
		require_once DOL_DOCUMENT_ROOT.'/fourn/class/fournisseur.facture.class.php';
		$db = $context->db;
		$id = isset($arguments['id']) ? (int) $arguments['id'] : 0;
		$ref = isset($arguments['ref']) ? trim($arguments['ref']) : '';
		if ($id <= 0 && $ref === '') {
			throw new McpToolException('Give the supplier invoice id or ref. Use factures_fournisseurs_rechercher to find it.');
		}
		$label = $id > 0 ? 'id '.$id : 'ref '.$ref;
		$sql = "SELECT f.rowid, f.ref FROM ".$db->prefix()."facture_fourn as f INNER JOIN ".$db->prefix()."societe as s ON s.rowid = f.fk_soc WHERE ";
		$sql .= ($id > 0 ? "f.rowid = ".((int) $id) : "f.ref = '".$db->escape($ref)."'");
		$sql .= self::visibilitySql($context);
		$resql = $db->query($sql);
		$obj = $resql ? $db->fetch_object($resql) : null;
		if (!$obj) {
			throw new McpToolException('Supplier invoice not found ('.$label.'), or your Dolibarr user is not allowed to see it. Use factures_fournisseurs_rechercher.');
		}
		if ($id > 0 && $ref !== '' && $obj->ref !== $ref) {
			throw new McpToolException('The id and ref given do not designate the same supplier invoice (id '.$id.' is '.$obj->ref.'). Give only one of them.');
		}
		$f = new FactureFournisseur($db);
		if ($f->fetch((int) $obj->rowid) <= 0) {
			throw new McpToolException('Supplier invoice not found ('.$label.').');
		}
		$f->fetch_thirdparty();
		return $f;
	}

	/**
	 * Load a supplier invoice the user may modify (still a draft).
	 *
	 * @param  McpContext $context   Caller context
	 * @param  array      $arguments Arguments with id or ref
	 * @return FactureFournisseur
	 * @throws McpToolException
	 */
	public static function fetchDraft(McpContext $context, array $arguments)
	{
		$f = self::fetchInvoice($context, $arguments);
		if ((int) $f->status !== 0) {
			$hint = (int) $f->status === 1 ? ' In Dolibarr, use "Modify" on the invoice card to put it back to draft, if it has no payment.' : '';
			throw new McpToolException('Supplier invoice '.$f->ref.' is already validated ('.self::statusCode($f->status).'): only a draft can be changed.'.$hint);
		}
		return $f;
	}

	/**
	 * Supplier invoices already recorded with this supplier number.
	 *
	 * @param  DoliDB $db          Database
	 * @param  int    $socid       Supplier id
	 * @param  string $supplierRef Number given by the supplier
	 * @return array               Rows with rowid and ref
	 */
	public static function findBySupplierRef($db, $socid, $supplierRef)
	{
		$sql = "SELECT rowid, ref FROM ".$db->prefix()."facture_fourn WHERE fk_soc = ".((int) $socid);
		$sql .= " AND ref_supplier = '".$db->escape(trim($supplierRef))."' AND entity IN (".getEntity('supplier_invoice').")";
		$resql = $db->query($sql);
		$out = array();
		while ($resql && ($obj = $db->fetch_object($resql))) {
			$out[] = $obj;
		}
		return $out;
	}

	/**
	 * @param  int $status Dolibarr status
	 * @return string
	 */
	public static function statusCode($status)
	{
		$s = (int) $status;
		return isset(self::STATUSES[$s]) ? self::STATUSES[$s] : 'unknown';
	}

	/**
	 * @param  int $type Dolibarr type
	 * @return string
	 */
	public static function typeCode($type)
	{
		$t = (int) $type;
		return isset(self::TYPES[$t]) ? self::TYPES[$t] : 'unknown';
	}

	/**
	 * URL of the supplier invoice card in Dolibarr.
	 *
	 * @param  int $id Invoice id
	 * @return string
	 */
	public static function cardUrl($id)
	{
		return dol_buildpath('/fourn/facture/card.php', 2).'?facid='.((int) $id);
	}

	/**
	 * Payments of a supplier invoice.
	 *
	 * @param  DoliDB             $db Database
	 * @param  FactureFournisseur $f  Invoice
	 * @return array
	 */
	public static function payments($db, $f)
	{
		$sql = "SELECT p.rowid, p.ref, p.datep, p.num_paiement, pf.amount, c.code";
		$sql .= " FROM ".$db->prefix()."paiementfourn_facturefourn as pf INNER JOIN ".$db->prefix()."paiementfourn as p ON p.rowid = pf.fk_paiementfourn";
		$sql .= " LEFT JOIN ".$db->prefix()."c_paiement as c ON c.id = p.fk_paiement";
		$sql .= " WHERE pf.fk_facturefourn = ".((int) $f->id)." ORDER BY p.datep, p.rowid";
		$resql = $db->query($sql);
		$out = array();
		while ($resql && ($obj = $db->fetch_object($resql))) {
			$out[] = array_filter(array(
				'id' => (int) $obj->rowid,
				'ref' => $obj->ref,
				'date' => $obj->datep ? dol_print_date($db->jdate($obj->datep), '%Y-%m-%d') : null,
				'amount' => (float) $obj->amount,
				'mode' => $obj->code,
				'reference' => $obj->num_paiement,
			), function ($v) {
				return $v !== null && $v !== '';
			});
		}
		return $out;
	}

	/**
	 * Amount still to pay on a validated invoice.
	 *
	 * @param  FactureFournisseur $f Invoice
	 * @return float
	 */
	public static function remainToPay($f)
	{
		return (float) price2num($f->total_ttc - $f->getSommePaiement() - $f->getSumCreditNotesUsed() - $f->getSumDepositsUsed(), 'MT');
	}

	/**
	 * Full description of a supplier invoice.
	 *
	 * @param  McpContext         $context Caller context
	 * @param  FactureFournisseur $f       Invoice with lines and thirdparty
	 * @return array
	 */
	public static function describe(McpContext $context, $f)
	{
		require_once DOL_DOCUMENT_ROOT.'/core/lib/date.lib.php';
		$db = $context->db;
		$paid = (float) $f->getSommePaiement();
		$credits = (float) $f->getSumCreditNotesUsed() + (float) $f->getSumDepositsUsed();
		$remain = (int) $f->status === 1 ? (float) price2num($f->total_ttc - $paid - $credits, 'MT') : null;
		$overdue = (int) $f->status === 1 && !empty($f->date_echeance) && $f->date_echeance < dol_get_first_hour(dol_now());
		$out = array(
			'id' => (int) $f->id,
			'ref' => $f->ref,
			'supplier_ref' => $f->ref_supplier,
			'label' => $f->label,
			'type' => self::typeCode($f->type),
			'status' => self::statusCode($f->status),
			'thirdparty' => array('id' => (int) $f->socid, 'name' => is_object($f->thirdparty) ? $f->thirdparty->name : null),
			'date' => $f->date ? dol_print_date($f->date, '%Y-%m-%d') : null,
			'due_date' => $f->date_echeance ? dol_print_date($f->date_echeance, '%Y-%m-%d') : null,
			'overdue' => $overdue ?: null,
			'payment_term' => McpSalesHelper::dictionaryEntry($db, 'c_payment_term', $f->cond_reglement_id),
			'payment_mode' => McpSalesHelper::dictionaryEntry($db, 'c_paiement', $f->mode_reglement_id),
			'currency' => $f->multicurrency_code ?: getDolCurrency(),
			'total_excl_tax' => (float) $f->total_ht,
			'total_vat' => (float) $f->total_tva,
			'total_incl_tax' => (float) $f->total_ttc,
			'amount_paid' => (int) $f->status > 0 ? $paid : null,
			'credits_used' => $credits ?: null,
			'remain_to_pay' => $remain,
			'payments' => self::payments($db, $f) ?: null,
			'close_code' => (int) $f->status === 3 || ((int) $f->status === 2 && $f->close_code) ? $f->close_code : null,
			'note_public' => McpProductHelper::text($f->note_public),
			'note_private' => McpProductHelper::text($f->note_private),
			'lines' => McpSalesHelper::describeLines($f),
			'url' => self::cardUrl($f->id),
		);
		return array_filter($out, function ($v) {
			return $v !== null && $v !== '';
		});
	}

	/**
	 * JSON Schema of one purchase line to add.
	 *
	 * @return array
	 */
	public static function lineSchema()
	{
		return array(
			'type' => 'object',
			'properties' => array(
				'product_id' => array('type' => 'integer', 'minimum' => 1, 'description' => 'Product or service bought. Its purchase price from this supplier and VAT rate are used unless given.'),
				'product_ref' => array('type' => 'string', 'minLength' => 1, 'description' => 'Exact product ref, instead of product_id.'),
				'description' => array('type' => 'string', 'description' => 'Text of the line, as on the supplier invoice. Required for a free line (no product).'),
				'quantity' => array('type' => 'number', 'exclusiveMinimum' => 0, 'description' => 'Default 1.'),
				'unit_price' => array('type' => 'number', 'description' => 'Unit price as on the supplier invoice. Required for a free line, and for a product without a purchase price from this supplier.'),
				'price_base' => array('type' => 'string', 'enum' => array('excl_tax', 'incl_tax'), 'description' => 'Whether unit_price is excluding or including tax. Default excl_tax.'),
				'vat_rate' => array('type' => 'number', 'minimum' => 0, 'maximum' => 100, 'description' => 'VAT rate in %, as on the supplier invoice. Default: the product or supplier default rate.'),
				'discount_percent' => array('type' => 'number', 'minimum' => 0, 'maximum' => 100, 'description' => 'Line discount in %. Default 0.'),
				'type' => array('type' => 'string', 'enum' => array('product', 'service'), 'description' => 'For a free line only. Default service.'),
			),
			'additionalProperties' => false,
		);
	}

	/**
	 * Add purchase lines to a draft supplier invoice, the way fourn/facture/card.php does.
	 *
	 * Runs inside the caller's transaction; throws on the first refused line.
	 *
	 * @param  McpContext         $context Caller context
	 * @param  FactureFournisseur $f       Draft, with thirdparty loaded
	 * @param  array              $lines   Lines as described by lineSchema()
	 * @return string[]                    Warnings
	 * @throws McpToolException
	 */
	public static function addLines(McpContext $context, $f, array $lines)
	{
		global $mysoc;
		require_once DOL_DOCUMENT_ROOT.'/core/lib/price.lib.php';

		$warnings = array();
		foreach (array_values($lines) as $i => $line) {
			$n = 'lines['.$i.']';
			$qty = isset($line['quantity']) ? (float) $line['quantity'] : 1.0;
			if ($qty <= 0) {
				throw new McpToolException($n.': quantity must be positive.');
			}
			$discount = isset($line['discount_percent']) ? (float) $line['discount_percent'] : 0.0;
			$desc = isset($line['description']) ? trim($line['description']) : '';
			$hasProduct = !empty($line['product_id']) || (isset($line['product_ref']) && trim($line['product_ref']) !== '');
			$priceBase = (isset($line['price_base']) && $line['price_base'] === 'incl_tax') ? 'TTC' : 'HT';
			$productId = 0;
			$unit = null;
			$refSupplier = '';
			$npr = 0;

			if ($hasProduct) {
				$prod = McpProductHelper::fetchProduct($context, array_filter(array(
					'id' => isset($line['product_id']) ? (int) $line['product_id'] : 0,
					'ref' => isset($line['product_ref']) ? trim($line['product_ref']) : '',
				)));
				if (empty($prod->status_buy)) {
					throw new McpToolException($n.': '.$prod->ref.' is not for purchase. Mark it for purchase in Dolibarr, or use a free line with a description.');
				}
				$productId = (int) $prod->id;
				$type = (int) $prod->type;
				$unit = $prod->fk_unit;
				$found = $prod->get_buyprice(0, -1, $productId, 'none', (int) $f->socid) > 0;
				if ($found) {
					$refSupplier = (string) $prod->ref_supplier;
				}
				if (isset($line['unit_price'])) {
					$pu = (float) $line['unit_price'];
				} elseif ($found) {
					$pu = (float) price2num($prod->fourn_pu, 'MU');
					$priceBase = 'HT';
				} else {
					throw new McpToolException($n.': '.$prod->ref.' has no purchase price from this supplier: give the unit_price.');
				}
				if (isset($line['vat_rate'])) {
					$vat = (float) $line['vat_rate'];
				} else {
					$vat = (float) preg_replace('/\s*\(.*\)/', '', (string) get_default_tva($f->thirdparty, $mysoc, $productId, 0));
					$npr = (int) get_default_npr($f->thirdparty, $mysoc, $productId, 0);
				}
				$desc = getDolGlobalInt('PRODUIT_AUTOFILL_DESC') == 0 ? dol_concatdesc((string) $prod->description, $desc) : $desc;
			} else {
				if ($desc === '') {
					throw new McpToolException($n.': give a product_id, a product_ref or a description.');
				}
				if (!isset($line['unit_price'])) {
					throw new McpToolException($n.': unit_price is required for a free line.');
				}
				$pu = (float) $line['unit_price'];
				$type = (isset($line['type']) && $line['type'] === 'product') ? 0 : 1;
				$vat = isset($line['vat_rate']) ? (float) $line['vat_rate'] : (float) get_default_tva($f->thirdparty, $mysoc);
			}
			if ($pu < 0 && !getDolGlobalString('SUPPLIER_INVOICE_ENABLE_NEGATIVE_LINES')) {
				throw new McpToolException($n.': unit_price cannot be negative on a supplier invoice. Use discount_percent, or a credit note in Dolibarr.');
			}
			if (isset($line['vat_rate'])) {
				McpProductHelper::checkVatRate($context, $vat);
			} else {
				try {
					McpProductHelper::checkVatRate($context, $vat);
				} catch (McpToolException $e) {
					$warnings[] = $n.': the default VAT rate '.$vat.' % (from the supplier country) is not a rate of your company country. Check it against the invoice and give vat_rate.';
				}
			}

			$lt1 = get_localtax($vat, 1, $mysoc, $f->thirdparty, $npr);
			$lt2 = get_localtax($vat, 2, $mysoc, $f->thirdparty, $npr);
			$res = $f->addline($desc, $pu, $vat, $lt1, $lt2, $qty, $productId, $discount, 0, 0, 0, $npr ? 1 : 0, $priceBase, $type, -1, 0, array(), $unit, 0, 0, $refSupplier);
			if ($res <= 0) {
				throw new McpToolException($n.': line not added: '.McpProductHelper::errorOf($f));
			}
		}
		return $warnings;
	}

	/**
	 * Warning when the computed total differs from the one printed on the supplier invoice.
	 *
	 * @param  FactureFournisseur $f        Invoice, reloaded
	 * @param  array              $arguments Arguments, with optional expected_total_incl_tax
	 * @return string|null
	 */
	public static function totalWarning($f, array $arguments)
	{
		if (!isset($arguments['expected_total_incl_tax'])) {
			return null;
		}
		$expected = (float) $arguments['expected_total_incl_tax'];
		if (abs($expected - (float) $f->total_ttc) < 0.005) {
			return null;
		}
		return 'The total incl. tax computed by Dolibarr ('.price2num($f->total_ttc, 'MT').') differs from the total on the supplier invoice ('
			.price2num($expected, 'MT').'). Check the lines, prices and VAT rates before validating.';
	}
}
