<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/McpInvoiceHelper.class.php
 * \ingroup mcp
 * \brief   Shared code of the customer invoice (facture) tools.
 */

require_once __DIR__.'/../McpTool.class.php';
require_once __DIR__.'/McpProductHelper.class.php';
require_once __DIR__.'/McpThirdpartyHelper.class.php';
require_once __DIR__.'/McpSalesHelper.class.php';

/**
 * Helpers for the customer invoice tools.
 */
class McpInvoiceHelper
{
	/** Status codes, as Facture::STATUS_* */
	const STATUSES = array(0 => 'draft', 1 => 'unpaid', 2 => 'paid', 3 => 'abandoned');

	/** Type codes, as Facture::TYPE_* */
	const TYPES = array(0 => 'standard', 1 => 'replacement', 2 => 'credit_note', 3 => 'deposit', 4 => 'proforma', 5 => 'situation');

	/**
	 * @param  McpContext $context Caller context
	 * @return bool
	 */
	public static function canRead(McpContext $context)
	{
		return isModEnabled('invoice') && $context->hasRight('facture', 'lire') && McpThirdpartyHelper::canRead($context);
	}

	/**
	 * @param  McpContext $context Caller context
	 * @return bool
	 */
	public static function canWrite(McpContext $context)
	{
		return self::canRead($context) && $context->hasRight('facture', 'creer');
	}

	/**
	 * Same rule as compta/facture/card.php ($usercanvalidate).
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
			return $context->hasRight('facture', 'invoice_advance', 'validate');
		}
		return $context->hasRight('facture', 'creer');
	}

	/**
	 * @param  McpContext $context Caller context
	 * @return bool
	 */
	public static function canPay(McpContext $context)
	{
		return self::canRead($context) && $context->hasRight('facture', 'paiement');
	}

	/**
	 * SQL restriction to the invoices the user may see: entity and thirdparty visibility.
	 *
	 * @param  McpContext $context Caller context
	 * @return string              Needs aliases f (facture) and s (societe)
	 */
	public static function visibilitySql(McpContext $context)
	{
		return " AND f.entity IN (".getEntity('invoice').")".McpThirdpartyHelper::visibilitySql($context, 's');
	}

	/**
	 * JSON Schema properties to identify one invoice.
	 *
	 * @return array
	 */
	public static function identifierProperties()
	{
		return array(
			'id' => array('type' => 'integer', 'minimum' => 1, 'description' => 'Invoice id (rowid). Preferred when known.'),
			'ref' => array('type' => 'string', 'minLength' => 1, 'description' => 'Exact invoice ref, e.g. FA2611-0004 or (PROV12) for a draft.'),
		);
	}

	/**
	 * Load an invoice the user may see, with its lines and thirdparty.
	 *
	 * @param  McpContext $context   Caller context
	 * @param  array      $arguments Arguments with id or ref
	 * @return Facture
	 * @throws McpToolException
	 */
	public static function fetchInvoice(McpContext $context, array $arguments)
	{
		require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
		$db = $context->db;
		$id = isset($arguments['id']) ? (int) $arguments['id'] : 0;
		$ref = isset($arguments['ref']) ? trim($arguments['ref']) : '';
		if ($id <= 0 && $ref === '') {
			throw new McpToolException('Give the invoice id or ref. Use factures_rechercher to find it.');
		}
		$label = $id > 0 ? 'id '.$id : 'ref '.$ref;
		$sql = "SELECT f.rowid, f.ref FROM ".$db->prefix()."facture as f INNER JOIN ".$db->prefix()."societe as s ON s.rowid = f.fk_soc WHERE ";
		$sql .= ($id > 0 ? "f.rowid = ".((int) $id) : "f.ref = '".$db->escape($ref)."'");
		$sql .= self::visibilitySql($context);
		$resql = $db->query($sql);
		$obj = $resql ? $db->fetch_object($resql) : null;
		if (!$obj) {
			throw new McpToolException('Invoice not found ('.$label.'), or your Dolibarr user is not allowed to see it. Use factures_rechercher.');
		}
		if ($id > 0 && $ref !== '' && $obj->ref !== $ref) {
			throw new McpToolException('The id and ref given do not designate the same invoice (id '.$id.' is '.$obj->ref.'). Give only one of them.');
		}
		$f = new Facture($db);
		if ($f->fetch((int) $obj->rowid) <= 0) {
			throw new McpToolException('Invoice not found ('.$label.').');
		}
		$f->fetch_thirdparty();
		return $f;
	}

	/**
	 * Load an invoice the user may modify (still a draft).
	 *
	 * @param  McpContext $context   Caller context
	 * @param  array      $arguments Arguments with id or ref
	 * @return Facture
	 * @throws McpToolException
	 */
	public static function fetchDraft(McpContext $context, array $arguments)
	{
		$f = self::fetchInvoice($context, $arguments);
		if ((int) $f->status !== 0) {
			$hint = ((int) $f->status === 1 && !getDolGlobalString('INVOICE_CAN_NEVER_BE_EDITED')) ? ' In Dolibarr, use "Modify" on the invoice card to put it back to draft, if it has no payment.' : '';
			throw new McpToolException('Invoice '.$f->ref.' is already validated ('.self::statusCode($f->status).'): only a draft can be changed.'.$hint);
		}
		return $f;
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
	 * URL of the invoice card in Dolibarr.
	 *
	 * @param  int $id Invoice id
	 * @return string
	 */
	public static function cardUrl($id)
	{
		return dol_buildpath('/compta/facture/card.php', 2).'?facid='.((int) $id);
	}

	/**
	 * Payments of an invoice.
	 *
	 * @param  DoliDB  $db Database
	 * @param  Facture $f  Invoice
	 * @return array
	 */
	public static function payments($db, $f)
	{
		$sql = "SELECT p.rowid, p.ref, p.datep, p.num_paiement, pf.amount, c.code";
		$sql .= " FROM ".$db->prefix()."paiement_facture as pf INNER JOIN ".$db->prefix()."paiement as p ON p.rowid = pf.fk_paiement";
		$sql .= " LEFT JOIN ".$db->prefix()."c_paiement as c ON c.id = p.fk_paiement";
		$sql .= " WHERE pf.fk_facture = ".((int) $f->id)." ORDER BY p.datep, p.rowid";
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
	 * Orders and proposals the invoice was created from.
	 *
	 * @param  DoliDB  $db Database
	 * @param  Facture $f  Invoice
	 * @return array
	 */
	public static function sources($db, $f)
	{
		$out = array();
		foreach (array('commande' => 'commande', 'propal' => 'propal') as $type => $table) {
			$sql = "SELECT x.rowid, x.ref FROM ".$db->prefix()."element_element as ee INNER JOIN ".$db->prefix().$table." as x ON x.rowid = ee.fk_source";
			$sql .= " WHERE ee.sourcetype = '".$type."' AND ee.targettype = 'facture' AND ee.fk_target = ".((int) $f->id);
			$resql = $db->query($sql);
			while ($resql && ($obj = $db->fetch_object($resql))) {
				$out[] = array('type' => $type === 'commande' ? 'order' : 'proposal', 'id' => (int) $obj->rowid, 'ref' => $obj->ref);
			}
		}
		return $out;
	}

	/**
	 * Full description of an invoice.
	 *
	 * @param  McpContext $context Caller context
	 * @param  Facture    $f       Invoice with lines and thirdparty
	 * @return array
	 */
	public static function describe(McpContext $context, $f)
	{
		require_once DOL_DOCUMENT_ROOT.'/core/lib/date.lib.php';
		$db = $context->db;
		$paid = (float) $f->getSommePaiement();
		$credits = (float) $f->getSumCreditNotesUsed() + (float) $f->getSumDepositsUsed();
		$remain = (int) $f->status === 1 ? (float) price2num($f->total_ttc - $paid - $credits, 'MT') : null;
		$overdue = (int) $f->status === 1 && !empty($f->date_lim_reglement) && $f->date_lim_reglement < dol_get_first_hour(dol_now());
		$out = array(
			'id' => (int) $f->id,
			'ref' => $f->ref,
			'customer_ref' => $f->ref_customer ?: $f->ref_client,
			'type' => self::typeCode($f->type),
			'status' => self::statusCode($f->status),
			'thirdparty' => array('id' => (int) $f->socid, 'name' => is_object($f->thirdparty) ? $f->thirdparty->name : null),
			'date' => $f->date ? dol_print_date($f->date, '%Y-%m-%d') : null,
			'due_date' => $f->date_lim_reglement ? dol_print_date($f->date_lim_reglement, '%Y-%m-%d') : null,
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
			'from' => self::sources($db, $f) ?: null,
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
	 * Open bank accounts, to choose where a payment goes.
	 *
	 * @param  DoliDB $db Database
	 * @return array
	 */
	public static function bankAccounts($db)
	{
		$sql = "SELECT rowid, ref, label, currency_code FROM ".$db->prefix()."bank_account WHERE clos = 0 AND entity IN (".getEntity('bank_account').") ORDER BY rowid";
		$resql = $db->query($sql);
		$out = array();
		while ($resql && ($obj = $db->fetch_object($resql))) {
			$out[] = array('id' => (int) $obj->rowid, 'ref' => $obj->ref, 'label' => $obj->label, 'currency' => $obj->currency_code);
		}
		return $out;
	}

	/**
	 * Warning when a draft could not be validated as it stands.
	 *
	 * @param  Facture $f Draft invoice, reloaded
	 * @return string|null
	 */
	public static function negativeWarning($f)
	{
		if ((int) $f->type === 2) {
			return (float) $f->total_ht > 0 ? 'The total of this credit note is positive ('.price2num($f->total_ht, 'MT').' excl. tax): it cannot be validated as it is.' : null;
		}
		if (!getDolGlobalString('FACTURE_ENABLE_NEGATIVE') && (float) $f->total_ttc < 0) {
			return 'The total is negative ('.price2num($f->total_ttc, 'MT').'): this invoice cannot be validated as it is.';
		}
		return null;
	}
}
