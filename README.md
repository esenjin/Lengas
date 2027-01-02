# Lengas - Gestion de collection de mangas/light-novels et d'animés

## Description
Lengas est une application web légère pour gérer et suivre votre collection, répartie en une **Mangathèque** (mangas et light-novels) et une **Animethèque** (animés, renseignés par Anilist) : lecture et visionnage, liste d'envies, prêts, critiques, licences, statistiques, historique, récapitulatif annuel et pages publiques pour vos visiteurs.

La **documentation complète** est intégrée au site : « Outils » → « Documentation ».

## Aperçu visuel
| Côté public | Administration |
|---|---|
| ![Aperçu de la collection](https://concepts.esenjin.xyz/cyla/fichiers/6b33ca1b3aefe_1798556187.png) | ![Aperçu de la collection - admin](https://concepts.esenjin.xyz/cyla/fichiers/6b33cfc0460f8_1798557632.png) |
| ![Détails d'une fiche de série](https://concepts.esenjin.xyz/cyla/fichiers/6b33cfc038571_1798557632.png) | ![Modale d'édition d'une série](https://concepts.esenjin.xyz/cyla/fichiers/6b33ca1b17798_1798556187.png) |

*Captures effectuées en v.4.6.0*

## Installation
**Prérequis** : Apache ou Nginx, **PHP 8.5+** avec `pdo_sqlite`, `curl`, `zip` et `fileinfo`, et les droits d'écriture (0774) sur `bdd/`, `saves/` et `uploads/`.

> ⚠️ **Nginx** ignore les `.htaccess` : sans la règle suivante, votre base et vos sauvegardes sont téléchargeables par n'importe qui.
> ```nginx
> location ~ ^/(chemin-de-lengas/)?(bdd|saves)/ { deny all; return 404; }
> location ~ \.(db|db-shm|db-wal|zip)$         { deny all; return 404; }
> ```

1. Télécharger la [dernière publication](https://git.crystalyx.net/Esenjin_Asakha/Lengas/releases)
2. Indiquer votre mot de passe (8 caractères minimum) dans `generate_password.php`
3. Téléverser les fichiers sur votre serveur
4. Exécuter `generate_password.php`, puis **le supprimer**

**Mot de passe oublié ?** Déposez un fichier vide `RESET_PASSWORD` dans `bdd/`, puis reprenez les étapes 2 à 4.

## Mise à jour classique
1. Faire une sauvegarde (« Outils » → « Sauvegardes »)
2. Extraire la dernière publication et **y supprimer `generate_password.php`**
3. Sur le serveur, tout supprimer **sauf** `bdd/`, `saves/`, `uploads/` et `vestikan/vestikan-config.php`
4. Téléverser les nouveaux fichiers

## Mise à jour depuis d'anciennes versions majeures
**Ne sautez jamais plusieurs versions majeures** et suivez les instructions de chaque publication, dans l'ordre : [2.0.0](https://git.crystalyx.net/Esenjin_Asakha/Lengas/releases/tag/2.0.0) → [3.0.0](https://git.crystalyx.net/Esenjin_Asakha/Lengas/releases/tag/3.0.0) → [3.1.0](https://git.crystalyx.net/Esenjin_Asakha/Lengas/releases/tag/3.1.0) → [4.0.0](https://git.crystalyx.net/Esenjin_Asakha/Lengas/releases/tag/4.0.0).

Passages recommandés (non obligatoires) : [3.3.0](https://git.crystalyx.net/Esenjin_Asakha/Lengas/releases/tag/3.3.0) (séries « lues ailleurs », depuis une 2.1.0+), [3.6.0](https://git.crystalyx.net/Esenjin_Asakha/Lengas/releases/tag/3.6.0) (dates de lecture) et [4.3.1](https://git.crystalyx.net/Esenjin_Asakha/Lengas/releases/tag/4.3.1) (URL Manga News).

## Crédits
- Développé avec l'aide de [Claude](https://claude.ai/)
- API [MangaUpdates](https://api.mangaupdates.com/) et [Anilist](https://anilist.co/), [JSDelivr](https://www.jsdelivr.com/), icônes [Material Design Icons](https://pictogrammers.com/library/mdi/) (via Iconify)
- Facultatifs : connexion SSO [Vestikan](https://git.crystalyx.net/Esenjin_Asakha/Vestikan) et extension Docker [Babengas](https://git.crystalyx.net/Esenjin_Asakha/Babengas)
