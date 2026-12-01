<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/AvoirCreerTool.class.php
 * \ingroup mcp
 * \brief   Tool avoir_creer: draft credit note correcting a validated customer invoice.
 */

require_once __DIR__.'/McpInvoiceHelper.class.php';

/**
 * Creates a draft credit note from an invoice, as "Create credit note" in Dolibarr (compta/facture/card.php).
 */
class AvoirCreerTool extends McpTool
{
	/** @return string */
	public function name()
	{
		return 'avoir_creer';
	}

	/** @return string */
	public function title()
	{
		return 'Create a credit note';
	}

	/** @return string */
	public function description()
	{
		return 'Creates a draft credit note (avoir) correcting a validated customer invoice, as "Create credit note" in Dolibarr. '
			.'A validated invoice cannot be changed or deleted: a credit note cancels it in full or in part. '
			.'mode all_lines (default) copies every line of the invoice (full cancellation); remaining_amount makes one line for what remains unpaid; '
			.'lines takes the lines you give, with positive prices (e.g. one returned item, or a commercial gesture): Dolibarr makes them negative. '
			.'Then validate it with facture_valider, and settle it with avoir_imputer (deduct it from the invoice or keep it as a credit) '
			.'or refund it with facture_enregistrer_paiement. Show the user the invoice and the amounts and ask them to confirm before calling.';
	}

	/** @return array */
	public function inputSchema()
	{
		return array(
			'type' => 'object',
			'properties' => array(
				'invoice_id' => array('type' => 'integer', 'minimum' => 1, 'description' => 'Invoice to correct.'),
				'invoice_ref' => array('type' => 'string', 'minLength' => 1, 'description' => 'Ref of the invoice, instead of its id.'),
				'mode' => array('type' => 'string', 'enum' => array('all_lines', 'remaining_amount', 'lines'), 'description' => 'all_lines (default), remaining_amount or lines.'),
				'lines' => array('type' => 'array', 'items' => McpSalesHelper::lineSchema(), 'minItems' => 1, 'maxItems' => 100, 'description' => 'Lines of the credit note for mode lines, with positive prices and quantities.'),
				'date' => array('type' => 'string', 'description' => 'Credit note date YYYY-MM-DD. Default today.'),
				'note_public' => array('type' => 'string', 'description' => 'Note printed on the credit note, e.g. the reason.'),
				'note_private' => array('type' => 'string', 'description' => 'Internal note.'),
			),
			'additionalProperties' => false,
		);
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
		global $langs, $mysoc;
		require_once DOL_DOCUMENT_ROOT.'/core/lib/date.lib.php';
		$db = $context->db;
		$mode = isset($arguments['mode']) ? $arguments['mode'] : 'all_lines';
		$lines = isset($arguments['lines']) ? $arguments['lines'] : array();
		if ($mode === 'lines' && !$lines) {
			throw new McpToolException('Give the lines of the credit note, or use mode all_lines or remaining_amount.');
		}
		if ($mode !== 'lines' && $lines) {
			throw new McpToolException('lines is only used with mode lines.');
		}
		$src = McpInvoiceHelper::fetchInvoice($context, array_filter(array(
			'id' => isset($arguments['invoice_id']) ? (int) $arguments['invoice_id'] : 0,
			'ref' => isset($arguments['invoice_ref']) ? $arguments['invoice_ref'] : '',
		)));
		$this->checkSource($src);

		$date = !empty($arguments['date']) ? McpSalesHelper::parseDate($arguments['date'], 'date') : dol_now();
		if ($date > dol_get_last_hour(dol_now()) + getDolGlobalInt('INVOICE_MAX_FUTURE_DELAY')) {
			throw new McpToolException('The credit note date cannot be in the future.');
		}
		$remain = (float) price2num($src->total_ttc - $src->getSommePaiement() - $src->getSumCreditNotesUsed() - $src->getSumDepositsUsed(), 'MT');
		if ($mode === 'remaining_amount' && ($src->paye || $remain <= 0)) {
			throw new McpToolException('Nothing remains to pay on invoice '.$src->ref.': use mode all_lines or lines.');
		}

		$f = new Facture($db);
		$f->socid = $src->socid;
		$f->entity = $src->entity;
		$f->type = Facture::TYPE_CREDIT_NOTE;
		$f->fk_facture_source = $src->id;
		$f->date = $date;
		$f->ref_client = $src->ref_client;
		$f->ref_customer = $src->ref_client;
		$f->note_public = isset($arguments['note_public']) ? $arguments['note_public'] : '';
		$f->note_private = isset($arguments['note_private']) ? $arguments['note_private'] : '';
		$f->model_pdf = getDolGlobalString('FACTURE_ADDON_PDF');
		$f->fk_project = $src->fk_project;
		$f->cond_reglement_id = 0;
		$f->mode_reglement_id = $src->mode_reglement_id;
		$f->fk_account = $src->fk_account;
		$f->multicurrency_code = $src->multicurrency_code;
		$f->multicurrency_tx = $src->multicurrency_tx;
		$f->pos_source = $src->pos_source;
		$f->module_source = $src->module_source;

		$db->begin();
		$id = $f->create($context->user);
		if ($id <= 0) {
			$db->rollback();
			throw new McpToolException('Credit note not created: '.McpProductHelper::errorOf($f));
		}
		if ($f->copy_linked_contact($src, 'internal') < 0 || $f->copy_linked_contact($src, 'external') < 0) {
			$db->rollback();
			throw new McpToolException('Credit note not created: '.McpProductHelper::errorOf($f));
		}
		$warnings = array();
		try {
			if ($mode === 'all_lines') {
				$this->copyLines($f, $src);
			} elseif ($mode === 'remaining_amount') {
				$vat = 0;
				$setting = getDolGlobalString('INVOICE_VAT_TO_USE_ON_CREDIT_NOTE_WHEN_GENERATED_FROM_REMAIN_TO_PAY');
				if ($setting === 'default') {
					$vat = get_default_tva($mysoc, $src->thirdparty);
				} elseif ((float) $setting > 0) {
					$vat = (float) $setting;
				}
				$langs->load('bills');
				if ($f->addline($langs->trans('invoiceAvoirLineWithPaymentRestAmount'), 0, 1, $vat, 0, 0, 0, 0, '', '', 0, 0, 0, 'TTC', -$remain) <= 0) {
					throw new McpToolException('line not added: '.McpProductHelper::errorOf($f));
				}
			} else {
				$f->fetch($id);
				$f->fetch_thirdparty();
				$warnings = McpSalesHelper::addLines($context, $f, $lines);
			}
		} catch (Exception $e) {
			$db->rollback();
			throw new McpToolException('Credit note not created. '.$e->getMessage());
		}
		$src->fetchObjectLinked();
		if (!empty($src->linkedObjectsIds)) {
			foreach ($src->linkedObjectsIds as $type => $ids) {
				$f->add_object_linked($type, current($ids));
			}
		}
		$db->commit();

		$f->fetch($id);
		$f->fetch_thirdparty();
		$result = McpInvoiceHelper::describe($context, $f);
		$result['created'] = true;
		$result['corrects_invoice'] = array('id' => (int) $src->id, 'ref' => $src->ref, 'total_incl_tax' => (float) $src->total_ttc, 'remain_to_pay' => $src->paye ? 0.0 : $remain);
		if (abs((float) $f->total_ttc) > abs((float) $src->total_ttc) + 0.001) {
			$warnings[] = 'The credit note ('.price2num(abs($f->total_ttc), 'MT').') is larger than the invoice it corrects ('.price2num($src->total_ttc, 'MT').').';
		}
		$neg = McpInvoiceHelper::negativeWarning($f);
		if ($neg) {
			$warnings[] = $neg;
		}
		if ($warnings) {
			$result['warnings'] = $warnings;
		}
		return $result;
	}

	/**
	 * Same rules as the "Create credit note" button of the invoice card.
	 *
	 * @param  Facture $src Invoice to correct
	 * @return void
	 * @throws McpToolException
	 */
	private function checkSource($src)
	{
		$type = (int) $src->type;
		$allowed = $type === Facture::TYPE_STANDARD || $type === Facture::TYPE_PROFORMA
			|| ($type === Facture::TYPE_DEPOSIT && !getDolGlobalString('FACTURE_DEPOSITS_ARE_JUST_PAYMENTS'));
		if (!$allowed) {
			throw new McpToolException('Invoice '.$src->ref.' is a '.McpInvoiceHelper::typeCode($type).': a credit note can only correct a standard invoice or a deposit invoice.');
		}
		if ((int) $src->status === Facture::STATUS_DRAFT) {
			throw new McpToolException('Invoice '.$src->ref.' is a draft: change it or delete its lines instead of making a credit note.');
		}
		if ($src->getIdReplacingInvoice() > 0) {
			throw new McpToolException('Invoice '.$src->ref.' was replaced by another invoice: correct the replacing one.');
		}
		if ($src->module_source === 'takepos') {
			throw new McpToolException('Invoice '.$src->ref.' comes from the point of sale (TakePOS): make the credit note there.');
		}
		if (!empty($src->multicurrency_code) && $src->multicurrency_code !== getDolCurrency()) {
			throw new McpToolException('Invoice '.$src->ref.' is in '.$src->multicurrency_code.': make its credit note in Dolibarr.');
		}
	}

	/**
	 * Copy the lines of the invoice with opposite amounts, as invoiceAvoirWithLines in compta/facture/card.php.
	 *
	 * @param  Facture $f   Credit note
	 * @param  Facture $src Invoice to correct
	 * @return void
	 * @throws McpToolException
	 */
	private function copyLines($f, $src)
	{
		$parent = 0;
		foreach ($src->lines as $line) {
			if (method_exists($line, 'fetch_optionals')) {
				$line->fetch_optionals();
			}
			if (($line->product_type != 9 && empty($line->fk_parent_line)) || $line->product_type == 9) {
				$parent = 0;
			}
			$line->fk_facture = $f->id;
			$line->fk_parent_line = $parent;
			foreach (array('subprice', 'total_ht', 'total_tva', 'total_ttc', 'total_localtax1', 'total_localtax2',
				'multicurrency_subprice', 'multicurrency_total_ht', 'multicurrency_total_tva', 'multicurrency_total_ttc') as $k) {
				$line->$k = -$line->$k;
			}
			$line->context['createcreditnotefrominvoice'] = 1;
			$res = $line->insert(0, 1);
			if ($res <= 0) {
				throw new McpToolException('line not copied: '.McpProductHelper::errorOf($line));
			}
			if ($line->product_type == 9) {
				$parent = $res;
			}
		}
		$f->fetch($f->id);
		if ($f->update_price(1) < 0) {
			throw new McpToolException(McpProductHelper::errorOf($f));
		}
	}
}
