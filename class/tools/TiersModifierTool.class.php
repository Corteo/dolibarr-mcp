<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/TiersModifierTool.class.php
 * \ingroup mcp
 * \brief   Tool tiers_modifier: change fields of a thirdparty.
 */

require_once __DIR__.'/McpThirdpartyHelper.class.php';

/**
 * Change fields of a thirdparty.
 */
class TiersModifierTool extends McpTool
{
	/** @return string */
	public function name()
	{
		return 'tiers_modifier';
	}

	/** @return string */
	public function title()
	{
		return 'Modify a thirdparty';
	}

	/** @return string */
	public function description()
	{
		return 'Changes fields of one thirdparty found by id, customer_code or supplier_code: name, roles, address, email, phones, '
			.'professional ids, VAT number, notes, active. Only the fields given are changed. Ask the user to confirm before calling. '
			.'Returns the previous and new values.';
	}

	/** @return array */
	public function inputSchema()
	{
		$props = array_merge(McpThirdpartyHelper::identifierProperties(), McpThirdpartyHelper::editableProperties());
		$props['active'] = array('type' => 'boolean', 'description' => 'false to close the thirdparty, true to reopen it.');
		return array('type' => 'object', 'properties' => $props, 'additionalProperties' => false);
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
		return McpThirdpartyHelper::canWrite($context);
	}

	/**
	 * @param  array      $arguments Arguments
	 * @param  McpContext $context   Caller context
	 * @return array
	 */
	public function execute(array $arguments, McpContext $context)
	{
		$s = McpThirdpartyHelper::fetchThirdparty($context, $arguments);
		$fields = array_diff_key($arguments, McpThirdpartyHelper::identifierProperties());
		if (empty($fields)) {
			throw new McpToolException('Nothing to change: give at least one field.');
		}
		$before = McpThirdpartyHelper::summary($s);
		$s->oldcopy = dol_clone($s, 1);
		McpThirdpartyHelper::applyEditable($context, $s, $fields);
		if (array_key_exists('active', $fields)) {
			$s->status = $fields['active'] ? 1 : 0;
		}
		// Allow the numbering module to set a code that is still empty.
		if ($s->update($s->id, $context->user, 1, empty($before['customer_code']) ? 1 : 0, empty($before['supplier_code']) ? 1 : 0) <= 0) {
			throw new McpToolException('Thirdparty not modified: '.McpProductHelper::errorOf($s));
		}
		$s->fetch($s->id);
		$after = McpThirdpartyHelper::summary($s);
		$changes = array();
		foreach ($after as $k => $v) {
			if ($before[$k] !== $v) {
				$changes[$k] = array('before' => $before[$k], 'after' => $v);
			}
		}
		$after['changes'] = $changes;
		return $after;
	}
}
