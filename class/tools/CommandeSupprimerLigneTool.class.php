<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/CommandeSupprimerLigneTool.class.php
 * \ingroup mcp
 * \brief   Tool commande_supprimer_ligne: remove a line from a draft order.
 */

require_once __DIR__.'/McpOrderHelper.class.php';

/**
 * Remove one line of a draft order.
 */
class CommandeSupprimerLigneTool extends McpTool
{
	/** @return string */
	public function name()
	{
		return 'commande_supprimer_ligne';
	}

	/** @return string */
	public function title()
	{
		return 'Remove an order line';
	}

	/** @return string */
	public function description()
	{
		return 'Removes one line from a draft customer order (commande). Get the line_id with commande_lire. '
			.'To change a line, remove it and add the corrected one with commande_ajouter_lignes. Ask the user to confirm before calling.';
	}

	/** @return array */
	public function inputSchema()
	{
		$props = McpOrderHelper::identifierProperties();
		$props['line_id'] = array('type' => 'integer', 'minimum' => 1, 'description' => 'Id of the line, from commande_lire.');
		return array('type' => 'object', 'properties' => $props, 'required' => array('line_id'), 'additionalProperties' => false);
	}

	/** @return bool */
	public function isWrite()
	{
		return true;
	}

	/** @return bool */
	public function isDestructive()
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
		$p = McpOrderHelper::fetchDraft($context, $arguments);
		$lineId = (int) $arguments['line_id'];
		$removed = null;
		foreach ($p->lines as $l) {
			if ((int) $l->id === $lineId) {
				$removed = $l;
			}
		}
		if (!$removed) {
			throw new McpToolException('Line '.$lineId.' is not in order '.$p->ref.'. Use commande_lire to get the line ids.');
		}
		if ($p->deleteLine($context->user, $lineId) <= 0) {
			throw new McpToolException('Line not removed: '.McpProductHelper::errorOf($p));
		}
		$p->fetch($p->id);
		$p->fetch_thirdparty();
		$result = McpOrderHelper::describe($context, $p);
		$result['removed_line'] = array_filter(array(
			'line_id' => $lineId,
			'product_ref' => $removed->product_ref,
			'description' => McpProductHelper::text($removed->desc),
			'quantity' => (float) $removed->qty,
			'total_excl_tax' => (float) $removed->total_ht,
		), function ($v) {
			return $v !== null && $v !== '';
		});
		return $result;
	}
}
