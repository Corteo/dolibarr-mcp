# Publication du module

Ce qui reste à faire pour publier le module, et les textes prêts pour la fiche DoliStore.

## 1. Numéro de module officiel

Le module utilise provisoirement le numéro `436500` (`core/modules/modMcp.class.php`). Chaque module externe publié doit avoir un numéro réservé, sinon il peut entrer en conflit avec un autre module.

- Réserver un numéro sur la page [List of modules id](https://wiki.dolibarr.org/index.php/List_of_modules_id) du wiki Dolibarr (compte wiki nécessaire), en suivant les règles de cette page pour les modules externes.
- Remplacer `436500` par ce numéro. Les identifiants des droits en découlent (`<numéro>01`) : sur une installation existante, il faut désactiver puis réactiver le module et redonner le droit « Utiliser le serveur MCP » aux utilisateurs. Les clés, les connexions OAuth et le journal sont conservés.
- Le faire avant la première version publiée, pour que personne n'ait à refaire cette manipulation.

## 2. Publier une version sur GitHub

1. Vérifier que le numéro de version est le même dans `core/modules/modMcp.class.php` et `lib/mcp.lib.php`, et que `ChangeLog.md` a sa section.
2. Pousser l'étiquette `v<version>` sur `main` (par exemple `v0.10.0`).
3. Le workflow « Package » vérifie l'étiquette, construit `module_mcp-<version>.zip` et crée la version GitHub avec ce zip et les notes du ChangeLog.

## 3. DoliStore

- Créer un compte vendeur sur [DoliStore](https://www.dolistore.com) (le module peut être gratuit).
- Déposer le zip `module_mcp-<version>.zip` de la version GitHub. DoliStore vérifie le format (`module_<nom>-<version>.zip`, dossier `mcp/` à la racine).
- Préparer 2 ou 3 captures d'écran : la page de configuration (clés et connexions OAuth), le journal des appels, et une conversation claude.ai qui utilise le connecteur.
- Catégorie : la plus proche de « interfaces / connecteurs » dans la liste DoliStore. Compatibilité : Dolibarr 20 et plus (testé sur 24.0.4).
- Licence : GPL v3 ou ultérieure.

## Textes de la fiche

### English

**Name:** MCP server for AI assistants (Claude…)

**Short description:** Connect an AI assistant such as Claude to Dolibarr with the Model Context Protocol (MCP): it reads and changes your data with the permissions of a Dolibarr user.

**Long description:**

This module turns Dolibarr into an MCP (Model Context Protocol) server. An AI assistant such as Claude (claude.ai, Claude Desktop, Claude Code) or any MCP client can then work in Dolibarr for you, in plain language: find a product and its stock, create a customer, prepare a proposal, turn it into an order and an invoice, record a payment, send an invoice by email, issue a credit note, enter a supplier invoice received by email, see the turnover of the month and who is late paying…

- 52 tools: products, prices, stock, categories, thirdparties, contacts, proposals, customer orders, customer invoices, credit notes and payments, supplier invoices and payments, sales and unpaid invoice figures, PDF and sending by email.
- Every action goes through the Dolibarr functions and permissions, like an entry on screen: numbering, triggers, PDF, stock movements, sales representative visibility, minimum prices.
- Read-only mode by default; write tools ask the assistant to get your confirmation first.
- claude.ai connector in three clicks with the built-in OAuth 2.1 server (PKCE, token rotation), or access keys for other MCP clients.
- Call log: every call is recorded with the user, the arguments, the outcome and the duration.
- Works with Dolibarr 20 and later, PHP 7.4 and later. Source code on GitHub (GPL v3).

### Français

**Nom :** Serveur MCP pour assistants IA (Claude…)

**Description courte :** Connectez un assistant IA comme Claude à Dolibarr par le protocole MCP (Model Context Protocol) : il lit et modifie vos données avec les droits d'un utilisateur Dolibarr.

**Description longue :**

Ce module fait de Dolibarr un serveur MCP (Model Context Protocol). Un assistant IA comme Claude (claude.ai, Claude Desktop, Claude Code) ou tout client MCP peut alors travailler dans Dolibarr pour vous, en langage courant : retrouver un produit et son stock, créer un client, préparer un devis, le transformer en commande puis en facture, enregistrer un règlement, envoyer une facture par email, faire un avoir, saisir une facture fournisseur reçue par email, voir le chiffre d'affaires du mois et qui est en retard de paiement…

- 52 outils : produits, prix, stocks, catégories, tiers, contacts, devis, commandes clients, factures clients, avoirs et règlements, factures fournisseurs et règlements, chiffre d'affaires et impayés, PDF et envoi par email.
- Chaque action passe par les fonctions et les droits de Dolibarr, comme une saisie à l'écran : numérotation, déclencheurs, PDF, mouvements de stock, visibilité par commercial, prix minimum.
- Lecture seule par défaut ; les outils d'écriture demandent à l'assistant d'obtenir votre confirmation.
- Connecteur claude.ai en trois clics grâce au serveur OAuth 2.1 intégré (PKCE, rotation des jetons), ou clés d'accès pour les autres clients MCP.
- Journal des appels : chaque appel est enregistré avec l'utilisateur, les paramètres, le résultat et la durée.
- Dolibarr 20 et plus, PHP 7.4 et plus. Code source sur GitHub (GPL v3).
