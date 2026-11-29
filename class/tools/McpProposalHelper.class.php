<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/McpProposalHelper.class.php
 * \ingroup mcp
 * \brief   Shared code of the commercial proposal (devis) tools.
 */

require_once __DIR__.'/../McpTool.class.php';
require_once __DIR__.'/McpProductHelper.class.php';
require_once __DIR__.'/McpThirdpartyHelper.class.php';
require_once __DIR__.'/McpSalesHelper.class.php';

/**
 * Helpers for the proposal tools.
 */
class McpProposalHelper
{
	/** Status codes, as Propal::STATUS_* */
	const STATUSES = array(-1 => 'canceled', 0 => 'draft', 1 => 'validated', 2 => 'signed', 3 => 'not_signed', 4 => 'billed');

	/**
	 * @param  McpContext $context Caller context
	 * @return bool
	 */
	public static function canRead(McpContext $context)
	{
		return isModEnabled('propal') && $context->hasRight('propal', 'lire') && McpThirdpartyHelper::canRead($context);
	}

	/**
	 * @param  McpContext $context Caller context
	 * @return bool
	 */
	public static function canWrite(McpContext $context)
	{
		return self::canRead($context) && $context->hasRight('propal', 'creer');
	}

	/**
	 * Same rule as comm/propal/card.php ($usercanvalidate).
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
			return $context->hasRight('propal', 'propal_advance', 'validate');
		}
		return $context->hasRight('propal', 'creer');
	}

	/**
	 * Same rule as comm/propal/card.php ($usercanclose).
	 *
	 * @param  McpContext $context Caller context
	 * @return bool
	 */
	public static function canClose(McpContext $context)
	{
		if (!self::canRead($context)) {
			return false;
		}
		if (getDolGlobalString('MAIN_USE_ADVANCED_PERMS')) {
			return $context->hasRight('propal', 'propal_advance', 'close');
		}
		return $context->hasRight('propal', 'creer');
	}

	/**
	 * SQL restriction to the proposals the user may see: entity and thirdparty visibility.
	 *
	 * @param  McpContext $context Caller context
	 * @return string              Needs aliases p (propal) and s (societe)
	 */
	public static function visibilitySql(McpContext $context)
	{
		return " AND p.entity IN (".getEntity('propal').")".McpThirdpartyHelper::visibilitySql($context, 's');
	}

	/**
	 * JSON Schema properties to identify one proposal.
	 *
	 * @return array
	 */
	public static function identifierProperties()
	{
		return array(
			'id' => array('type' => 'integer', 'minimum' => 1, 'description' => 'Proposal id (rowid). Preferred when known.'),
			'ref' => array('type' => 'string', 'minLength' => 1, 'description' => 'Exact proposal ref, e.g. PR2611-0004 or (PROV12) for a draft.'),
		);
	}

	/**
	 * Load a proposal the user may see, with its lines and thirdparty.
	 *
	 * @param  McpContext $context   Caller context
	 * @param  array      $arguments Arguments with id or ref
	 * @return Propal
	 * @throws McpToolException
	 */
	public static function fetchProposal(McpContext $context, array $arguments)
	{
		require_once DOL_DOCUMENT_ROOT.'/comm/propal/class/propal.class.php';
		$db = $context->db;
		$id = isset($arguments['id']) ? (int) $arguments['id'] : 0;
		$ref = isset($arguments['ref']) ? trim($arguments['ref']) : '';
		if ($id <= 0 && $ref === '') {
			throw new McpToolException('Give the proposal id or ref. Use devis_rechercher to find it.');
		}
		$label = $id > 0 ? 'id '.$id : 'ref '.$ref;
		$sql = "SELECT p.rowid, p.ref FROM ".$db->prefix()."propal as p INNER JOIN ".$db->prefix()."societe as s ON s.rowid = p.fk_soc WHERE ";
		$sql .= ($id > 0 ? "p.rowid = ".((int) $id) : "p.ref = '".$db->escape($ref)."'");
		$sql .= self::visibilitySql($context);
		$resql = $db->query($sql);
		$obj = $resql ? $db->fetch_object($resql) : null;
		if (!$obj) {
			throw new McpToolException('Proposal not found ('.$label.'), or your Dolibarr user is not allowed to see it. Use devis_rechercher.');
		}
		if ($id > 0 && $ref !== '' && $obj->ref !== $ref) {
			throw new McpToolException('The id and ref given do not designate the same proposal (id '.$id.' is '.$obj->ref.'). Give only one of them.');
		}
		$p = new Propal($db);
		if ($p->fetch((int) $obj->rowid) <= 0) {
			throw new McpToolException('Proposal not found ('.$label.').');
		}
		$p->fetch_thirdparty();
		return $p;
	}

	/**
	 * Load a proposal the user may modify (still a draft).
	 *
	 * @param  McpContext $context   Caller context
	 * @param  array      $arguments Arguments with id or ref
	 * @return Propal
	 * @throws McpToolException
	 */
	public static function fetchDraft(McpContext $context, array $arguments)
	{
		$p = self::fetchProposal($context, $arguments);
		if ((int) $p->status !== 0) {
			$hint = ((int) $p->status === 1) ? ' In Dolibarr, use "Modify" on the proposal card to put it back to draft.' : '';
			throw new McpToolException('Proposal '.$p->ref.' is already '.str_replace('_', ' ', self::statusCode($p->status)).': only a draft can be changed.'.$hint);
		}
		return $p;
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
	 * URL of the proposal card in Dolibarr.
	 *
	 * @param  int $id Proposal id
	 * @return string
	 */
	public static function cardUrl($id)
	{
		return dol_buildpath('/comm/propal/card.php', 2).'?id='.((int) $id);
	}

	/**
	 * Full description of a proposal.
	 *
	 * @param  McpContext $context Caller context
	 * @param  Propal     $p       Proposal with lines and thirdparty
	 * @return array
	 */
	public static function describe(McpContext $context, $p)
	{
		$db = $context->db;
		$out = array(
			'id' => (int) $p->id,
			'ref' => $p->ref,
			'customer_ref' => $p->ref_client,
			'status' => self::statusCode($p->status),
			'thirdparty' => array('id' => (int) $p->socid, 'name' => is_object($p->thirdparty) ? $p->thirdparty->name : null),
			'date' => $p->date ? dol_print_date($p->date, '%Y-%m-%d') : null,
			'valid_until' => $p->fin_validite ? dol_print_date($p->fin_validite, '%Y-%m-%d') : null,
			'delivery_date' => $p->delivery_date ? dol_print_date($p->delivery_date, '%Y-%m-%d') : null,
			'payment_term' => McpSalesHelper::dictionaryEntry($db, 'c_payment_term', $p->cond_reglement_id),
			'payment_mode' => McpSalesHelper::dictionaryEntry($db, 'c_paiement', $p->mode_reglement_id),
			'currency' => $p->multicurrency_code ?: getDolCurrency(),
			'total_excl_tax' => (float) $p->total_ht,
			'total_vat' => (float) $p->total_tva,
			'total_incl_tax' => (float) $p->total_ttc,
			'note_public' => McpProductHelper::text($p->note_public),
			'note_private' => McpProductHelper::text($p->note_private),
			'lines' => McpSalesHelper::describeLines($p),
			'url' => self::cardUrl($p->id),
		);
		return array_filter($out, function ($v) {
			return $v !== null && $v !== '';
		});
	}
}
