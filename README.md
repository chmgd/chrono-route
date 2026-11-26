# Chrono Route

Application web (PWA) de chronométrage des trajets de conducteur, en priorité les trajets haut le pied (HLP). Chaque trajet terminé déclenche un compte rendu envoyé par mail au responsable du dépôt, et les durées alimentent des statistiques par trajet et par conducteur.

**L'application s'utilise à l'arrêt uniquement, jamais en conduisant.** Des rappels et des confirmations sont affichés à chaque départ et à chaque arrivée.

## Fonctionnalités

- Chronométrage départ et arrivée, avec point GPS enregistré aux deux extrémités, sans suivi continu.
- File d'attente hors ligne : un trajet commencé sans réseau est enregistré au retour de la connexion.
- Compte rendu par mail, un par trajet, aux destinataires actifs du dépôt.
- Gestion des dépôts, points, trajets, conducteurs et destinataires.
- Un conducteur ou un administrateur peut être rattaché à plusieurs dépôts.
- Statistiques filtrées par dépôt, trajet, conducteur et période.
- Connexion par identifiant à cinq chiffres et code personnel à six chiffres, sans email ni mot de passe long.
- Création des comptes réservée à l'administrateur.

## Prérequis

- PHP 8.1 ou plus récent, avec PDO MySQL.
- MySQL 5.7+ ou MariaDB 10.3+.
- HTTPS, nécessaire pour la géolocalisation et l'installation en PWA.
- Une fonction `mail()` opérationnelle pour les comptes rendus.

## Installation

1. Placer le contenu de `webroot/` dans le dossier public du site (racine du domaine ou sous-dossier).
2. Créer un dossier `config-chrono/` à côté du dossier public, y copier `deploy/config-exemple.php` en `config.php`, puis renseigner la base, l'expéditeur des mails et le mode d'envoi. Permissions `600`.
3. Importer `install.sql` dans la base de données.
4. Ouvrir `setup.php` dans le navigateur et créer le compte administrateur. La page se ferme après la création.
5. Se connecter, puis configurer les dépôts, les points, les trajets, les conducteurs et les destinataires.
6. Vérifier que les pages `includes/` et `install.sql` ne sont pas accessibles publiquement (le fichier `.htaccess` fourni s'en charge sur Apache).

L'arborescence attendue sur le serveur :

```
config-chrono/
└── config.php          (hors webroot, permissions 600)
webroot/
├── index.php
├── setup.php
├── install.sql
└── ...
```

`webroot/includes/db.php` cherche `config-chrono/config.php` dans le dossier parent du dossier public, puis un niveau au-dessus. Si l'arborescence diffère, adapter le `foreach` des chemins candidats dans ce fichier.

## Configuration

Toutes les valeurs propres à une installation vivent dans `config-chrono/config.php` :

| Constante | Rôle |
|---|---|
| `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS` | Connexion MySQL |
| `SESSION_SECURE` | Cookies de session limités à HTTPS, à laisser à `true` en production |
| `MAIL_MODE` | `mail` pour un envoi réel, `log` pour écrire dans un fichier de test |
| `MAIL_LOG` | Fichier de journal quand `MAIL_MODE` vaut `log` |
| `MAIL_FROM`, `MAIL_FROM_NAME` | Expéditeur des comptes rendus |

Les destinataires des comptes rendus ne sont pas dans la configuration : ils se gèrent dans l'écran d'administration, par dépôt.

## Sécurité

- Mots de passe remplacés par un code personnel court, haché en base.
- Protection CSRF sur les formulaires.
- Limitation des tentatives de connexion.
- Cloisonnement des trajets par dépôt : un conducteur ne voit que ses dépôts.
- Géolocalisation ponctuelle aux deux extrémités, sans suivi continu.

## Structure du dépôt

- `webroot/` : le code de l'application à déployer.
- `deploy/config-exemple.php` : modèle de configuration.
- `tests/` : parcours de test automatisé (`python3 tests/parcours_complet.py`).
- `make_icons.py` : génération des icônes de la PWA.

## Licence

MIT. Voir `LICENSE`.
