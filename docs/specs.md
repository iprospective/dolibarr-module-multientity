# Module `multientity` — compte-rendu des spécifications

Document de travail pour la revue d'équipe, avant tout développement (version du 2026-11-29). Le cahier des charges détaillé, lot par lot, est ici : [cdc.html](cdc.html).

## 1. Objectif

Écrire un module Dolibarr **neuf**, `multientity`, qui gère plusieurs sociétés (entités) sur une seule installation, au niveau fonctionnel du module multicompany de Régis Houssin.

Raisons du choix : se libérer de la licence et du coût du module actuel, corriger ses bugs et ses problèmes de compatibilité, maîtriser le code, gagner en performance.

## 2. Décisions déjà prises

| # | Décision |
|---|---|
| D021 | Module neuf nommé `multientity`, pas une copie du module existant. Les specs fonctionnelles viennent de `github.com/Adrien75-lab/multicompany` ; le fork Dolibarr de Régis Houssin sert seulement à comprendre ce que le cœur doit fournir. |
| D022 | Correctifs du cœur Dolibarr au strict minimum : la bonne gestion des champs `entity` sur toutes les tables. |
| D023 | Parité fonctionnelle complète avec multicompany (pas de version réduite). |
| D027 | Développement sur develop (v25), compatibilité exigée à partir de Dolibarr **v18**. |
| D025 / D026 | Le cœur ne doit plus tester le nom `multicompany`. Une fonction neutre `isMultiEntity()` renvoie vrai si l'un des modules multi-entité est activé (`multicompany` ou `multientity`). Ce patch est porté sur chaque branche, de la 18.0 à develop. |
| D031 | Le code suit les directives agents de Dolibarr v25 (`.agents/AGENTS.md` v2.0, skill `skill-doli-devmodule`, gabarit `modulebuilder`). |
| D032 *(proposée, à valider en revue)* | Deux versions du module. **v18+** : compatible PHP 7.0+, c'est la base fonctionnelle. **v25+** : dérivée de la v18+ et optimisée PHP (8.1+, `declare(strict_types=1)`, propriétés et retours typés). |

## 3. Point de départ : ce que l'on sait

**La spec publique est ancienne.** Le dépôt d'Adrien contient multicompany **8.0.3**, écrit pour Dolibarr 8 (2018) : environ 10 000 lignes, licence GPLv3. La version actuelle du module (dépôt framagit de Régis Houssin) n'est plus publique.

**Le cœur actuel en attend beaucoup plus.** Dolibarr v25 contient :

- 325 tests `isModEnabled('multicompany')` dans 157 fichiers ;
- un chargement en dur de l'objet du module (`conf.class.php` inclut `/multicompany/class/actions_multicompany.class.php` et instancie `ActionsMulticompany`) ;
- environ 150 types d'objets dont la visibilité par entité passe par `getEntity()`, contre une vingtaine gérés par la 8.0.3 ;
- 8 réglages `MULTICOMPANY_*` lus directement : mode transverse, partage des produits et des factures, PMP par entité, export comptable multi-entités, etc.

La parité complète se définit donc ainsi : **les fonctions de la 8.0.3, plus tout ce que le cœur v18 à v25 sait confier à un module multi-entité.** Cette définition reste à valider (Q012).

**Le travail sur le cœur porte sur les requêtes.** Les correctifs récents de Régis Houssin (une trentaine en 2025-2026) ajoutent surtout des filtres `entity` manquants ou corrigent des filtres faux. Il ne manque presque pas de colonnes : les tables sans champ `entity` sont des tables filles (lignes de documents, liens, paiements) qui héritent de leur parent.

## 4. Fonctions attendues

### 4.1 Gestion des entités

- Créer, modifier, activer, masquer et ordonner les entités : nom, adresse, pays, devise, langue par défaut, champs complémentaires.
- Initialiser une nouvelle entité : réglages de base et dictionnaires (modes et conditions de paiement…).
- Supprimer une entité avec toutes ses données.
- Désigner une entité « référente », dont les autres héritent les partages.
- Rattacher un tiers à une entité, et changer l'entité d'un tiers.

### 4.2 Connexion et changement d'entité

- Choisir l'entité sur la page de connexion. Ce choix peut être masqué, ou forcé sur une entité.
- Contrôler qu'un utilisateur a bien accès à l'entité demandée.
- Changer d'entité en cours de session depuis le menu en haut à droite.
- Mettre en cache les données d'entité, en session ou côté serveur.

### 4.3 Utilisateurs et droits

- Un super-administrateur commun à toutes les entités.
- Le **mode transverse** : un compte utilisateur unique, dont les droits viennent de groupes définis par entité.
- Les droits du module : consulter, modifier et supprimer les entités, et des droits de partage par type d'objet.

### 4.4 Partages entre entités

C'est le cœur fonctionnel. Pour chaque type d'objet, on choisit avec quelles entités il est partagé :

- tiers et contacts, produits, prix de vente et prix fournisseurs, stock ;
- catégories, agenda, comptes bancaires, notes de frais, congés, projets, adhérents et types d'adhérents ;
- propositions, commandes, factures, et leurs équivalents fournisseurs, interventions ;
- numérotation partagée des factures, dictionnaires ;
- plus les types d'objets récents du cœur : tickets, base de connaissances, site web, fabrication, comptabilité, multidevise, etc.

Le PMP (prix moyen pondéré) peut aussi être calculé par entité.

### 4.5 Affichage

- Une colonne « entité » dans les listes d'objets partagés.
- L'entité d'origine affichée dans l'en-tête d'un objet partagé.
- Des liens entre objets d'entités différentes.
- L'entité ajoutée aux exports.

### 4.6 Divers

- API REST de consultation des entités.
- Dossiers de documents séparés par entité.
- Reprise d'une installation qui utilise déjà multicompany.

## 5. Architecture

**Côté cœur (PR sur Dolibarr) :**

- `isMultiEntity()` remplace les tests sur le nom `multicompany`.
- Un chargement neutre de l'objet multi-entité, et des réglages neutres. Le périmètre de ce point est à valider (Q013).
- Les correctifs de filtres `entity`, une PR par correctif, comme Dolibarr l'exige sur les branches stables.

**Côté module :**

- Nouveau dépôt `multientity`, créé à partir du gabarit `modulebuilder` de Dolibarr v25.
- Ses propres tables `llx_multientity_*`.
- Branchement sur le cœur par les hooks existants (`hookGetEntity`, page de connexion, menus, listes, fiches).

**Deux versions du module (D032, proposée) :**

| Branche | Dolibarr | PHP | Rôle |
|---|---|---|---|
| v18+ | 18 à 24 (et au-delà) | 7.0+ | Base fonctionnelle : toute fonction et tout correctif y sont développés en premier. |
| v25+ | 25+ | 8.1+ | Dérivée de la v18+, avec typage strict et syntaxe PHP moderne. |

Règle de travail conseillée (C005) : on développe sur la v18+, puis on remonte vers la v25+. Sur la v25+, l'optimisation PHP passe par des commits de qualité séparés, sans restructurer le code ; sinon chaque remontée tourne au conflit. À noter : Dolibarr v25 n'exige que PHP 7.2, donc la v25+ du module demandera plus que Dolibarr lui-même, et il faudra l'annoncer.

## 6. Découpage proposé

| Lot | Contenu |
|---|---|
| L1 | API neutre dans le cœur (`isMultiEntity()`, chargement de l'objet), de la 18.0 à develop |
| L2 | Socle du module : descripteur, tables, gestion des entités, administration |
| L3 | Connexion et changement d'entité |
| L4 | Utilisateurs, droits, mode transverse |
| L5 | Partages : matrice complète, entité référente, numérotations, dictionnaires, PMP par entité |
| L6 | Affichage : listes, en-têtes, liens entre entités, exports |
| L7 | Correctifs des filtres `entity` dans le cœur |
| L8 | Migration depuis multicompany |
| L9 | API REST, cache, thème |

Chaque lot est livré avec ses tests automatiques (PHPUnit) et un protocole de recette multi-entité, sur v18 et sur v25. Le chiffrage sera fait une fois ce découpage validé.

## 7. Questions à trancher en revue

| # | Question |
|---|---|
| Q011 | Version PHP du module : réponse proposée par D032 (deux versions, v18+ en PHP 7.0+ et v25+ en PHP 8.1+), à confirmer. |
| Q012 | Valider la définition de la parité complète (§ 3). |
| Q013 | Le patch du cœur doit-il aussi neutraliser le chargement en dur de l'objet du module et les réglages `MULTICOMPANY_*` ? (Sans cela, `multientity` ne peut pas se brancher.) |
| — | Upstream : faut-il présenter la démarche à l'équipe Dolibarr avant d'ouvrir les PR `isMultiEntity()` ? Le patch touche 157 fichiers, et l'auteur de multicompany est un mainteneur du cœur. |

## 8. Résultats de l'analyse détaillée

Le cahier des charges lot par lot est publié à part : [cdc.html](cdc.html) (schémas des tables, matrice de partage des ~141 éléments, une soixantaine de critères d'acceptation). Principaux constats :

1. **Le cœur lit la table `llx_entity` en dur**, sans passer par le module, à 5 endroits (sélecteurs d'utilisateurs et de groupes, jetons d'API, script de réparation). Si `multientity` n'a que ses propres tables, ces écrans tombent en erreur SQL. À trancher (Q016).
2. **La 8.0.3 sert de spec, pas de code de référence.** Le snapshot ne s'exécute pas tel quel, et plusieurs de ses comportements ne respectent pas les règles de sécurité actuelles de Dolibarr. Le module les réécrit.
3. **Le contrat du cœur v25 dépasse la 8.0.3** : `getEntity()` reçoit l'objet courant, `setEntity()` est appelé à 16 créations d'objets, `getEntitiesList()` prend 3 paramètres, l'entité référente est lue 14 fois, et le hook `loadDictionaryCache` n'existe qu'en v25.
4. **Le patch neutre L1 couvre plus que `isModEnabled('multicompany')`** : l'instanciation de l'objet multi-entité, 3 tests `MAIN_MODULE_MULTICOMPANY` (dont la création des répertoires de données par entité), `$conf->multicompany->transverse_mode`. Le module doit aussi charger les tables `*_perentity` du cœur (PMP et codes comptables par entité).
5. **Constantes (proposition C006)** : garder le préfixe `MULTICOMPANY_` pour les 8 constantes lues par le cœur (109 lectures), et `MULTIENTITY_` pour toutes les autres.

Nouvelles questions à trancher :

| # | Question |
|---|---|
| Q016 | Table `llx_entity` : retirer les jointures du cœur dans le patch L1, créer une vue, ou garder la table ? |
| Q017 | Sens exact des 3 paramètres de `getEntitiesList()`. |
| Q018 | Numéro du module : plage interne, ou id réservé sur le wiki Dolibarr pour un module public ? |
| Q019 | Usage réel de la table de rattachement tiers ↔ entité de la 8.0.3. |
| Q020 | Bascule d'entité sans utilisateur (notification de paiement Stripe) : comportement attendu. |
| Q021 | Connexion externe (LDAP, SSO, API) : le cœur relit-il l'entité choisie ? |
| Q022 | Droits « objets partagés » : les étendre à toutes les familles partageables ? |
| Q023 | Porter le hook `loadDictionaryCache` en 18.0, ou partage des dictionnaires dégradé avant la v25 ? |
| Q024 | Constantes héritées de l'entité référente : lesquelles, avec quelle priorité ? |
| Q025 | Action de masse « changer d'entité » sur les listes : dans le périmètre ? |
| Q026 | API REST : lecture seule, ou gestion complète des entités ? |
| Q027 | Obtenir une base réelle avec un multicompany récent, condition d'une migration sûre. |

Risques principaux : refus ou retard du patch L1 en amont ; fuite de données entre sociétés si `getEntity()` est mal configuré (règle retenue : un élément inconnu n'est jamais partagé) ; migration d'une base de production.
