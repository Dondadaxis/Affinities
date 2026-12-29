# Affinités : le petit site de rencontres

Application de démonstration développée avec Symfony 6.4, Doctrine et MySQL. Elle permet de choisir un profil, de découvrir d'autres profils, d'envoyer des cœurs et de créer un match lorsque deux profils se sont envoyé un cœur réciproquement.

## Sommaire

- [Fonctionnalités](#fonctionnalités)
- [Technologies](#technologies)
- [Démarrage](#démarrage)
- [Utilisation](#utilisation)
- [Tests et vérifications](#tests-et-vérifications)
- [Routes](#routes)
- [Choix techniques](#choix-techniques)
- [Dépannage](#dépannage)
- [Limites et sécurité](#limites-et-sécurité)
- [Documentation](#documentation)

## Fonctionnalités

- Consultation, création, modification, recherche et désactivation des profils.
- Choix d'un profil courant pour la démonstration, conservé en session.
- Envoi et retrait de cœurs, avec détection des matchs réciproques.
- Page « Mes cœurs » avec matchs, cœurs envoyés et cœurs reçus.
- Page « Découvrir » avec filtres par ville et âge, exclusions et pagination par 6.
- Statistiques sur les profils, les cœurs et les profils les plus aimés.
- Bonus implémentés : blocage orienté, pagination de « Découvrir » et tri des matchs.
- Interface responsive avec une direction éditoriale chaleureuse, sans framework CSS ni JavaScript.

## Technologies

- Symfony 6.4 et Twig
- PHP 8.1 dans l'environnement de développement fourni
- Doctrine ORM, migrations et MySQL
- Docker et Docker Compose
- phpMyAdmin pour l'administration locale

## Démarrage

### Prérequis

- Docker avec Docker Compose.
- Les services `symfony_app` et `db` sont définis dans le fichier `docker-compose.yml`.

### Installation

1. Clone le dépôt sur ta machine, puis place-toi dans le dossier contenant `docker-compose.yml`.

2. Construis et démarre les conteneurs, puis installe les dépendances PHP :

```bash
docker compose up -d --build
docker exec -it symfony_app bash
cd /var/www/apptuteur
composer install
```

1. Depuis le conteneur, édite `/var/www/apptuteur/.env.local` et configure la connexion à la base :

```bash
DATABASE_URL="mysql://USER:MOT_DE_PASSE@db:3306/symfony_db?serverVersion=VERSION_MYSQL&charset=utf8mb4"
```

Remplace les identifiants par ceux des variables `MYSQL_*` du service `db`. L'hôte doit être `db`, le nom du service Compose, et non `127.0.0.1`. Aligne `VERSION_MYSQL` sur la version retournée par `SELECT VERSION()`.

1. Initialise la base, applique les migrations et charge les données de démonstration :

```bash
php bin/console doctrine:database:create --if-not-exists
php bin/console doctrine:migrations:migrate
php bin/console app:charger-profils
```

L'application est disponible sur <http://localhost:8000> et phpMyAdmin sur <http://localhost:8081>.

La commande `app:charger-profils` est idempotente : elle charge 10 profils majeurs répartis sur Brest, Rennes et Quimper, sans doublon si elle est relancée. Le fichier `.env` est versionné avec des valeurs de développement, tandis que `.env.local` est non versionné et reçoit la configuration locale. Évite `docker compose down -v`, qui supprimerait les données.

## Utilisation

1. Ouvre la page de choix du profil et sélectionne un profil de démonstration.
2. Consulte « Découvrir » pour parcourir les profils actifs et appliquer des filtres.
3. Envoie un cœur depuis une fiche profil ou depuis « Découvrir ».
4. Consulte « Mes cœurs » pour voir les matchs, les envois et les réceptions.
5. Utilise les bonus de blocage, de pagination et de tri selon les besoins.

Le choix du profil est uniquement un outil de démonstration : il ne constitue pas une authentification sécurisée.

## Tests et vérifications

Depuis `/var/www/apptuteur` dans le conteneur `symfony_app`, lance les contrôles statiques :

```bash
composer validate --no-check-publish
php bin/console lint:twig templates
php bin/console lint:yaml config
php bin/console lint:container
php bin/console doctrine:schema:validate
```

Pour les tests fonctionnels, définis `TEST_ADMIN_DATABASE_URL` avec un compte MySQL autorisé à administrer uniquement des bases jetables, puis lance :

```bash
export TEST_ADMIN_DATABASE_URL="mysql://USER_ADMIN:MOT_DE_PASSE@db:3306/symfony_db"
bash tests/run-functional.sh
```

Le script crée une base de test unique, applique les migrations, puis supprime la base et son fichier de propriété, y compris en cas d'échec. Sans `TEST_ADMIN_DATABASE_URL`, il s'arrête avant toute création.

Ne lance pas `php vendor/bin/phpunit` sans la configuration du script : `DatabaseTestCase` exige le nom attendu et un fichier de propriété valide avant toute opération destructive.

## Routes

Sortie de `php bin/console debug:router`, hors route interne `_preview_error` :

| Nom | Méthode | Chemin | Rôle |
| --- | --- | --- | --- |
| `main_index` | GET | `/` | Accueil |
| `demo_connexion` | GET | `/demo/connexion` | Choisir le profil courant de démonstration |
| `demo_choisir` | POST | `/demo/connexion/{id}` | Enregistrer le profil en session |
| `demo_deconnexion` | POST | `/demo/deconnexion` | Retirer le profil courant de la session |
| `profil_index` | GET | `/profils` | Liste, recherche et tri de profils |
| `profil_show` | GET | `/profils/{id}` | Fiche profil, état de la relation et blocage |
| `profil_bloquer` | POST | `/profils/{id}/bloquer` | Bloquer un autre profil |
| `profil_nouveau` | GET, POST | `/profils/nouveau` | Création d'un profil |
| `profil_modifier` | GET, POST | `/profils/{id}/modifier` | Modification d'un profil |
| `profil_desactiver` | POST | `/profils/{id}/desactiver` | Masquer le profil sans supprimer sa ligne |
| `profil_supprimer` | POST | `/profils/{id}/supprimer` | Suppression définitive |
| `profil_decouvrir` | GET | `/decouvrir` | Profils filtrés par ville et âge, paginés par 6 |
| `coeur_envoyer` | POST | `/profils/{id}/coeur` | Envoyer un cœur et détecter un match réciproque |
| `coeur_mes_coeurs` | GET | `/mes-coeurs` | Matchs triables, cœurs envoyés et cœurs reçus |
| `coeur_retirer` | POST | `/coeurs/{id}/retirer` | Retirer un cœur envoyé par le profil courant |
| `stats_index` | GET | `/statistiques` | Compteurs et classements |

## Choix techniques

- Les formulaires sont manuels, comme dans les TP. Tous les POST sont protégés par un jeton CSRF. Les traitements valides suivent le motif Post/Redirect/Get avec messages flash ; en cas d'erreur de validation, le formulaire est réaffiché sans écriture en base.
- Le profil courant est rechargé en base à partir de son identifiant de session pour vérifier qu'il existe et reste actif.
- `Coeur` relie un émetteur et un destinataire par deux relations `ManyToOne` obligatoires, avec une contrainte d'unicité sur le couple et `onDelete: CASCADE` sur les jointures.
- `Blocage` utilise le même principe avec unicité du couple et suppressions en cascade. Le blocage est orienté : la cible disparaît du « Découvrir » du bloqueur et ne peut plus lui envoyer de cœur.
- L'envoi d'un cœur refuse l'auto-envoi, les doublons, les profils absents ou inactifs et les trajets interdits par un blocage. Un cœur réciproque déclenche le message de match.
- « Mes cœurs » utilise une auto-jointure pour retrouver les cœurs réciproques. Les tris sont validés avec des listes blanches et le retrait vérifie l'émetteur côté serveur.
- « Découvrir » exclut le profil courant, les destinataires déjà contactés et les profils bloqués. Les âges sont traduits en bornes sur `dateNaissance`, puis les résultats sont paginés avec `setFirstResult()` et `setMaxResults()`.
- Les filtres et tris reçus par l'URL sont validés, les valeurs SQL sont liées comme paramètres et les descriptions sont tronquées à 80 caractères dans les cartes.
- L'interface utilise `public/css/app.css`, avec des cibles tactiles d'au moins 44 px, un focus visible et une mise en page responsive.

## Dépannage

Si une table manque après une mise à jour du code, applique les migrations depuis `/var/www/apptuteur` dans le conteneur :

```bash
php bin/console doctrine:migrations:migrate
php bin/console doctrine:schema:validate
```

La seconde commande doit confirmer que le schéma de la base est en synchronisation avec le mapping Doctrine.

## Limites et sécurité

- Le choix du profil est une démonstration : toute personne peut choisir n'importe quel profil actif.
- Le bonus ne propose ni déblocage ni liste des profils bloqués ; un blocage se retire uniquement par suppression directe en base.
- La pagination utilise des liens numérotés, sans liens précédent/suivant.
- Les images `mysql:latest` et `phpmyadmin:latest` ne sont pas figées ; adapte `serverVersion` dans `.env.local` si la version du conteneur change.
- `ProfilController` reste dense et `profilCourant()` est dupliqué comme demandé par le sujet ; une factorisation en service n'a pas été réalisée.
- Le pseudo du layout provient de la session : après une désactivation ou un renommage dans une autre session, il peut rester affiché jusqu'à la reconnexion.
- PHP 8.1 est en fin de support depuis le 31/12/2025 ; prévois une version de PHP soutenue avant toute exposition.
- Les identifiants Compose et l'auto-connexion phpMyAdmin sont destinés au développement local ; ne pas déployer cette configuration sur un réseau non maîtrisé.
- La preuve de propriété des bases de test n'est pas atomique avec `DROP` ou `TRUNCATE` : un risque résiduel de type TOCTOU subsiste malgré le nom et le jeton aléatoires.
