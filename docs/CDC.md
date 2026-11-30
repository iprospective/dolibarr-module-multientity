# Cahier des charges — module Dolibarr `multientity`

Rédaction du 2026-11-29. Ce cahier des charges détaille, lot par lot, le module dont le compte-rendu des spécifications ([index.html](index.html)) pose les décisions (D021 à D032) et le découpage (L1 à L9). Il ne traite pas le lot L7 (correctifs `entity` du cœur).

## 0. Conventions

| Élément | Convention |
|---|---|
| Référence au module d'origine | `mc:<fichier>:<ligne>` = multicompany 8.0.3 (snapshot Adrien75-lab, commit `efa1ec1`), chemin relatif à la racine du module. |
| Référence au cœur | `core:<fichier>:<ligne>` = Dolibarr `develop` (v25), commit `1c819c2bba8` du 2026-11-28, chemin relatif à `htdocs/`. `core18:` = branche 18.0 . |
| Versions du module | Une seule ligne (D035, 2026-11-29) : Dolibarr 25+ (develop), PHP 7.2+ (minimum du cœur). Les mentions **[v18+]** restantes sont historiques (ligne abandonnée) ; **[v25+]** vaut pour tout le module. |
| Nommage | Module `multientity`, classe de hooks `ActionsMultientity`, descripteur `modMultientity`, tables `llx_multientity_*`, constantes internes `MULTIENTITY_*`, droits `multientity->…`. Code, identifiants et commentaires en anglais ; chaînes en `$langs->trans()` avec clés PascalCase, fichier `langs/en_US/multientity.lang` seul (les autres langues via Transifex). |
| Signatures | Compatibles PHP 7.2 (minimum du cœur, D035) : `?int` et `void` permis ; ni propriétés typées (7.4) ni types d'union (8.0). |
| Critères d'acceptation | Préfixe `CA-Lx-n`. Chacun est vérifiable par un test PHPUnit (`test/phpunit/`) ou un pas de recette manuel sur une instance à 3 entités (1 = maître, 2 et 3 = filles), sur v25. |

### 0.1 Constats majeurs de l'analyse

1. **Le cœur interroge directement la table `llx_entity`**, sans passer par `$mc` : `core:core/class/html.form.class.php:3133` (sélecteur d'utilisateurs) et `:12718` (sélecteur de groupes), `core:user/api_token/card.php:74`, `core:user/api_token/list.php:235`, `core:install/repair.php:232`. Une table `llx_multientity_entity` seule casse ces écrans (jointure sur table absente = erreur SQL). Le patch neutre L1 doit couvrir ces 5 requêtes, ou le module doit maintenir une table ou une vue `llx_entity` compatible (§ 2.6, Q016).
2. **Le snapshot 8.0.3 ne fonctionne pas tel quel** : `getInstanceDao()` est commenté (`mc:class/actions_multicompany.class.php:213`) mais appelé 10 fois (`:243`, `:740`, `:2073`…), ce qui provoque une erreur fatale. Il sert de spec fonctionnelle, pas de référence d'exécution : les comportements se lisent dans le code, aucun test ne peut être rejoué dessus.
3. **Le contrat cœur v25 dépasse la 8.0.3** sur des points précis : `getEntity()` reçoit un objet en 3e paramètre (`core:core/lib/functions.lib.php:679`), `$mc->setEntity($object)` est appelé à 16 créations d'objets (`:752`), `getEntitiesList()` prend 3 paramètres (`core:core/multicompany_page.php:121`), `$mc->sharings['referent']` est lu 14 fois alors que la 8.0.3 a déplacé le référent hors de `sharings` (`mc:class/dao_multicompany.class.php:115` et suivantes), et le hook `loadDictionaryCache` existe en v25 mais pas en v18.
4. **Sécurité : la 8.0.3 n'est pas une référence.** Plusieurs de ses comportements ne respectent pas les règles actuelles de Dolibarr : contrôle de la bascule d'entité, jeton CSRF sur les actions, traitement des mots de passe, filtrage des noms de colonnes. Le module les réécrit selon les exigences de sécurité des § 3 et § 9, sans s'inspirer du code d'origine.
5. **Le cœur crée les données des entités secondaires sous conditions nommées** : répertoires de données par entité si `MAIN_MODULE_MULTICOMPANY` (`core:core/modules/DolibarrModules.class.php:2542`), `rootfordata` par entité si `isModEnabled('multicompany')` (`core:core/class/conf.class.php:741`), tables `llx_product_perentity` et `llx_societe_perentity` chargées seulement par `_load_tables(…, 'multicompany')` (`core:install/step2.php:190`, `core:core/modules/DolibarrModules.class.php:1292`). Le patch L1 et l'`init()` du module doivent reprendre ces trois points, faute de quoi le PMP par entité et les codes comptables par entité ne fonctionnent pas.

## 1. L1 — Contrat d'interface attendu par le cœur et patch neutre

### 1.1 Cycle de vie de l'objet `$mc`

| Étape | Cœur | Attendu du module |
|---|---|---|
| Instanciation | `core:core/class/conf.class.php:689-697` : si `!defined('NOREQUIREMC') && isModEnabled('multicompany')`, `dol_include_once('/multicompany/class/actions_multicompany.class.php')` puis `$mc = new ActionsMulticompany($db)`. | Après patch L1 : `ActionsMultientity` instanciée depuis `/multientity/class/actions_multientity.class.php`. Le constructeur ne fait **aucune requête** (seulement les tables de correspondance statiques). |
| Chargement de la configuration | `core:core/class/conf.class.php:1442-1446` : `$mc->setValues($this)` en fin de `Conf::setValues()`, donc à chaque `setValues()` et `setEntityValues()` (cron `core:cron/class/cronjob.class.php:1325`, blockedlog, API, `core:public/cron/cron_run_jobs_by_url.php:217`). | `setValues()` recharge **intégralement** l'état lié à l'entité courante (partages, référent, répertoires), sans conserver l'état d'une entité précédente. Au plus 2 requêtes. |
| Résolution des entités | `getEntity()` et `setEntity()` (`core:core/lib/functions.lib.php:679-758`). | Zéro requête par appel (tout est précalculé dans `setValues()`). |
| Désactivation | `NOREQUIREMC` défini : pas de `$mc`, `getEntity()` retombe sur l'entité courante (+ `0` pour la liste `addzero`). | Aucun code du module ne suppose `$mc` présent hors des pages du module. |

### 1.2 Méthodes et propriétés publiques de `ActionsMultientity`

Signatures cibles ; les appelants cœur sont donnés pour v25. Toute méthode listée est **obligatoire**, même si la 8.0.3 ne l'avait pas.

| Membre | Signature (v25+) | Appelants cœur | Comportement attendu | Réf. 8.0.3 |
|---|---|---|---|---|
| `getEntity` | `getEntity(string $element, int $shared = 1, ?CommonObject $currentobject = null): string` | `core:core/lib/functions.lib.php:711` (seul appel direct ; ~141 éléments littéraux + `$this->element` dynamiques) | Renvoie une liste d'ids d'entités, entiers séparés par des virgules, triés, sans doublon, jamais vide. Algorithme au § 5.3. | `mc:class/actions_multicompany.class.php:2519` (3e paramètre `$forceentity`, différent du cœur actuel) |
| `setEntity` | `setEntity(CommonObject $currentobject): int` | `core:core/lib/functions.lib.php:757`, appelée par 16 `create()` (propal, commande, facture, contact, adhérent…) | Entité à écrire à la création. Règles au § 5.4. | absente |
| `setValues` | `setValues(Conf $conf): void` | `core:core/class/conf.class.php:1444` | Charge l'entité courante, ses partages, son référent, les répertoires multiples ; voir § 5.2. | `mc:…:2441` |
| `getInfo` | `getInfo(int $id): int` | 14 appels (`core:user/list.php:1380`, `core:compta/paiement/card.php:583`, `core:cron/card.php:664`…) | Charge dans l'objet `id`, `label`, `description`, `active`, `visible`, `country_id`, `country_code`, `currency_code`, `language_code`. Renvoie 1 si trouvée, 0 si absente (les propriétés sont alors vidées, `label` = `''`), -1 en erreur SQL. Lecture depuis le cache de requête (§ 9.2). | `mc:…:2285` (sans retour) |
| `select_entities` | `select_entities($selected = '', string $htmlname = 'entity', string $option = '', bool $login = false, $exclude = false, bool $emptyvalue = false, $only = false, $all = '', string $cssclass = 'minwidth200imp'): string` | `core:user/card.php:1553`, `:3229`, `core:user/group/card.php:289`, `:555`, `core:compta/accounting-files.php:708` | Combo HTML (avec `ajax_combobox`). N'affiche que les entités actives, et les masquées seulement pour un superadmin (suffixe « (Masquée) »). `$exclude` : tableau d'ids à retirer. `$only` : tableau d'ids à conserver. `$all` non vide : option `0` « Toutes les entités ». En mode transverse, un utilisateur non superadmin ne voit que les entités où il a un groupe. Libellés échappés (`dol_escape_htmltag`). | `mc:…:2069` (bug : `$conf` non déclaré global, ligne 2094) |
| `getEntitiesList` | `getEntitiesList($login = false, bool $exclude = false, bool $onlyactive = false): array` | `core:compta/accounting-files.php:133` (sans paramètre), `core:core/multicompany_page.php:121` (`true, false, true`), `core18:core/multicompany_page.php:109` (`$user->login, false, true`) | Tableau `id => libellé`. Libellé suffixé « (Désactivée) » ou « (Masquée) » si `$onlyactive` est faux. `$login` non vide : restreint aux entités accessibles à l'utilisateur courant (règles de `checkRight`). `$onlyactive` : exclut les inactives. La sémantique exacte du 2e paramètre dans la version moderne n'est pas connue (Q017). | `mc:…:2576` (sans paramètre) |
| `checkRight` | `checkRight(int $userid, $entity): int` | `core:core/login/functions_dolibarr.php:151`, `core:core/login/functions_ldap.php:222`, `core:core/multicompany_page.php:155` (`$entity` passé en `string`) | 1 si l'utilisateur peut ouvrir une session sur l'entité, -1 si l'entité n'existe pas ou est inactive, -2 si refus. Règles au § 3.2. Ne modifie ni la session ni `$conf`. | `mc:…:2212` (bug : `$user` non défini, ligne 2221) |
| `switchEntity` | `switchEntity(int $id, ?int $userid = null): int` | `core:core/multicompany_page.php:79`, `core:public/stripe/ipn.php:173` | Bascule la session et `$conf` sur l'entité `$id` après contrôle `checkRight`. 1 OK, -1 entité invalide, -2 refus. Voir § 3.3. | `mc:…:2242` |
| `db` | `public DoliDB $db` | `core:core/login/functions_dolibarr.php:156` (`$mc->db->lasterror()`) | Gestionnaire de base partagé avec le cœur. | `mc:…:36` |
| `id`, `label` | `public int $id`, `public string $label` | `core:compta/accounting-files.php:707`, 15 lectures de `label` après `getInfo()` | Rempli par `getInfo()`. | `mc:…:50` |
| `sharings` | `public array $sharings` : `array<string, int[]>` + clé `'referent' => int` | `$mc->sharings['referent']` ×14 (`core:societe/admin/societe.php:463`, `core:core/modules/societe/mod_codeclient_elephant.php:89`, `core:adherents/admin/member.php:379`…), `$mc->sharings['stock']` ×3 (`core:product/class/product.class.php:3308`) | Pour chaque famille partagée de l'entité courante, liste des ids d'entités **actives** partagées (sans l'entité courante). La clé `'referent'` contient l'id de l'entité référente ou est absente. **Compatibilité obligatoire** : la 8.0.3 ne l'y mettait plus. | `mc:…:2450-2451` |
| `entities` | `public array $entities` : `array<string, string>` | lu par le module seulement | Liste CSV précalculée par famille (entité courante incluse), renvoyée par `getEntity()`. | `mc:…:2766-2833` |
| `referent` | `public ?int $referent` | — | Id de l'entité référente de l'entité courante. | `mc:…:2451` |

Méthodes de hooks : la même classe sert de classe de hooks (convention Dolibarr `Actions<Module>`, chargée par le `HookManager` pour les contextes déclarés). Les méthodes de hooks gardent la signature cœur `public function <hook>($parameters, &$object, &$action, $hookmanager): int` et ne font jamais `extract()` ni `$$key = $value` (pratique de la 8.0.3, `mc:…:532-538`, à proscrire).

### 1.3 Hooks du cœur à fournir

| Hook | Point d'appel cœur | Lot | Rôle |
|---|---|---|---|
| `hookGetEntity` | `core:core/lib/functions.lib.php:733` | L5 | Non implémenté par `multientity` (le module répond via `$mc->getEntity()`). Il reste disponible pour les modules tiers ; le module ne doit pas le neutraliser. |
| `printMultiCompanyEntities` | `core:core/multicompany_page.php:183` | L3 | Optionnel : enrichir la page de choix d'entité (DoliDroid). Par défaut le module n'y touche pas. |
| `loadDictionaryCache` | `core:core/class/html.form.class.php:5535`, `:5817`, `:8503` ; `core:ticket/class/ticket.class.php:1410`, `:1481`, `:1539` **[v25+]** (absent de v18) | L5 | Filtrer les caches de dictionnaires (conditions et modes de paiement, taux de TVA, types/catégories/gravités de ticket) selon le partage des dictionnaires. |
| `updateSession` | `core:main.inc.php:1121` | L3 | Bascule par `action=switchentity` (compatibilité des liens existants). |
| `afterLogin` | `core:main.inc.php:1203` | L3 | Mémoriser la dernière entité utilisée (option). |
| `getLoginPageOptions`, `getPasswordForgottenPageOptions` | `core:core/lib/security2.lib.php:234`, `core:user/passwordforgotten.php:273` | L3 | Combo d'entité sur les pages de connexion et de mot de passe oublié. |
| `printTopRightMenu` | `core:main.inc.php:2469`, `core:core/get_info.php:133` | L3 | Icône et boîte de dialogue de bascule. |
| `setHtmlTitle` | `core:main.inc.php:1922` | L6 | Suffixe du titre de page. |
| `printUserListWhere` | `core:user/class/user.class.php:4130`, `core:user/home.php:130` | L4 | Filtre des listes d'utilisateurs en mode transverse. |
| `formAddUserToGroup` | `core:user/card.php:2507`, `core:user/group/card.php:428` | L4 | Groupes par entité en mode transverse. |
| `insertExtraHeader`, `insertExtraFooter` | `core:user/group/perms.php:365`, `:733`, `core:admin/perms.php:324` | L4 | Onglets d'entités sur les pages de permissions. |
| `formObjectOptions` | fiches tiers, contact, utilisateur | L4/L5 | Choix de l'entité à la création. |
| `doActions` | fiches utilisateur, groupe, produit, propale, admin société | L4/L5 | Contrôles d'accès sur objets partagés, ajout aux groupes par entité, invalidation du cache. |
| `moreHtmlRef` | `core:core/class/html.form.class.php:12304` | L6 | Badge d'entité dans le bandeau d'un objet. |
| `showLinkedObjectBlock`, `showLinkToObjectBlock` | `core:core/class/html.form.class.php:11569`, `:11894` | L6 | Objets liés inter-entités. |
| `printFieldListSelect/Where/Option/Title/Value`, `addMoreMassActions` | 106 listes (`core:core/class/html.form.class.php:904` pour les actions de masse) | L6 | Colonne et filtre « Entité ». |

### 1.4 Constantes `MULTICOMPANY_*` lues par le cœur

| Constante | Occurrences v25 | Effet dans le cœur | Écrite par |
|---|---|---|---|
| `MULTICOMPANY_TRANSVERSE_MODE` | 73 (dont `core:user/card.php` ×13, `core:user/class/user.class.php` ×7, `core:api/class/api_access.class.php:156`, `:170`, `core:core/class/commonobject.class.php:3056`) | Utilisateurs centralisés, droits via groupes par entité. | L4, page d'options |
| `MULTICOMPANY_PRODUCT_SHARING_ENABLED` | 8 | Condition du PMP par entité, réassort (`core:product/stock/replenish.php:94`). | L5 |
| `MULTICOMPANY_PMP_PER_ENTITY_ENABLED` | 7 (`core:product/class/product.class.php:3300`, `core:product/stock/class/entrepot.class.php:725`…) | PMP lu et écrit dans `llx_product_perentity.pmp`. | L5 |
| `MULTICOMPANY_INVOICE_SHARING_ENABLED` | 5 (`core:compta/bank/treso.php:226`, `core:compta/paiement/card.php:527`) | Affiche l'entité des factures partagées dans la trésorerie et les paiements. | L5 |
| `MULTICOMPANY_ENTITY_IN_EXPORT_IF_SHARED` | 8 (`core:core/modules/modSociete.class.php:295`…) | Ajoute le champ entité aux exports. | L6 |
| `MULTICOMPANY_ALLOW_EXPORT_ACCOUNTING_DOC_FOR_ALL_ENTITIES` | 3 (`core:compta/accounting-files.php:138`) | Export des pièces comptables de toutes les entités. | L6 |
| `MULTICOMPANY_BACKWARD_COMPATIBILITY` | 4 (`core:user/class/user.class.php:1438`, `:1508`) | Ancien filtrage des droits sur `rights_def.entity`. Marqué `@FIXME` dans le cœur. | non exposée (reprise telle quelle à la migration) |
| `MULTICOMPANY_TRANSVERSE_MODE_FIX_WHEN_GU_CONTAINS_0` | 1 (`core:user/perms.php:386`) | Correctif de lignes `usergroup_user.entity = 0`. | non exposée |

**Décision proposée (Q013, à valider)** : le module **écrit ces 8 constantes sous leur nom `MULTICOMPANY_*`**, au niveau entité 0. Elles sont des réglages lus par le cœur, pas des tests de nom de module : les renommer coûterait 109 modifications de plus dans le patch (contraire à D022) sans gain fonctionnel, et la migration L8 les conserve en place. Toutes les autres constantes du module sont des `MULTIENTITY_*`. Si l'équipe préfère des noms neutres, le patch L1 ajoute une fonction `getMultiEntityConst(string $suffix)` qui lit `MULTIENTITY_<suffix>` puis `MULTICOMPANY_<suffix>`, et remplace les 109 lectures.

### 1.5 Variables de `conf.php` et propriétés de `$conf`

| Élément | Où | Traitement |
|---|---|---|
| `$multicompany_transverse_mode` (conf.php) | `core:install/upgrade2.php:540`, `core:admin/system/dolibarr.php:438`, `:496` | Lu à la migration du cœur uniquement. Le module le documente et le reprend dans la vérification de cohérence (§ 4.2, CA-L4-6). |
| `$conf->multicompany->transverse_mode` | `core:user/card.php:3227`, `core:public/ticket/list.php:269` (commenté) | `setValues()` du module renseigne `$conf->multicompany->transverse_mode` à partir de la constante, tant que le patch ne l'a pas remplacé. Sans effet sur `isModEnabled('multicompany')`, qui lit `$conf->modules` (`core:core/lib/functions.lib.php:549`). |
| `$dolibarr_main_authentication = 'mc'` | `mc:lib/multicompany.lib.php:446-452` | Remplacé par le mode `multientity` (§ 3.4). |

### 1.6 Ce que le patch neutre L1 doit couvrir

Le patch vise develop seul (D035 ; D026 prévoyait un portage de la 18.0 à develop, abandonné). Il ne contient **aucune** logique multi-entité : seulement des tests de nom et le chargement de l'objet.

| # | Point | Fichiers v25 | Modification |
|---|---|---|---|
| P1 | Fonction neutre | `core:core/lib/functions.lib.php` | Ajouter `isMultiEntity(): bool` = `isModEnabled('multicompany') \|\| isModEnabled('multientity')`. PHPDoc, aucun effet de bord, aucun cache statique (l'état des modules change à l'activation). |
| P2 | Tests de module | 325 occurrences dans 158 fichiers (v25), 275 dans 126 (v18) | `isModEnabled('multicompany')` → `isMultiEntity()`. Les 4 `$conf->multicompany->enabled` de v18 aussi. |
| P3 | Chargement de `$mc` | `core:core/class/conf.class.php:689-697`, `core18:core/class/conf.class.php:408` | Si `isModEnabled('multientity')` : inclure `/multientity/class/actions_multientity.class.php`, instancier `ActionsMultientity` ; sinon, comportement actuel. Les deux modules ne peuvent pas être actifs ensemble (`conflictwith` côté module, § 2.1). |
| P4 | Appel de `setValues` | `core:core/class/conf.class.php:1443` | Condition `isMultiEntity()`. |
| P5 | `MAIN_MODULE_MULTICOMPANY` | `core:core/modules/DolibarrModules.class.php:2542`, `core:main.inc.php:2723`, `core:user/class/user.class.php:3321` | `getDolGlobalString('MAIN_MODULE_MULTICOMPANY')` → `isMultiEntity()`. Le premier est critique (répertoires de données des modules dans les entités > 1). |
| P6 | Jointures sur `llx_entity` | `core:core/class/html.form.class.php:3133`, `:12718`, `core:user/api_token/card.php:74`, `core:user/api_token/list.php:235` **[v25+]**, `core:install/repair.php:232` | Option A (recommandée) : retirer la jointure et obtenir le libellé par `$mc->getEntitiesList()` (une requête, en cache). Option B : le module maintient une vue `llx_entity`. Arbitrage Q016. |
| P7 | Désactivation de sécurité | `core:core/login/functions_dolibarr.php:149` | `unset($conf->multicompany->enabled)` est sans effet depuis que `isModEnabled()` lit `$conf->modules` : à remplacer par une sortie en échec d'authentification si `$mc` est absent alors que `isMultiEntity()` est vrai. |
| P8 | Tables du cœur réservées au multi-entité | `core:core/modules/DolibarrModules.class.php:1292` | Aucune modification : le module appelle lui-même `_load_tables('/install/mysql/', 'multicompany')` dans son `init()` (§ 2.1). À documenter dans le PHPDoc de `_load_tables`. |
| P9 | Libellés | `core:admin/system/dolibarr.php:496`, chaîne `FeatureNeedMulticompanyModuleInstalled` (`core:core/multicompany_page.php`) | Message neutre « module multi-entité ». |
| P10 | `$conf->multicompany->transverse_mode` | `core:user/card.php:3227` | Remplacer par `getDolGlobalInt('MULTICOMPANY_TRANSVERSE_MODE')`, comme partout ailleurs. |

Critères d'acceptation du patch :

- CA-L1-1 : avec `multicompany` actif et `multientity` absent, le comportement est identique avant et après patch (suite PHPUnit du cœur verte, recette rapide login + bascule + liste des tiers partagés).
- CA-L1-2 : `git grep "isModEnabled('multicompany')"` ne renvoie plus que la définition de `isMultiEntity()`.
- CA-L1-3 : avec `multientity` actif, `$mc` est une instance de `ActionsMultientity` après `master.inc.php`.
- CA-L1-4 : avec `NOREQUIREMC` défini, `$mc` est `null` et `getEntity('societe')` vaut l'entité courante.
- CA-L1-5 : avec `multientity` actif, un module externe activé dans l'entité 2 crée ses répertoires sous `DOL_DATA_ROOT/2/`.
- CA-L1-6 : les sélecteurs d'utilisateurs et de groupes, ainsi que les pages de jetons API [v25+], s'affichent sans erreur SQL quand `llx_entity` n'existe pas (si l'option A de P6 est retenue).
- CA-L1-7 : la PR passe phpstan et les tests du cœur de develop.

## 2. L2 — Socle et entités

### 2.1 Descripteur `modMultientity`

| Propriété | Valeur | Remarque |
|---|---|---|
| `numero` | à réserver (Q018) | 5000 est le numéro de multicompany, à ne pas réutiliser. |
| `rights_class` | `multientity` | |
| `family`, `module_position` | `base`, `'01'` | Visible en tête de la liste des modules. |
| `need_dolibarr_version` | `array(25, 0, -1)` | En plus : refus d'activation si `function_exists('isMultiEntity')` est faux (cœur non patché), avec un message explicite. |
| `phpmin` | `array(7, 2)` (minimum du cœur, D035) | |
| `conflictwith` | `array('modMultiCompany')` | Exclusion mutuelle exigée par P3. |
| `module_parts` | `hooks` (`data` = liste du § 2.2, `entity` = `'0'`), `triggers` = 1, `login` = 1 (§ 3.4), `css` = `array('/multientity/css/multientity.css.php')` | Toutes les parties au niveau entité 0 (actives partout). |
| `const` | `MULTIENTITY_MAIN_VERSION` (entité 0) | Remplace `MULTICOMPANY_MAIN_VERSION` (`mc:core/modules/modMultiCompany.class.php:148`). |
| `rights` | § 4.4 | |
| `menus` | Entrée « Entités » sous Configuration (superadmin seulement) ; aucune entrée de menu haut. | |
| `config_page_url` | `setup.php@multientity` | |

`init()` :

1. `_load_tables('/multientity/sql/')` : tables du § 2.3.
2. `_load_tables('/install/mysql/', 'multicompany')` : crée `llx_product_perentity` et `llx_societe_perentity` si absentes (installations neuves où multicompany n'a jamais été actif). Idempotent.
3. Si `llx_multientity_entity` est vide et `llx_entity` existe avec des lignes : proposer la migration L8 (lien vers la page), sans la lancer automatiquement.
4. Si aucune entité : créer l'entité 1 « Entité maître » (`mc:core/modules/modMultiCompany.class.php:408`), libellé traduit et **échappé** (la 8.0.3 concatène `$langs->trans()` sans échappement).
5. Superadmin : § 4.1.

`remove()` : supprime les constantes de module parts (comme `mc:…:345`) ; **ne supprime jamais** les tables ni les entités. Désactiver le module laisse les données des entités 2+ en base ; un avertissement le dit avant confirmation.

### 2.2 Contextes de hooks déclarés

Reprise des contextes de la 8.0.3 (`mc:core/modules/modMultiCompany.class.php:98-130`) plus ceux qu'exigent les lots L5 et L6 : `login`, `main`, `mainloginpage`, `passwordforgottenpage`, `toprightmenu`, `adminmodules`, `admincompany`, `adminihm`, `commonobject`, `thirdpartycard`, `thirdpartylist`, `customerlist`, `prospectlist`, `supplierlist`, `contactcard`, `contactlist`, `contactprospectlist`, `contactcustomerlist`, `contactsupplierlist`, `contactotherlist`, `usercard`, `userperms`, `groupcard`, `groupperms`, `userlist`, `userhome`, `userdao`, `productcard`, `productservicelist`, `pricesuppliercard`, `propalcard`, `propallist`, `multicompany`, `formmail` (rien), et en [v25+] `dictionaryload` si le hook `loadDictionaryCache` est rattaché à un contexte (à vérifier au développement). Le contexte `globalcard` est à éviter : il charge la classe sur toutes les fiches.

### 2.3 Schéma des tables

Toutes en InnoDB, avec un fichier `.sql` et un fichier `.key.sql` séparés (règle du gabarit `modulebuilder`). Aucune de ces tables n'a de colonne `entity` : elles décrivent les entités elles-mêmes.

**`llx_multientity_entity`** — une ligne par entité.

| Colonne | Type | Contrainte | Rôle / origine |
|---|---|---|---|
| `rowid` | integer AUTO_INCREMENT | PK | **Est** l'identifiant d'entité utilisé dans toutes les colonnes `entity` du cœur. Jamais réutilisé. |
| `label` | varchar(255) | NOT NULL, unique | `mc:sql/llx_entity.sql`. Unicité insensible à la casse contrôlée en PHP (la 8.0.3 le fait en boucle, `mc:class/actions_multicompany.class.php:271-283`) et par index unique. |
| `description` | text | | |
| `visible` | tinyint | NOT NULL DEFAULT 1 | Proposée dans les combos aux non-superadmins. |
| `active` | tinyint | NOT NULL DEFAULT 1 | Connexion et partages possibles. |
| `position` | smallint | NOT NULL DEFAULT 0 | Ancien `rang` (ordre du combo de login). |
| `fk_entity_referent` | integer | NULL, FK `llx_multientity_entity.rowid` | Ancien `options['referent']`. |
| `options` | text | NULL | JSON des options non modélisées (conservées à la migration, jamais interprétées par le code hors liste blanche). |
| `datec` | datetime | | |
| `tms` | timestamp | | |
| `fk_user_creat`, `fk_user_modif` | integer | NULL | |
| `import_key` | varchar(14) | NULL | |

Index : `uk_multientity_entity_label (label)`, `idx_multientity_entity_active (active, visible)`. Pas de FK vers `llx_user` (la 8.0.3 en a une, `mc:sql/llx_entity.key.sql`, qui bloque la suppression d'un utilisateur créateur).

**`llx_multientity_entity_extrafields`** — standard Dolibarr (`rowid`, `tms`, `fk_object` unique, `import_key`), `elementtype` des extrafields = `multientity_entity`.

**`llx_multientity_sharing`** — matrice des partages (remplace `options['sharings']`, JSON non requêtable).

| Colonne | Type | Contrainte | Rôle |
|---|---|---|---|
| `rowid` | integer AUTO_INCREMENT | PK | |
| `fk_entity` | integer | NOT NULL, FK entité | Entité qui **voit**. |
| `family` | varchar(64) | NOT NULL | Clé de famille (§ 5.1) : `thirdparty`, `product`, `invoice`… |
| `fk_entity_shared` | integer | NOT NULL, FK entité | Entité dont les objets sont visibles depuis `fk_entity`. |
| `datec`, `fk_user_creat` | | | Traçabilité. |

Index : `uk_multientity_sharing (fk_entity, family, fk_entity_shared)`, `idx_multientity_sharing_family (family)`. Contrainte applicative : `fk_entity <> fk_entity_shared`.

Sémantique héritée de la 8.0.3 : la liste configurée sur l'entité E contient les entités dont E voit les données (`mc:class/actions_multicompany.class.php:2441-2456`, `:2819-2829`) ; le partage n'est **pas** symétrique.

**`llx_multientity_thirdparty`** — représentation d'une entité par un tiers dans une autre entité (`mc:sql/llx_entity_thirdparty.sql`) : `rowid`, `entity` (entité où vit le tiers), `fk_entity` (entité représentée), `fk_soc` ; index unique `(entity, fk_entity)`. Dans la 8.0.3 la table existe mais **aucun code ne l'utilise** (vérifié par recherche). Elle est créée pour reprendre les données à la migration ; son usage (facturation interentités) est hors parité (Q019).

### 2.4 Gestion des entités (CRUD)

Classe `MultientityEntity extends CommonObject` sur le modèle `modulebuilder/template/class/myobject.class.php` (tableau `$fields`, `fetch`/`update`/`delete` par `rowid` seul). Pages `admin/entity_list.php` et `admin/entity_card.php` avec sections Actions et Views séparées.

Comportement :

- Création et modification réservées au superadmin (`admin = 1` et `entity = 0`) **et** au droit `multientity->entity->write` (§ 4.4). La 8.0.3 ne teste que le superadmin (`mc:class/actions_multicompany.class.php:254`).
- Champs : libellé (obligatoire, unique), raison sociale (obligatoire), adresse, code postal, ville, pays, département, devise, langue par défaut, description, visible, active, entité référente, partages par famille, extrafields.
- La raison sociale et les coordonnées sont écrites dans `llx_const` **de l'entité cible** (`MAIN_INFO_SOCIETE_NOM`, `_ADDRESS`, `_ZIP`, `_TOWN`, `_STATE`, `_COUNTRY` au format `id:code:label`, `MAIN_MONNAIE`, `MAIN_LANG_DEFAULT`) par `dolibarr_set_const(…, $entityid)`, comme `mc:…:347-354`. La page Configuration > Société de chaque entité reste la source de vérité ensuite (pas de double saisie à maintenir) : la fiche entité relit ces constantes.
- Création : `visible` et `active` prennent la valeur cochée, ou 1 si `MULTIENTITY_ACTIVE_BY_DEFAULT` / `MULTIENTITY_VISIBLE_BY_DEFAULT` (`mc:…:291-292`). Désactiver une entité la masque aussi (`mc:core/ajax/functions.php:83-92`).
- Ordre : la colonne `position` règle l'ordre du combo de login (tri `position DESC, rowid ASC`, `mc:class/dao_multicompany.class.php:740`) ; la liste d'admin trie par `rowid`.
- Entité 1 : ne peut être ni supprimée, ni désactivée, ni masquée.
- Liste : tableau Dolibarr standard (`print_barre_liste`, colonnes sélectionnables par `$arrayfields`, tri et filtres). **Abandon de DataTables** et de `class/ssp.class.php` (414 lignes, SQL construit à partir de `GETPOST('columns','array')`), et des constantes `MULTICOMPANY_COLORDER` / `COLHIDDEN`, remplacées par le mécanisme standard `MAIN_SELECTEDFIELDS_<contextpage>`.
- Actions activer/désactiver/masquer : formulaire POST avec jeton CSRF, ou `ajax_constantonoff`-like avec jeton ; jamais un GET sans jeton.
- Toute écriture invalide le cache des entités (§ 9.2).

Données : `llx_multientity_entity`, `llx_multientity_entity_extrafields`, `llx_const` (entité cible).

Réf. : `mc:class/actions_multicompany.class.php:239-519` (`doAdminActions`), `mc:class/dao_multicompany.class.php:115-415`, `mc:admin/multicompany.php`, `mc:admin/tpl/card.tpl.php`, `mc:admin/tpl/list.tpl.php`, `mc:core/ajax/list.php`.

À ne pas reproduire : la DAO qui étend `CommonObject` sans `$fields` ; `fetch()` qui appelle `getConstants()` à chaque lecture si un utilisateur est connecté (`mc:class/dao_multicompany.class.php:210`) ; `getEntities()` qui fait un `fetch()` par entité (`:754-758`, N+1) ; `id` non casté dans `fetch()` (`:134`) ; `update()` qui appelle `insertExtraFields()` au lieu de `updateExtraFields()` sémantiquement (`:325`) ; l'ouverture de transaction imbriquée dans `doAdminActions` puis dans `create()`.

Critères d'acceptation :

- CA-L2-1 : un superadmin crée l'entité « Filiale B » ; une ligne existe dans `llx_multientity_entity` et `MAIN_INFO_SOCIETE_NOM` vaut la raison sociale saisie pour cette entité dans `llx_const`.
- CA-L2-2 : créer une 2e entité « filiale b » échoue avec `ErrorEntityLabelAlreadyExist`.
- CA-L2-3 : un administrateur d'entité (`admin = 1`, `entity = 2`) reçoit un accès refusé sur la liste et la fiche des entités.
- CA-L2-4 : désactiver l'entité 1 est impossible (bouton absent, action refusée côté serveur).
- CA-L2-5 : un appel GET de l'action de désactivation sans jeton est refusé.
- CA-L2-6 : la liste affiche 50 entités en au plus 3 requêtes SQL (mesure par `dol_syslog` ou compteur de requêtes en test).

### 2.5 Initialisation d'une nouvelle entité

Comportement :

- À la création, dans la même transaction que la ligne d'entité : constantes de base et journaux comptables. La 8.0.3 exécute `sql/init_new_entity(_nocrypt).sql` via `run_sql()` (`mc:class/actions_multicompany.class.php:358-371`) avec des valeurs codées en dur (`eldy`, adresses `@domain.com`, délais).
- Nouvelle règle : un fichier `sql/init_new_entity.sql` par défaut **plus** une option « copier depuis l'entité modèle » (`MULTIENTITY_TEMPLATE_ENTITY`, défaut 1) qui recopie une liste blanche de constantes (`MAIN_THEME`, `MAIN_MENU_*`, `MAIN_DELAY_*`, `MAIN_SIZE_LISTE_LIMIT`, `MAIN_MAIL_EMAIL_FROM`…). La liste blanche est une constante de classe, jamais « toutes les constantes » (qui copierait clés API et secrets).
- Journaux comptables : `VT`, `AC`, `BQ`, `OD`, `AN`, `ER`, `INV` (`mc:sql/init_new_entity.sql`) ; utiliser les libellés du cœur courant (`install/mysql/data/llx_accounting_journal.sql` ou équivalent).
- Dictionnaires : pour chaque dictionnaire partageable à lignes par entité (§ 5.6), recopier les lignes de l'entité 1 dans la nouvelle entité **si** le dictionnaire n'est pas partagé depuis la maître (`mc:sql/dict/init_new_entity_c_paiement.sql`, `…_c_payment_term.sql`). La fonction de rattrapage `addAllEntitiesDefaultDicts()` (`mc:…:2733`) devient une action d'admin « Initialiser les dictionnaires des entités », idempotente (pas de doublon sur `(code, entity)`).
- Chiffrement : si `dolibarr_main_db_encryption` est actif, les constantes passent par `dolibarr_set_const()` (qui chiffre) au lieu de deux fichiers SQL à `__ENCRYPT()__`.
- Modules : aucune activation automatique (comme la 8.0.3) ; message après création « Activez les modules de cette entité » avec lien.

Critères d'acceptation :

- CA-L2-7 : après création, l'entité 2 possède les 7 journaux comptables et `MAIN_THEME` égal à celui de l'entité modèle.
- CA-L2-8 : lancer deux fois l'initialisation des dictionnaires ne crée aucun doublon.
- CA-L2-9 : aucune constante dont le nom correspond à `isASecretKey()` (`core:core/lib/functions.lib.php:766`) n'est copiée.

### 2.6 Suppression d'une entité

Constat : la 8.0.3 ne supprime que les lignes `llx_const` de l'entité, la ligne `llx_entity` et ses extrafields (`mc:class/dao_multicompany.class.php:353-415`, commentaire `TODO remove records of all tables`). `deleteEntityRecords()` (`:529-650`) est du code mort : `$error = 1` dès l'entrée (rollback systématique), `DELETE` commentés, `echo` de débogage. Résultat : données orphelines visibles par toute nouvelle entité réutilisant l'id, ce qu'interdit l'AUTO_INCREMENT mais pas une restauration de sauvegarde.

Comportement :

- Deux opérations distinctes : **désactiver** (réversible, recommandée) et **supprimer** (irréversible).
- Suppression autorisée si : superadmin, droit `multientity->entity->delete`, entité ≠ 1, entité ≠ entité courante, entité désactivée depuis au moins la session courante, confirmation par saisie du libellé.
- Mode « vérification » (par défaut) : rapport du nombre de lignes par table portant `entity = <id>` (tables listées une fois par `DDLListTables` + `DDLInfoTable`, résultat mis en cache, `mc:lib/multicompany.lib.php:96` `getTablesWithField`) et des tables filles rattachées.
- Mode « purge » : exécuté en tâche planifiée ou en script CLI (`scripts/purge_entity.php`), par lots, journalisé ; supprime d'abord les tables filles (lignes de documents, liens, extrafields) puis les tables à `entity`, puis le répertoire `DOL_DATA_ROOT/<id>` ; refuse de continuer si une table à `entity` n'a pas de règle de purge connue (liste blanche des tables filles par parent, à construire avec le lot L7 de l'compte-rendu § 3).
- Les partages et référents pointant vers l'entité supprimée sont retirés dans la même transaction.

Critères d'acceptation :

- CA-L2-10 : la suppression de l'entité 1 ou de l'entité courante est refusée côté serveur.
- CA-L2-11 : le mode vérification sur une entité de test peuplée liste au moins `llx_societe`, `llx_facture`, `llx_product`, `llx_const` avec leurs comptes.
- CA-L2-12 : après purge, `SELECT COUNT(*)` sur chaque table à colonne `entity` filtrée sur l'id vaut 0, et `llx_multientity_sharing` ne la référence plus.

### 2.7 Extrafields d'entité

Page d'admin standard (`core/tpl/admin_extrafields_*.tpl.php`) pour `elementtype = multientity_entity` ; affichage et saisie dans la fiche entité ; renvoyés par l'API (§ 9.1). Réf. `mc:admin/multicompany_extrafields.php`, `mc:sql/llx_entity_extrafields.sql`.

- CA-L2-13 : un extrafield « Code SIRET groupe » créé sur les entités est saisissable sur la fiche et relu après rechargement.

## 3. L3 — Connexion et bascule

### 3.1 Choix de l'entité à la connexion

Comportement :

- Hook `getLoginPageOptions` : affiche un combo des entités **actives et visibles** (les masquées n'y figurent jamais, puisque l'utilisateur n'est pas encore connu), trié par `position`. Le cœur lit ensuite `GETPOSTINT('entity')` (`core:main.inc.php:729`, `core:master.inc.php:304-306`).
- Valeur présélectionnée : `MULTIENTITY_FORCE_ENTITY` si défini (ancien `MULTICOMPANY_FORCE_ENTITY`, `mc:class/actions_multicompany.class.php:2697`), sinon le paramètre `entity` de l'URL, sinon le cookie de dernière entité (option `MULTIENTITY_REMEMBER_LAST_ENTITY`, cookie `HttpOnly`, `SameSite=Lax`, valeur entière seule), sinon 1.
- `MULTIENTITY_HIDE_LOGIN_COMBOBOX` : pas de combo ; l'entité est déterminée après authentification (§ 3.4).
- Même combo sur la page de mot de passe oublié (`getPasswordForgottenPageOptions`, `mc:…:2725`).
- Rendu : balisage compatible avec les deux mises en page de login du cœur (tableau et `div`) ; la 8.0.3 ne produit que le tableau (`mc:…:2712-2718`).

Critères d'acceptation :

- CA-L3-1 : la page de login liste les entités actives et visibles, sans les entités masquées ni désactivées.
- CA-L3-2 : avec `MULTIENTITY_FORCE_ENTITY = 3`, l'entité 3 est présélectionnée.
- CA-L3-3 : avec le combo masqué, aucun champ `entity` n'est rendu.

### 3.2 Contrôle d'accès à une entité (`checkRight`)

Règles, dans l'ordre (reprise de `mc:class/dao_multicompany.class.php:773-814`, corrigée) :

| # | Condition | Résultat |
|---|---|---|
| 1 | Entité inexistante ou `active = 0` | -1 |
| 2 | Utilisateur inexistant ou désactivé | -2 |
| 3 | Superadmin (`entity = 0`, `admin = 1`) | 1 |
| 4 | Utilisateur `entity = 0` non admin (cas anormal) | -2, journalisé en `LOG_WARNING` |
| 5 | Mode non transverse : `user.entity = <entité>` | 1, sinon -2 |
| 6 | Mode transverse : au moins une ligne `llx_usergroup_user` avec `fk_user = <id>` et `entity = <entité>` | 1, sinon -2 |

Écarts voulus avec la 8.0.3 : la règle « admin d'entité autorisé sur sa propre entité » (`:784`) est couverte par la règle 5 ; `checkRight()` de la 8.0.3 laisse passer `$user->admin` (variable non définie, `mc:class/actions_multicompany.class.php:2221`) ; en mode transverse, `verifyRight` renvoie un compte (`$obj->nb`) au lieu d'un booléen.

Points d'appel cœur : `core:core/login/functions_dolibarr.php:151`, `core:core/login/functions_ldap.php:222`, `core:core/login/functions_openid_connect.php:53` (transverse), `core:api/class/api_access.class.php:156-215` (le cœur gère seul la jointure `usergroup_user` en transverse).

Données : `llx_user` (`entity`, `admin`, `statut`), `llx_usergroup_user` (`entity`).

Critères d'acceptation :

- CA-L3-4 : un utilisateur de l'entité 2 (mode non transverse) qui choisit l'entité 3 au login reçoit « Login ou mot de passe incorrect » sans ouvrir de session.
- CA-L3-5 : en mode transverse, un utilisateur membre d'un groupe dans l'entité 3 seulement peut se connecter à l'entité 3 et pas à l'entité 2.
- CA-L3-6 : la connexion à une entité désactivée est refusée, y compris pour le superadmin (renvoi -1).
- CA-L3-7 : test unitaire couvrant les 6 règles du tableau.

### 3.3 Bascule en cours de session (`switchEntity`)

Comportement :

- Contrôle par `checkRight($userid, $id)`, sans **aucune** exception, quels que soient les réglages d'affichage de la page de connexion.
- En cas de succès : `$_SESSION['dol_entity'] = $id`, `$conf->entity = $id`, rechargement complet par `$conf->setEntityValues($db, $id)` (existe en v18, `core18:core/class/conf.class.php:205`) puis rechargement des droits de l'utilisateur (`$user->clearrights(); $user->loadRights()`) et de `$mysoc`. La 8.0.3 fait seulement `$conf->setValues()` (`:2264`, avec un `FIXME some constants disappear`).
- Paramètre `$userid` : utilisé seulement par l'authentification (§ 3.4) et par `core:public/stripe/ipn.php:173` (sans utilisateur connecté). Dans ce dernier cas, la bascule est autorisée sans contrôle utilisateur **uniquement** si aucune session n'est ouverte (contexte public) ; à documenter (Q020).
- Points d'entrée :
  - page cœur `core:core/multicompany_page.php` (`action=switchentity`, définit `NOCSRFCHECK`, commentaire « Test on permission not required here ») : le contrôle de droit est donc entièrement à la charge de `switchEntity()` ;
  - hook `updateSession` sur `action=switchentity` : **exige** un jeton CSRF valide (`currentToken()`) ;
  - endpoint ajax du module `ajax/switchentity.php` : POST seulement, jeton obligatoire, réponse JSON `{status, url}`.
- Après bascule : redirection vers l'URL d'origine sans le paramètre `action` (`mc:…:2952-2962`), ou vers l'accueil si l'objet affiché n'est pas visible depuis la nouvelle entité.
- Un journal `dol_syslog` niveau `LOG_INFO` trace utilisateur, entité source, entité cible.

Critères d'acceptation :

- CA-L3-8 : un utilisateur sans accès à l'entité 3 qui appelle `multicompany_page.php?action=switchentity&entity=3` reste sur son entité.
- CA-L3-9 : après bascule vers l'entité 2, `MAIN_INFO_SOCIETE_NOM`, le thème et les droits sont ceux de l'entité 2 sans reconnexion.
- CA-L3-10 : un POST ajax de bascule sans jeton renvoie une erreur et ne change pas la session.
- CA-L3-11 : `MULTIENTITY_HIDE_LOGIN_COMBOBOX` actif ne permet aucune bascule non autorisée par `checkRight`.

### 3.4 Authentification sans combo (mode `multientity`)

Remplace `core/login/functions_mc.php` (`check_user_password_mc`, `mc:core/login/functions_mc.php:34`), activé par `$dolibarr_main_authentication = 'multientity,dolibarr'` dans `conf.php`.

Comportement :

- Fichier `core/login/functions_multientity.php`, fonction `check_user_password_multientity($usertotest, $passwordtotest, $entitytotest)`.
- La vérification du mot de passe est **déléguée** à `check_user_password_dolibarr()` du cœur (hachage moderne, verrouillage, délai anti-force brute, journalisation), avec l'entité 0 pour lire l'utilisateur quelle que soit son entité. Aucune réimplémentation de hachage.
- Entité retenue : en mode non transverse, `user.entity` ; en mode transverse, l'entité de `MULTIENTITY_FORCE_ENTITY` si l'utilisateur y a accès, sinon la dernière entité utilisée si elle est encore accessible, sinon la plus petite entité active où il a un groupe (la 8.0.3 prend la première ligne renvoyée, ordre non garanti, `:107-123`) ; superadmin : entité 1.
- Le mode exige `MULTIENTITY_HIDE_LOGIN_COMBOBOX` (sinon refus avec `ErrorDropDownListOfEntitiesMustBeHidden`, `:159`).
- L'entité retenue est transmise au cœur par la variable globale `$entitytotest` (`:105`) ; vérifier que le cœur v18 et v25 la relit bien après la fonction de login (`core:main.inc.php:985`) ; sinon, prévoir un point d'accroche cœur (Q021).

Critères d'acceptation :

- CA-L3-12 : un utilisateur dont le mot de passe est haché en `password_hash` se connecte via ce mode.
- CA-L3-13 : un utilisateur de l'entité 3 arrive directement dans l'entité 3 sans combo.
- CA-L3-14 : 5 échecs consécutifs déclenchent le même comportement anti-force brute que l'authentification standard.

### 3.5 Menu haut droit et titre

- Hook `printTopRightMenu` : icône globe, infobulle (libellé, pays avec drapeau, devise, langue, description), boîte de dialogue « Basculer vers une autre entité » avec `select_entities()` limité aux entités accessibles. Affiché si l'utilisateur a au moins 2 entités accessibles (la 8.0.3 l'affiche pour tout admin ou en mode transverse, `mc:…:2912`).
- Bug à corriger : `getTopRightMenu()` ne renvoie rien (il remplit `resprints`) alors que `printTopRightMenu()` fait `echo $this->getTopRightMenu()` (`mc:…:2644`, `:3007`) ; le hook doit remplir `$this->resprints` et renvoyer 0.
- `switchentityautoopen=1` dans l'URL ouvre la boîte (`mc:…:2982`) ; le sélecteur JS doit viser une classe existante (la 8.0.3 vise `#switchentity` alors que l'élément porte la classe `.switchentity`).
- Le message « mise à jour requise » (`checkMultiCompanyVersion`, `mc:lib/multicompany.lib.php:433`) est remplacé par le mécanisme standard de version de module.
- Titre (`setHtmlTitle`, `mc:…:227`) : suffixe ` + <libellé de l'entité>` (la 8.0.3 ajoute le texte fixe ` + multicompany`), désactivable par `MULTIENTITY_NO_TITLE_SUFFIX`.

Critères d'acceptation :

- CA-L3-15 : un utilisateur ayant accès à une seule entité ne voit pas l'icône de bascule.
- CA-L3-16 : `?switchentityautoopen=1` ouvre la boîte de dialogue au chargement.

## 4. L4 — Utilisateurs, droits et mode transverse

### 4.1 Superadmin

- Définition : `llx_user.admin = 1` et `entity = 0`. Il voit et administre toutes les entités ; seul lui gère les entités, les options du module et la migration.
- À l'`init()` : s'il n'existe aucun superadmin, l'utilisateur qui active le module devient superadmin (`entity = 0`) **s'il est admin**. La 8.0.3 passe aussi l'utilisateur `rowid = 1` (`mc:core/modules/modMultiCompany.class.php:385`), ce qui peut promouvoir un compte inattendu : ne pas reproduire.
- Ne jamais permettre de retirer le dernier superadmin (passage `entity` ≠ 0 ou `admin = 0`).
- Affichage : étoile rouge `SuperAdministrator` (`mc:…:1312`).

- CA-L4-1 : l'activation par un admin de l'entité 1 sans superadmin existant le promeut, et seulement lui.
- CA-L4-2 : la modification qui retirerait le dernier superadmin est refusée.

### 4.2 Mode non transverse (par défaut)

- Chaque utilisateur et chaque groupe appartiennent à une entité (`llx_user.entity`, `llx_usergroup.entity`).
- Fiche utilisateur et fiche groupe : le superadmin connecté sur l'entité 1 choisit l'entité à la création et peut la changer en modification (`formObjectOptions`, `mc:…:1063-1105` ; le cœur appelle aussi `$mc->select_entities()` directement, `core:user/card.php:1553`, `:3229`). Hors de ce cas, champ caché égal à l'entité courante.
- Changement d'entité d'un utilisateur : avertissement si l'utilisateur est lié à des objets de l'entité source (commercial de tiers, auteur de factures…). La 8.0.3 laisse un `TODO` (`:1063`).
- Bandeau de fiche utilisateur/groupe : badge d'entité pour le superadmin (`moreHtmlRef`, `mc:…:1462-1475`).
- `getEntity('user')` et `getEntity('usergroup')` = `0,<courante>`.

- CA-L4-3 : un superadmin crée un utilisateur dans l'entité 3 depuis l'entité 1 ; l'utilisateur n'apparaît pas dans la liste des utilisateurs de l'entité 2.

### 4.3 Mode transverse

Activation : `MULTICOMPANY_TRANSVERSE_MODE = 1` (entité 0). Cohérence à vérifier avec `$multicompany_transverse_mode` de `conf.php` : la page d'options affiche un avertissement si les deux diffèrent (utilisé par `core:install/upgrade2.php:540`).

Comportement :

- Tous les utilisateurs (hors superadmins) et tous les groupes vivent dans l'entité 1. `getEntity('user')` et `getEntity('usergroup')` = `0,1` (`mc:…:2527-2529`).
- Les droits viennent de l'appartenance aux groupes **par entité** (`llx_usergroup_user.entity`) ; le chargement des droits est fait par le cœur (`core:user/class/user.class.php:1430-1520`).
- Création et gestion des utilisateurs et groupes : seulement depuis l'entité 1. Depuis une autre entité : création d'utilisateur refusée, permissions en lecture seule (`mc:…:620-631`, `:546-552`).
- Fiche utilisateur, bloc Groupes (`formAddUserToGroup`, `mc:…:1142-1260`) : ajout d'un groupe pour une ou plusieurs entités (multisélection), retrait par couple (groupe, entité), affichage de la liste des entités par groupe avec statut (Désactivée/Masquée). Fiche groupe (`:1262-1356`) : ajout d'utilisateurs pour une ou plusieurs entités, membres avec leurs entités.
- Actions `addgroup`/`removegroup`/`adduser`/`removeuser` (`doActions`, `mc:…:556-620`, `:658-710`) : jeton CSRF, droit de modification du cœur (`$caneditgroup`, `$caneditperms`), appel de `User::SetInGroup($group, $entity)` / `RemoveFromGroup($group, $entity)` en boucle sur les entités sélectionnées dans une transaction ; la 8.0.3 refait `fetch()` à chaque tour de boucle.
- Pages de permissions utilisateur et groupe (`insertExtraHeader`/`Footer`, `mc:…:1938-2063`) : onglets par entité ; pour un utilisateur, les entités où il a un groupe ; avertissement `ErrorLinkUserGroupEntity` s'il n'en a aucune. L'option `MAIN_USE_ADVANCED_PERMS` affichée est celle de l'entité de l'onglet, puis restaurée (`:2007-2010`, `:2047-2052`) ; ne pas modifier `$conf->global` sans restauration garantie (utiliser un bloc qui restaure même en cas de sortie anticipée).
- Listes d'utilisateurs (`printUserListWhere`, `mc:…:1503-1532`) : superadmin sur l'entité 1 : tous ; sinon : les utilisateurs ayant un groupe dans les entités visibles + les superadmins. Le fragment SQL renvoyé utilise `$db->prefix()` et des entiers.
- Sélecteurs d'utilisateurs du cœur dans une entité fille : seuls les utilisateurs ayant un groupe dans l'entité courante (couvert par le cœur via `getEntity('user')` et ses jointures ; à vérifier en recette).
- API : authentification par clé avec en-tête `DOLAPIENTITY` gérée par le cœur (`core:api/class/api_access.class.php:156-215`).

Critères d'acceptation :

- CA-L4-4 : en transverse, un utilisateur ajouté au groupe « Ventes » pour les entités 2 et 3 a les droits de ce groupe dans 2 et 3, et aucun dans 1.
- CA-L4-5 : depuis l'entité 2, la création d'un utilisateur est refusée et la page des permissions est en lecture seule.
- CA-L4-6 : l'écart entre la constante et `$multicompany_transverse_mode` est signalé sur la page d'options.
- CA-L4-7 : retirer le groupe pour l'entité 3 seulement laisse l'appartenance pour l'entité 2.

### 4.4 Droits du module

Identifiants à `numero × 100 + n` (convention `modulebuilder`). Correspondance à reprendre en L8.

| Nouveau droit (`rights_class` `multientity`) | Libellé | Ancien id 8.0.3 | Utilisé par |
|---|---|---|---|
| `entity->read` | Consulter les entités | 5001 `read` | admin, API `GET` |
| `entity->write` | Créer/modifier les entités | 5002 `write` | admin |
| `entity->delete` | Supprimer les entités | 5003 `delete` | admin |
| `thirdparty->read` / `write` / `delete` | Tiers partagés d'une autre entité | 5011-5013 | fiche tiers, changement d'entité |
| `contact->read` / `write` / `delete` | Contacts partagés | 5021-5023 | fiche contact |
| `product->read` / `write` / `delete` | Produits/services partagés | 5031-5033 | fiche produit |
| `propal->read` / `write` / `close` / `delete` | Propositions partagées | 5041, 5042, 5045, 5046 | fiche propale |
| `propal_advance->validate` / `send` | Valider / envoyer une proposition partagée | 5043, 5044 | fiche propale (droits avancés) |

Règles :

- Les droits d'entité s'ajoutent à l'exigence superadmin (un admin d'entité ne gère jamais les entités, même avec le droit).
- Les droits « partagés » s'appliquent quand `object->entity ≠ conf->entity` et restreignent les droits du cœur, jamais ne les étendent : `usercancreate = usercancreate && droit_partage_write` (`mc:…:713-805`). Les droits déclarés mais inutilisés dans la 8.0.3 (`thirdparty->read/delete`, `contact->read/delete`, `product->read`, ligne `:718` commentée) sont **appliqués** dans `multientity`.
- Extension aux autres objets partagés (commandes, factures, contrats…) : hors parité stricte, à décider (Q022).
- Les droits sont déclarés en anglais dans le descripteur et traduits par clés.

Critères d'acceptation :

- CA-L4-8 : depuis l'entité 2, un utilisateur avec `produit->creer` mais sans `multientity->product->write` ne peut pas modifier un produit de l'entité 1 partagé (boutons absents, action refusée).
- CA-L4-9 : sans `multientity->propal->write`, les lignes d'une propale partagée ne sont ni éditables, ni déplaçables, ni supprimables (`mc:…:763-765`).

### 4.5 Champ mot de passe (`printUserPasswordField`)

Le module n'implémente pas ce hook : le cœur gère le champ mot de passe de la fiche utilisateur.

## 5. L5 — Partages

### 5.1 Modèle et familles de partage

- Interrupteur global `MULTIENTITY_SHARINGS_ENABLED` (ancien `MULTICOMPANY_SHARINGS_ENABLED`) ; un interrupteur par famille `MULTIENTITY_<FAMILLE>_SHARING_ENABLED`, sauf les familles lues par le cœur (§ 1.4) qui gardent le nom `MULTICOMPANY_*`.
- Une famille n'est proposée que si le module Dolibarr correspondant est actif et si ses dépendances le sont (le partage de documents exige le partage des tiers, `mc:…:1594` ; prix et stock exigent le partage des produits, `mc:admin/options.php:338-340`). Désactiver une famille dépendante désactive les familles qui en dépendent (`mc:admin/options.php:243`, `:299`).
- Par entité, la fiche entité affiche pour chaque famille active une multisélection « entités dont les données sont visibles ici » (`multiselect_entities`, `mc:…:2130`) → lignes `llx_multientity_sharing`.

Matrice des familles (parité 8.0.3 + éléments `getEntity()` du cœur v25 ; nombres = occurrences littérales dans le cœur) :

| Famille | Constante | Éléments `getEntity()` rattachés | Module requis | Dépend de | Origine |
|---|---|---|---|---|---|
| `thirdparty` | `MULTIENTITY_THIRDPARTY_SHARING_ENABLED` | societe(80), contact(24), socpeople(1), thirdpartyaccount(2) | societe | — | 8.0.3 |
| `product` | `MULTICOMPANY_PRODUCT_SHARING_ENABLED` | product(102), productlot(1) | product ou service | — | 8.0.3 |
| `productprice` | `MULTIENTITY_PRODUCTPRICE_SHARING_ENABLED` | productprice(13) | product | product | 8.0.3 |
| `productsupplierprice` | `MULTIENTITY_PRODUCTSUPPLIERPRICE_SHARING_ENABLED` | productsupplierprice(13), product_fournisseur_price(1) | fournisseur | product | 8.0.3 |
| `stock` | `MULTIENTITY_STOCK_SHARING_ENABLED` | stock(44) ; exposé aussi dans `$mc->sharings['stock']` | stock | product | 8.0.3 |
| `category` | `MULTIENTITY_CATEGORY_SHARING_ENABLED` | category(25) | categorie | — | 8.0.3 |
| `agenda` | `MULTIENTITY_AGENDA_SHARING_ENABLED` | agenda(24), actioncomm(4), event(2) | agenda | thirdparty | 8.0.3 |
| `bankaccount` | `MULTIENTITY_BANKACCOUNT_SHARING_ENABLED` | bank_account(49) | banque | — | 8.0.3 |
| `expensereport` | `MULTIENTITY_EXPENSEREPORT_SHARING_ENABLED` | expensereport(38) | expensereport | — | 8.0.3 |
| `holiday` | `MULTIENTITY_HOLIDAY_SHARING_ENABLED` | holiday(15) | holiday | — | 8.0.3 |
| `project` | `MULTIENTITY_PROJECT_SHARING_ENABLED` | project(51), project_task(1) | projet | thirdparty | 8.0.3 |
| `member` | `MULTIENTITY_MEMBER_SHARING_ENABLED` | adherent(26), member(9), subscription(1) | adherent | — | 8.0.3 |
| `member_type` | `MULTIENTITY_MEMBER_TYPE_SHARING_ENABLED` | member_type(15) | adherent | member | 8.0.3 |
| `proposal` | `MULTIENTITY_PROPOSAL_SHARING_ENABLED` | propal(25) | propal | thirdparty | 8.0.3 (seul objet « actif ») |
| `order` | `MULTIENTITY_ORDER_SHARING_ENABLED` | commande(31), order(4) | commande | thirdparty | 8.0.3 déclaré inactif (`mc:…:139`) |
| `invoice` | `MULTICOMPANY_INVOICE_SHARING_ENABLED` | invoice(140), facture(10), facturerec (normalisé par le cœur), discount(4) | facture | thirdparty | déclaré inactif en 8.0.3 ; lu par le cœur v25 |
| `supplier_proposal` | `MULTIENTITY_SUPPLIER_PROPOSAL_SHARING_ENABLED` | supplier_proposal(15) | supplier_proposal | thirdparty | déclaré inactif |
| `supplier_order` | `MULTIENTITY_SUPPLIER_ORDER_SHARING_ENABLED` | supplier_order(17), commande_fournisseur(6) | fournisseur | thirdparty | déclaré inactif |
| `supplier_invoice` | `MULTIENTITY_SUPPLIER_INVOICE_SHARING_ENABLED` | supplier_invoice(19), facture_fourn(30) | fournisseur | thirdparty | déclaré inactif |
| `intervention` | `MULTIENTITY_INTERVENTION_SHARING_ENABLED` | fichinter(14)/intervention(2) | ficheinter | thirdparty | déclaré inactif |
| `contract` | `MULTIENTITY_CONTRACT_SHARING_ENABLED` | contract(21), contrat(3) | contrat | thirdparty | nouveau |
| `shipping` | `MULTIENTITY_SHIPPING_SHARING_ENABLED` | expedition(14), shipping(1), delivery(1), reception(10) | expedition / reception | thirdparty | nouveau |
| `ticket` | `MULTIENTITY_TICKET_SHARING_ENABLED` | ticket(18) | ticket | thirdparty | nouveau |
| `knowledgemanagement` | `MULTIENTITY_KNOWLEDGERECORD_SHARING_ENABLED` | knowledgerecord(4) | knowledgemanagement | — | nouveau |
| `mrp` | `MULTIENTITY_MRP_SHARING_ENABLED` | mo(12), mrp_mo(3), bom(8), workstation(3) | mrp / bom / workstation | product | nouveau |
| `donation` | `MULTIENTITY_DONATION_SHARING_ENABLED` | donation(16), don(2) | don | — | nouveau |
| `resource` | `MULTIENTITY_RESOURCE_SHARING_ENABLED` | resource(5) | resource | — | nouveau |
| `website` | `MULTIENTITY_WEBSITE_SHARING_ENABLED` | website(8) | website | — | nouveau (à déconseiller : le site public reste lié à une entité) |
| `mailing` | `MULTIENTITY_MAILING_SHARING_ENABLED` | mailing(14) | mailing | — | nouveau |
| `multicurrency` | `MULTIENTITY_MULTICURRENCY_SHARING_ENABLED` | multicurrency(6) | multicurrency | — | nouveau |
| `salary`, `tax`, `loan`, `payment_various` | une constante chacune | salary(15)/payment_salary(3)/payment_salaries(1), tax(9)/vat(2)/tva(2)/localtax(1)/chargesociales(2)/sc(1)/social_contributions(1), loan(3), payment_various(5)/variouspayment(3) | salaries, tax, loan, banque | — | nouveau ; partage déconseillé (données comptables propres à chaque société) |
| `accounting` | **non partageable** | accountancy(14), accounting(4), accounting_account(3), bookkeeping(3), accountingbookkeeping(2), accounting_fiscalyear(2), c_accounting_category(2), c_accounting_report(1) | accounting | — | la comptabilité reste par entité ; l'export multi-entités passe par `MULTICOMPANY_ALLOW_EXPORT_ACCOUNTING_DOC_FOR_ALL_ENTITIES` (§ 6.5) |
| numérotations | § 5.5 | invoicenumber(9), proposalnumber(2), ordernumber(2), projectnumber(2), ticketnumber(2), membernumber(1) | | | 8.0.3 pour `invoicenumber` seul |
| dictionnaires | § 5.6 | c_tva(22), c_paiement(15), c_payment_term(6), payment_term(1), c_ticket_*(12), c_exp_tax_*(6), c_holiday_types(3), c_socialnetworks(3), c_subtotals_*(4), c_type_container(1), c_transport_mode(1), c_shipment_mode(1), c_invoice_subtype(1), c_hrm_public_holiday(1), c_email_senderprofile(1) | | | 8.0.3 pour c_paiement, c_payment_term |

Éléments **toujours limités à l'entité courante** (pas de famille) : `const`, `cron` (sauf liste `addzero`), `bookmark(s)`, `notify_def`, `ecmfiles`, `emailcollector`, `hook`, `printer_receipt*`, `takepos`, `establishment`, `prelevement*`, `partnership`, `recruitment*`, `conferenceorboothattendee`, `survey`, `calendar`, `availabilities`, `asset`, `ai`, `airequestlog`, `ai_chat_conversation`, `myobject`, et tout élément inconnu. Règle de sécurité : un élément non listé n'est jamais partagé.

La liste des familles est une **table de correspondance déclarative** dans une classe dédiée (`class/multientitysharing.class.php`), testée unitairement, et extensible par les modules tiers via le hook `hookGetEntity` du cœur (pas par un hook propre).

### 5.2 Chargement (`setValues`)

1. Si `MULTIENTITY_SHARINGS_ENABLED` est faux : `sharings = []`, `entities = []`, référent inchangé, fin.
2. Une requête : partages de l'entité courante joints aux entités actives (`SELECT s.family, s.fk_entity_shared FROM llx_multientity_sharing s JOIN llx_multientity_entity e ON e.rowid = s.fk_entity_shared AND e.active = 1 WHERE s.fk_entity = <courante>`). La 8.0.3 fait un `fetch()` par entité partagée (`mc:…:2817-2825`).
3. Pour chaque famille dont la constante et le module requis sont actifs : `sharings[famille] = [ids triés]`, `entities[famille] = "ids,courante"`.
4. Référent : `referent = fk_entity_referent` ; `sharings['referent'] = referent` (compatibilité cœur, § 1.2).
5. Constantes du référent (§ 5.7).
6. Répertoires multiples (§ 5.8).
7. `$conf->multicompany->transverse_mode` (§ 1.5).

Bug 8.0.3 à ne pas reproduire : si aucune entité partagée n'est active, `entities[element]` vaut `"0,<courante>"` (`mc:…:2826-2827`), ce qui rend visibles les lignes `entity = 0`.

### 5.3 Algorithme de `getEntity()`

| Étape | Règle |
|---|---|
| 1 | Normaliser l'élément : retirer le préfixe de table (`mc:…:2523`), puis table d'alias (`societe`, `socpeople`, `contact` → `thirdparty` ; `adherent` → `member` ; `adherent_type` → `member_type` ; `categorie` → `category` ; `propal` → `proposal` ; `facture` → `invoice` ; `commande` → `order` ; `facture_fourn` → `supplier_invoice` ; `commande_fournisseur` → `supplier_order` ; etc., § 5.1). Le cœur normalise déjà `projet`, `contrat`, `order_supplier`, `invoice_supplier`, `facturerec`, `fichinter` (`core:core/lib/functions.lib.php:688-707`). |
| 2 | Liste `addzero` = `user`, `usergroup`, `cronjob`, `c_email_templates`, `email_template`, `default_values`, `overwrite_trans`, `extrafields`, plus `c_holiday_types` si `HOLIDAY_ALLOW_ZERO_IN_DIC` (identique à `core:core/lib/functions.lib.php:713-716`) : renvoyer `0,<courante>` ; en transverse, pour `user` et `usergroup` : `0,1`. |
| 3 | Dictionnaire partageable (§ 5.6) : selon le mode du dictionnaire. |
| 4 | Numérotation (§ 5.5) : selon le groupe de numérotation, calculé pour l'entité de `$currentobject` si fourni et `entity > 0`, sinon pour l'entité courante. |
| 5 | `$shared = 0` : entité courante seule. |
| 6 | Famille connue et chargée : `entities[famille]`. |
| 7 | Sinon : entité courante. |

Contraintes : sortie toujours composée d'entiers (aucune donnée utilisateur), aucune requête SQL, temps constant ; le paramètre `$currentobject` ne peut **élargir** la liste qu'aux entités déjà partagées avec l'entité courante (jamais à une entité arbitraire portée par un objet forgé).

Critères d'acceptation :

- CA-L5-1 : test unitaire paramétré sur les ~141 éléments littéraux du cœur v25 : chaque élément renvoie une valeur conforme à la matrice, partage désactivé puis activé.
- CA-L5-2 : partage `thirdparty` de l'entité 2 vers 1 et 3 actives : `getEntity('societe')` = `1,2,3` depuis 2 ; `getEntity('societe', 0)` = `2`.
- CA-L5-3 : l'entité 3 désactivée disparaît du résultat sans modifier `llx_multientity_sharing`.
- CA-L5-4 : un élément inconnu (`foo`) renvoie l'entité courante.
- CA-L5-5 : 10 000 appels de `getEntity()` ne déclenchent aucune requête SQL.

### 5.4 `setEntity()` à la création

- Objet déjà enregistré (`id > 0`, `entity > 0`) : son entité (comportement par défaut du cœur, `core:core/lib/functions.lib.php:759`).
- Objet en création avec une entité explicitement choisie (champ `entity` du formulaire de création de tiers ou de contact pour le superadmin, `mc:…:1039-1060`) : cette entité si elle est active **et** si l'utilisateur y a accès (`checkRight`) **et** si elle fait partie des entités partagées de la famille ; sinon l'entité courante.
- Sinon : entité courante.

- CA-L5-6 : un superadmin crée depuis l'entité 1 un tiers pour l'entité 3 (partage actif) : le tiers a `entity = 3`.
- CA-L5-7 : un POST forgé avec `entity = 3` par un utilisateur sans accès à 3 crée le tiers dans l'entité courante.

### 5.5 Numérotations partagées

- Groupes de numérotation : `invoicenumber` (8.0.3), puis `proposalnumber`, `ordernumber`, `projectnumber`, `ticketnumber`, `membernumber` (appelés par les modèles de numérotation du cœur, ex. `core:core/modules/facture/mod_facture_mars.php:207`, `core:core/modules/commande/mod_commande_saphir.php:155`).
- Configuration : par groupe, un ensemble d'entités partageant le même compteur (`llx_multientity_sharing` avec `family = '<groupe>'`, relation rendue **symétrique** à l'enregistrement : toutes les entités du groupe se voient mutuellement). `getEntity('<groupe>', 1, $objet)` renvoie les entités du groupe de l'entité de l'objet.
- Le partage de numérotation n'implique pas le partage des documents.
- Le modèle de numérotation et son masque doivent être identiques dans les entités du groupe : la page d'options le vérifie et alerte (la 8.0.3 recopie pour la propale `PROPALE_ADDON` et `PROPALE_SAPHIR_MASK` de l'entité de l'objet, `mc:…:742-750`).
- Dépendance 8.0.3 : `invoicenumber` exige le partage des tiers (`mc:admin/options.php:257`) ; cette dépendance est levée (aucune raison fonctionnelle).

- CA-L5-8 : entités 2 et 3 dans le groupe `invoicenumber`, masque identique : deux factures validées successivement dans 2 puis 3 reçoivent des numéros consécutifs.
- CA-L5-9 : masques différents dans le groupe : avertissement sur la page d'options.

### 5.6 Dictionnaires

- 8.0.3 : `c_paiement` et `c_payment_term` lus dans l'entité 1 sauf si `MULTICOMPANY_<DICT>_SHARING_DISABLED` (`mc:…:2533-2541`, `:2458-2466`) ; l'interface de réglage est désactivée par `if (1==2 && …)` (`mc:admin/options.php:505`) : code mort, alors que l'initialisation d'entité recopie ces dictionnaires dans chaque entité. Incohérence à ne pas reproduire.
- `multientity` : pour chaque dictionnaire à colonne `entity`, un mode par dictionnaire (`MULTIENTITY_DICT_<CODE>_MODE`) : `own` (entité courante, défaut, = comportement du cœur sans module), `master` (entité 1), `own+master` (`1,<courante>`).
- Liste initiale : `c_paiement`, `c_payment_term` (parité), puis `c_tva`, `c_ticket_type`, `c_ticket_category`, `c_ticket_severity`, `c_ticket_resolution`, `c_exp_tax_cat`, `c_exp_tax_range`, `c_holiday_types`, `c_socialnetworks`, `c_email_senderprofile` — à confirmer table par table (présence réelle d'une colonne `entity` en v18 et v25).
- **[v25+]** Hook `loadDictionaryCache` : en mode `own+master`, dédoublonner par `code` en privilégiant la ligne de l'entité courante (sinon un même mode de paiement apparaît deux fois). Le module ne visant que la v25+ (D035), le mode `own+master` est toujours disponible.
- Les tables de correspondance « dictionnaire → colonnes utilisatrices » de la 8.0.3 (`mc:…:166-208`) ne sont pas utilisées par son code : non reprises.

- CA-L5-10 : en mode `master` pour `c_paiement`, l'entité 2 propose les modes de paiement de l'entité 1.
- CA-L5-11 [v25+] : en mode `own+master`, un code présent dans 1 et 2 n'apparaît qu'une fois dans le sélecteur.

### 5.7 Entité référente

- Une entité peut désigner une référente (`fk_entity_referent`) : elle en hérite les réglages de codification des familles partagées. Constantes héritées (`mc:…:3016-3043`) : pour `thirdparty`, `SOCIETE_CODECLIENT_ADDON`, `COMPANY_ELEPHANT_MASK_CUSTOMER`, `COMPANY_ELEPHANT_MASK_SUPPLIER`, `SOCIETE_IDPROF1..4_UNIQUE` ; à étendre pour `product` (`PRODUCT_CODEPRODUCT_ADDON`, masques elephant, `BARCODE_*` de `core:core/modules/barcode/mod_barcode_product_standard.php:82`) — liste à valider (Q024).
- Le cœur désactive la configuration de ces modules dans les entités non référentes via `$mc->sharings['referent']` (`core:societe/admin/societe.php:463`, `core:core/modules/societe/mod_codeclient_elephant.php:89`, `core:adherents/admin/member.php:379`…).
- Les constantes héritées sont lues en une requête dans `setValues()` et écrites dans `$conf->global` **sans** persistance.
- Bug 8.0.3 : la configuration du référent est rechargée par requête pour chaque famille (`mc:…:2811`) ; `getEntity($e, 0)` teste `$this->sharings['referent']` alors que le référent est dans `$this->referent` (`:2562`).
- Une entité ne peut pas être sa propre référente ; pas de chaîne (la référente d'une référente n'est pas suivie).

- CA-L5-12 : entité 2 de référente 1 : la page Configuration > Tiers de l'entité 2 affiche le module de codification en lecture seule, et un tiers créé dans 2 reçoit un code selon le masque de l'entité 1.

### 5.8 Répertoires de documents multiples

- Pour chaque famille partagée, compléter `$conf-><module>->multidir_output[<id>]` et `multidir_temp[<id>]` avec `DOL_DATA_ROOT/<id>/<chemin>` pour chaque entité partagée (entité 1 : `DOL_DATA_ROOT/<chemin>`), sans écraser l'entrée de l'entité courante (`mc:…:2599-2636`).
- Correspondance module → chemin : `societe` → `societe`, `product` → `produit`, `category` → `categorie`, `propal` → `propale`, `adherent` → `adherent`, `ficheinter` → `ficheinter`, `facture` → `facture`, `commande` → `commande`, etc. ; liste dérivée de `core:core/class/conf.class.php:738-860`.
- Bug 8.0.3 : `+=` d'un tableau cumulé dans la boucle (`:2629-2630`). Le cœur v25 retombe aussi sur l'entité de l'objet pour l'accès aux documents (`core:core/lib/files.lib.php:4114`).

- CA-L5-13 : depuis l'entité 2, le PDF d'une propale partagée de l'entité 1 s'ouvre.

### 5.9 PMP et codes comptables par entité

- `MULTICOMPANY_PMP_PER_ENTITY_ENABLED` (option affichée seulement si le partage produit est actif) : le cœur lit et écrit le PMP dans `llx_product_perentity.pmp` (`core:product/class/product.class.php:3299-3310`, `core:product/stock/class/entrepot.class.php:725`, `core:product/inventory/inventory.php:280`).
- Le module garantit l'existence de `llx_product_perentity` et `llx_societe_perentity` (§ 2.1, étape 2).
- Activation sur une base existante : action « Initialiser le PMP par entité » qui remplit `llx_product_perentity.pmp` à partir de `llx_product.pmp` pour chaque couple (produit partagé, entité), sans écraser une valeur existante.
- Correctifs cœur connus (compte-rendu § 3, branche `fix_23_pmp_per_entity`) : relèvent du lot L7.

- CA-L5-14 : avec PMP par entité, une entrée de stock dans l'entité 2 modifie le PMP de l'entité 2 seulement.

### 5.10 Changement d'entité d'un tiers ou d'un contact

- Bandeau de la fiche tiers ou contact : badge cliquable ouvrant une boîte de choix d'entité (`moreHtmlRef` + `getModifyEntityDialog`, `mc:…:1386-1440`, `:2838-2900`).
- Autorisé si : partage des tiers actif ; superadmin ou droit `multientity->thirdparty->write` (`contact->write` pour un contact) ; tiers **non utilisé** (`isObjectUsed() === 0`) ; contact non rattaché à un tiers ; entité cible active et accessible à l'utilisateur.
- Exécution : POST avec jeton vers `ajax/modifyentity.php`, `update()` de l'objet avec `entity` changée (gestion des codes client/fournisseur comme `mc:core/ajax/functions.php:146-152`), trigger `COMPANY_MODIFY` / `CONTACT_MODIFY` déclenché, déplacement du répertoire de documents vers l'entité cible.
- Erreur `ErrorCustomerCodeAlreadyUsed` remontée telle quelle.
- Action de masse « Changer d'entité » : présente mais désactivée dans la 8.0.3 (`mc:…:1563`) ; reprise comme action de masse réelle avec les mêmes contrôles par ligne (Q025 pour confirmer le besoin).

- CA-L5-15 : un tiers sans aucun document passe de l'entité 1 à 3 ; un tiers ayant une facture ne peut pas changer d'entité.
- CA-L5-16 : le répertoire de documents du tiers est déplacé.

### 5.11 Trigger `COMPANY_CREATE`

La 8.0.3 déclare un trigger (`mc:core/triggers/interface_25_modMulticompany_MulticompanyWorkflow.class.php:101-118`) qui lit `new_entity` et renvoie une variable non définie : code mort, non repris. Le module garde une classe de triggers vide pour l'invalidation de cache (`COMPANY_MODIFY` sur `admincompany`, § 9.2) si nécessaire.

## 6. L6 — Affichage

### 6.1 Colonne et filtre « Entité » dans les listes

- Listes : tiers (`thirdpartylist` et variantes client/prospect/fournisseur), contacts (et variantes), produits/services (`productservicelist`), propositions (`propallist`) en parité ; puis une liste par famille partagée (commandes, factures, contrats, projets, tickets…).
- Condition d'affichage : partage global et famille actifs, et au moins une entité partagée avec l'entité courante.
- Hooks : `printFieldListSelect` (`, t.entity`), `printFieldListWhere` (`AND t.entity = <int>` si filtre), `printFieldListOption` (combo limité aux entités de `entities[famille]`), `printFieldListTitle` (titre triable), `printFieldListValue` (libellé via cache, sans requête par ligne). Réf. `mc:…:1575-1936`.
- Alias de table : obtenu du contexte (`s.` pour les tiers, `p.` pour contacts, produits, propales, `mc:…:1600-1625`) ; table d'alias par contexte maintenue dans le module et vérifiée en recette sur v18 et v25.
- Colonne sélectionnable via `$arrayfields` quand le hook le permet (la 8.0.3 l'impose, contrôles commentés `//if (! empty($arrayfields[…]))`).
- Bugs 8.0.3 : `printFieldListValue` appelle `getInfo()` (donc `fetch()`) par ligne ; les filtres lisent `GETPOST('search_entity','int')` sans tenir compte des filtres mémorisés.

- CA-L6-1 : dans la liste des tiers de l'entité 2 (partage 1, 2, 3), la colonne « Entité » s'affiche, se trie et filtre sur 3.
- CA-L6-2 : une liste de 500 tiers n'ajoute aucune requête par ligne.

### 6.2 Bandeau des objets (`moreHtmlRef`)

- Badge globe + libellé de l'entité propriétaire sur les fiches d'objets partagés (tiers, contact, produit, propale, et toute famille active), seulement si l'objet est visible depuis plusieurs entités (`mc:…:1362-1478`).
- Fiches utilisateur et groupe : badge pour le superadmin en mode non transverse (§ 4.2).
- Badge cliquable pour le changement d'entité (§ 5.10).
- Le HTML produit est échappé (`dol_escape_htmltag` sur le libellé ; la 8.0.3 concatène sans échappement).

- CA-L6-3 : une propale de l'entité 1 vue depuis 2 affiche le badge « Entité maître ».

### 6.3 Objets liés inter-entités

- `showLinkedObjectBlock` (`mc:…:835-883`) : retirer des objets liés ceux d'une entité non partagée avec l'entité courante pour leur famille. Correspondance `objecttype` → famille par la table du § 5.1 (la 8.0.3 n'en traite que trois, `:862-864`).
- `showLinkToObjectBlock` (`mc:…:888-925`) : requêtes de liaison filtrées par `getEntity()` de chaque type. À vérifier d'abord si le cœur v25 le fait déjà nativement ; la 8.0.3 utilise des colonnes obsolètes (`facnumber`, `total`) et une variable `$listofidcompanytoscan` issue de `extract()` : **ne pas reproduire tel quel**.
- Lien d'un objet partagé : autorisé si droit `write` de partage de la famille (`mc:…:910-913`).

- CA-L6-4 : une commande de l'entité 2 liée à une propale de l'entité 3 non partagée n'affiche pas la propale.

### 6.4 Exports

- `MULTICOMPANY_ENTITY_IN_EXPORT_IF_SHARED` : case à cocher dans les options ; le cœur ajoute le champ entité aux exports (`core:core/modules/modSociete.class.php:295`, `modFacture.class.php:648`, `modCommande.class.php:220`, `modPropale.class.php:279`, `modProjet.class.php:273`, `modAgenda.class.php:455`). Le module fournit seulement l'option et la traduction du libellé d'entité si nécessaire.

- CA-L6-5 : option active, l'export des tiers contient une colonne entité.

### 6.5 Export des pièces comptables multi-entités

- `MULTICOMPANY_ALLOW_EXPORT_ACCOUNTING_DOC_FOR_ALL_ENTITIES` : option ; le cœur (`core:compta/accounting-files.php:133-140`, `:704-708`) utilise `getEntitiesList()`, `getInfo()`, `select_entities(…, $all = true)`. Le module garantit que `getEntitiesList()` sans paramètre renvoie les entités accessibles à l'utilisateur, jamais toutes pour un non-superadmin (le cœur concatène les clés en clause `entity IN`).

- CA-L6-6 : un utilisateur ayant accès aux entités 1 et 2 exporte « toutes les entités » et n'obtient pas les pièces de l'entité 3.

### 6.6 Autres affichages du cœur à vérifier en recette

Libellés d'entité via `$mc->getInfo()` dans : trésorerie et paiements avec factures partagées (`core:compta/bank/treso.php:358`, `core:compta/paiement/card.php:583`), extrafields (`core:core/tpl/admin_extrafields_view.tpl.php:220`), tâches planifiées (`core:cron/card.php:664`), utilisateurs et groupes (`core:user/home.php:204`, `core:user/hierarchy.php:174`, `core:user/group/list.php:485`, `core:user/group/perms.php:317`), info de session (`core:main.inc.php:2723`). Aucun développement module au-delà de `getInfo()` ; à couvrir par le protocole de recette.

## 7. L8 — Migration depuis multicompany

### 7.1 Principes

- Outil : page d'admin du module (superadmin) **et** script CLI `scripts/migrate_from_multicompany.php` (recommandé en production), mode « vérification » puis « exécution », journalisé, idempotent, rejouable.
- Prérequis vérifiés : cœur patché (`isMultiEntity()` présent), sauvegarde confirmée par l'opérateur, `multicompany` encore installé ou au moins ses tables présentes, aucune session utilisateur active (avertissement).
- **Les ids d'entités sont conservés à l'identique** : toutes les colonnes `entity` du cœur et `DOL_DATA_ROOT/<id>` en dépendent. Insertion avec `rowid` explicite, puis recalage de l'AUTO_INCREMENT (MySQL) ou de la séquence (PostgreSQL).
- La version moderne de multicompany (framagit, non publique) peut avoir des colonnes, options et constantes inconnues : l'outil copie les clés JSON non reconnues dans `llx_multientity_entity.options`, liste les constantes `MULTICOMPANY_*` non reconnues, et n'échoue pas dessus.

### 7.2 Correspondance des données

| Source multicompany | Cible multientity | Règle |
|---|---|---|
| `llx_entity` (rowid, label, description, visible, active, rang, datec, fk_user_creat) | `llx_multientity_entity` | `rang` → `position` ; mêmes `rowid`. |
| `llx_entity.options` JSON `referent` (et ancien `sharings.referent`) | `fk_entity_referent` | Rétrocompatibilités de lecture de `mc:class/dao_multicompany.class.php:152-185` à reprendre (clés `societe` → `thirdparty`, `bank_account` → `bankaccount`, `referent` sous `sharings`). |
| `llx_entity.options.sharings[<élément>] = [ids]` | `llx_multientity_sharing` (une ligne par id) | Ids inexistants ignorés et signalés ; doublons et auto-référence retirés. |
| autres clés de `options` | `llx_multientity_entity.options` | Copie brute. |
| `llx_entity_extrafields` + définitions `llx_extrafields` (`elementtype = 'entity'`) | `llx_multientity_entity_extrafields`, `elementtype = 'multientity_entity'` | Recréer les colonnes dans la nouvelle table, copier les valeurs. |
| `llx_entity_thirdparty` | `llx_multientity_thirdparty` | Copie. |
| Constantes `MULTICOMPANY_*` lues par le cœur (§ 1.4) | inchangées | Aucune action. |
| Autres constantes `MULTICOMPANY_*` (options du module) | `MULTIENTITY_*` | Table de renommage explicite ; anciennes supprimées après succès. `MULTICOMPANY_SHMOP_*`, `_MEMCACHED_*`, `_SESSION_ENABLED`, `_COLORDER`, `_COLHIDDEN`, `_MAIN_VERSION` : supprimées sans équivalent. |
| Droits `rights_def` module `multicompany` + `llx_user_rights` / `llx_usergroup_rights` | droits `multientity` | Table 5001 → `entity->read`… (§ 4.4) appliquée pour chaque entité, ligne par ligne, avant désactivation de l'ancien module. |
| `$dolibarr_main_authentication` contenant `mc` | `multientity` | Ne peut pas être modifié par le module (conf.php en lecture seule) : instruction affichée. |
| Module `MAIN_MODULE_MULTICOMPANY*` | désactivé | Désactivation de `multicompany` puis activation de `multientity` dans la même opération, entité 0. |
| `llx_product_perentity`, `llx_societe_perentity`, `llx_usergroup_user.entity`, colonnes `entity` du cœur | inchangés | Aucune donnée métier n'est déplacée. |

### 7.3 Option « table `llx_entity` »

Selon l'arbitrage Q016 : soit `llx_entity` est conservée en lecture seule jusqu'à suppression manuelle (option A du patch P6), soit elle est remplacée par une vue sur `llx_multientity_entity` (option B). Dans les deux cas, l'outil ne supprime jamais `llx_entity` automatiquement.

### 7.4 Retour arrière

- Tant que `llx_entity` existe, réactiver `multicompany` et désactiver `multientity` restaure l'état initial, hors modifications faites après migration. Les partages modifiés après migration ne sont pas reportés.
- L'outil produit un rapport (fichier dans `DOL_DATA_ROOT/multientity/migration_<date>.log`) listant toutes les opérations.

Critères d'acceptation :

- CA-L8-1 : sur une copie d'une instance multicompany réelle (3 entités, partages tiers/produits, transverse), après migration : mêmes listes visibles dans chaque entité (comparaison du nombre de tiers, produits, propales par entité avant/après).
- CA-L8-2 : la connexion et la bascule fonctionnent pour un utilisateur transverse.
- CA-L8-3 : un utilisateur qui avait le droit 5012 a `multientity->thirdparty->write` dans les mêmes entités.
- CA-L8-4 : relancer la migration ne crée ni doublon ni erreur.
- CA-L8-5 : une clé d'option inconnue du JSON source se retrouve dans `llx_multientity_entity.options`.
- CA-L8-6 : protocole testé sur v25 (la 18 a aussi été testée avant D035).

## 8. L9 — API REST, cache et CSS

### 8.1 API REST

- Classe `class/api_multientity.class.php` (gabarit `modulebuilder/template/class/api_mymodule.class.php`), ressource `/multientity/entities`.
- Lecture (parité, `mc:class/api_multicompany.class.php:56-155`) : `GET /entities` (filtres `sqlfilters` via le mécanisme sécurisé du cœur, tri, pagination), `GET /entities/{id}` ; droit `multientity->entity->read`. Un utilisateur non superadmin ne voit que les entités auxquelles il a accès (la 8.0.3 renvoie toutes les entités actives à tout détenteur du droit).
- Écriture : `post`, `put`, `delete` commentés dans la 8.0.3 (`:160-255`) ; proposés en option superadmin uniquement (Q026). Pas de suppression par API sans le mode vérification préalable.
- Données renvoyées : `id`, `label`, `description`, `visible`, `active`, `position`, `fk_entity_referent`, coordonnées lues dans `llx_const` de l'entité (nom, adresse, CP, ville, pays, devise, langue), extrafields ; jamais `options` brutes.
- Bugs 8.0.3 : `if (!$result)` alors que `fetch()` renvoie -2 si introuvable (`:68`), donc 404 jamais levé ; `global $user` écrasé par l'utilisateur API (`:63`, `:128`).

- CA-L9-1 : `GET /entities/999` renvoie 404.
- CA-L9-2 : un utilisateur transverse membre des entités 1 et 2 ne reçoit pas l'entité 3.
- CA-L9-3 : un `sqlfilters` malformé renvoie 400 sans erreur SQL.

### 8.2 Cache

- 8.0.3 : cache maison en shmop, memcached ou session, clé = nom de session + heure (`mc:lib/multicompany.lib.php:164-380`), page d'admin dédiée (`mc:admin/caches.php`), constantes `MULTICOMPANY_SHMOP_*`, `_MEMCACHED_*`, `_SESSION_ENABLED`. **Obsolète, à ne pas reproduire** : segments shmop jamais libérés, données d'entité désérialisées par `unserialize()` (risque d'injection d'objet), invalidation partielle (`clearCache` sur quelques clés), validité d'une heure arbitraire.
- `multientity` :
  - cache de requête : toutes les entités (une requête, colonnes utiles + constantes `MAIN_INFO_SOCIETE_*`, `MAIN_MONNAIE`, `MAIN_LANG_DEFAULT` par une seconde requête groupée) chargées au premier besoin, stockées en propriété statique ; `getInfo()`, `select_entities()`, `getEntitiesList()`, `printFieldListValue` en lisent ;
  - cache inter-requêtes optionnel via `dol_setcache()` / `dol_getcache()` du cœur (`core:core/lib/memory.lib.php:71`, `:184`) si memcached est configuré au niveau Dolibarr, avec une clé incluant `MULTIENTITY_CACHE_VERSION` (entier incrémenté à chaque écriture d'entité, de partage ou de constante d'entité) ; signatures différentes entre v18 (`dol_setcache($memoryid, $data, $expire)`) et v25 (paramètres supplémentaires) : n'utiliser que les trois premiers paramètres ;
  - invalidation : création/modification/suppression d'entité, changement de partage, mise à jour de Configuration > Société ou Affichage (`doActions` sur `admincompany`/`adminihm`, `mc:…:541-545`).
- Sérialisation : `json_encode` uniquement, jamais `serialize`.

- CA-L9-4 : la page d'accueil d'une instance à 20 entités, partages actifs, exécute au plus 3 requêtes du module.
- CA-L9-5 : la modification du libellé d'une entité est visible immédiatement dans le menu de bascule d'une autre session (cache inter-requêtes actif).

### 8.3 CSS et ressources

- `css/multientity.css.php` déclaré dans `module_parts['css']` : styles du badge d'entité, des drapeaux, de la boîte de bascule et de la page de login, en variables du thème (couleurs du thème courant, compatible thème sombre et `md`), sans `!important` sauf nécessité. Réf. `mc:css/multicompany.css.php` (286 lignes).
- Bibliothèques embarquées de la 8.0.3 (`inc/datatables`, `inc/multiselect`, polices glyphicons, ~22 000 lignes) : **non reprises** ; utiliser `Form::multiselectarray()` et les composants du cœur (select2 inclus dans Dolibarr).
- `lib/PHP_Markdown` : non repris (le cœur affiche le README des modules).
- JS (`mc:core/js/lib_head.js`) : remplacé par du JS minimal inline ou `js/multientity.js.php`, sans dépendance jQuery UI nouvelle (jQuery UI dialog est fourni par le cœur).

- CA-L9-6 : le badge et la boîte de bascule s'affichent correctement avec les thèmes `eldy` et `md`, en mode clair et sombre.

## 9. Exigences transverses

### 9.1 Qualité de code (D031)

- Structure du gabarit `modulebuilder` : `admin/`, `ajax/`, `class/`, `core/modules/`, `core/login/`, `core/triggers/`, `css/`, `langs/en_US/`, `lib/`, `scripts/`, `sql/`, `test/phpunit/`.
- Pages : sections Actions puis Views ; `GETPOST*` avec filtres stricts ; `$db->prefix()` ; entiers castés `(int)`, chaînes `escape()` ; aucune requête dans une boucle ; jeton CSRF (`newToken()` / `currentToken()`) sur toute action, y compris ajax ; sorties via `dolPrint*` / `dol_escape_htmltag` ; `dol_syslog` pour la trace.
- Aucun `extract()`, aucune variable variable, aucun `global` de variables de page (`$caneditperms`, `$usercancreate`…) **en écriture** sans documentation : les hooks qui doivent restreindre une permission de page le font par les variables globales prévues par le cœur, en listant chaque variable modifiée dans la PHPDoc.
- PHPDoc complète, phpstan avec `-a dev/build/phpstan/bootstrap_action.php`, PSR-12 avec tabulations.
- Tests : un fichier PHPUnit par classe (`MultientityEntityTest`, `MultientitySharingTest`, `ActionsMultientityTest` pour `getEntity`/`setEntity`/`checkRight`/`switchEntity`, `MigrationTest`) ; jeu de données à 3 entités créé et détruit par le test.

### 9.2 Différences v18+ / v25+ (historique)

Sans objet depuis D035 (2026-11-29) : seule la colonne v25+ s'applique ; la règle « PHP 8.1+ et `strict_types` » est remplacée par le minimum du cœur, PHP 7.2.

| Sujet | v18+ | v25+ |
|---|---|---|
| PHP | 7.0+ ; pas de `?type`, `void`, propriétés typées | 8.1+, `declare(strict_types=1)`, propriétés et retours typés, `readonly` possible pour les tables de correspondance |
| `need_dolibarr_version` | 18.0 | 25.0 |
| Hook `loadDictionaryCache` | absent du cœur : mode dictionnaire `own+master` indisponible (sauf report dans le patch L1) | disponible |
| Pages de jetons API (`user/api_token/*`) | absentes | présentes, jointure `llx_entity` à traiter (P6) |
| `dol_setcache` | 3 paramètres | 5 paramètres (n'utiliser que les 3 premiers) |
| `getEntitiesList` | appelé avec `$user->login` en 1er paramètre (`core18:core/multicompany_page.php:109`) | appelé avec `true` |
| Comptage du patch L1 | 275 tests dans 126 fichiers + 4 `$conf->multicompany->enabled` | 325 tests dans 158 fichiers |
| Strict types et cœur | — | le cœur v25 n'est pas en `strict_types` : convertir explicitement les valeurs reçues du cœur (`$conf->entity` peut être une chaîne, `checkRight` reçoit `(string) $entity`) avant de les passer à des signatures typées, pour éviter des `TypeError` |

## 10. Questions ouvertes et risques

Questions à trancher en revue, numérotées à la suite de celles du compte-rendu (Q011 à Q015).

### 10.1 Questions

| # | Question | Proposition |
|---|---|---|
| Q013 (existante) | Le patch neutralise-t-il aussi chargement de l'objet et constantes ? | Chargement : oui (P3). Constantes : garder `MULTICOMPANY_*` pour les 8 constantes lues par le cœur (§ 1.4). |
| Q016 | Table `llx_entity` : le cœur la joint en dur à 5 endroits. Retirer ces jointures dans le patch L1 (option A), ou créer une vue `llx_entity` sur `llx_multientity_entity` (option B, aucune modification cœur mais vue non gérée par l'installeur Dolibarr ni par les sauvegardes `mysqldump` partielles), ou garder `llx_entity` comme table du module (contraire à la décision « tables `llx_multientity_*` ») ? | Option A. |
| Q017 | Sémantique exacte des paramètres de `getEntitiesList()` dans le multicompany moderne (v18 : `$user->login, false, true` ; v25 : `true, false, true`). | Retenir `($login, $exclude, $onlyactive)` comme au § 1.2 ; à vérifier sur une instance cliente équipée du multicompany récent. |
| Q018 | Numéro de module : demander un identifiant réservé à l'équipe Dolibarr, ou prendre un numéro de la plage iProspective ? | Identifiant officiel si le module est destiné à être publié. |
| Q019 | `llx_entity_thirdparty` (entité représentée par un tiers) : la version moderne s'en sert-elle (facturation interentités) ? | Créer la table, reporter l'usage hors parité. |
| Q020 | `core:public/stripe/ipn.php:173` bascule d'entité sans utilisateur : quelles garanties exiger dans `switchEntity()` en contexte public ? | Autoriser seulement sans session ouverte, entité active, et journaliser. |
| Q021 | Le cœur relit-il bien l'entité déterminée par une fonction de login externe (`$entitytotest` global) en v18 et v25 ? | Test à faire au début de L3 ; sinon point d'accroche à ajouter au patch L1. |
| Q022 | Droits « partagés » (lecture/écriture/suppression d'un objet d'une autre entité) : rester à la parité (tiers, contacts, produits, propales) ou généraliser à toutes les familles ? | Généraliser par un droit `write` et `delete` par famille, en L4 bis. |
| Q023 | Porter le hook `loadDictionaryCache` en 18.0 dans le patch L1 (ajout de hook = nouvelle fonction, refusée en principe sur branche stable) ? | Non : mode `own+master` réservé à v25+. Sans objet depuis D035. |
| Q024 | Liste des constantes héritées de l'entité référente pour les produits, codes-barres, adhérents. | Liste à établir avec un client qui utilise le référent. |
| Q025 | Action de masse « changer d'entité » : besoin réel ? | Reprendre seulement si un client l'utilise. |
| Q026 | API en écriture (création/modification d'entité) : à inclure ? | Hors parité ; à inclure seulement en superadmin si besoin client. |
| Q027 | Accès à une instance équipée du multicompany **récent** (v18 à v25) pour relever schéma, options JSON et constantes, condition d'une migration L8 sûre. | Demander à un client équipé une copie anonymisée de base. |

### 10.2 Risques

| # | Risque | Effet | Parade |
|---|---|---|---|
| R1 | Patch L1 refusé ou retardé en amont (158 fichiers, auteur de multicompany mainteneur du cœur). | `multientity` inutilisable sur un cœur non patché (pas d'instanciation de `$mc`). | Présenter la démarche avant les PR (question du compte-rendu) ; maintenir le patch dans le fork iProspective en attendant ; refus d'activation explicite si `isMultiEntity()` est absent. |
| R2 | Spec fonctionnelle de 2018 : comportements du multicompany moderne inconnus (options, écrans). | Parité incomplète découverte en recette client. | Q027 ; recette comparative sur une instance cliente. |
| R3 | `getEntity()` mal configuré = fuite de données entre sociétés (sécurité et RGPD). | Données d'une société visibles par une autre. | Règle « élément inconnu = non partagé », tests paramétrés CA-L5-1, revue de sécurité dédiée avant mise en production. |
| R4 | Filtres `entity` manquants ou faux dans le cœur. | Le module ne peut pas compenser une requête cœur non filtrée. | Lot L7 ; campagne de tests multi-entités ; registre des défauts connus. |
| R5 | Migration L8 sur base de production. | Perte de partages ou de droits ; ids d'entités désalignés. | Ids conservés, mode vérification, script CLI, sauvegarde obligatoire, rejeu sur copie avant production. |
| R6 | Divergence v18+ / v25+ (deux branches). *Levé par D035 : une seule ligne.* | Remontées conflictuelles. | Règle C005 : développer en v18+, remonter, typage v25+ en commits de qualité séparés. |
| R7 | Typage strict v25+ face à un cœur non strict. | `TypeError` en production. | Conversion explicite aux frontières (§ 9.2) ; tests sur v25 avec données réelles. |
| R8 | Coexistence accidentelle `multicompany` + `multientity`. | Double `$mc`, comportements imprévisibles. | `conflictwith`, choix déterministe dans P3, contrôle à l'activation. |
| R9 | Performances : `getEntity()` appelé des centaines de fois par page, `getInfo()` par ligne de liste. | Lenteurs (raison du projet). | Précalcul dans `setValues()`, cache de requête, CA-L5-5, CA-L6-2, CA-L9-4. |
| R10 | Purge d'entité incomplète ou trop large. | Données orphelines ou suppression d'autres entités. | Mode vérification, liste blanche de tables, exécution en CLI par lots, journal. |
