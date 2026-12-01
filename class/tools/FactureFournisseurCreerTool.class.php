<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/FactureFournisseurCreerTool.class.php
 * \ingroup mcp
 * \brief   Tool facture_fournisseur_creer: record a received supplier invoice as a draft.
 */

require_once __DIR__.'/McpSupplierInvoiceHelper.class.php';

/**
 * Create a draft standard supplier invoice with its lines.
 */
class FactureFournisseurCreerTool extends McpTool
{
	/** @return string */
	public function name()
	{
		return 'facture_fournisseur_creer';
	}

	/** @return string */
	public function title()
	{
		return 'Record a supplier invoice';
	}

	/** @return string */
	public function description()
	{
		return 'Records a received supplier invoice (facture fournisseur, purchase) as a draft, with its lines. '
			.'Give the supplier (create it first with tiers_creer and is_supplier if it does not exist), the supplier\'s invoice number (supplier_ref), '
			.'the invoice date and the lines as printed: a product of the catalogue (its purchase price from this supplier is used unless unit_price is given) '
			.'or a free line with a description and a unit_price. The same supplier number cannot be recorded twice for a supplier. '
			.'Give expected_total_incl_tax, the total printed on the invoice, to be warned if the lines do not add up to it. '
			.'The draft gets a provisional ref (PROV…); facture_fournisseur_valider validates it. '
			.'Show the user the supplier, the number, the date, the lines and the totals, and ask them to confirm before calling.';
	}

	/** @return array */
	public function inputSchema()
	{
		$props = array(
			'supplier_id' => array('type' => 'integer', 'minimum' => 1, 'description' => 'Supplier thirdparty id. Use tiers_rechercher to find it.'),
			'supplier_code' => array('type' => 'string', 'minLength' => 1, 'description' => 'Supplier code in Dolibarr, instead of supplier_id.'),
		);
		$props = array_merge($props, array(
			'supplier_ref' => array('type' => 'string', 'minLength' => 1, 'maxLength' => 180, 'description' => 'Invoice number printed by the supplier. Required.'),
			'date' => array('type' => 'string', 'description' => 'Invoice date YYYY-MM-DD, as printed. Default today.'),
			'due_date' => array('type' => 'string', 'description' => 'Due date YYYY-MM-DD, as printed. Default: computed from the payment terms.'),
			'label' => array('type' => 'string', 'maxLength' => 255, 'description' => 'Short label, e.g. what was bought.'),
			'payment_term_code' => array('type' => 'string', 'description' => 'Payment terms code of the Dolibarr dictionary, e.g. RECEP, 30D. Default: the supplier terms.'),
			'payment_mode_code' => array('type' => 'string', 'description' => 'Payment method code, e.g. VIR, CHQ, CB, PRE. Default: the supplier method.'),
			'note_public' => array('type' => 'string', 'description' => 'Public note.'),
			'note_private' => array('type' => 'string', 'description' => 'Internal note.'),
			'lines' => array('type' => 'array', 'items' => McpSupplierInvoiceHelper::lineSchema(), 'minItems' => 1, 'maxItems' => 100, 'description' => 'Lines of the invoice, in order.'),
			'expected_total_incl_tax' => array('type' => 'number', 'description' => 'Total including tax printed on the supplier invoice, to check the lines against it.'),
		));
		return array('type' => 'object', 'properties' => $props, 'required' => array('supplier_ref', 'lines'), 'additionalProperties' => false);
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
		return McpSupplierInvoiceHelper::canWrite($context);
	}

	/**
	 * @param  array      $arguments Arguments
	 * @param  McpContext $context   Caller context
	 * @return array
	 */
	public function execute(array $arguments, McpContext $context)
	{
		require_once DOL_DOCUMENT_ROOT.'/fourn/class/fournisseur.facture.class.php';
		$db = $context->db;

		if (empty($arguments['supplier_id']) && empty($arguments['supplier_code'])) {
			throw new McpToolException('Give the supplier_id or supplier_code. Use tiers_rechercher to find the supplier, or tiers_creer with is_supplier to create it.');
		}
		$soc = McpThirdpartyHelper::fetchThirdparty($context, array_filter(array(
			'id' => isset($arguments['supplier_id']) ? (int) $arguments['supplier_id'] : 0,
			'supplier_code' => isset($arguments['supplier_code']) ? trim($arguments['supplier_code']) : '',
		)));
		if ((int) $soc->fournisseur !== 1) {
			throw new McpToolException('Thirdparty '.$soc->name.' is not a supplier. Make it a supplier first (tiers_modifier with is_supplier).');
		}
		if ((int) $soc->status !== 1) {
			throw new McpToolException('Thirdparty '.$soc->name.' is closed. Reopen it first (tiers_modifier with active true).');
		}
		$supplierRef = trim((string) $arguments['supplier_ref']);
		if ($supplierRef === '') {
			throw new McpToolException('supplier_ref is required: the invoice number printed by the supplier.');
		}
		$existing = McpSupplierInvoiceHelper::findBySupplierRef($db, $soc->id, $supplierRef);
		if ($existing) {
			throw new McpToolException('Invoice '.$supplierRef.' of '.$soc->name.' is already recorded as '.$existing[0]->ref.' (id '.$existing[0]->rowid.'). Use facture_fournisseur_lire to see it.');
		}

		$date = !empty($arguments['date']) ? McpSalesHelper::parseDate($arguments['date'], 'date') : dol_now();
		$termId = !empty($arguments['payment_term_code']) ? McpSalesHelper::dictionaryId($db, 'c_payment_term', $arguments['payment_term_code'], 'payment_term_code') : (int) $soc->cond_reglement_supplier_id;
		$modeId = !empty($arguments['payment_mode_code']) ? McpSalesHelper::dictionaryId($db, 'c_paiement', $arguments['payment_mode_code'], 'payment_mode_code') : (int) $soc->mode_reglement_supplier_id;

		$f = new FactureFournisseur($db);
		$f->socid = $soc->id;
		$f->thirdparty = $soc;
		$f->type = FactureFournisseur::TYPE_STANDARD;
		$f->ref_supplier = $supplierRef;
		$f->label = isset($arguments['label']) ? trim($arguments['label']) : '';
		$f->date = $date;
		$f->cond_reglement_id = $termId;
		$f->mode_reglement_id = $modeId;
		$f->fk_account = (int) $soc->fk_account;
		$f->note_public = isset($arguments['note_public']) ? $arguments['note_public'] : '';
		$f->note_private = isset($arguments['note_private']) ? $arguments['note_private'] : '';
		$f->model_pdf = getDolGlobalString('INVOICE_SUPPLIER_ADDON_PDF');
		$warnings = array();
		if (!empty($arguments['due_date'])) {
			$f->date_echeance = McpSalesHelper::parseDate($arguments['due_date'], 'due_date');
			if ($f->date_echeance < $date) {
				throw new McpToolException('due_date is before the invoice date.');
			}
		} else {
			$f->date_echeance = $f->calculate_date_lim_reglement($termId);
		}

		$db->begin();
		$id = $f->create($context->user);
		if ($id <= 0) {
			$db->rollback();
			throw new McpToolException('Supplier invoice not created: '.McpProductHelper::errorOf($f));
		}
		$f->fetch($id);
		$f->fetch_thirdparty();
		try {
			$warnings = array_merge($warnings, McpSupplierInvoiceHelper::addLines($context, $f, $arguments['lines']));
		} catch (Exception $e) {
			$db->rollback();
			throw new McpToolException('Supplier invoice not created. '.$e->getMessage());
		}
		$db->commit();

		$f->fetch($id);
		$f->fetch_thirdparty();
		$result = McpSupplierInvoiceHelper::describe($context, $f);
		$result['created'] = true;
		$check = McpSupplierInvoiceHelper::totalWarning($f, $arguments);
		if ($check) {
			$warnings[] = $check;
		}
		if ($warnings) {
			$result['warnings'] = $warnings;
		}
		return $result;
	}
}
