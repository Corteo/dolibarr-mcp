# Dolibarr MCP

*[Français](README-fr.md)*

Dolibarr module that exposes an **MCP** (Model Context Protocol) server. An AI assistant such as Claude can then read and change Dolibarr data with the permissions of a Dolibarr user.

The server reads and changes products, prices, stock, categories, thirdparties, contacts, commercial proposals, customer orders, customer invoices, credit notes and supplier invoices (with payments), gives sales and unpaid invoice figures, generates PDFs and sends documents by email, and connects to claude.ai with OAuth. What changed in each version is in the [ChangeLog](ChangeLog.md).

Tool names are in French, the language of the first users; their descriptions, read by the assistant, are in English, and the assistant answers in the user's language.

## Tools

| Tool | What it does | Dolibarr permission |
| --- | --- | --- |
| `dolibarr_info` | Version, company, connected user and permissions, enabled modules, read-only mode | none |
| `produits_rechercher` | Search products by words (ref, label, barcode), type, category, on sale/purchase, below alert stock; paginated | Read products or services |
| `produit_lire` | Full product card: prices, VAT, cost, weight, stock summary, categories, extra fields, link to the card | Read products or services |
| `produit_prix` | Base price, per segment, per quantity, per customer, price applied to a customer, supplier prices | Read products (+ thirdparties, suppliers as needed) |
| `stock_lire` | Stock of a product per warehouse (and lots), content of a warehouse, or list of warehouses | Read stock |
| `categories_lister` | Tree of product categories with the number of products | Read categories |
| `produit_creer` ✏️ | Create a product or service: ref (or automatic numbering), label, price excl. or incl. tax, VAT, minimum price, on sale/purchase, barcode, categories… | Create products or services |
| `produit_modifier` ✏️ | Change the given fields (label, description, ref, on sale/purchase, barcode, cost price, stock limits, weight, notes) and return before/after | Create products or services |
| `produit_changer_prix` ✏️ | Change the selling price (excl. or incl. tax), VAT, minimum price or a price level; kept in the Dolibarr price history | Create products or services |
| `stock_corriger` ✏️ | Stock correction in a warehouse: quantity to add/remove or counted quantity, lots, unit price | Create stock movements |
| `produit_classer` ✏️ | Add or remove categories without touching the others | Create products + read categories |
| `produit_supprimer` ✏️ | Delete an unused product (the ref is asked again as confirmation); otherwise suggests taking it off sale | Delete products or services |
| `tiers_rechercher` | Search customers, prospects, suppliers by name, code, email, town, company id…; filter by role and status | Read thirdparties |
| `tiers_lire` | Thirdparty card: address, codes, ids, sales representatives, categories and contacts | Read thirdparties (+ contacts) |
| `tiers_creer` ✏️ | Create a customer, prospect or supplier; codes from the Dolibarr numbering | Create thirdparties |
| `tiers_modifier` ✏️ | Change the given fields, close or reopen the thirdparty; before/after | Create thirdparties |
| `contact_creer` ✏️ | Create a contact, linked to a thirdparty or not | Create contacts |
| `contact_modifier` ✏️ | Change a contact, disable or enable it; before/after | Create contacts |
| `devis_rechercher` | Search proposals by ref, customer ref or thirdparty; filter by thirdparty, status and dates | Read proposals + thirdparties |
| `devis_lire` | Full proposal: thirdparty, dates, status, payment terms, totals, notes and lines | Read proposals + thirdparties |
| `devis_creer` ✏️ | Create a draft proposal with its lines (product at the customer price, or free line); thirdparty payment terms by default | Create proposals |
| `devis_ajouter_lignes` ✏️ | Add lines to a draft (all or none) | Create proposals |
| `devis_supprimer_ligne` ✏️ | Remove a line from a draft | Create proposals |
| `devis_valider` ✏️ | Validate a draft: final ref and PDF, as in Dolibarr | Validate proposals |
| `devis_cloturer` ✏️ | Record the customer answer: signed or not signed, with a note | Close proposals |
| `commandes_rechercher` | Search customer orders by ref, customer ref or thirdparty; filter by thirdparty, status, billed and dates | Read orders + thirdparties |
| `commande_lire` | Full order: thirdparty, dates, status, billed, source proposal, payment, totals, notes and lines | Read orders + thirdparties |
| `commande_creer` ✏️ | Create a draft order from a signed proposal (lines copied, documents linked) or for a thirdparty with its lines | Create orders (+ read proposals) |
| `commande_ajouter_lignes` ✏️ | Add lines to a draft (all or none) | Create orders |
| `commande_supprimer_ligne` ✏️ | Remove a line from a draft | Create orders |
| `commande_valider` ✏️ | Validate a draft: final ref, stock decrease when Dolibarr is set so, PDF | Validate orders |
| `factures_rechercher` | Search customer invoices by ref, customer ref or thirdparty; filter by thirdparty, status (draft, unpaid, paid, abandoned), type, overdue and dates | Read invoices + thirdparties |
| `facture_lire` | Full invoice: thirdparty, dates, due date, status, paid and remaining, payments, source order or proposal, totals, notes and lines | Read invoices + thirdparties |
| `facture_creer` ✏️ | Create a draft invoice from a validated order or a signed proposal (lines copied, documents linked), or for a thirdparty with its lines | Create invoices (+ read the order or proposal) |
| `facture_ajouter_lignes` ✏️ | Add lines to a draft (all or none) | Create invoices |
| `facture_supprimer_ligne` ✏️ | Remove a line from a draft | Create invoices |
| `facture_valider` ✏️ | Validate a draft invoice or credit note: final number, due date, stock movement when Dolibarr is set so, PDF | Validate invoices |
| `facture_enregistrer_paiement` ✏️ | Record a customer payment (amount, date, method, bank account, reference), or the refund of a credit note; classified paid when nothing remains | Enter payments |
| `avoir_creer` ✏️ | Create a draft credit note correcting a validated invoice: all its lines, the unpaid remainder, or chosen lines (returned item, commercial gesture) | Create invoices |
| `avoir_imputer` ✏️ | Settle a validated credit note: deduct it from the invoice it corrects (or another one of the customer), or keep it as an available credit; a surplus stays as credit | Create invoices |
| `factures_fournisseurs_rechercher` | Search supplier invoices by ref, supplier number, label or supplier; filter by supplier, exact number, status, overdue and dates | Read supplier invoices + thirdparties |
| `facture_fournisseur_lire` | Full supplier invoice: supplier, supplier number, dates, due date, status, paid and remaining, payments, totals, notes and lines | Read supplier invoices + thirdparties |
| `facture_fournisseur_creer` ✏️ | Record a received invoice as a draft with its lines (product at the supplier purchase price, or free line); refuses a number already recorded for this supplier and warns when the lines do not match the printed total | Create supplier invoices |
| `facture_fournisseur_ajouter_lignes` ✏️ | Add lines to a draft (all or none) | Create supplier invoices |
| `facture_fournisseur_supprimer_ligne` ✏️ | Remove a line from a draft | Create supplier invoices |
| `facture_fournisseur_valider` ✏️ | Validate a draft: final ref, stock increase when Dolibarr is set so, PDF | Validate supplier invoices |
| `facture_fournisseur_enregistrer_paiement` ✏️ | Record a payment to the supplier (amount, date, method, bank account debited, reference); classified paid when nothing remains | Create supplier invoices |
| `ventes_analyser` | Sales by month, quarter, year, customer or product over a date range, compared with the year before, with the margin when the Margins module is on | Read invoices (+ see margins) |
| `impayes_analyser` | Aged balance of what customers owe you or what you owe suppliers: by thirdparty and by lateness (not due, 1-30, 31-60, 61-90, over 90 days) | Read invoices or supplier invoices |
| `documents_lister` | Files of a proposal, order, invoice or supplier invoice (PDF and attachments) with a download link, PDF models and email templates | Read the document |
| `document_generer` ✏️ | Generate or regenerate the PDF, with the model and language chosen | Create the document |
| `document_envoyer` ✏️ | Send a proposal, order or invoice by email with its PDF, using the Dolibarr email templates, sender and copies; shows the email first, sends only when confirmed; recorded in the agenda | Send by email (advanced permissions) or read the document |

A tool is listed only when the user has the matching permission and the Dolibarr module is enabled. ✏️ tools change data: they are hidden and refused in read-only mode, and they go through the Dolibarr functions (checks, triggers, price history, stock movements), like an entry on screen. As in Dolibarr, a user without the permission to see all thirdparties only sees those they are sales representative of, and only their proposals, orders and invoices (customer and supplier). Product minimum prices are enforced on proposal, order and invoice lines, except for users allowed to ignore them.

Every tool call is recorded in the **Call log** tab of the module setup: date, user, tool, arguments, outcome (success, refused by Dolibarr, not allowed…), connection (key or OAuth) and duration. The log can be disabled, and calls older than 90 days (adjustable) are deleted automatically.

## Compatibility

- Dolibarr 20 and later (developed on 24.0.4, every tool tested on 20.0.4, 22.0.5 and 24.0.4)
- PHP 7.4 and later

## Installation

1. Download `module_mcp-<version>.zip` from the [releases](https://github.com/Corteo/dolibarr-mcp/releases), then in Dolibarr: **Home > Setup > Modules > Deploy/install external app/module**, upload the zip. It is installed in `htdocs/custom/mcp`.

   For development, copy or link this repository to `htdocs/custom/mcp` instead:
   ```bash
   ln -s /path/to/dolibarr-mcp /path/to/dolibarr/htdocs/custom/mcp
   ```
2. In Dolibarr: **Home > Setup > Modules**, enable **MCP** ("Interfaces" family).
3. Give the **Use the MCP server** permission to the users concerned (administrators already have it).
4. In the module setup, create an access key for a user. The key is shown only once.

The module is installed in **read-only** mode. Turn it off in its setup page.

Updates: after the files are replaced (new zip, FTP, `git pull`), the module creates the tables added by the new version on the first request. There is no need to disable and enable it again.

## claude.ai connector (OAuth)

claude.ai does not let you type a key: it connects with OAuth 2.1, built into the module.

1. In claude.ai: **Settings > Connectors > Add custom connector**.
2. Paste the address `https://your-dolibarr/custom/mcp/mcp.php`, nothing else.
3. claude.ai opens Dolibarr: log in, then click **Allow**.

The assistant then acts with the permissions of that user. Active connections are listed and can be revoked in the module setup.

How it works: the server answers 401 with the address of its metadata (RFC 9728). The client discovers the authorization server through `custom/mcp/.well-known/openid-configuration` (rewritten to `oauth/metadata.php` by the `.htaccess`, so `mod_rewrite` is needed), registers (RFC 7591), then follows the authorization code flow with PKCE S256. Access tokens last 1 hour, refresh tokens 30 days with rotation. Only hashes are stored.

The site must use HTTPS and be reachable from the Internet. The "Allowed OAuth redirect URLs" option limits the applications that can register (e.g. `https://claude.ai/`).

MCP clients first look for the metadata at the root of the domain (`/.well-known/oauth-authorization-server/custom/mcp`, RFC 8414). When Dolibarr is served at the root of the domain, the module writes these rules itself in `htdocs/.well-known/.htaccess`, between the lines `# BEGIN Dolibarr MCP` and `# END Dolibarr MCP` (the other rules of the file are kept). To prevent it, create the constant `MCP_NO_ROOT_WELLKNOWN` set to 1 and add the rules yourself:

```apache
RewriteEngine On
RewriteRule ^(oauth-authorization-server|openid-configuration)(/custom/mcp)?/?$ /custom/mcp/oauth/metadata.php [L]
RewriteRule ^oauth-protected-resource(/custom/mcp(/mcp\.php)?)?/?$ /custom/mcp/oauth/resource.php [L]
```

With multi-company, OAuth works for the main entity. For another entity, use a key and the `DOLAPIENTITY` header.

## Connecting an MCP client with a key

- Address: `https://your-dolibarr/custom/mcp/mcp.php` (shown in the setup page)
- Transport: Streamable HTTP
- Authentication: header `Authorization: Bearer dmcp_...`
- Multi-company: add the header `DOLAPIENTITY: <id>` for another entity

Quick test with MCP Inspector:

```bash
npx @modelcontextprotocol/inspector
```

Choose the "Streamable HTTP" transport, type the address and add the `Authorization` header.

Command line test:

```bash
curl -s https://your-dolibarr/custom/mcp/mcp.php \
  -H 'Content-Type: application/json' -H 'Accept: application/json, text/event-stream' \
  -H 'Authorization: Bearer dmcp_xxx' \
  -d '{"jsonrpc":"2.0","id":1,"method":"tools/call","params":{"name":"dolibarr_info","arguments":{}}}'
```

### Apache drops the Authorization header

Some Apache setups with FastCGI (MAMP among them) do not pass `Authorization` to PHP. The module contains a `.htaccess` that fixes it with `SetEnvIf` (`AllowOverride` must allow `.htaccess` files). Otherwise, send the key in the `X-Mcp-Key: dmcp_...` header.

## Security

- Each key is bound to a Dolibarr user and only has its permissions. Tools that are not allowed are not listed.
- Only a SHA-256 hash of the key is stored. Keys can be revoked.
- OAuth: the user logs in to Dolibarr and allows each application. PKCE is required, codes are single use (5 min), refresh tokens rotate, and the whole token family is revoked when one is reused.
- Read-only mode hides and refuses every write tool.
- Optional list of allowed origins (protection against DNS rebinding).

## Development

```bash
composer install
vendor/bin/phpunit
```

Build the installable zip (it contains the last commit, without the development files):

```bash
build/makepack.sh          # creates dist/module_mcp-<version>.zip
```

GitHub Actions builds this zip on every push (artifact of the "Package" workflow). To publish a version: set the same number in `core/modules/modMcp.class.php` and `lib/mcp.lib.php`, add its section to `ChangeLog.md`, then push the tag `v<version>`: the workflow creates the GitHub release with the zip.

Layout:

| Path | Role |
| --- | --- |
| `core/modules/modMcp.class.php` | Module descriptor |
| `mcp.php` | HTTP endpoint: authentication (key or OAuth token), then protocol |
| `oauth/` | OAuth server: metadata, registration, authorization, tokens, revocation |
| `class/McpOAuth*.class.php` | OAuth codes, tokens and clients |
| `class/McpServer.class.php` | JSON-RPC / MCP protocol, independent of Dolibarr |
| `class/McpTool.class.php` | Base class of the tools |
| `class/tools/` | The tools |
| `class/McpCallLog.class.php` | Call log (table `llx_mcp_log`) |
| `lib/mcp.lib.php` | List of registered tools |
| `class/McpKey.class.php` | Access keys (table `llx_mcp_key`) |
| `admin/setup.php`, `admin/log.php` | Setup and call log pages |
| `build/makepack.sh` | Builds the installable zip |

To add a tool: create a class in `class/tools/` that extends `McpTool`, then register it in `mcp_build_registry()`.

## License

GPL v3 or later. See [COPYING](COPYING).
