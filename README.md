# Dolibarr MCP

Module Dolibarr qui expose un serveur **MCP** (Model Context Protocol). Un assistant IA comme Claude peut ainsi lire et modifier les données de Dolibarr avec les droits d'un utilisateur Dolibarr.

> Statut : phase 2. Le serveur lit les produits, les prix, les stocks et les catégories. L'écriture arrive en phase 3.

## Outils

| Outil | Ce qu'il fait | Droit Dolibarr |
| --- | --- | --- |
| `dolibarr_info` | Version, société, utilisateur connecté et ses droits, modules activés, mode lecture seule | aucun |
| `produits_rechercher` | Recherche par mots (réf., libellé, code-barres), type, catégorie, en vente/achat, sous le seuil d'alerte ; pagination | Lire les produits ou services |
| `produit_lire` | Fiche complète : prix, TVA, coût, poids, résumé du stock, catégories, champs complémentaires, lien vers la fiche | Lire les produits ou services |
| `produit_prix` | Prix de base, par segment, par quantité, par client, prix appliqué à un client, prix fournisseurs | Lire les produits (+ tiers, fournisseurs selon les cas) |
| `stock_lire` | Stock d'un produit par entrepôt (et lots), contenu d'un entrepôt, ou liste des entrepôts | Lire les stocks |
| `categories_lister` | Arbre des catégories produits avec le nombre de produits | Lire les catégories |

Un outil n'apparaît que si l'utilisateur de la clé a le droit correspondant et que le module Dolibarr est activé.

## Compatibilité

- Dolibarr 20 et plus (développé et testé sur 24.0.4)
- PHP 7.4 et plus

## Installation

1. Copier ou lier ce dépôt dans `htdocs/custom/mcp` :
   ```bash
   ln -s /chemin/vers/dolibarr-mcp /chemin/vers/dolibarr/htdocs/custom/mcp
   ```
2. Dans Dolibarr : **Accueil > Configuration > Modules**, activer **MCP** (famille « Interfaces »).
3. Donner la permission **Utiliser le serveur MCP** aux utilisateurs concernés (les administrateurs l'ont déjà).
4. Dans la configuration du module, créer une clé d'accès pour un utilisateur. La clé n'est affichée qu'une fois.

Le module s'installe en **lecture seule**. Ce mode se désactive dans sa page de configuration.

## Connexion d'un client MCP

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
| `mcp.php` | Endpoint HTTP : authentification, puis protocole |
| `class/McpServer.class.php` | Protocole JSON-RPC / MCP, indépendant de Dolibarr |
| `class/McpTool.class.php` | Classe de base des outils |
| `class/tools/` | Les outils |
| `lib/mcp.lib.php` | Liste des outils enregistrés |
| `class/McpKey.class.php` | Clés d'accès (table `llx_mcp_key`) |
| `admin/setup.php` | Page de configuration |

Pour ajouter un outil : créer une classe dans `class/tools/` qui étend `McpTool`, puis l'enregistrer dans `mcp_build_registry()`.

## Licence

GPL v3 ou ultérieure.
