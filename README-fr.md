# Dolibarr MCP

*[English](README.md)*

Module Dolibarr qui expose un serveur **MCP** (Model Context Protocol). Un assistant IA comme Claude peut ainsi lire et modifier les données de Dolibarr avec les droits d'un utilisateur Dolibarr.

Le serveur lit et modifie les produits, les prix, les stocks, les catégories, les tiers, les contacts, les devis, les commandes, les factures clients, les avoirs et les factures fournisseurs (avec les paiements), donne le chiffre d'affaires et les impayés, génère les PDF et envoie les documents par email, et se connecte à claude.ai par OAuth. Les changements de chaque version sont dans le [ChangeLog](ChangeLog.md).

## Outils

| Outil | Ce qu'il fait | Droit Dolibarr |
| --- | --- | --- |
| `dolibarr_info` | Version, société, utilisateur connecté et ses droits, modules activés, mode lecture seule | aucun |
| `produits_rechercher` | Recherche par mots (réf., libellé, code-barres), type, catégorie, en vente/achat, sous le seuil d'alerte ; pagination | Lire les produits ou services |
| `produit_lire` | Fiche complète : prix, TVA, coût, poids, résumé du stock, catégories, champs complémentaires, lien vers la fiche | Lire les produits ou services |
| `produit_prix` | Prix de base, par segment, par quantité, par client, prix appliqué à un client, prix fournisseurs | Lire les produits (+ tiers, fournisseurs selon les cas) |
| `stock_lire` | Stock d'un produit par entrepôt (et lots), contenu d'un entrepôt, ou liste des entrepôts | Lire les stocks |
| `categories_lister` | Arbre des catégories produits avec le nombre de produits | Lire les catégories |
| `produit_creer` ✏️ | Crée un produit ou un service : réf. (ou numérotation automatique), libellé, prix HT ou TTC, TVA, prix minimum, en vente/achat, code-barres, catégories… | Créer les produits ou services |
| `produit_modifier` ✏️ | Modifie les champs donnés (libellé, description, réf., en vente/achat, code-barres, prix de revient, seuils de stock, poids, notes) et renvoie l'avant/après | Créer les produits ou services |
| `produit_changer_prix` ✏️ | Change le prix de vente (HT ou TTC), la TVA, le prix minimum, ou un niveau de prix ; historisé par Dolibarr | Créer les produits ou services |
| `stock_corriger` ✏️ | Correction de stock dans un entrepôt : quantité à ajouter/retirer ou quantité comptée, lots, prix unitaire | Créer des mouvements de stock |
| `produit_classer` ✏️ | Ajoute ou retire des catégories sans toucher aux autres | Créer les produits + lire les catégories |
| `produit_supprimer` ✏️ | Supprime un produit non utilisé (la réf. est redemandée en confirmation) ; sinon propose de le retirer de la vente | Supprimer les produits ou services |
| `tiers_rechercher` | Recherche clients, prospects, fournisseurs par nom, code, email, ville, SIREN… ; filtre par rôle et statut | Lire les tiers |
| `tiers_lire` | Fiche du tiers : coordonnées, codes, identifiants, commerciaux, catégories et contacts | Lire les tiers (+ contacts) |
| `tiers_creer` ✏️ | Crée un client, prospect ou fournisseur ; codes générés par la numérotation Dolibarr | Créer les tiers |
| `tiers_modifier` ✏️ | Modifie les champs donnés, ferme ou rouvre le tiers ; avant/après | Créer les tiers |
| `contact_creer` ✏️ | Crée un contact, rattaché à un tiers ou non | Créer les contacts |
| `contact_modifier` ✏️ | Modifie un contact, le désactive ou le réactive ; avant/après | Créer les contacts |
| `devis_rechercher` | Recherche les devis par réf., réf. client ou tiers ; filtre par tiers, statut et dates | Lire les devis + lire les tiers |
| `devis_lire` | Devis complet : tiers, dates, statut, conditions de règlement, totaux, notes et lignes | Lire les devis + lire les tiers |
| `devis_creer` ✏️ | Crée un devis brouillon avec ses lignes (produit au prix du client, ou ligne libre) ; conditions de règlement du tiers par défaut | Créer les devis |
| `devis_ajouter_lignes` ✏️ | Ajoute des lignes à un brouillon (toutes ou aucune) | Créer les devis |
| `devis_supprimer_ligne` ✏️ | Retire une ligne d'un brouillon | Créer les devis |
| `devis_valider` ✏️ | Valide un brouillon : réf. définitive et PDF, comme dans Dolibarr | Valider les devis |
| `devis_cloturer` ✏️ | Enregistre la réponse du client : signé ou refusé, avec une note | Clôturer les devis |
| `commandes_rechercher` | Recherche les commandes clients par réf., réf. client ou tiers ; filtre par tiers, statut, facturée et dates | Lire les commandes + lire les tiers |
| `commande_lire` | Commande complète : tiers, dates, statut, facturée, devis d'origine, règlement, totaux, notes et lignes | Lire les commandes + lire les tiers |
| `commande_creer` ✏️ | Crée une commande brouillon depuis un devis signé (lignes copiées et documents liés) ou pour un tiers avec ses lignes | Créer les commandes (+ lire les devis) |
| `commande_ajouter_lignes` ✏️ | Ajoute des lignes à un brouillon (toutes ou aucune) | Créer les commandes |
| `commande_supprimer_ligne` ✏️ | Retire une ligne d'un brouillon | Créer les commandes |
| `commande_valider` ✏️ | Valide un brouillon : réf. définitive, sortie de stock si Dolibarr est réglé ainsi, PDF | Valider les commandes |
| `factures_rechercher` | Recherche les factures clients par réf., réf. client ou tiers ; filtre par tiers, statut (brouillon, impayée, payée, abandonnée), type, en retard et dates | Lire les factures + lire les tiers |
| `facture_lire` | Facture complète : tiers, dates, échéance, statut, payé et reste à payer, paiements, commande ou devis d'origine, totaux, notes et lignes | Lire les factures + lire les tiers |
| `facture_creer` ✏️ | Crée une facture brouillon depuis une commande validée ou un devis signé (lignes copiées et documents liés), ou pour un tiers avec ses lignes | Créer les factures (+ lire la commande ou le devis) |
| `facture_ajouter_lignes` ✏️ | Ajoute des lignes à un brouillon (toutes ou aucune) | Créer les factures |
| `facture_supprimer_ligne` ✏️ | Retire une ligne d'un brouillon | Créer les factures |
| `facture_valider` ✏️ | Valide une facture ou un avoir en brouillon : numéro définitif, échéance, mouvement de stock si Dolibarr est réglé ainsi, PDF | Valider les factures |
| `facture_enregistrer_paiement` ✏️ | Enregistre un règlement client (montant, date, mode, compte bancaire, référence), ou le remboursement d'un avoir ; classe payée quand tout est réglé | Saisir les règlements |
| `avoir_creer` ✏️ | Crée un avoir en brouillon qui corrige une facture validée : toutes ses lignes, le reste à payer, ou les lignes choisies (retour d'un article, geste commercial) | Créer les factures |
| `avoir_imputer` ✏️ | Solde un avoir validé : le déduit de la facture qu'il corrige (ou d'une autre facture du client), ou le garde en crédit disponible ; un surplus reste en crédit | Créer les factures |
| `factures_fournisseurs_rechercher` | Recherche les factures fournisseurs par réf., n° du fournisseur, libellé ou fournisseur ; filtre par fournisseur, n° exact, statut, en retard et dates | Lire les factures fournisseurs + lire les tiers |
| `facture_fournisseur_lire` | Facture fournisseur complète : fournisseur, n° du fournisseur, dates, échéance, statut, payé et reste à payer, paiements, totaux, notes et lignes | Lire les factures fournisseurs + lire les tiers |
| `facture_fournisseur_creer` ✏️ | Enregistre une facture reçue en brouillon avec ses lignes (produit au prix d'achat du fournisseur, ou ligne libre) ; refuse un n° déjà saisi pour ce fournisseur et signale un écart avec le total imprimé | Créer les factures fournisseurs |
| `facture_fournisseur_ajouter_lignes` ✏️ | Ajoute des lignes à un brouillon (toutes ou aucune) | Créer les factures fournisseurs |
| `facture_fournisseur_supprimer_ligne` ✏️ | Retire une ligne d'un brouillon | Créer les factures fournisseurs |
| `facture_fournisseur_valider` ✏️ | Valide un brouillon : réf. définitive, entrée en stock si Dolibarr est réglé ainsi, PDF | Valider les factures fournisseurs |
| `facture_fournisseur_enregistrer_paiement` ✏️ | Enregistre un règlement au fournisseur (montant, date, mode, compte bancaire débité, référence) ; classe payée quand tout est réglé | Créer les factures fournisseurs |
| `ventes_analyser` | Chiffre d'affaires par mois, trimestre, année, client ou produit sur une période, comparé à l'année précédente, avec la marge si le module Marges est actif | Lire les factures (+ voir les marges) |
| `impayes_analyser` | Balance âgée de ce que vous doivent les clients ou de ce que vous devez aux fournisseurs : par tiers et par retard (non échu, 1-30, 31-60, 61-90, plus de 90 jours) | Lire les factures ou les factures fournisseurs |
| `documents_lister` | Fichiers d'un devis, d'une commande, d'une facture ou d'une facture fournisseur (PDF et pièces jointes) avec un lien de téléchargement, modèles PDF et modèles d'email | Lire le document |
| `document_generer` ✏️ | Génère ou régénère le PDF, avec le modèle et la langue choisis | Créer le document |
| `document_envoyer` ✏️ | Envoie un devis, une commande ou une facture par email avec son PDF, avec les modèles d'email, l'expéditeur et les copies de Dolibarr ; montre d'abord l'email, n'envoie qu'après confirmation ; inscrit dans l'agenda | Envoyer par email (droits avancés) ou lire le document |

Un outil n'apparaît que si l'utilisateur a le droit correspondant et que le module Dolibarr est activé. Les outils ✏️ modifient les données : ils sont masqués et refusés en mode lecture seule, et ils passent par les fonctions de Dolibarr (contrôles, déclencheurs, historique des prix, mouvements de stock), comme une saisie à l'écran. Comme dans Dolibarr, un utilisateur sans le droit de voir tous les tiers ne voit que ceux dont il est commercial, et seulement leurs devis, commandes et factures (clients et fournisseurs). Les prix minimum des produits sont respectés sur les lignes de devis, de commande et de facture, sauf pour qui a le droit de les ignorer.

Chaque appel d'outil est enregistré dans l'onglet **Journal des appels** de la configuration du module : date, utilisateur, outil, paramètres, résultat (réussi, refusé par Dolibarr, non autorisé…), connexion (clé ou OAuth) et durée. Le journal peut être désactivé, et les appels de plus de 90 jours (durée réglable) sont supprimés automatiquement.

## Compatibilité

- Dolibarr 20 et plus (développé sur 24.0.4, chaque outil testé sur 20.0.4, 22.0.5 et 24.0.4)
- PHP 7.4 et plus

## Installation

1. Télécharger `module_mcp-<version>.zip` dans les [versions publiées](https://github.com/Corteo/dolibarr-mcp/releases), puis dans Dolibarr : **Accueil > Configuration > Modules > Déployer/installer un module externe**, envoyer le zip. Il s'installe dans `htdocs/custom/mcp`.

   Pour développer, copier ou lier plutôt ce dépôt dans `htdocs/custom/mcp` :
   ```bash
   ln -s /chemin/vers/dolibarr-mcp /chemin/vers/dolibarr/htdocs/custom/mcp
   ```
2. Dans Dolibarr : **Accueil > Configuration > Modules**, activer **MCP** (famille « Interfaces »).
3. Donner la permission **Utiliser le serveur MCP** aux utilisateurs concernés (les administrateurs l'ont déjà).
4. Dans la configuration du module, créer une clé d'accès pour un utilisateur. La clé n'est affichée qu'une fois.

Le module s'installe en **lecture seule**. Ce mode se désactive dans sa page de configuration.

**Mise à jour depuis la 0.2** : désactiver puis réactiver le module pour créer les tables OAuth (les clés existantes sont conservées).

## Connecteur claude.ai (OAuth)

claude.ai ne permet pas de saisir une clé : il se connecte par OAuth 2.1, intégré au module.

1. Dans claude.ai : **Paramètres > Connecteurs > Ajouter un connecteur personnalisé**.
2. Coller l'adresse `https://votre-dolibarr/custom/mcp/mcp.php`, sans rien d'autre.
3. claude.ai ouvre Dolibarr : se connecter, puis cliquer **Autoriser**.

L'assistant agit alors avec les droits de cet utilisateur. Les connexions actives se voient et se révoquent dans la configuration du module.

Fonctionnement : le serveur répond 401 avec l'adresse de ses métadonnées (RFC 9728). Le client découvre le serveur d'autorisation par `custom/mcp/.well-known/openid-configuration` (réécrit vers `oauth/metadata.php` par le `.htaccess`, il faut donc `mod_rewrite`), s'enregistre (RFC 7591), puis suit le flux « authorization code » avec PKCE S256. Jetons d'accès valables 1 h, jetons de rafraîchissement 30 jours avec rotation. Seuls des hachages sont stockés.

Le site doit être en HTTPS et joignable depuis Internet. L'option « Adresses de retour OAuth autorisées » limite les applications qui peuvent s'enregistrer (ex. `https://claude.ai/`).

Les clients MCP cherchent d'abord les métadonnées à la racine du domaine (`/.well-known/oauth-authorization-server/custom/mcp`, RFC 8414). Quand Dolibarr est servi à la racine du domaine, le module écrit lui-même ces règles dans `htdocs/.well-known/.htaccess`, entre les lignes `# BEGIN Dolibarr MCP` et `# END Dolibarr MCP` (les autres règles du fichier sont conservées). Pour l'en empêcher, créer la constante `MCP_NO_ROOT_WELLKNOWN` à 1 et ajouter soi-même les règles :

```apache
RewriteEngine On
RewriteRule ^(oauth-authorization-server|openid-configuration)(/custom/mcp)?/?$ /custom/mcp/oauth/metadata.php [L]
RewriteRule ^oauth-protected-resource(/custom/mcp(/mcp\.php)?)?/?$ /custom/mcp/oauth/resource.php [L]
```

Mise à jour : après un remplacement des fichiers (déploiement FTP, `git pull`), le module crée tout seul, à la première requête, les tables ajoutées par la nouvelle version. Il n'est plus nécessaire de le désactiver puis de le réactiver.

En multi-société, OAuth fonctionne pour l'entité principale. Pour une autre entité, utiliser une clé et l'en-tête `DOLAPIENTITY`.

## Connexion d'un client MCP avec une clé

- Adresse : `https://votre-dolibarr/custom/mcp/mcp.php` (affichée dans la page de configuration)
- Transport : Streamable HTTP
- Authentification : en-tête `Authorization: Bearer dmcp_...`
- Multi-société : ajouter l'en-tête `DOLAPIENTITY: <id>` pour une autre entité

Test rapide avec MCP Inspector :

```bash
npx @modelcontextprotocol/inspector
```

Choisir le transport « Streamable HTTP », saisir l'adresse et ajouter l'en-tête `Authorization`.

Test en ligne de commande :

```bash
curl -s http://localhost:8888/dolibarr/htdocs/custom/mcp/mcp.php \
  -H 'Content-Type: application/json' -H 'Accept: application/json, text/event-stream' \
  -H 'Authorization: Bearer dmcp_xxx' \
  -d '{"jsonrpc":"2.0","id":1,"method":"tools/call","params":{"name":"dolibarr_info","arguments":{}}}'
```

### Apache supprime l'en-tête Authorization

Certaines configurations Apache en FastCGI (dont MAMP) ne transmettent pas `Authorization` à PHP. Le module contient un `.htaccess` qui corrige cela avec `SetEnvIf` (il faut que `AllowOverride` autorise les `.htaccess`). Sinon, envoyer la clé dans l'en-tête `X-Mcp-Key: dmcp_...`.

## Sécurité

- Chaque clé est liée à un utilisateur Dolibarr et n'a que ses droits. Les outils non autorisés n'apparaissent pas.
- Seul un hachage SHA-256 de la clé est stocké. Les clés sont révocables.
- OAuth : l'utilisateur s'identifie dans Dolibarr et autorise chaque application. PKCE obligatoire, codes à usage unique (5 min), rotation des jetons de rafraîchissement, et révocation de toute la famille de jetons en cas de réutilisation.
- Le mode lecture seule masque et refuse tous les outils d'écriture.
- Liste d'origines autorisées facultative (protection contre le DNS rebinding).

## Développement

```bash
composer install
vendor/bin/phpunit
```

Structure :

| Chemin | Rôle |
| --- | --- |
| `core/modules/modMcp.class.php` | Descripteur du module |
| `mcp.php` | Endpoint HTTP : authentification (clé ou jeton OAuth), puis protocole |
| `oauth/` | Serveur OAuth : métadonnées, enregistrement, autorisation, jetons, révocation |
| `class/McpOAuth*.class.php` | Codes, jetons et clients OAuth |
| `class/McpServer.class.php` | Protocole JSON-RPC / MCP, indépendant de Dolibarr |
| `class/McpTool.class.php` | Classe de base des outils |
| `class/tools/` | Les outils |
| `lib/mcp.lib.php` | Liste des outils enregistrés |
| `class/McpKey.class.php` | Clés d'accès (table `llx_mcp_key`) |
| `admin/setup.php` | Page de configuration |

Construire le zip installable (il contient le dernier commit, sans les fichiers de développement) :

```bash
build/makepack.sh          # crée dist/module_mcp-<version>.zip
```

GitHub Actions construit ce zip à chaque push (artefact du workflow « Package »). Pour publier une version : mettre le même numéro dans `core/modules/modMcp.class.php` et `lib/mcp.lib.php`, ajouter sa section au `ChangeLog.md`, puis pousser l'étiquette `v<version>` : le workflow crée la version GitHub avec le zip.

Pour ajouter un outil : créer une classe dans `class/tools/` qui étend `McpTool`, puis l'enregistrer dans `mcp_build_registry()`.

## Licence

GPL v3 ou ultérieure.
