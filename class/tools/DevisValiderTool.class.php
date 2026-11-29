<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/DevisValiderTool.class.php
 * \ingroup mcp
 * \brief   Tool devis_valider: validate a draft proposal.
 */

require_once __DIR__.'/McpProposalHelper.class.php';

/**
 * Validate a draft proposal: final ref, then PDF.
 */
class DevisValiderTool extends McpTool
{
	/** @return string */
	public function name()
	{
		return 'devis_valider';
	}

	/** @return string */
	public function title()
	{
		return 'Validate a proposal';
	}

	/** @return string */
	public function description()
	{
		return 'Validates a draft commercial proposal (devis): it gets its final ref, can no longer be edited here, and its PDF is generated '
			.'as in Dolibarr. It is then waiting for the customer answer (devis_cloturer). Show the user the totals and ask them to confirm before calling.';
	}

	/** @return array */
	public function inputSchema()
	{
		return array('type' => 'object', 'properties' => McpProposalHelper::identifierProperties(), 'additionalProperties' => false);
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
		return McpProposalHelper::canValidate($context);
	}

	/**
	 * @param  array      $arguments Arguments
	 * @param  McpContext $context   Caller context
	 * @return array
	 */
	public function execute(array $arguments, McpContext $context)
	{
		global $langs;
		$p = McpProposalHelper::fetchDraft($context, $arguments);
		if (count($p->lines) === 0) {
			throw new McpToolException('Proposal '.$p->ref.' has no line. Add lines with devis_ajouter_lignes before validating it.');
		}
		$draftRef = $p->ref;
		$res = $p->valid($context->user);
		if ($res < 0) {
			throw new McpToolException('Proposal not validated: '.McpProductHelper::errorOf($p));
		}
		$warnings = array();
		if (getDolGlobalString('PROPAL_SKIP_ACCEPT_REFUSE')) {
			if ($p->closeProposal($context->user, Propal::STATUS_SIGNED) < 0) {
				$warnings[] = 'Validated, but not marked as signed (PROPAL_SKIP_ACCEPT_REFUSE): '.McpProductHelper::errorOf($p);
			}
		}
		$p->fetch($p->id);
		$p->fetch_thirdparty();
		if (!getDolGlobalString('MAIN_DISABLE_PDF_AUTOUPDATE')) {
			try {
				if ($p->generateDocument($p->model_pdf, $langs) <= 0) {
					$warnings[] = 'Validated, but the PDF was not generated: '.McpProductHelper::errorOf($p);
				}
			} catch (Throwable $e) {
				$warnings[] = 'Validated, but the PDF was not generated: '.$e->getMessage();
			}
		}
		$result = McpProposalHelper::describe($context, $p);
		$result['validated'] = true;
		$result['draft_ref'] = $draftRef;
		if ($warnings) {
			$result['warnings'] = $warnings;
		}
		return $result;
	}
}
