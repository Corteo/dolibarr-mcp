<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/DevisCloturerTool.class.php
 * \ingroup mcp
 * \brief   Tool devis_cloturer: record the customer answer to a proposal.
 */

require_once __DIR__.'/McpProposalHelper.class.php';

/**
 * Mark a validated proposal as signed or not signed.
 */
class DevisCloturerTool extends McpTool
{
	/** @return string */
	public function name()
	{
		return 'devis_cloturer';
	}

	/** @return string */
	public function title()
	{
		return 'Close a proposal';
	}

	/** @return string */
	public function description()
	{
		return 'Records the customer answer to a validated commercial proposal (devis): signed (accepted) or not_signed (refused), '
			.'with an optional note. Ask the user to confirm the outcome before calling.';
	}

	/** @return array */
	public function inputSchema()
	{
		$props = McpProposalHelper::identifierProperties();
		$props['outcome'] = array('type' => 'string', 'enum' => array('signed', 'not_signed'), 'description' => 'signed: accepted by the customer; not_signed: refused.');
		$props['note'] = array('type' => 'string', 'description' => 'Internal note added to the proposal, e.g. the reason of a refusal.');
		return array('type' => 'object', 'properties' => $props, 'required' => array('outcome'), 'additionalProperties' => false);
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
		return McpProposalHelper::canClose($context);
	}

	/**
	 * @param  array      $arguments Arguments
	 * @param  McpContext $context   Caller context
	 * @return array
	 */
	public function execute(array $arguments, McpContext $context)
	{
		$p = McpProposalHelper::fetchProposal($context, $arguments);
		$status = (int) $p->status;
		if (!($status === Propal::STATUS_VALIDATED || (getDolGlobalString('PROPAL_SKIP_ACCEPT_REFUSE') && $status === Propal::STATUS_DRAFT))) {
			if ($status === Propal::STATUS_DRAFT) {
				throw new McpToolException('Proposal '.$p->ref.' is a draft: validate it first with devis_valider, then record the customer answer.');
			}
			throw new McpToolException('Proposal '.$p->ref.' is already '.str_replace('_', ' ', McpProposalHelper::statusCode($status)).': only a validated proposal waiting for an answer can be closed.');
		}
		$newStatus = $arguments['outcome'] === 'signed' ? Propal::STATUS_SIGNED : Propal::STATUS_NOTSIGNED;
		$note = isset($arguments['note']) ? trim($arguments['note']) : '';
		if ($p->closeProposal($context->user, $newStatus, $note) < 0) {
			throw new McpToolException('Proposal not closed: '.McpProductHelper::errorOf($p));
		}
		$p->fetch($p->id);
		$p->fetch_thirdparty();
		$result = McpProposalHelper::describe($context, $p);
		$result['closed'] = true;
		return $result;
	}
}
