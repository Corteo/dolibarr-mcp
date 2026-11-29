<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/DevisCreerTool.class.php
 * \ingroup mcp
 * \brief   Tool devis_creer: create a draft commercial proposal.
 */

require_once __DIR__.'/McpProposalHelper.class.php';

/**
 * Create a draft proposal with its lines.
 */
class DevisCreerTool extends McpTool
{
	/** @return string */
	public function name()
	{
		return 'devis_creer';
	}

	/** @return string */
	public function title()
	{
		return 'Create a proposal';
	}

	/** @return string */
	public function description()
	{
		return 'Creates a draft commercial proposal (devis, quote) for a customer or prospect, with its lines. Each line is a product '
			.'(its price for this customer is used unless unit_price is given) or a free line with a description and a unit_price. '
			.'Payment terms default to those of the thirdparty. The draft gets a provisional ref (PROV…); devis_valider gives it its final ref. '
			.'Ask the user to confirm the customer, the lines and the prices before calling.';
	}

	/** @return array */
	public function inputSchema()
	{
		$props = array();
		foreach (McpThirdpartyHelper::identifierProperties() as $k => $v) {
			$props['thirdparty_'.$k] = $v;
		}
		$props = array_merge($props, array(
			'customer_ref' => array('type' => 'string', 'maxLength' => 255, 'description' => 'Reference given by the customer.'),
			'date' => array('type' => 'string', 'description' => 'Proposal date YYYY-MM-DD. Default today.'),
			'validity_days' => array('type' => 'integer', 'minimum' => 1, 'maximum' => 3650, 'description' => 'Validity in days. Default: the Dolibarr setting (PROPALE_VALIDITY_DURATION), else 15.'),
			'delivery_date' => array('type' => 'string', 'description' => 'Expected delivery date YYYY-MM-DD.'),
			'payment_term_code' => array('type' => 'string', 'description' => 'Payment terms code of the Dolibarr dictionary, e.g. RECEP, 30D. Default: the thirdparty terms.'),
			'payment_mode_code' => array('type' => 'string', 'description' => 'Payment method code, e.g. VIR, CHQ, CB. Default: the thirdparty method.'),
			'note_public' => array('type' => 'string', 'description' => 'Note printed on the proposal.'),
			'note_private' => array('type' => 'string', 'description' => 'Internal note.'),
			'lines' => array('type' => 'array', 'items' => McpProposalHelper::lineSchema(), 'maxItems' => 100, 'description' => 'Lines of the proposal, in order. Can be empty and added later with devis_ajouter_lignes.'),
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
		return McpProposalHelper::canWrite($context);
	}

	/**
	 * @param  array      $arguments Arguments
	 * @param  McpContext $context   Caller context
	 * @return array
	 */
	public function execute(array $arguments, McpContext $context)
	{
		require_once DOL_DOCUMENT_ROOT.'/comm/propal/class/propal.class.php';
		$db = $context->db;

		$soc = McpThirdpartyHelper::fetchThirdparty($context, $arguments, 'thirdparty_');
		if ((int) $soc->status !== 1) {
			throw new McpToolException('Thirdparty '.$soc->name.' is closed. Reopen it first (tiers_modifier with active true).');
		}
		if (!in_array((int) $soc->client, array(1, 2, 3), true)) {
			throw new McpToolException('Thirdparty '.$soc->name.' is neither a customer nor a prospect. Make it one first (tiers_modifier with is_customer or is_prospect).');
		}

		$p = new Propal($db);
		$p->socid = $soc->id;
		$p->ref_client = isset($arguments['customer_ref']) ? trim($arguments['customer_ref']) : '';
		$p->ref_customer = $p->ref_client;
		$date = !empty($arguments['date']) ? McpProposalHelper::parseDate($arguments['date'], 'date') : dol_now();
		$p->date = $date;
		$p->datep = $date;
		$p->duree_validite = isset($arguments['validity_days']) ? (int) $arguments['validity_days'] : (getDolGlobalInt('PROPALE_VALIDITY_DURATION') ?: 15);
		if (!empty($arguments['delivery_date'])) {
			$p->delivery_date = McpProposalHelper::parseDate($arguments['delivery_date'], 'delivery_date');
		}
		$p->cond_reglement_id = !empty($arguments['payment_term_code'])
			? McpProposalHelper::dictionaryId($db, 'c_payment_term', $arguments['payment_term_code'], 'payment_term_code')
			: (int) $soc->cond_reglement_id;
		$p->mode_reglement_id = !empty($arguments['payment_mode_code'])
			? McpProposalHelper::dictionaryId($db, 'c_paiement', $arguments['payment_mode_code'], 'payment_mode_code')
			: (int) $soc->mode_reglement_id;
		$p->note_public = isset($arguments['note_public']) ? $arguments['note_public'] : '';
		$p->note_private = isset($arguments['note_private']) ? $arguments['note_private'] : '';
		$p->model_pdf = getDolGlobalString('PROPALE_ADDON_PDF');
		$p->user_author_id = $context->user->id;
		$p->status = Propal::STATUS_DRAFT;

		$db->begin();
		$id = $p->create($context->user);
		if ($id <= 0) {
			$db->rollback();
			throw new McpToolException('Proposal not created: '.McpProductHelper::errorOf($p));
		}
		$p->fetch($id);
		$p->fetch_thirdparty();
		try {
			$warnings = McpProposalHelper::addLines($context, $p, isset($arguments['lines']) ? $arguments['lines'] : array());
		} catch (Exception $e) {
			$db->rollback();
			throw new McpToolException('Proposal not created. '.$e->getMessage());
		}
		$db->commit();

		$p->fetch($id);
		$p->fetch_thirdparty();
		$result = McpProposalHelper::describe($context, $p);
		$result['created'] = true;
		if ($warnings) {
			$result['warnings'] = $warnings;
		}
		return $result;
	}
}
