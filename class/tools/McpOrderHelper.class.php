<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/McpOrderHelper.class.php
 * \ingroup mcp
 * \brief   Shared code of the customer order (commande) tools.
 */

require_once __DIR__.'/../McpTool.class.php';
require_once __DIR__.'/McpProductHelper.class.php';
require_once __DIR__.'/McpThirdpartyHelper.class.php';
require_once __DIR__.'/McpSalesHelper.class.php';

/**
 * Helpers for the customer order tools.
 */
class McpOrderHelper
{
	/** Status codes, as Commande::STATUS_* */
	const STATUSES = array(-1 => 'canceled', 0 => 'draft', 1 => 'validated', 2 => 'shipping_in_progress', 3 => 'delivered');

	/**
	 * @param  McpContext $context Caller context
	 * @return bool
	 */
	public static function canRead(McpContext $context)
	{
		return isModEnabled('order') && $context->hasRight('commande', 'lire') && McpThirdpartyHelper::canRead($context);
	}

	/**
	 * @param  McpContext $context Caller context
	 * @return bool
	 */
	public static function canWrite(McpContext $context)
	{
		return self::canRead($context) && $context->hasRight('commande', 'creer');
	}

	/**
	 * Same rule as commande/card.php ($usercanvalidate).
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
			return $context->hasRight('commande', 'order_advance', 'validate');
		}
		return $context->hasRight('commande', 'creer');
	}

	/**
	 * SQL restriction to the orders the user may see: entity and thirdparty visibility.
	 *
	 * @param  McpContext $context Caller context
	 * @return string              Needs aliases c (commande) and s (societe)
	 */
	public static function visibilitySql(McpContext $context)
	{
		return " AND c.entity IN (".getEntity('commande').")".McpThirdpartyHelper::visibilitySql($context, 's');
	}

	/**
	 * JSON Schema properties to identify one order.
	 *
	 * @return array
	 */
	public static function identifierProperties()
	{
		return array(
			'id' => array('type' => 'integer', 'minimum' => 1, 'description' => 'Order id (rowid). Preferred when known.'),
			'ref' => array('type' => 'string', 'minLength' => 1, 'description' => 'Exact order ref, e.g. CO2611-0004 or (PROV12) for a draft.'),
		);
	}

	/**
	 * Load an order the user may see, with its lines and thirdparty.
	 *
	 * @param  McpContext $context   Caller context
	 * @param  array      $arguments Arguments with id or ref
	 * @return Commande
	 * @throws McpToolException
	 */
	public static function fetchOrder(McpContext $context, array $arguments)
	{
		require_once DOL_DOCUMENT_ROOT.'/commande/class/commande.class.php';
		$db = $context->db;
		$id = isset($arguments['id']) ? (int) $arguments['id'] : 0;
		$ref = isset($arguments['ref']) ? trim($arguments['ref']) : '';
		if ($id <= 0 && $ref === '') {
			throw new McpToolException('Give the order id or ref. Use commandes_rechercher to find it.');
		}
		$label = $id > 0 ? 'id '.$id : 'ref '.$ref;
		$sql = "SELECT c.rowid, c.ref FROM ".$db->prefix()."commande as c INNER JOIN ".$db->prefix()."societe as s ON s.rowid = c.fk_soc WHERE ";
		$sql .= ($id > 0 ? "c.rowid = ".((int) $id) : "c.ref = '".$db->escape($ref)."'");
		$sql .= self::visibilitySql($context);
		$resql = $db->query($sql);
		$obj = $resql ? $db->fetch_object($resql) : null;
		if (!$obj) {
			throw new McpToolException('Order not found ('.$label.'), or your Dolibarr user is not allowed to see it. Use commandes_rechercher.');
		}
		if ($id > 0 && $ref !== '' && $obj->ref !== $ref) {
			throw new McpToolException('The id and ref given do not designate the same order (id '.$id.' is '.$obj->ref.'). Give only one of them.');
		}
		$o = new Commande($db);
		if ($o->fetch((int) $obj->rowid) <= 0) {
			throw new McpToolException('Order not found ('.$label.').');
		}
		$o->fetch_thirdparty();
		return $o;
	}

	/**
	 * Load an order the user may modify (still a draft).
	 *
	 * @param  McpContext $context   Caller context
	 * @param  array      $arguments Arguments with id or ref
	 * @return Commande
	 * @throws McpToolException
	 */
	public static function fetchDraft(McpContext $context, array $arguments)
	{
		$o = self::fetchOrder($context, $arguments);
		if ((int) $o->status !== 0) {
			$hint = ((int) $o->status === 1) ? ' In Dolibarr, use "Modify" on the order card to put it back to draft.' : '';
			throw new McpToolException('Order '.$o->ref.' is already '.str_replace('_', ' ', self::statusCode($o->status)).': only a draft can be changed.'.$hint);
		}
		return $o;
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
	 * URL of the order card in Dolibarr.
	 *
	 * @param  int $id Order id
	 * @return string
	 */
	public static function cardUrl($id)
	{
		return dol_buildpath('/commande/card.php', 2).'?id='.((int) $id);
	}

	/**
	 * Proposals the order was created from.
	 *
	 * @param  McpContext $context Caller context
	 * @param  Commande   $o       Order
	 * @return array
	 */
	public static function sourceProposals(McpContext $context, $o)
	{
		$db = $context->db;
		$sql = "SELECT p.rowid, p.ref FROM ".$db->prefix()."element_element as ee INNER JOIN ".$db->prefix()."propal as p ON p.rowid = ee.fk_source";
		$sql .= " WHERE ee.sourcetype = 'propal' AND ee.targettype = 'commande' AND ee.fk_target = ".((int) $o->id);
		$resql = $db->query($sql);
		$out = array();
		while ($resql && ($obj = $db->fetch_object($resql))) {
			$out[] = array('id' => (int) $obj->rowid, 'ref' => $obj->ref);
		}
		return $out;
	}

	/**
	 * Full description of an order.
	 *
	 * @param  McpContext $context Caller context
	 * @param  Commande   $o       Order with lines and thirdparty
	 * @return array
	 */
	public static function describe(McpContext $context, $o)
	{
		$db = $context->db;
		$out = array(
			'id' => (int) $o->id,
			'ref' => $o->ref,
			'customer_ref' => $o->ref_client,
			'status' => self::statusCode($o->status),
			'billed' => !empty($o->billed),
			'thirdparty' => array('id' => (int) $o->socid, 'name' => is_object($o->thirdparty) ? $o->thirdparty->name : null),
			'date' => $o->date ? dol_print_date($o->date, '%Y-%m-%d') : null,
			'delivery_date' => $o->delivery_date ? dol_print_date($o->delivery_date, '%Y-%m-%d') : null,
			'payment_term' => McpSalesHelper::dictionaryEntry($db, 'c_payment_term', $o->cond_reglement_id),
			'payment_mode' => McpSalesHelper::dictionaryEntry($db, 'c_paiement', $o->mode_reglement_id),
			'currency' => $o->multicurrency_code ?: getDolCurrency(),
			'total_excl_tax' => (float) $o->total_ht,
			'total_vat' => (float) $o->total_tva,
			'total_incl_tax' => (float) $o->total_ttc,
			'from_proposals' => self::sourceProposals($context, $o) ?: null,
			'note_public' => McpProductHelper::text($o->note_public),
			'note_private' => McpProductHelper::text($o->note_private),
			'lines' => McpSalesHelper::describeLines($o),
			'url' => self::cardUrl($o->id),
		);
		return array_filter($out, function ($v) {
			return $v !== null && $v !== '';
		});
	}
}
