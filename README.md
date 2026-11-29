# multientity — module Dolibarr de gestion multi-entité

Module en cours de conception : il gérera plusieurs sociétés (entités) sur une seule installation Dolibarr, avec la parité fonctionnelle du module multicompany, compatible à partir de Dolibarr 18.

Version 0.1.0 en développement : gestion des entités, objet multi-entité `$mc` appelé par le cœur, partages de données entre entités, page de configuration, connexion et bascule d'entité, utilisateurs et mode transverse, droits sur les objets partagés, affichage (colonne Entité des listes, bandeau des fiches, objets liés). Entité référente, documents et PMP par entité, changement d'entité d'un tiers, API REST en lecture. Viendront ensuite la migration depuis multicompany (voir le cahier des charges).

## Versions validées

- Dolibarr 18.0.10 avec le patch `isMultiEntity()`, PHP 7.4 (installation neuve).
- Dolibarr develop (25) avec le patch, PHP 8.5.

## Prérequis

- Dolibarr 18 ou plus, **avec le patch du cœur `isMultiEntity()`** (PR Dolibarr depuis la branche 18.0) : sans lui, le cœur ne charge pas l'objet multi-entité du module, et l'activation est refusée.
- PHP 7.0 ou plus.
- Le module ne peut pas être actif en même temps que multicompany.

## Installation

Copier ou lier le dépôt dans `htdocs/custom/multientity`, puis activer le module « Multi-entity » en tant que superadministrateur. Il est actif dans toutes les entités.

## Tests

```
DOLIBARR_HTDOCS=/chemin/vers/htdocs phpunit test/phpunit
```

Les tests demandent une instance de test où le module est activé ; ils s'exécutent dans une transaction annulée.

- Compte-rendu des spécifications : [`docs/specs.md`](docs/specs.md), publié par GitLab Pages : https://dolibarr-module-multientity-9df2f3.pages.iprospective.fr/
- Cahier des charges détaillé : [`docs/CDC.md`](docs/CDC.md), publié : https://dolibarr-module-multientity-9df2f3.pages.iprospective.fr/cdc.html
- Regénérer les pages : `python3 docs/build.py` (bibliothèque standard Python uniquement), puis committer `docs/site/`.

Licence : GPL-3.0-or-later.
