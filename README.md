# multientity — module Dolibarr de gestion multi-entité

Module en cours de conception : il gérera plusieurs sociétés (entités) sur une seule installation Dolibarr, avec la parité fonctionnelle du module multicompany, pour Dolibarr 25 (develop) et les versions suivantes.

Version 0.1.0 en développement : gestion des entités, objet multi-entité `$mc` appelé par le cœur, partages de données entre entités, page de configuration, connexion et bascule d'entité, utilisateurs et mode transverse, droits sur les objets partagés, affichage (colonne Entité des listes, bandeau des fiches, objets liés). Entité référente, documents et PMP par entité, changement d'entité d'un tiers, API REST en lecture, migration depuis multicompany.

## Versions validées

- Dolibarr develop (25) avec le patch `isMultiEntity()`, PHP 8.5.

## Prérequis

- Dolibarr 25 (develop) ou plus, **avec le patch du cœur `isMultiEntity()`** (PR Dolibarr [#43678](https://github.com/Dolibarr/dolibarr/pull/43678), sur develop, tant qu'elle n'est pas fusionnée) : sans lui, le cœur ne charge pas l'objet multi-entité du module, et l'activation est refusée. Les versions antérieures de Dolibarr ne sont pas prises en charge.
- PHP 7.2 ou plus (le minimum du cœur).
- Le module ne peut pas être actif en même temps que multicompany.

## Installation

Copier ou lier le dépôt dans `htdocs/custom/multientity`, puis activer le module « Multi-entity » en tant que superadministrateur. Il est actif dans toutes les entités.

## Migration depuis multicompany

Reprend les données du module multicompany (schéma 8.0.3) en gardant les mêmes numéros d'entité : entités et options, entité référente, partages (anciennes clés `societe` et `bank_account` comprises), champs complémentaires des entités, liens tiers-entité, constantes (renommées en `MULTIENTITY_*`, sauf celles lues par le cœur, qui gardent leur nom ; les obsolètes sont supprimées), droits 5001 à 5046 des utilisateurs et des groupes reportés sur les droits du module dans les mêmes entités. Désactive multicompany et active multientity.

1. Sauvegarder la base.
2. Analyser (n'écrit rien, affiche ce qui sera fait) :
   `php htdocs/custom/multientity/scripts/migrate_from_multicompany.php <login superadmin>`
3. Migrer : ajouter `--run --backup-done`. Relancer ne crée pas de doublon.
4. Dans `conf/conf.php`, remplacer le mode d'authentification `mc` par `multientity` s'il est utilisé.

La même chose est disponible dans l'onglet « Migration » de la configuration du module. Rapport dans `documents/multientity/migration_<date>_<mode>.log`.

Les données de multicompany ne sont jamais supprimées : `llx_entity` est renommée `llx_entity_multicompany` et remplacée par une vue sur les entités du module (option `--keep-entity-table` pour la laisser en place), les anciens droits accordés restent. Les partages de familles inconnues sont gardés dans les options de l'entité (`multicompany_sharings`), sans être appliqués. Non testé sur PostgreSQL.

## Tests

```
DOLIBARR_HTDOCS=/chemin/vers/htdocs phpunit test/phpunit
```

Les tests demandent une instance de test où le module est activé ; ils s'exécutent dans une transaction annulée.

- Compte-rendu des spécifications : [`docs/specs.md`](docs/specs.md), publié par GitLab Pages : https://dolibarr-module-multientity-9df2f3.pages.iprospective.fr/
- Cahier des charges détaillé : [`docs/CDC.md`](docs/CDC.md), publié : https://dolibarr-module-multientity-9df2f3.pages.iprospective.fr/cdc.html
- Regénérer les pages : `python3 docs/build.py` (bibliothèque standard Python uniquement), puis committer `docs/site/`.

Licence : GPL-3.0-or-later.
