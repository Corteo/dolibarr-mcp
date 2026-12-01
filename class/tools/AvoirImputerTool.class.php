<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/AvoirImputerTool.class.php
 * \ingroup mcp
 * \brief   Tool avoir_imputer: settle a validated credit note by deducting it from an invoice, or keep it as an available credit.
 */

require_once __DIR__.'/McpInvoiceHelper.class.php';

/**
 * Converts a credit note into available credit ("Convert into available credit") and, when asked,
 * uses that credit to reduce what remains to pay on an invoice of the same customer (as in compta/facture/card.php).
 */
class AvoirImputerTool extends McpTool
{
	/** @return string */
	public function name()
	{
		return 'avoir_imputer';
	}

	/** @return string */
	public function title()
	{
		return 'Settle a credit note';
	}

	/** @return string */
	public function description()
	{
		return 'Settles a validated credit note (avoir) without paying money back. use invoice (default): its amount is deducted from what remains to pay on the '
			.'invoice it corrects, or on another validated invoice of the same customer (invoice_id or invoice_ref); the invoice is classified paid when nothing remains, '
			.'and any surplus stays as an available credit. use credit: the whole amount is kept as an available credit of the customer, for a later invoice. '
			.'In both cases the credit note is classified as settled, as with "Convert into available credit" in Dolibarr. '
			.'To pay the money back instead, use facture_enregistrer_paiement on the credit note. Ask the user to confirm before calling.';
	}

	/** @return array */
	public function inputSchema()
	{
		$props = McpInvoiceHelper::identifierProperties();
		$props['id']['description'] = 'Credit note id (rowid).';
		$props['ref']['description'] = 'Exact credit note ref, e.g. AV2611-0001.';
		$props['use'] = array('type' => 'string', 'enum' => array('invoice', 'credit'), 'description' => 'invoice (default): deduct from an invoice; credit: keep as available credit.');
		$props['invoice_id'] = array('type' => 'integer', 'minimum' => 1, 'description' => 'Invoice to deduct from, for use invoice. Default: the invoice the credit note corrects.');
		$props['invoice_ref'] = array('type' => 'string', 'minLength' => 1, 'description' => 'Ref of that invoice, instead of its id.');
		return array('type' => 'object', 'properties' => $props, 'additionalProperties' => false);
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
		return McpInvoiceHelper::canWrite($context);
	}

	/**
	 * @param  array      $arguments Arguments
	 * @param  McpContext $context   Caller context
	 * @return array
	 */
	public function execute(array $arguments, McpContext $context)
	{
		require_once DOL_DOCUMENT_ROOT.'/core/class/discount.class.php';
		$db = $context->db;
		$user = $context->user;
		$use = isset($arguments['use']) ? $arguments['use'] : 'invoice';
		$cn = McpInvoiceHelper::fetchInvoice($context, array_intersect_key($arguments, array('id' => 1, 'ref' => 1)));
		if ((int) $cn->type !== Facture::TYPE_CREDIT_NOTE) {
			throw new McpToolException($cn->ref.' is not a credit note but a '.McpInvoiceHelper::typeCode($cn->type).'.');
		}
		if ((int) $cn->status === Facture::STATUS_DRAFT) {
			throw new McpToolException('Credit note '.$cn->ref.' is a draft: validate it first with facture_valider.');
		}
		if ($use === 'credit' && (!empty($arguments['invoice_id']) || !empty($arguments['invoice_ref']))) {
			throw new McpToolException('invoice_id and invoice_ref are only used with use invoice.');
		}

		$converted = $this->discounts($db, $cn->id, false);
		$target = null;
		if ($use === 'invoice') {
			$target = $this->target($context, $cn, $arguments);
		}

		$db->begin();
		$warnings = array();
		try {
			if (!$converted) {
				$this->convert($context, $cn);
			} elseif ($use === 'credit') {
				$unused = $this->discounts($db, $cn->id, true);
				throw new McpToolException('Credit note '.$cn->ref.' was already converted into available credit'
					.($unused ? ' ('.price2num(array_sum(array_column($unused, 'amount_ttc')), 'MT').' still unused).' : ', which is fully used.'));
			}
			$applied = array();
			if ($target) {
				$applied = $this->apply($context, $cn, $target, $warnings);
			}
		} catch (Exception $e) {
			$db->rollback();
			throw $e instanceof McpToolException ? $e : new McpToolException($e->getMessage());
		}
		$db->commit();

		$cn->fetch($cn->id);
		$cn->fetch_thirdparty();
		$left = $this->discounts($db, $cn->id, true);
		$result = array(
			'credit_note' => array('id' => (int) $cn->id, 'ref' => $cn->ref, 'total_incl_tax' => (float) $cn->total_ttc, 'status' => (int) $cn->status === Facture::STATUS_CLOSED ? 'settled' : McpInvoiceHelper::statusCode($cn->status)),
			'thirdparty' => array('id' => (int) $cn->socid, 'name' => is_object($cn->thirdparty) ? $cn->thirdparty->name : null),
		);
		if ($target) {
			$target->fetch($target->id);
			$remain = (float) price2num($target->total_ttc - $target->getSommePaiement() - $target->getSumCreditNotesUsed() - $target->getSumDepositsUsed(), 'MT');
			$result['deducted_from'] = array(
				'id' => (int) $target->id,
				'ref' => $target->ref,
				'amount' => (float) price2num(array_sum($applied), 'MT'),
				'remain_to_pay' => $remain,
				'status' => McpInvoiceHelper::statusCode($target->status),
				'url' => McpInvoiceHelper::cardUrl($target->id),
			);
		}
		$result['available_credit_left'] = (float) price2num(array_sum(array_column($left, 'amount_ttc')), 'MT');
		if ($result['available_credit_left'] > 0) {
			$result['notes'] = array('The available credit can be used later on another invoice of this customer, with avoir_imputer or in Dolibarr.');
		}
		if ($warnings) {
			$result['warnings'] = $warnings;
		}
		return $result;
	}

	/**
	 * Discounts created from this credit note.
	 *
	 * @param  DoliDB $db       Database
	 * @param  int    $id       Credit note id
	 * @param  bool   $unused   Only the ones not used yet
	 * @return array
	 */
	private function discounts($db, $id, $unused)
	{
		$sql = "SELECT rowid, amount_ttc FROM ".$db->prefix()."societe_remise_except WHERE fk_facture_source = ".((int) $id);
		if ($unused) {
			$sql .= " AND fk_facture IS NULL AND fk_facture_line IS NULL";
		}
		$sql .= " ORDER BY amount_ttc DESC, rowid";
		$resql = $db->query($sql);
		$out = array();
		while ($resql && ($obj = $db->fetch_object($resql))) {
			$out[] = array('id' => (int) $obj->rowid, 'amount_ttc' => (float) $obj->amount_ttc);
		}
		return $out;
	}

	/**
	 * Invoice the credit is deducted from.
	 *
	 * @param  McpContext $context   Caller context
	 * @param  Facture    $cn        Credit note
	 * @param  array      $arguments Arguments
	 * @return Facture
	 * @throws McpToolException
	 */
	private function target(McpContext $context, $cn, array $arguments)
	{
		if (!empty($arguments['invoice_id']) || !empty($arguments['invoice_ref'])) {
			$target = McpInvoiceHelper::fetchInvoice($context, array_filter(array(
				'id' => isset($arguments['invoice_id']) ? (int) $arguments['invoice_id'] : 0,
				'ref' => isset($arguments['invoice_ref']) ? $arguments['invoice_ref'] : '',
			)));
		} elseif (!empty($cn->fk_facture_source)) {
			$target = McpInvoiceHelper::fetchInvoice($context, array('id' => (int) $cn->fk_facture_source));
		} else {
			throw new McpToolException('Credit note '.$cn->ref.' does not correct a given invoice: give invoice_id, or use credit.');
		}
		if ((int) $target->socid !== (int) $cn->socid) {
			throw new McpToolException('Invoice '.$target->ref.' belongs to another thirdparty than the credit note.');
		}
		if (!in_array((int) $target->type, array(Facture::TYPE_STANDARD, Facture::TYPE_REPLACEMENT, Facture::TYPE_SITUATION), true)) {
			throw new McpToolException('Invoice '.$target->ref.' is a '.McpInvoiceHelper::typeCode($target->type).': a credit note can only be deducted from a standard invoice.');
		}
		if ((int) $target->status !== Facture::STATUS_VALIDATED || !empty($target->paye)) {
			throw new McpToolException('Invoice '.$target->ref.' is '.McpInvoiceHelper::statusCode($target->status).': only a validated unpaid invoice can receive a credit. Use credit to keep the amount for a later invoice, or refund it with facture_enregistrer_paiement.');
		}
		if ((string) $target->multicurrency_code !== (string) $cn->multicurrency_code) {
			throw new McpToolException('Invoice '.$target->ref.' and the credit note are not in the same currency.');
		}
		$remain = $target->total_ttc - $target->getSommePaiement() - $target->getSumCreditNotesUsed() - $target->getSumDepositsUsed();
		if ((float) price2num($remain, 'MT') <= 0) {
			throw new McpToolException('Nothing remains to pay on invoice '.$target->ref.'. Use credit to keep the amount for a later invoice, or refund it with facture_enregistrer_paiement.');
		}
		return $target;
	}

	/**
	 * Convert the credit note into available credit, one per VAT rate, then classify it settled (action converttoreduc of compta/facture/card.php).
	 *
	 * @param  McpContext $context Caller context
	 * @param  Facture    $cn      Credit note
	 * @return void
	 * @throws McpToolException
	 */
	private function convert(McpContext $context, $cn)
	{
		global $mysoc;
		if ((int) $cn->status !== Facture::STATUS_VALIDATED || !empty($cn->paye)) {
			throw new McpToolException('Credit note '.$cn->ref.' is already '.McpInvoiceHelper::statusCode($cn->status).'.');
		}
		$paid = (float) $cn->getSommePaiement();
		if (abs($paid) > 0.001 && !getDolGlobalString('INVOICE_ALLOW_REUSE_OF_CREDIT_WHEN_PARTIALLY_REFUNDED')) {
			throw new McpToolException('Credit note '.$cn->ref.' was already partly refunded: refund the rest with facture_enregistrer_paiement.');
		}
		if ((float) $cn->total_ht >= 0) {
			throw new McpToolException('Credit note '.$cn->ref.' has no amount to convert.');
		}
		$sums = array();
		foreach ($cn->lines as $line) {
			if ($line->product_type >= 9 || $line->total_ht == 0) {
				continue;
			}
			$key = $line->tva_tx.($line->vat_src_code ? ' ('.$line->vat_src_code.')' : '');
			foreach (array('total_ht', 'total_tva', 'total_ttc', 'total_localtax1', 'total_localtax2', 'multicurrency_total_ht', 'multicurrency_total_tva', 'multicurrency_total_ttc') as $k) {
				$sums[$key][$k] = (isset($sums[$key][$k]) ? $sums[$key][$k] : 0) + (float) $line->$k;
			}
		}
		$ratio = 1.0;
		if (abs($paid) > 0.001 && abs($paid) < abs($cn->total_ttc)) {
			$ratio = abs(($cn->total_ttc - $paid) / $cn->total_ttc);
		}
		foreach ($sums as $key => $s) {
			$reg = array();
			$code = preg_match('/\((.*)\)/', $key, $reg) ? $reg[1] : '';
			$rate = (float) preg_replace('/\s*\(.*\)/', '', $key);
			$taxes = getTaxesFromId($key, $cn->thirdparty, $mysoc, 0);
			$d = new DiscountAbsolute($context->db);
			$d->description = '(CREDIT_NOTE)';
			$d->fk_soc = $cn->socid;
			$d->socid = $cn->socid;
			$d->fk_facture_source = $cn->id;
			foreach (array('ht' => 'total_ht', 'tva' => 'total_tva', 'ttc' => 'total_ttc') as $short => $k) {
				$v = -(float) price2num($s[$k] * $ratio, 'MU');
				$d->{'amount_'.$short} = $v;
				$d->{'total_'.$short} = $v;
				$mv = -(float) price2num($s['multicurrency_'.$k] * $ratio, 'MU');
				$d->{'multicurrency_amount_'.$short} = $mv;
				$d->{'multicurrency_total_'.$short} = $mv;
			}
			$d->total_localtax1 = -(float) price2num($s['total_localtax1'] * $ratio, 'MU');
			$d->total_localtax2 = -(float) price2num($s['total_localtax2'] * $ratio, 'MU');
			$d->tva_tx = abs($rate);
			$d->localtax1_tx = $taxes['localtax1'];
			$d->localtax1_type = $taxes['localtax1_type'];
			$d->localtax2_tx = $taxes['localtax2'];
			$d->localtax2_type = $taxes['localtax2_type'];
			$d->vat_src_code = $code;
			if ($d->create($context->user) < 0) {
				throw new McpToolException('Credit note not converted: '.McpProductHelper::errorOf($d));
			}
		}
		if ($cn->setPaid($context->user) < 0) {
			throw new McpToolException('Credit note not converted: '.McpProductHelper::errorOf($cn));
		}
	}

	/**
	 * Use the unused credit of this credit note on the invoice, splitting the last part when it is larger than what remains.
	 *
	 * @param  McpContext $context  Caller context
	 * @param  Facture    $cn       Credit note
	 * @param  Facture    $target   Invoice
	 * @param  string[]   $warnings Warnings, completed
	 * @return float[]              Amounts deducted
	 * @throws McpToolException
	 */
	private function apply(McpContext $context, $cn, $target, array &$warnings)
	{
		$db = $context->db;
		$applied = array();
		$remain = (float) price2num($target->total_ttc - $target->getSommePaiement() - $target->getSumCreditNotesUsed() - $target->getSumDepositsUsed(), 'MT');
		foreach ($this->discounts($db, $cn->id, true) as $row) {
			if ($remain <= 0) {
				break;
			}
			$d = new DiscountAbsolute($db);
			if ($d->fetch($row['id']) <= 0) {
				throw new McpToolException('Credit '.$row['id'].' not found.');
			}
			$amount = (float) price2num($d->amount_ttc, 'MT');
			if ($amount > $remain + 0.001) {
				$d = $this->split($context, $d, $remain);
				$amount = (float) price2num($d->amount_ttc, 'MT');
			}
			if ($d->link_to_invoice(0, $target->id) < 0) {
				throw new McpToolException('Credit not deducted: '.McpProductHelper::errorOf($d));
			}
			$applied[] = $amount;
			$remain = (float) price2num($remain - $amount, 'MT');
		}
		if (!$applied) {
			throw new McpToolException('No unused credit of credit note '.$cn->ref.' could be deducted from invoice '.$target->ref.'.');
		}
		if ($remain <= 0 && $target->setPaid($context->user) < 0) {
			throw new McpToolException('Credit deducted but invoice not classified paid: '.McpProductHelper::errorOf($target));
		}
		return $applied;
	}

	/**
	 * Split an unused credit in two, as the "Split" action of comm/remx.php, and return the first part.
	 *
	 * @param  McpContext       $context Caller context
	 * @param  DiscountAbsolute $d       Credit to split
	 * @param  float            $first   Amount including tax of the first part
	 * @return DiscountAbsolute
	 * @throws McpToolException
	 */
	private function split(McpContext $context, $d, $first)
	{
		$parts = array(new DiscountAbsolute($context->db), new DiscountAbsolute($context->db));
		$amounts = array((float) price2num($first, 'MT'), (float) price2num($d->amount_ttc - $first, 'MT'));
		$ratio = (float) $d->amount_ttc != 0 ? (float) $d->multicurrency_amount_ttc / (float) $d->amount_ttc : 1;
		foreach ($parts as $i => $n) {
			foreach (array('fk_facture_source', 'fk_facture', 'fk_facture_line', 'fk_invoice_supplier_source', 'fk_invoice_supplier', 'fk_invoice_supplier_line',
				'description', 'fk_user', 'fk_soc', 'socid', 'discount_type', 'datec', 'tva_tx', 'vat_src_code', 'localtax1_tx', 'localtax1_type', 'localtax2_tx', 'localtax2_type') as $k) {
				$n->$k = $d->$k;
			}
			$n->amount_ttc = $amounts[$i];
			$n->amount_ht = (float) price2num($n->amount_ttc / (1 + $n->tva_tx / 100), 'MT');
			$n->amount_tva = (float) price2num($n->amount_ttc - $n->amount_ht, 'MT');
			$n->multicurrency_amount_ttc = (float) price2num($amounts[$i] * $ratio, 'MT');
			$n->multicurrency_amount_ht = (float) price2num($n->multicurrency_amount_ttc / (1 + $n->tva_tx / 100), 'MT');
			$n->multicurrency_amount_tva = (float) price2num($n->multicurrency_amount_ttc - $n->multicurrency_amount_ht, 'MT');
		}
		$d->fk_facture_source = 0; // Delete only this record, not the other parts of the same credit note (as comm/remx.php)
		$d->fk_invoice_supplier_source = 0;
		if ($d->delete($context->user) <= 0) {
			throw new McpToolException('Credit not split: '.McpProductHelper::errorOf($d));
		}
		foreach ($parts as $n) {
			if ($n->create($context->user) <= 0) {
				throw new McpToolException('Credit not split: '.McpProductHelper::errorOf($n));
			}
		}
		return $parts[0];
	}
}
