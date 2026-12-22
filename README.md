# MMI Menu — module Dolibarr

Sous-menus multi-niveaux dans le menu du haut et menu de gauche escamotable, **sur le menu eldy**
(le gestionnaire de menus n'est pas remplacé : rien à reprendre à une montée de version).

## Fonctionnalités

- **Menu du haut** : volets de sous-menus sur plusieurs niveaux, construits à partir de l'arbre eldy
  (le même que le menu mobile natif), chargés en une fois par `ajax/tree.php` et gardés en cache
  dans le navigateur (`sessionStorage`, clé versionnée : utilisateur, droits, langue, modules, menus).
  - au **survol** : délai d'ouverture et délai de disparition réglables (500 ms par défaut),
    tolérance en diagonale vers un sous-volet ;
  - au **clic** : un clic ouvre, Échap ou un clic ailleurs ferme ; entrée « Tableau de bord » en tête ;
  - clavier (flèches, Échap), toucher (premier appui ouvre, second suit le lien).
- **Menu de gauche** (contextuel, natif) posé en surimpression au-dessus de la page, masqué
  automatiquement. Façons de le faire réapparaître, cumulables : poignée au clic, poignée au survol,
  bord gauche de l'écran, raccourci clavier (Alt+M par défaut). Épinglage en option, mémorisé
  pour chaque utilisateur.
- **Préférences par utilisateur** : onglet « Menu » de la fiche utilisateur ; chaque réglage marqué
  `'user'=>1` dans `core/parameters.inc.php` peut y être surchargé.
- Sous la largeur minimale (768 px par défaut), le menu natif de Dolibarr pour petits écrans reste seul.

## Prérequis

- Dolibarr ≥ 19, module `mmicommon`.
- Menu **eldy** actif : désactiver DropDownMenu et supprimer les constantes `MAIN_MENU_*_FORCED`.
- `MAIN_HIDE_LEFT_MENU` absent : sinon Dolibarr ne génère pas le menu de gauche (la page de
  configuration le signale).

## Carte du code

| Fichier | Rôle |
|---|---|
| `core/modules/modMMIMenu.class.php` | descripteur (CSS, JS, hook `toprightmenu`, onglet utilisateur) |
| `core/parameters.inc.php` | réglages (source unique : setup, activation, préférences) |
| `lib/mmimenu.lib.php` | réglages effectifs, arbre eldy, version du cache, écriture des préférences |
| `class/actions_mmimenu.class.php` | `printTopRightMenu` : configuration injectée avant le menu de gauche |
| `ajax/tree.php` | arbre des menus de l'utilisateur (JSON, lecture seule) |
| `ajax/pref.php` | épinglage (POST + jeton CSRF) |
| `js/mmimenu.js`, `css/mmimenu.css` | comportement et rendu |
| `user.php` | onglet « Menu » de la fiche utilisateur |

## Tests

```bash
php8.3 test/unit/mmimenu_test.php                                   # sans base
php8.3 test/integration/nav_setup.php <htdocs> /tmp/x.json &        # base de DEV : banc navigateur
MMIMENU_BASE=https://dolibarr.example node test/integration/nav.js /tmp/x.json /tmp/captures && touch /tmp/x.json.done
```

Licence GPL v3 (voir COPYING).
