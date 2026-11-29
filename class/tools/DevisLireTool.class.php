<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/DevisLireTool.class.php
 * \ingroup mcp
 * \brief   Tool devis_lire: read one commercial proposal.
 */

require_once __DIR__.'/McpProposalHelper.class.php';

/**
 * Read one proposal with its lines.
 */
class DevisLireTool extends McpTool
{
	/** @return string */
	public function name()
	{
		return 'devis_lire';
	}

	/** @return string */
	public function title()
	{
		return 'Read a proposal';
	}

	/** @return string */
	public function description()
	{
		return 'Reads one commercial proposal (devis, quote) by id or ref: thirdparty, dates, status, payment terms, totals, notes and every line '
			.'with its line_id, product, quantity, unit price excluding tax, discount and VAT rate.';
	}

	/** @return array */
	public function inputSchema()
	{
		return array('type' => 'object', 'properties' => McpProposalHelper::identifierProperties(), 'additionalProperties' => false);
	}

	/**
	 * @param  McpContext $context Caller context
	 * @return bool
	 */
	public function isAllowed(McpContext $context)
	{
		return McpProposalHelper::canRead($context);
	}

	/**
	 * @param  array      $arguments Arguments
	 * @param  McpContext $context   Caller context
	 * @return array
	 */
	public function execute(array $arguments, McpContext $context)
	{
		$p = McpProposalHelper::fetchProposal($context, $arguments);
		return McpProposalHelper::describe($context, $p);
	}
}
