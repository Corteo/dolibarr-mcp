<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/DevisAjouterLignesTool.class.php
 * \ingroup mcp
 * \brief   Tool devis_ajouter_lignes: add lines to a draft proposal.
 */

require_once __DIR__.'/McpProposalHelper.class.php';

/**
 * Add lines to a draft proposal.
 */
class DevisAjouterLignesTool extends McpTool
{
	/** @return string */
	public function name()
	{
		return 'devis_ajouter_lignes';
	}

	/** @return string */
	public function title()
	{
		return 'Add lines to a proposal';
	}

	/** @return string */
	public function description()
	{
		return 'Adds lines at the end of a draft commercial proposal (devis). Each line is a product (its price for this customer is used '
			.'unless unit_price is given) or a free line with a description and a unit_price. All lines are added, or none. '
			.'Ask the user to confirm the lines and prices before calling.';
	}

	/** @return array */
	public function inputSchema()
	{
		$props = McpProposalHelper::identifierProperties();
		$props['lines'] = array('type' => 'array', 'items' => McpProposalHelper::lineSchema(), 'minItems' => 1, 'maxItems' => 100, 'description' => 'Lines to add, in order.');
		return array('type' => 'object', 'properties' => $props, 'required' => array('lines'), 'additionalProperties' => false);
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
		$db = $context->db;
		$p = McpProposalHelper::fetchDraft($context, $arguments);
		$before = count($p->lines);

		$db->begin();
		try {
			$warnings = McpProposalHelper::addLines($context, $p, $arguments['lines']);
		} catch (Exception $e) {
			$db->rollback();
			throw new McpToolException('No line added. '.$e->getMessage());
		}
		$db->commit();

		$p->fetch($p->id);
		$p->fetch_thirdparty();
		$result = McpProposalHelper::describe($context, $p);
		$result['lines_added'] = count($p->lines) - $before;
		if ($warnings) {
			$result['warnings'] = $warnings;
		}
		return $result;
	}
}
