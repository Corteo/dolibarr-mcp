# Changelog of the MCP module for [Dolibarr ERP CRM](https://www.dolibarr.org)

## 1.0.0 (2026-12-01)

- Dashboard: sales by month, quarter, year, customer or product, compared with the year before, with the margin (`ventes_analyser`); aged balance of unpaid customer and supplier invoices (`impayes_analyser`).
- Documents: list the files of a proposal, order or invoice (`documents_lister`), generate the PDF (`document_generer`), send by email with the Dolibarr email templates, after showing the email (`document_envoyer`).
- Credit notes: create a credit note from an invoice, for all its lines, the unpaid remainder or chosen lines (`avoir_creer`); deduct it from an invoice or keep it as an available credit (`avoir_imputer`); refund it with `facture_enregistrer_paiement`.
- Fix: the buying price of the lines created on proposals, orders and invoices was 0, so their margin was the whole amount. It now follows the Margins setup, as on screen.
- Compatibility: works with Dolibarr 20 to 24 (every tool tested on 20.0.4, 22.0.5 and 24.0.4).

## 0.10.0 (2026-12-01)

- Supplier invoices: search, read, record a received invoice as a draft (refuses a supplier number already recorded, warns when the lines do not match the printed total or when a default VAT rate is foreign), add and remove lines, validate (stock increase when configured), record payments with the bank entry.
- Call log: empty arguments shown as `{}`; help text hidden when the log is disabled.
- Fix: error message of a refused line on proposals, orders and invoices.

## 0.9.0 (2026-11-30)

- Call log: every tool call is recorded with the user, arguments, outcome, connection and duration, in a new "Call log" tab with filters, pagination, purge and retention setting.
- Fix: the OAuth options of the setup page were not saved.

## 0.8.0 (2026-11-30)

- Customer invoices: search, read, create from an order, a signed proposal or from scratch, add and remove lines, validate (PDF, stock decrease when configured), record payments on a bank account.

## 0.7.0 (2026-11-29)

- Customer orders: search, read, create from a signed proposal or from scratch, add and remove lines, validate (stock decrease when configured).

## 0.6.0 (2026-11-29)

- Commercial proposals: search, read, create, add and remove lines, validate (PDF), close as signed or not signed.

## 0.5.0 (2026-11-29)

- Thirdparties and contacts: search, read, create and update, with the sales representative visibility of Dolibarr.
- Products: delete.

## 0.4.0 (2026-11-29)

- Products: create, update, change prices, correct stock, set categories.

## 0.3.1 (2026-11-29)

- OAuth 2.1 with dynamic client registration and PKCE, so the server can be added as a claude.ai connector without copying a key.

## 0.2.0 (2026-11-29)

- First version: MCP endpoint (Streamable HTTP), access keys, read-only mode, setup page.
- Products, prices, stock (warehouses, lots) and categories, read only.
