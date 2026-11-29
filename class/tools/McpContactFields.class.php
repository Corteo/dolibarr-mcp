<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/McpContactFields.class.php
 * \ingroup mcp
 * \brief   Editable fields of a contact, shared by contact_creer and contact_modifier.
 */

require_once __DIR__.'/McpThirdpartyHelper.class.php';

/**
 * Contact fields.
 */
class McpContactFields
{
	/**
	 * @return array
	 */
	public static function properties()
	{
		return array(
			'civility' => array('type' => 'string', 'enum' => array('MR', 'MME', 'MLE', 'MTRE', 'DR'), 'description' => 'Civility code.'),
			'firstname' => array('type' => 'string', 'maxLength' => 50, 'description' => 'First name.'),
			'lastname' => array('type' => 'string', 'minLength' => 1, 'maxLength' => 50, 'description' => 'Last name.'),
			'job' => array('type' => 'string', 'maxLength' => 255, 'description' => 'Job title.'),
			'email' => array('type' => 'string', 'maxLength' => 255, 'description' => 'Email.'),
			'phone' => array('type' => 'string', 'maxLength' => 30, 'description' => 'Professional phone.'),
			'phone_mobile' => array('type' => 'string', 'maxLength' => 30, 'description' => 'Mobile phone.'),
			'address' => array('type' => 'string', 'description' => 'Address, when different from the thirdparty.'),
			'zip' => array('type' => 'string', 'maxLength' => 25, 'description' => 'Postal code.'),
			'town' => array('type' => 'string', 'maxLength' => 50, 'description' => 'Town.'),
			'note_public' => array('type' => 'string', 'description' => 'Public note.'),
		);
	}

	/**
	 * Copy the given fields to the contact.
	 *
	 * @param  Contact $c         Contact
	 * @param  array   $arguments Arguments
	 * @return void
	 * @throws McpToolException
	 */
	public static function apply($c, array $arguments)
	{
		$map = array('civility' => 'civility_code', 'firstname' => 'firstname', 'lastname' => 'lastname', 'job' => 'poste', 'email' => 'email',
			'phone' => 'phone_pro', 'phone_mobile' => 'phone_mobile', 'address' => 'address', 'zip' => 'zip', 'town' => 'town', 'note_public' => 'note_public');
		foreach ($map as $arg => $field) {
			if (array_key_exists($arg, $arguments)) {
				$c->$field = trim((string) $arguments[$arg]);
			}
		}
		if (array_key_exists('email', $arguments) && $c->email !== '' && !isValidEmail($c->email)) {
			throw new McpToolException('Invalid email: '.$c->email);
		}
	}

	/**
	 * @param  Contact $c Contact
	 * @return array
	 */
	public static function summary($c)
	{
		return array_filter(array(
			'id' => (int) $c->id,
			'thirdparty_id' => $c->socid ? (int) $c->socid : null,
			'civility' => $c->civility_code,
			'firstname' => $c->firstname,
			'lastname' => $c->lastname,
			'job' => $c->poste,
			'email' => $c->email,
			'phone' => $c->phone_pro,
			'phone_mobile' => $c->phone_mobile,
			'address' => $c->address,
			'zip' => $c->zip,
			'town' => $c->town,
			'active' => (int) $c->statut === 1,
			'dolibarr_url' => dol_buildpath('/contact/card.php', 2).'?id='.((int) $c->id),
		), function ($v) {
			return $v !== null && $v !== '';
		});
	}
}
