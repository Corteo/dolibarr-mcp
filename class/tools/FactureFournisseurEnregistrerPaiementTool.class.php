<?php
/* Copyright (C) 2026 Corteo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    class/tools/FactureFournisseurEnregistrerPaiementTool.class.php
 * \ingroup mcp
 * \brief   Tool facture_fournisseur_enregistrer_paiement: record a payment to a supplier.
 */

require_once __DIR__.'/McpSupplierInvoiceHelper.class.php';

/**
 * Record a payment made to a supplier for one supplier invoice.
 */
class FactureFournisseurEnregistrerPaiementTool extends McpTool
{
	/** @return string */
	public function name()
	{
		return 'facture_fournisseur_enregistrer_paiement';
	}

	/** @return string */
	public function title()
	{
		return 'Record a supplier invoice payment';
	}

	/** @return string */
	public function description()
	{
		return 'Records a payment made to the supplier for one validated supplier invoice, as with "Enter payment" in Dolibarr: '
			.'amount (default: the remaining amount), date, payment method, bank account debited (when the Bank module is on) and reference such as a transfer number. '
			.'The invoice is classified paid when nothing remains. The amount cannot exceed what remains to pay. '
			.'Show the user the invoice, the amount and the account, and ask them to confirm before calling.';
	}

	/** @return array */
	public function inputSchema()
	{
		$props = McpSupplierInvoiceHelper::identifierProperties();
		$props = array_merge($props, array(
			'amount' => array('type' => 'number', 'exclusiveMinimum' => 0, 'description' => 'Amount paid, including tax. Default: the remaining amount.'),
			'date' => array('type' => 'string', 'description' => 'Payment date YYYY-MM-DD. Default today.'),
			'payment_mode_code' => array('type' => 'string', 'description' => 'Payment method code, e.g. VIR, CHQ, CB, PRE. Default: the invoice method.'),
			'bank_account_id' => array('type' => 'integer', 'minimum' => 1, 'description' => 'Bank account debited. Default: the invoice account, or the only open account. Required otherwise when the Bank module is on.'),
			'reference' => array('type' => 'string', 'maxLength' => 50, 'description' => 'Payment reference, e.g. cheque or transfer number.'),
			'note' => array('type' => 'string', 'description' => 'Internal note on the payment.'),
		));
		return array('type' => 'object', 'properties' => $props, 'additionalProperties' => false);
	}

	/** @return bool */
	public function isWrite()
	{
		return true;
	}

	/**
	 * Same right as fourn/facture/paiement.php.
	 *
	 * @param  McpContext $context Caller context
	 * @return bool
	 */
	public function isAllowed(McpContext $context)
	{
		return McpSupplierInvoiceHelper::canWrite($context);
	}

	/**
	 * @param  array      $arguments Arguments
	 * @param  McpContext $context   Caller context
	 * @return array
	 */
	public function execute(array $arguments, McpContext $context)
	{
		require_once DOL_DOCUMENT_ROOT.'/fourn/class/paiementfourn.class.php';
		$db = $context->db;
		$f = McpSupplierInvoiceHelper::fetchInvoice($context, $arguments);
		if ((int) $f->status !== 1) {
			$why = (int) $f->status === 0 ? 'a draft: validate it first with facture_fournisseur_valider' : 'already '.McpSupplierInvoiceHelper::statusCode($f->status);
			throw new McpToolException('Supplier invoice '.$f->ref.' is '.$why.'. Only a validated unpaid invoice can receive a payment.');
		}
		if (!in_array((int) $f->type, array(FactureFournisseur::TYPE_STANDARD, FactureFournisseur::TYPE_REPLACEMENT, FactureFournisseur::TYPE_DEPOSIT), true)) {
			throw new McpToolException('Supplier invoice '.$f->ref.' is a '.McpSupplierInvoiceHelper::typeCode($f->type).': record its payment in Dolibarr.');
		}
		if (!empty($f->multicurrency_code) && $f->multicurrency_code !== getDolCurrency()) {
			throw new McpToolException('Supplier invoice '.$f->ref.' is in '.$f->multicurrency_code.': record payments in another currency in Dolibarr.');
		}

		$remain = McpSupplierInvoiceHelper::remainToPay($f);
		if ($remain <= 0) {
			throw new McpToolException('Nothing remains to pay on supplier invoice '.$f->ref.'.');
		}
		$amount = isset($arguments['amount']) ? (float) price2num($arguments['amount'], 'MT') : $remain;
		if ($amount <= 0) {
			throw new McpToolException('amount must be positive.');
		}
		if ($amount > $remain + 0.001) {
			throw new McpToolException('The amount ('.$amount.') is more than what remains to pay on supplier invoice '.$f->ref.' ('.$remain.').');
		}

		$date = !empty($arguments['date']) ? McpSalesHelper::parseDate($arguments['date'], 'date') : dol_now();
		$warnings = array();
		if ($date < $f->date) {
			$warnings[] = 'The payment date is before the invoice date ('.dol_print_date($f->date, '%Y-%m-%d').').';
		}

		if (!empty($arguments['payment_mode_code'])) {
			$modeId = McpSalesHelper::dictionaryId($db, 'c_paiement', $arguments['payment_mode_code'], 'payment_mode_code');
		} elseif (!empty($f->mode_reglement_id)) {
			$modeId = (int) $f->mode_reglement_id;
		} else {
			throw new McpToolException('The supplier invoice has no payment method: give the payment_mode_code, e.g. VIR, CHQ, CB.');
		}

		$accountId = 0;
		if (isModEnabled('bank')) {
			$accounts = McpInvoiceHelper::bankAccounts($db);
			$openIds = array_map(function ($a) {
				return $a['id'];
			}, $accounts);
			if (!empty($arguments['bank_account_id'])) {
				$accountId = (int) $arguments['bank_account_id'];
			} elseif (!empty($f->fk_account) && in_array((int) $f->fk_account, $openIds, true)) {
				$accountId = (int) $f->fk_account;
			} elseif (count($accounts) === 1) {
				$accountId = $accounts[0]['id'];
			}
			if (!$accountId || !in_array($accountId, $openIds, true)) {
				$list = array();
				foreach ($accounts as $a) {
					$list[] = $a['id'].' ('.$a['ref'].' – '.$a['label'].')';
				}
				throw new McpToolException(($accountId ? 'Bank account '.$accountId.' is not an open account. ' : 'Give the bank_account_id to debit. ')
					.($list ? 'Open accounts: '.implode(', ', $list).'.' : 'There is no open bank account in Dolibarr.'));
			}
		}

		$p = new PaiementFourn($db);
		$p->datepaye = $date;
		$p->amounts = array($f->id => $amount);
		$p->multicurrency_amounts = array();
		$p->multicurrency_code = array($f->id => $f->multicurrency_code);
		$p->multicurrency_tx = array($f->id => $f->multicurrency_tx);
		$p->paiementid = $modeId;
		$p->paiementcode = (string) dol_getIdFromCode($db, (string) $modeId, 'c_paiement', 'id', 'code', 1);
		$p->num_payment = isset($arguments['reference']) ? trim($arguments['reference']) : '';
		$p->note_private = isset($arguments['note']) ? $arguments['note'] : '';
		$p->fk_account = $accountId;

		$db->begin();
		$paymentId = $p->create($context->user, 1, $f->thirdparty);
		if ($paymentId < 0) {
			$db->rollback();
			throw new McpToolException('Payment not recorded: '.McpProductHelper::errorOf($p));
		}
		if (isModEnabled('bank')) {
			if ($p->addPaymentToBank($context->user, 'payment_supplier', '(SupplierInvoicePayment)', $accountId, '', '') < 0) {
				$db->rollback();
				throw new McpToolException('Payment not recorded: '.McpProductHelper::errorOf($p));
			}
		}
		$db->commit();

		$f->fetch($f->id);
		$f->fetch_thirdparty();
		$result = McpSupplierInvoiceHelper::describe($context, $f);
		$result['payment'] = array_filter(array(
			'id' => (int) $paymentId,
			'ref' => $p->ref,
			'amount' => $amount,
			'date' => dol_print_date($date, '%Y-%m-%d'),
			'mode' => $p->paiementcode,
			'bank_account_id' => $accountId ?: null,
		), function ($v) {
			return $v !== null && $v !== '';
		});
		if ($warnings) {
			$result['warnings'] = $warnings;
		}
		return $result;
	}
}
