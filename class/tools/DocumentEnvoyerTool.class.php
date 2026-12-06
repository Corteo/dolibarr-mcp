<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/DocumentEnvoyerTool.class.php
 * \ingroup mcp
 * \brief   Tool document_envoyer: send a proposal, order or invoice by email with its PDF, using the Dolibarr email templates.
 */

require_once __DIR__.'/McpDocumentHelper.class.php';

/**
 * Sends a document by email, as the "Send email" button of the cards (core/actions_sendmails.inc.php).
 */
class DocumentEnvoyerTool extends McpTool
{
	/** @return string */
	public function name()
	{
		return 'document_envoyer';
	}

	/** @return string */
	public function title()
	{
		return 'Send a document by email';
	}

	/** @return string */
	public function description()
	{
		return 'Sends a validated proposal, customer order or customer invoice by email with its PDF attached, as the "Send email" button of Dolibarr: '
			.'email template of Dolibarr (the default one, or template_id / template_label from documents_lister), substitution variables, sender and copies '
			.'set up in Dolibarr, and an event in the agenda. Recipients default to the customer contact (billing contact for an invoice) or the thirdparty email. '
			.'Without send=true nothing is sent: it returns the email as it would go (sender, recipients, subject, body, attachment). '
			.'Always call it first without send, show that preview to the user and ask them to confirm, then call it again with the same arguments and send=true.';
	}

	/** @return array */
	public function inputSchema()
	{
		$properties = McpDocumentHelper::identifierProperties(array('proposal', 'order', 'invoice'));
		$properties += array(
			'to' => array('type' => 'array', 'items' => array('type' => 'string', 'minLength' => 3), 'minItems' => 1, 'maxItems' => 10, 'description' => 'Recipient email addresses, replacing the default ones.'),
			'cc' => array('type' => 'array', 'items' => array('type' => 'string', 'minLength' => 3), 'maxItems' => 10, 'description' => 'Copy recipients.'),
			'template_id' => array('type' => 'integer', 'minimum' => 1, 'description' => 'Id of the email template (see documents_lister).'),
			'template_label' => array('type' => 'string', 'minLength' => 1, 'description' => 'Label of the email template, instead of template_id.'),
			'subject' => array('type' => 'string', 'minLength' => 1, 'description' => 'Subject replacing the one of the template. Substitution variables such as __REF__ are allowed.'),
			'message' => array('type' => 'string', 'minLength' => 1, 'description' => 'Body replacing the one of the template. Substitution variables such as __THIRDPARTY_NAME__ are allowed.'),
			'attach_pdf' => array('type' => 'boolean', 'description' => 'Attach the PDF of the document (generated if missing). Default: as set in the template, true when there is none.'),
			'lang' => array('type' => 'string', 'pattern' => '^[a-z]{2}_[A-Z]{2}$', 'description' => 'Language of the email and PDF, e.g. en_US. Default: the language of the thirdparty when Dolibarr is multilingual.'),
			'send' => array('type' => 'boolean', 'description' => 'true sends the email. Default false: preview only, nothing is sent.'),
		);
		return array('type' => 'object', 'properties' => $properties, 'required' => array('type'), 'additionalProperties' => false);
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
		return McpDocumentHelper::canSend($context, 'proposal') || McpDocumentHelper::canSend($context, 'order') || McpDocumentHelper::canSend($context, 'invoice');
	}

	/**
	 * @param  array      $arguments Arguments
	 * @param  McpContext $context   Caller context
	 * @return array
	 */
	public function execute(array $arguments, McpContext $context)
	{
		global $langs, $conf;
		require_once DOL_DOCUMENT_ROOT.'/core/class/CMailFile.class.php';
		require_once DOL_DOCUMENT_ROOT.'/core/class/html.formmail.class.php';
		require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';

		$db = $context->db;
		$user = $context->user;
		$kind = isset($arguments['type']) ? $arguments['type'] : '';
		if (!in_array($kind, array('proposal', 'order', 'invoice'), true)) {
			throw new McpToolException('Only a proposal, an order or an invoice can be sent by email.');
		}
		$object = McpDocumentHelper::fetch($context, $arguments);
		if (!McpDocumentHelper::canSend($context, $kind)) {
			throw new McpToolException('Permission denied: your Dolibarr user is not allowed to send this kind of document by email.');
		}
		$settings = McpDocumentHelper::KINDS[$kind];
		$this->checkStatus($object, $kind);
		$send = !empty($arguments['send']);
		$warnings = array();

		$outputlangs = McpDocumentHelper::outputLangs($object, $kind, isset($arguments['lang']) ? $arguments['lang'] : '');

		// Template
		$formmail = new FormMail($db);
		$template = $this->template($formmail, $context, $settings['template'], $outputlangs, $arguments);

		// Sender
		list($from, $signature) = $this->sender($db, $user, $langs, $settings, $template);
		$noSender = !isValidEmail(CMailFile::getValidAddress($from, 2));
		if ($noSender) {
			if ($send) {
				throw new McpToolException('No valid sender address: set the email of your Dolibarr user, or the default sender in Setup > Emails. Nothing was sent.');
			}
			$warnings[] = 'No valid sender address: the email cannot be sent until the email of the Dolibarr user, or the default sender in Setup > Emails, is set.';
		}

		// Recipients
		list($to, $contactIds) = $this->recipients($object, $settings, $outputlangs, $arguments);
		$cc = $this->addresses(isset($arguments['cc']) ? $arguments['cc'] : array(), 'cc');
		$bcc = getDolGlobalString($settings['autocopy']);

		// Attachment
		$attach = isset($arguments['attach_pdf']) ? (bool) $arguments['attach_pdf'] : !empty($template->joinfiles);
		$file = '';
		if ($attach) {
			$file = McpDocumentHelper::mainFile($object, $kind);
			if ($file === '') {
				if (!$send) {
					$warnings[] = 'The document has no PDF yet: it will be generated when sending.';
				} else {
					$file = McpDocumentHelper::generate($object, $kind, '', $outputlangs);
				}
			}
		}

		// Subject and body with substitutions
		$subject = isset($arguments['subject']) ? $arguments['subject'] : '';
		if ($subject === '') {
			$subject = !empty($template->topic) ? $template->topic : $outputlangs->transnoentities($settings['topic'], empty($object->ref_client) ? '__REF__' : '__REF__ (__REF_CLIENT__)');
		}
		$message = isset($arguments['message']) ? $arguments['message'] : (string) $template->content;
		list($subject, $message) = $this->substitute($formmail, $object, $outputlangs, $template, $subject, $message, $signature, $to);

		$preview = array(
			'type' => $kind,
			'id' => (int) $object->id,
			'ref' => $object->ref,
			'from' => $from !== '' ? $from : null,
			'to' => $to,
			'cc' => $cc !== '' ? $cc : null,
			'bcc' => $bcc !== '' ? $bcc : null,
			'subject' => $subject,
			'body' => $message,
			'body_is_html' => (bool) dol_textishtml($message),
			'body_text' => dol_textishtml($message) ? trim(dol_html_entity_decode(dol_string_nohtmltag(preg_replace('/<br\s*\/?>/i', "\n", $message), 0), ENT_QUOTES | ENT_HTML5)) : null,
			'attachment' => $attach ? ($file !== '' ? basename($file) : dol_sanitizeFileName($object->ref).'.pdf') : null,
			'template' => !empty($template->id) ? array('id' => (int) $template->id, 'label' => $template->label) : 'default text of Dolibarr',
			'lang' => $outputlangs->defaultlang,
		);
		if ($kind === 'invoice' && !empty($object->email_sent_counter)) {
			$warnings[] = 'This invoice was already sent by email '.((int) $object->email_sent_counter).' time(s).';
		}
		if (getDolGlobalString('MAIN_MAIL_FORCE_SENDTO')) {
			$warnings[] = 'Dolibarr is set to redirect every email to '.getDolGlobalString('MAIN_MAIL_FORCE_SENDTO').' (MAIN_MAIL_FORCE_SENDTO).';
		}
		if (getDolGlobalString('MAIN_DISABLE_ALL_MAILS')) {
			$warnings[] = 'Sending emails is disabled in Dolibarr (Setup > Emails), so the email cannot be sent.';
		}

		if (!$send) {
			$preview['sent'] = false;
			$preview['next_step'] = 'Show this email to the user. Once they confirm, call document_envoyer again with the same arguments and send=true.';
			if ($warnings) {
				$preview['warnings'] = $warnings;
			}
			return $preview;
		}
		if (getDolGlobalString('MAIN_DISABLE_ALL_MAILS')) {
			throw new McpToolException('Sending emails is disabled in Dolibarr (Setup > Emails > "Disable all email sending"). Nothing was sent.');
		}

		$trackid = $settings['trackid'].$object->id;
		$vardir = $conf->user->dir_output.'/'.$user->id;
		$mailfile = new CMailFile($subject, $to, $from, $message, $file !== '' ? array($file) : array(), $file !== '' ? array(dol_mimetype($file)) : array(), $file !== '' ? array(basename($file)) : array(), $cc, $bcc, 0, -1, '', '', $trackid, '', 'standard', '', $vardir.'/temp');
		if (!empty($mailfile->error) || !empty($mailfile->errors)) {
			throw new McpToolException('The email could not be prepared: '.trim($mailfile->error.' '.implode(' ', (array) $mailfile->errors)));
		}
		if (!$mailfile->sendfile()) {
			$error = trim($mailfile->error.' '.implode(' ', (array) $mailfile->errors));
			throw new McpToolException('The email was not sent'.($error !== '' ? ': '.$error : '. Check the email setup of Dolibarr (Setup > Emails).'));
		}

		// Agenda event and trigger, as actions_sendmails.inc.php
		$db->begin();
		$object->socid = $object->thirdparty->id;
		$object->sendtoid = $contactIds;
		$object->actiontypecode = 'AC_EMAIL';
		$object->actionmsg = $message;
		$object->actionmsg2 = getDolGlobalString('MAIN_MAIL_REPLACE_EVENT_TITLE_BY_EMAIL_SUBJECT') ? $subject : $langs->transnoentities('MailSentByTo', CMailFile::getValidAddress($from, 4, 0, 1), CMailFile::getValidAddress($to, 4, 0, 1));
		$object->trackid = $trackid;
		$object->fk_element = $object->id;
		$object->elementtype = $object->element;
		if ($file !== '') {
			$object->attachedfiles = array('paths' => array($file), 'names' => array(basename($file)), 'mimes' => array(dol_mimetype($file)));
		}
		$email = array('email_msgid' => $mailfile->msgid, 'email_from' => $from, 'email_subject' => $subject, 'email_to' => $to, 'email_tocc' => $cc, 'email_tobcc' => $bcc);
		foreach ($email as $key => $value) {
			$object->context[$key] = $value;
			$object->$key = $value;
		}
		$ok = true;
		if ($kind === 'invoice') {
			$ok = (bool) $db->query("UPDATE ".$db->prefix()."facture SET email_sent_counter = email_sent_counter + 1 WHERE rowid = ".((int) $object->id));
		}
		if ($ok && $object->call_trigger($settings['trigger'], $user) < 0) {
			$ok = false;
		}
		if ($ok) {
			$db->commit();
		} else {
			$warnings[] = 'The email was sent, but the agenda event was not recorded: '.McpProductHelper::errorOf($object);
			$db->rollback();
		}

		$preview['sent'] = true;
		unset($preview['body'], $preview['body_text']);
		if ($warnings) {
			$preview['warnings'] = array_values(array_filter($warnings, function ($w) {
				return strpos($w, 'will be generated') === false;
			}));
			if (!$preview['warnings']) {
				unset($preview['warnings']);
			}
		}
		return $preview;
	}

	/**
	 * Same status rules as the "Send email" button of the cards.
	 *
	 * @param  CommonObject $object Document
	 * @param  string       $kind   Kind of document
	 * @return void
	 * @throws McpToolException
	 */
	private function checkStatus($object, $kind)
	{
		$status = (int) $object->status;
		if ($kind === 'proposal') {
			$ok = in_array($status, array(1, 2, 4), true) || getDolGlobalString('PROPOSAL_SENDBYEMAIL_FOR_ALL_STATUS');
		} elseif ($kind === 'order') {
			$ok = $status > 0 || getDolGlobalString('COMMANDE_SENDBYEMAIL_FOR_ALL_STATUS');
		} else {
			$ok = in_array($status, array(1, 2), true) || getDolGlobalString('FACTURE_SENDBYEMAIL_FOR_ALL_STATUS');
		}
		if (!$ok) {
			$label = array('proposal' => 'proposal', 'order' => 'order', 'invoice' => 'invoice')[$kind];
			throw new McpToolException(ucfirst($label).' '.$object->ref.' cannot be sent in its current status'.($status === 0 ? ' (draft): validate it first.' : '.'));
		}
		if ($kind === 'invoice' && method_exists($object, 'getIdReplacingInvoice') && $object->getIdReplacingInvoice() > 0) {
			throw new McpToolException('Invoice '.$object->ref.' was replaced by another invoice: send the replacing one.');
		}
	}

	/**
	 * Email template: the one asked for, or the default one of this kind, or the built-in text of Dolibarr.
	 *
	 * @param  FormMail   $formmail    Form helper
	 * @param  McpContext $context     Caller context
	 * @param  string     $type        Template type, e.g. facture_send
	 * @param  Translate  $outputlangs Language
	 * @param  array      $arguments   Arguments
	 * @return CEmailTemplate
	 * @throws McpToolException
	 */
	private function template($formmail, McpContext $context, $type, $outputlangs, array $arguments)
	{
		$id = isset($arguments['template_id']) ? (int) $arguments['template_id'] : 0;
		$label = isset($arguments['template_label']) ? trim($arguments['template_label']) : '';
		if ($id > 0) {
			$template = $formmail->getEMailTemplate($context->db, $type, $context->user, $outputlangs, $id, 1);
			if (!is_object($template) || (int) $template->id !== $id) {
				throw new McpToolException('Email template '.$id.' not found for this kind of document, or not active. documents_lister gives the templates.');
			}
		} elseif ($label !== '') {
			$template = $formmail->getEMailTemplate($context->db, $type, $context->user, $outputlangs, -2, 1, $label);
			if (!is_object($template) || empty($template->id)) {
				throw new McpToolException('Email template "'.$label.'" not found for this kind of document, or not active. documents_lister gives the templates.');
			}
		} else {
			$template = $formmail->getEMailTemplate($context->db, $type, $context->user, $outputlangs, 0, 1, '', 1);
			if (!is_object($template)) {
				throw new McpToolException('The email templates could not be read: '.$formmail->error);
			}
		}
		return $template;
	}

	/**
	 * Sender address and signature, as card_presend.tpl.php and actions_sendmails.inc.php.
	 *
	 * @param  DoliDB         $db       Database
	 * @param  User           $user     User
	 * @param  Translate      $langs    Language of the user
	 * @param  array          $settings Settings of the kind of document
	 * @param  CEmailTemplate $template Template
	 * @return array                    array(from, signature)
	 * @throws McpToolException
	 */
	private function sender($db, $user, $langs, array $settings, $template)
	{
		$signature = $user->signature;
		$clean = function ($name) {
			return dol_string_nospecial((string) $name, ' ', array(','));
		};
		$reg = array();
		$fromtype = getDolGlobalString('MAIN_MAIL_DEFAULT_FROMTYPE', 'user');
		if (!empty($template->id) && !empty($template->email_from)) {
			$from = $template->email_from;
		} elseif ($settings['sender'] !== '' && getDolGlobalString($settings['sender'])) {
			$from = $clean(getDolGlobalString($settings['sender'].'_NAME')).' <'.getDolGlobalString($settings['sender']).'>';
		} elseif ($fromtype === 'robot') {
			$from = $clean(getDolGlobalString('MAIN_MAIL_EMAIL_FROM')).' <'.getDolGlobalString('MAIN_MAIL_EMAIL_FROM').'>';
		} elseif ($fromtype === 'company') {
			$from = $clean(getDolGlobalString('MAIN_INFO_SOCIETE_NOM')).' <'.getDolGlobalString('MAIN_INFO_SOCIETE_MAIL').'>';
			$signature = '';
		} elseif (preg_match('/senderprofile_(\d+)/', $fromtype, $reg)) {
			$resql = $db->query("SELECT label, email, signature FROM ".$db->prefix()."c_email_senderprofile WHERE rowid = ".((int) $reg[1]));
			$obj = $resql ? $db->fetch_object($resql) : null;
			$from = $obj ? $clean($obj->label).' <'.$obj->email.'>' : '';
			$signature = $obj ? $obj->signature : '';
		} elseif (preg_match('/global_aliases_(\d+)/', $fromtype, $reg)) {
			$aliases = explode(',', getDolGlobalString('MAIN_INFO_SOCIETE_MAIL_ALIASES'));
			$from = isset($aliases[(int) $reg[1] - 1]) ? trim($aliases[(int) $reg[1] - 1]) : '';
		} else {
			$from = $user->email ? $clean($user->getFullName($langs)).' <'.$user->email.'>' : '';
		}
		return array($from, getDolGlobalString('MAIN_MAIL_DO_NOT_USE_SIGN') ? '' : (string) $signature);
	}

	/**
	 * Recipients: the addresses given, or the contacts of the document (customer or billing), or the thirdparty email.
	 *
	 * @param  CommonObject $object      Document
	 * @param  array        $settings    Settings of the kind of document
	 * @param  Translate    $outputlangs Language
	 * @param  array        $arguments   Arguments
	 * @return array                     array(to, contact ids)
	 * @throws McpToolException
	 */
	private function recipients($object, array $settings, $outputlangs, array $arguments)
	{
		if (!empty($arguments['to'])) {
			return array($this->addresses($arguments['to'], 'to'), array());
		}
		$list = array();
		$ids = array();
		$contacts = $object->liste_contact(-1, 'external', 0, $settings['contact'], 1);
		if (is_array($contacts)) {
			foreach ($contacts as $c) {
				if (!empty($c['email']) && isValidEmail($c['email'])) {
					$name = trim(dol_string_nospecial(trim($c['firstname'].' '.$c['lastname']), ' ', array(',')));
					$list[] = ($name !== '' ? $name.' ' : '').'<'.$c['email'].'>';
					$ids[] = (int) $c['id'];
				}
			}
		}
		if (!$list && is_object($object->thirdparty) && !empty($object->thirdparty->email) && isValidEmail($object->thirdparty->email)) {
			$list[] = dol_string_nospecial((string) $object->thirdparty->name, ' ', array(',')).' <'.$object->thirdparty->email.'>';
		}
		if (!$list) {
			throw new McpToolException('No recipient: the thirdparty has no email and the document has no '.strtolower($settings['contact']).' contact with an email. Give the addresses in to.');
		}
		return array(implode(', ', $list), $ids);
	}

	/**
	 * @param  string[] $addresses Email addresses
	 * @param  string   $field     Name of the argument
	 * @return string              Comma separated list
	 * @throws McpToolException
	 */
	private function addresses(array $addresses, $field)
	{
		$clean = array();
		foreach ($addresses as $address) {
			$address = trim((string) $address);
			if (!isValidEmail(CMailFile::getValidAddress($address, 2))) {
				throw new McpToolException('Invalid email address in '.$field.': "'.$address.'".');
			}
			$clean[] = $address;
		}
		return implode(', ', $clean);
	}

	/**
	 * Substitution of the variables, as FormMail::get_form and actions_sendmails.inc.php.
	 *
	 * @param  FormMail       $formmail    Form helper
	 * @param  CommonObject   $object      Document
	 * @param  Translate      $outputlangs Language
	 * @param  CEmailTemplate $template    Template
	 * @param  string         $subject     Subject
	 * @param  string         $message     Body
	 * @param  string         $signature   Sender signature
	 * @param  string         $to          Recipients
	 * @return array                       array(subject, message)
	 */
	private function substitute($formmail, $object, $outputlangs, $template, $subject, $message, $signature, $to)
	{
		$formmail->setSubstitFromObject($object, $outputlangs);
		$substit = getCommonSubstitutionArray($outputlangs, 0, null, $object);
		$substit['__SENDEREMAIL_SIGNATURE__'] = $signature;
		$substit['__CHECK_READ__'] = '';
		$substit['__CONTACTCIVNAME__'] = '';
		$substit['__EMAIL__'] = $to;
		$contacts = $object->liste_contact(-1, 'external', 0, '', 1);
		if (is_array($contacts) && $contacts) {
			require_once DOL_DOCUMENT_ROOT.'/contact/class/contact.class.php';
			$contact = new Contact($object->db);
			foreach ($contacts as $c) {
				if ($contact->fetch($c['id']) > 0) {
					$substit['__CONTACT_NAME_'.$c['code'].'__'] = $contact->getFullName($outputlangs, 1);
					$substit['__CONTACT_LASTNAME_'.$c['code'].'__'] = $contact->lastname;
					$substit['__CONTACT_FIRSTNAME_'.$c['code'].'__'] = $contact->firstname;
					$substit['__CONTACT_TITLE_'.$c['code'].'__'] = $contact->getCivilityLabel();
				}
			}
		}
		$lines = '';
		if (!empty($template->content_lines) && is_array($formmail->substit_lines)) {
			foreach ($formmail->substit_lines as $line) {
				$lines .= make_substitutions($template->content_lines, $line, $outputlangs)."\n";
			}
		}
		$substit['__LINES__'] = $lines;
		complete_substitutions_array($substit, $outputlangs, $object, array('mode' => 'formemail'));

		$message = str_replace('\n', "\n", $message);
		$html = dol_textishtml($message);
		foreach (array('__USER_SIGNATURE__', '__SENDEREMAIL_SIGNATURE__', '__ONLINE_PAYMENT_TEXT_AND_URL__') as $key) {
			if (strpos($message, $key) !== false && !empty($substit[$key]) && dol_textishtml($substit[$key])) {
				$html = true;
			}
		}
		if ($html) {
			foreach (array('__USER_SIGNATURE__', '__SENDEREMAIL_SIGNATURE__', '__LINES__', '__ONLINE_PAYMENT_TEXT_AND_URL__') as $key) {
				if (!empty($substit[$key]) && !dol_textishtml($substit[$key])) {
					$substit[$key] = dol_nl2br($substit[$key]);
				}
			}
			if (!dol_textishtml($message)) {
				$message = dol_nl2br($message);
			}
		}
		$subject = make_substitutions($subject, $substit, $outputlangs);
		$message = make_substitutions($message, $substit, $outputlangs);
		$message = preg_replace(array('/^(<br>)+/', '/^\n+/'), '', $message);
		if (!dol_textishtml($message)) {
			// Plain text: the texts of Dolibarr may hold HTML entities (e.g. &amp; in the payment link) that the browser decodes in the web form.
			$message = dol_html_entity_decode($message, ENT_QUOTES | ENT_HTML5);
		}
		if (method_exists($object, 'makeSubstitution')) {
			$subject = $object->makeSubstitution($subject);
			$message = $object->makeSubstitution($message);
		}
		return array($subject, $message);
	}
}
