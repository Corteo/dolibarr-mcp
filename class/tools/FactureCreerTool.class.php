<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/FactureCreerTool.class.php
 * \ingroup mcp
 * \brief   Tool facture_creer: create a draft customer invoice.
 */

require_once __DIR__.'/McpInvoiceHelper.class.php';
require_once __DIR__.'/McpOrderHelper.class.php';
require_once __DIR__.'/McpProposalHelper.class.php';

/**
 * Create a draft standard invoice, from scratch, from an order or from a signed proposal.
 */
class FactureCreerTool extends McpTool
{
	/** @return string */
	public function name()
	{
		return 'facture_creer';
	}

	/** @return string */
	public function title()
	{
		return 'Create an invoice';
	}

	/** @return string */
	public function description()
	{
		return 'Creates a draft standard customer invoice (facture). Either from a validated order (from_order_id or from_order_ref) '
			.'or a signed proposal (from_proposal_id or from_proposal_ref): customer, lines, prices and terms are copied and the documents are linked, '
			.'as with "Create invoice" in Dolibarr. Or for a thirdparty with lines: a product (its price for this customer is used unless unit_price '
			.'is given) or a free line with a description and a unit_price. The due date follows the payment terms. The draft gets a provisional ref (PROV…); '
			.'facture_valider gives it its final number. Ask the user to confirm the customer, the lines and the prices before calling.';
	}

	/** @return array */
	public function inputSchema()
	{
		$props = array(
			'from_order_id' => array('type' => 'integer', 'minimum' => 1, 'description' => 'Validated order to invoice.'),
			'from_order_ref' => array('type' => 'string', 'minLength' => 1, 'description' => 'Ref of the order, instead of its id.'),
			'from_proposal_id' => array('type' => 'integer', 'minimum' => 1, 'description' => 'Signed proposal to invoice.'),
			'from_proposal_ref' => array('type' => 'string', 'minLength' => 1, 'description' => 'Ref of the proposal, instead of its id.'),
		);
		foreach (McpThirdpartyHelper::identifierProperties() as $k => $v) {
			$v['description'] .= ' Not with an order or a proposal.';
			$props['thirdparty_'.$k] = $v;
		}
		$props = array_merge($props, array(
			'customer_ref' => array('type' => 'string', 'maxLength' => 255, 'description' => 'Reference given by the customer.'),
			'date' => array('type' => 'string', 'description' => 'Invoice date YYYY-MM-DD. Default today.'),
			'payment_term_code' => array('type' => 'string', 'description' => 'Payment terms code of the Dolibarr dictionary, e.g. RECEP, 30D. Default: the source document or thirdparty terms.'),
			'payment_mode_code' => array('type' => 'string', 'description' => 'Payment method code, e.g. VIR, CHQ, CB. Default: the source document or thirdparty method.'),
			'note_public' => array('type' => 'string', 'description' => 'Note printed on the invoice.'),
			'note_private' => array('type' => 'string', 'description' => 'Internal note.'),
			'lines' => array('type' => 'array', 'items' => McpSalesHelper::lineSchema(), 'maxItems' => 100, 'description' => 'Lines of the invoice, in order. With a source document, they are added after the copied lines.'),
		));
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
	 * Load the source order or proposal, if any.
	 *
	 * @param  array      $arguments Arguments
	 * @param  McpContext $context   Caller context
	 * @return Commande|Propal|null
	 * @throws McpToolException
	 */
	private function source(array $arguments, McpContext $context)
	{
		$fromOrder = !empty($arguments['from_order_id']) || !empty($arguments['from_order_ref']);
		$fromProposal = !empty($arguments['from_proposal_id']) || !empty($arguments['from_proposal_ref']);
		if (!$fromOrder && !$fromProposal) {
			return null;
		}
		if ($fromOrder && $fromProposal) {
			throw new McpToolException('Give either an order or a proposal, not both.');
		}
		foreach (array('thirdparty_id', 'thirdparty_customer_code', 'thirdparty_supplier_code') as $k) {
			if (!empty($arguments[$k])) {
				throw new McpToolException('Give either a source document or a thirdparty, not both: the invoice is for the customer of the document.');
			}
		}
		if ($fromOrder) {
			if (!McpOrderHelper::canRead($context)) {
				throw new McpToolException('Permission denied: your Dolibarr user cannot read orders, or the module is disabled.');
			}
			$src = McpOrderHelper::fetchOrder($context, array_filter(array(
				'id' => isset($arguments['from_order_id']) ? (int) $arguments['from_order_id'] : 0,
				'ref' => isset($arguments['from_order_ref']) ? trim($arguments['from_order_ref']) : '',
			)));
			if ((int) $src->status <= 0) {
				throw new McpToolException('Order '.$src->ref.' is '.McpOrderHelper::statusCode($src->status).': only a validated order can be invoiced. Use commande_valider first.');
			}
			return $src;
		}
		if (!McpProposalHelper::canRead($context)) {
			throw new McpToolException('Permission denied: your Dolibarr user cannot read proposals, or the module is disabled.');
		}
		$src = McpProposalHelper::fetchProposal($context, array_filter(array(
			'id' => isset($arguments['from_proposal_id']) ? (int) $arguments['from_proposal_id'] : 0,
			'ref' => isset($arguments['from_proposal_ref']) ? trim($arguments['from_proposal_ref']) : '',
		)));
		if ((int) $src->status !== 2) {
			throw new McpToolException('Proposal '.$src->ref.' is '.str_replace('_', ' ', McpProposalHelper::statusCode($src->status)).': only a signed proposal can be invoiced. Use devis_cloturer with outcome signed first.');
		}
		return $src;
	}

	/**
	 * Existing invoices of a source document, to warn about duplicates.
	 *
	 * @param  DoliDB          $db  Database
	 * @param  Commande|Propal $src Source
	 * @return string[]
	 */
	private function existingInvoices($db, $src)
	{
		$sql = "SELECT f.ref FROM ".$db->prefix()."element_element as ee INNER JOIN ".$db->prefix()."facture as f ON f.rowid = ee.fk_target";
		$sql .= " WHERE ee.sourcetype = '".$db->escape($src->element)."' AND ee.targettype = 'facture' AND ee.fk_source = ".((int) $src->id)." AND f.fk_statut <> 3";
		$resql = $db->query($sql);
		$out = array();
		while ($resql && ($obj = $db->fetch_object($resql))) {
			$out[] = $obj->ref;
		}
		return $out;
	}

	/**
	 * @param  array      $arguments Arguments
	 * @param  McpContext $context   Caller context
	 * @return array
	 */
	public function execute(array $arguments, McpContext $context)
	{
		require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
		$db = $context->db;
		$lines = isset($arguments['lines']) ? $arguments['lines'] : array();
		$src = $this->source($arguments, $context);
		$existing = array();

		if ($src) {
			$soc = $src->thirdparty;
			$existing = $this->existingInvoices($db, $src);
		} else {
			$soc = McpThirdpartyHelper::fetchThirdparty($context, $arguments, 'thirdparty_');
			if (!in_array((int) $soc->client, array(1, 2, 3), true)) {
				throw new McpToolException('Thirdparty '.$soc->name.' is neither a customer nor a prospect. Make it a customer first (tiers_modifier with is_customer).');
			}
			if (!$lines) {
				throw new McpToolException('Give at least one line, or an order or a signed proposal to copy.');
			}
		}
		if ((int) $soc->status !== 1) {
			throw new McpToolException('Thirdparty '.$soc->name.' is closed. Reopen it first (tiers_modifier with active true).');
		}

		$f = new Facture($db);
		$date = !empty($arguments['date']) ? McpSalesHelper::parseDate($arguments['date'], 'date') : dol_now();
		$termId = !empty($arguments['payment_term_code']) ? McpSalesHelper::dictionaryId($db, 'c_payment_term', $arguments['payment_term_code'], 'payment_term_code') : 0;
		$modeId = !empty($arguments['payment_mode_code']) ? McpSalesHelper::dictionaryId($db, 'c_paiement', $arguments['payment_mode_code'], 'payment_mode_code') : 0;

		$db->begin();
		if ($src) {
			if (empty($src->lines) && method_exists($src, 'fetch_lines')) {
				$src->fetch_lines();
			}
			// createFromOrder() copies any document with lines and the usual header fields (proposals too).
			$f->createFromOrder($src, $context->user);
			$id = (int) $f->id;
			if ($id <= 0) {
				$db->rollback();
				throw new McpToolException('Invoice not created: '.McpProductHelper::errorOf($f));
			}
			$f->fetch($id);
			$changes = array();
			if (!empty($arguments['date'])) {
				$f->date = $date;
				$changes[] = 'date';
			}
			if (isset($arguments['customer_ref'])) {
				$f->ref_client = trim($arguments['customer_ref']);
				$f->ref_customer = $f->ref_client;
				$changes[] = 'ref';
			}
			foreach (array('note_public', 'note_private') as $k) {
				if (isset($arguments[$k])) {
					$f->$k = $arguments[$k];
					$changes[] = $k;
				}
			}
			if ($termId) {
				$f->cond_reglement_id = $termId;
			}
			if ($modeId) {
				$f->mode_reglement_id = $modeId;
			}
			if ($changes || $termId) {
				$f->date_lim_reglement = $f->calculate_date_lim_reglement($f->cond_reglement_id);
			}
			if (($changes || $termId || $modeId) && $f->update($context->user) < 0) {
				$db->rollback();
				throw new McpToolException('Invoice not created: '.McpProductHelper::errorOf($f));
			}
		} else {
			$f->socid = $soc->id;
			$f->type = Facture::TYPE_STANDARD;
			$f->date = $date;
			$f->ref_client = isset($arguments['customer_ref']) ? trim($arguments['customer_ref']) : '';
			$f->ref_customer = $f->ref_client;
			$f->cond_reglement_id = $termId ?: (int) $soc->cond_reglement_id;
			$f->mode_reglement_id = $modeId ?: (int) $soc->mode_reglement_id;
			$f->note_public = isset($arguments['note_public']) ? $arguments['note_public'] : '';
			$f->note_private = isset($arguments['note_private']) ? $arguments['note_private'] : '';
			$f->model_pdf = getDolGlobalString('FACTURE_ADDON_PDF');
			$id = $f->create($context->user);
			if ($id <= 0) {
				$db->rollback();
				throw new McpToolException('Invoice not created: '.McpProductHelper::errorOf($f));
			}
		}
		$f->fetch($id);
		$f->fetch_thirdparty();
		try {
			$warnings = McpSalesHelper::addLines($context, $f, $lines);
		} catch (Exception $e) {
			$db->rollback();
			throw new McpToolException('Invoice not created. '.$e->getMessage());
		}
		$db->commit();

		$f->fetch($id);
		$f->fetch_thirdparty();
		$result = McpInvoiceHelper::describe($context, $f);
		$result['created'] = true;
		if ($existing) {
			$warnings[] = $src->ref.' already had an invoice: '.implode(', ', $existing).'. Check this one is not a duplicate.';
		}
		if ($src && $src->element === 'commande' && !empty($src->billed)) {
			$warnings[] = 'Order '.$src->ref.' was already classified as billed.';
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
}
