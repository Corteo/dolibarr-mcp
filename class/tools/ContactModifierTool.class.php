<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/ContactModifierTool.class.php
 * \ingroup mcp
 * \brief   Tool contact_modifier: change fields of a contact.
 */

require_once __DIR__.'/McpContactFields.class.php';

/**
 * Change fields of a contact.
 */
class ContactModifierTool extends McpTool
{
	/** @return string */
	public function name()
	{
		return 'contact_modifier';
	}

	/** @return string */
	public function title()
	{
		return 'Modify a contact';
	}

	/** @return string */
	public function description()
	{
		return 'Changes fields of one contact found by id (see tiers_lire): name, job, email, phones, address, note, active. '
			.'Only the fields given are changed. Ask the user to confirm before calling. Returns the previous and new values.';
	}

	/** @return array */
	public function inputSchema()
	{
		$props = array('id' => array('type' => 'integer', 'minimum' => 1, 'description' => 'Contact id.'));
		$props = array_merge($props, McpContactFields::properties());
		$props['active'] = array('type' => 'boolean', 'description' => 'false to disable the contact, true to enable it.');
		return array('type' => 'object', 'properties' => $props, 'required' => array('id'), 'additionalProperties' => false);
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
		return McpThirdpartyHelper::canWriteContacts($context);
	}

	/**
	 * @param  array      $arguments Arguments
	 * @param  McpContext $context   Caller context
	 * @return array
	 */
	public function execute(array $arguments, McpContext $context)
	{
		require_once DOL_DOCUMENT_ROOT.'/contact/class/contact.class.php';
		$c = new Contact($context->db);
		if ($c->fetch((int) $arguments['id']) <= 0 || !in_array((int) $c->entity, array_map('intval', explode(',', getEntity('contact'))), true)
			|| ($c->priv && (int) $c->user_creation_id !== (int) $context->user->id)) {
			throw new McpToolException('Contact '.((int) $arguments['id']).' not found.');
		}
		if ($c->socid) {
			// Also checks the user may see the thirdparty of the contact.
			McpThirdpartyHelper::fetchThirdparty($context, array('id' => (int) $c->socid));
		} elseif (!$context->hasRight('societe', 'client', 'voir')) {
			throw new McpToolException('Contact '.((int) $arguments['id']).' not found.');
		}
		$fields = array_diff_key($arguments, array('id' => 1));
		if (empty($fields)) {
			throw new McpToolException('Nothing to change: give at least one field.');
		}
		$before = McpContactFields::summary($c);
		$c->oldcopy = dol_clone($c, 1);
		McpContactFields::apply($c, $fields);
		if (array_key_exists('active', $fields)) {
			$c->statut = $fields['active'] ? 1 : 0;
			$c->status = $c->statut;
		}
		if ($c->update($c->id, $context->user) <= 0) {
			throw new McpToolException('Contact not modified: '.McpProductHelper::errorOf($c));
		}
		$c->fetch($c->id);
		$after = McpContactFields::summary($c);
		$changes = array();
		foreach (array_unique(array_merge(array_keys($before), array_keys($after))) as $k) {
			$b = isset($before[$k]) ? $before[$k] : null;
			$a = isset($after[$k]) ? $after[$k] : null;
			if ($b !== $a) {
				$changes[$k] = array('before' => $b, 'after' => $a);
			}
		}
		$after['changes'] = $changes;
		return $after;
	}
}
