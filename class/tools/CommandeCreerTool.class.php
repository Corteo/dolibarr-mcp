<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/CommandeCreerTool.class.php
 * \ingroup mcp
 * \brief   Tool commande_creer: create a draft customer order.
 */

require_once __DIR__.'/McpOrderHelper.class.php';
require_once __DIR__.'/McpProposalHelper.class.php';

/**
 * Create a draft order, from scratch or from a signed proposal.
 */
class CommandeCreerTool extends McpTool
{
	/** @return string */
	public function name()
	{
		return 'commande_creer';
	}

	/** @return string */
	public function title()
	{
		return 'Create an order';
	}

	/** @return string */
	public function description()
	{
		return 'Creates a draft customer order (commande). Either from a signed proposal (from_proposal_id or from_proposal_ref: '
			.'customer, lines, prices and terms are copied and the documents are linked, as with "Create order" in Dolibarr), '
			.'or for a thirdparty with lines: a product (its price for this customer is used unless unit_price is given) or a free line '
			.'with a description and a unit_price. Payment terms default to those of the thirdparty. The draft gets a provisional ref (PROV…); '
			.'commande_valider gives it its final ref. Ask the user to confirm the customer, the lines and the prices before calling.';
	}

	/** @return array */
	public function inputSchema()
	{
		$props = array(
			'from_proposal_id' => array('type' => 'integer', 'minimum' => 1, 'description' => 'Signed proposal to turn into an order.'),
			'from_proposal_ref' => array('type' => 'string', 'minLength' => 1, 'description' => 'Ref of the signed proposal, instead of its id.'),
		);
		foreach (McpThirdpartyHelper::identifierProperties() as $k => $v) {
			$v['description'] .= ' Not with a proposal.';
			$props['thirdparty_'.$k] = $v;
		}
		$props = array_merge($props, array(
			'customer_ref' => array('type' => 'string', 'maxLength' => 255, 'description' => 'Reference given by the customer (its purchase order number).'),
			'date' => array('type' => 'string', 'description' => 'Order date YYYY-MM-DD. Default today.'),
			'delivery_date' => array('type' => 'string', 'description' => 'Planned delivery date YYYY-MM-DD.'),
			'payment_term_code' => array('type' => 'string', 'description' => 'Payment terms code of the Dolibarr dictionary, e.g. RECEP, 30D. Default: the proposal or thirdparty terms.'),
			'payment_mode_code' => array('type' => 'string', 'description' => 'Payment method code, e.g. VIR, CHQ, CB. Default: the proposal or thirdparty method.'),
			'note_public' => array('type' => 'string', 'description' => 'Note printed on the order.'),
			'note_private' => array('type' => 'string', 'description' => 'Internal note.'),
			'lines' => array('type' => 'array', 'items' => McpSalesHelper::lineSchema(), 'maxItems' => 100, 'description' => 'Lines of the order, in order. With a proposal, they are added after the copied lines.'),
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
		return McpOrderHelper::canWrite($context);
	}

	/**
	 * @param  array      $arguments Arguments
	 * @param  McpContext $context   Caller context
	 * @return array
	 */
	public function execute(array $arguments, McpContext $context)
	{
		require_once DOL_DOCUMENT_ROOT.'/commande/class/commande.class.php';
		$db = $context->db;
		$fromProposal = !empty($arguments['from_proposal_id']) || !empty($arguments['from_proposal_ref']);
		$lines = isset($arguments['lines']) ? $arguments['lines'] : array();

		if ($fromProposal) {
			foreach (array('thirdparty_id', 'thirdparty_customer_code', 'thirdparty_supplier_code') as $k) {
				if (!empty($arguments[$k])) {
					throw new McpToolException('Give either a proposal or a thirdparty, not both: the order is for the customer of the proposal.');
				}
			}
			if (!McpProposalHelper::canRead($context)) {
				throw new McpToolException('Permission denied: your Dolibarr user cannot read proposals, or the module is disabled.');
			}
			$propal = McpProposalHelper::fetchProposal($context, array_filter(array(
				'id' => isset($arguments['from_proposal_id']) ? (int) $arguments['from_proposal_id'] : 0,
				'ref' => isset($arguments['from_proposal_ref']) ? trim($arguments['from_proposal_ref']) : '',
			)));
			if ((int) $propal->status !== 2) {
				throw new McpToolException('Proposal '.$propal->ref.' is '.str_replace('_', ' ', McpProposalHelper::statusCode($propal->status)).': only a signed proposal can be turned into an order. Use devis_cloturer with outcome signed first.');
			}
			$soc = $propal->thirdparty;
			$existing = array();
			$sql = "SELECT c.ref FROM ".$db->prefix()."element_element as ee INNER JOIN ".$db->prefix()."commande as c ON c.rowid = ee.fk_target";
			$sql .= " WHERE ee.sourcetype = 'propal' AND ee.targettype = 'commande' AND ee.fk_source = ".((int) $propal->id)." AND c.fk_statut <> -1";
			$resql = $db->query($sql);
			while ($resql && ($obj = $db->fetch_object($resql))) {
				$existing[] = $obj->ref;
			}
		} else {
			$soc = McpThirdpartyHelper::fetchThirdparty($context, $arguments, 'thirdparty_');
			if (!in_array((int) $soc->client, array(1, 2, 3), true)) {
				throw new McpToolException('Thirdparty '.$soc->name.' is neither a customer nor a prospect. Make it one first (tiers_modifier with is_customer).');
			}
			if (!$lines) {
				throw new McpToolException('Give at least one line, or a signed proposal to copy.');
			}
		}
		if ((int) $soc->status !== 1) {
			throw new McpToolException('Thirdparty '.$soc->name.' is closed. Reopen it first (tiers_modifier with active true).');
		}

		$o = new Commande($db);
		$date = !empty($arguments['date']) ? McpSalesHelper::parseDate($arguments['date'], 'date') : dol_now();
		$db->begin();
		if ($fromProposal) {
			$o->createFromProposal($propal, $context->user);
			$id = (int) $o->id;
			if ($id <= 0) {
				$db->rollback();
				throw new McpToolException('Order not created: '.McpProductHelper::errorOf($o));
			}
			$o->fetch($id);
			$changed = false;
			if (!empty($arguments['date'])) {
				$o->date = $date;
				$o->date_commande = $date;
				$changed = true;
			}
			foreach (array('customer_ref' => 'ref_client', 'note_public' => 'note_public', 'note_private' => 'note_private') as $arg => $field) {
				if (isset($arguments[$arg])) {
					$o->$field = $arg === 'customer_ref' ? trim($arguments[$arg]) : $arguments[$arg];
					$changed = true;
				}
			}
			if (!empty($arguments['delivery_date'])) {
				$o->delivery_date = McpSalesHelper::parseDate($arguments['delivery_date'], 'delivery_date');
				$changed = true;
			}
			if (!empty($arguments['payment_term_code'])) {
				$o->cond_reglement_id = McpSalesHelper::dictionaryId($db, 'c_payment_term', $arguments['payment_term_code'], 'payment_term_code');
				$changed = true;
			}
			if (!empty($arguments['payment_mode_code'])) {
				$o->mode_reglement_id = McpSalesHelper::dictionaryId($db, 'c_paiement', $arguments['payment_mode_code'], 'payment_mode_code');
				$changed = true;
			}
			if ($changed && $o->update($context->user) < 0) {
				$db->rollback();
				throw new McpToolException('Order not created: '.McpProductHelper::errorOf($o));
			}
		} else {
			$o->socid = $soc->id;
			$o->ref_client = isset($arguments['customer_ref']) ? trim($arguments['customer_ref']) : '';
			$o->ref_customer = $o->ref_client;
			$o->date = $date;
			$o->date_commande = $date;
			if (!empty($arguments['delivery_date'])) {
				$o->delivery_date = McpSalesHelper::parseDate($arguments['delivery_date'], 'delivery_date');
			}
			$o->cond_reglement_id = !empty($arguments['payment_term_code'])
				? McpSalesHelper::dictionaryId($db, 'c_payment_term', $arguments['payment_term_code'], 'payment_term_code')
				: (int) $soc->cond_reglement_id;
			$o->mode_reglement_id = !empty($arguments['payment_mode_code'])
				? McpSalesHelper::dictionaryId($db, 'c_paiement', $arguments['payment_mode_code'], 'payment_mode_code')
				: (int) $soc->mode_reglement_id;
			$o->note_public = isset($arguments['note_public']) ? $arguments['note_public'] : '';
			$o->note_private = isset($arguments['note_private']) ? $arguments['note_private'] : '';
			$o->model_pdf = getDolGlobalString('COMMANDE_ADDON_PDF');
			$o->source = 0;
			$id = $o->create($context->user);
			if ($id <= 0) {
				$db->rollback();
				throw new McpToolException('Order not created: '.McpProductHelper::errorOf($o));
			}
		}
		$o->fetch($id);
		$o->fetch_thirdparty();
		try {
			$warnings = McpSalesHelper::addLines($context, $o, $lines);
		} catch (Exception $e) {
			$db->rollback();
			throw new McpToolException('Order not created. '.$e->getMessage());
		}
		$db->commit();

		$o->fetch($id);
		$o->fetch_thirdparty();
		$result = McpOrderHelper::describe($context, $o);
		$result['created'] = true;
		if (!empty($existing)) {
			$warnings[] = 'Proposal '.$propal->ref.' already had an order: '.implode(', ', $existing).'. Check this one is not a duplicate.';
		}
		if ($warnings) {
			$result['warnings'] = $warnings;
		}
		return $result;
	}
}
