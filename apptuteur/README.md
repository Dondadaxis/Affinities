# App Tuteur — Projet Affinités

Application Symfony 6.4 réalisée pour les TP Twig/Doctrine puis pour le projet Affinités. Elle contient :

- le TP4 complet : tuteurs, étudiants, sujets, tris, filtres, macros, formulaire manuel, bundle de debug et filtres Twig personnalisés ;
- le TP5 complet : entité `Profil`, migrations MySQL, commande de chargement, CRUD, validation, CSRF, recherche, accroche, désactivation, suppression et tri.

Les parties 1 à 6 du projet Affinités sont implémentées et vérifiées : profil courant, cœurs, matchs, retrait, découverte filtrée, statistiques et contrôle de livraison.

## Comptes rendus

- [TP4 — Templates Twig](../comptes-rendus/TP4-Twig.md) : réponses aux questions, choix d’implémentation et preuves de tests.
- [TP5 — Doctrine](../comptes-rendus/TP5-Doctrine.md) : configuration, migrations, CRUD, validations et preuves de tests.
- [Projet Affinités — suivi](../comptes-rendus/Projet-Affinites.md) : choix d’implémentation, réponses à l’énoncé et preuves des parties 1 à 6.

## Démarrage

Prérequis : Docker avec Docker Compose.

Les noms de conteneurs sont ceux imposés par le TP. Si une ancienne pile utilise déjà `symfony_app`, `symfony_web` ou `symfony_db`, l’arrêter avec `docker compose down` depuis son dossier, sans `-v`, avant de démarrer celle-ci.

Depuis le dossier `Projet` :

```bash
docker compose up -d --build
docker exec -it symfony_app bash
cd /var/www/apptuteur
composer install
```

Le fichier `.env` contient l’URL MySQL de développement. Pour surcharger la configuration locale, créer `.env.local` à la racine de `apptuteur` :

```dotenv
DATABASE_URL="mysql://user:password@db:3306/symfony_db?serverVersion=26.7.0&charset=utf8mb4"
```

Adapter `serverVersion` à la version réelle de MySQL si elle diffère. `.env.local` est local et n’est pas versionné.

Initialiser la base puis charger les dix profils fictifs :

```bash
php bin/console doctrine:database:create --if-not-exists
php bin/console doctrine:migrations:migrate
php bin/console app:charger-profils
```

L’application est disponible sur <http://localhost:8000> et phpMyAdmin sur <http://localhost:8081>.

La commande `app:charger-profils` est idempotente : elle fournit 10 profils majeurs répartis sur Brest, Rennes et Quimper, sans doublon si on la relance. Ne pas utiliser `docker compose down -v`, qui supprimerait les données.

## Routes de l’application

| Nom | Méthode | Chemin | Rôle |
|---|---|---|---|
| `main_index` | GET | `/` | Accueil |
| `main_index_alias` | GET | `/index` | Alias de l’accueil |
| `demo_connexion` | GET | `/demo/connexion` | Choisir le profil courant de démonstration |
| `demo_choisir` | POST | `/demo/connexion/{id}` | Enregistrer le profil en session |
| `demo_deconnexion` | POST | `/demo/deconnexion` | Retirer le profil courant de la session |
| `bonjour` | GET | `/bonjour/{nom}` | Exemple Twig et échappement |
| `tuteur_index` | GET | `/tuteurs` | Liste, tri et vues tableau/cartes |
| `tuteur_show` | GET | `/tuteurs/{id}` | Fiche tuteur |
| `tuteur_nouveau` | GET | `/tuteurs/nouveau` | Formulaire tuteur |
| `tuteur_enregistrer` | POST | `/tuteurs/enregistrer` | Validation du formulaire tuteur |
| `etudiant_index` | GET | `/etudiants` | Liste des étudiants |
| `sujet_index` | GET | `/sujets` | Sujets et filtre par entreprise |
| `profil_index` | GET | `/profils` | Liste, recherche et tri de profils |
| `profil_decouvrir` | GET | `/decouvrir` | Découvrir des profils avec filtres de ville et d’âge |
| `stats_index` | GET | `/statistiques` | Compteurs et classements des profils et des cœurs |
| `profil_show` | GET | `/profils/{id}` | Fiche profil |
| `coeur_envoyer` | POST | `/profils/{id}/coeur` | Envoyer un cœur et détecter un match réciproque |
| `coeur_mes_coeurs` | GET | `/mes-coeurs` | Afficher les matchs, les cœurs envoyés et reçus |
| `coeur_retirer` | POST | `/coeurs/{id}/retirer` | Retirer un cœur envoyé par le profil courant |
| `profil_nouveau` | GET, POST | `/profils/nouveau` | Création d’un profil |
| `profil_modifier` | GET, POST | `/profils/{id}/modifier` | Modification d’un profil |
| `profil_desactiver` | POST | `/profils/{id}/desactiver` | Masquer le profil sans supprimer sa ligne |
| `profil_supprimer` | POST | `/profils/{id}/supprimer` | Suppression définitive |

Le tableau reprend les routes applicatives de `php bin/console debug:router`, hors route interne `_preview_error`. Cette commande affiche la liste à jour.

## Choix d’implémentation

- Les formulaires restent manuels, comme demandé dans les TP. Tous les POST sont protégés par un jeton CSRF.
- Les succès utilisent le motif Post/Redirect/Get et des messages flash.
- Le profil courant est référencé par `profil_id` en session puis rechargé en base pour vérifier son existence et son statut actif.
- `Coeur` relie un émetteur et un destinataire par deux relations `ManyToOne` obligatoires. Le couple est unique et les suppressions de profils se propagent aux cœurs.
- L’envoi d’un cœur utilise POST et un jeton CSRF propre au destinataire. Les auto-envois, doublons et profils absents ou inactifs sont refusés ; un cœur inverse déclenche le message de match.
- « Mes cœurs » présente les matchs, les envois et les réceptions triés par date. Les matchs sont trouvés par une auto-jointure des cœurs réciproques.
- Le retrait exige un POST avec CSRF et vérifie l’émetteur côté serveur. Les fiches affichent l’état de la relation et masquent le bouton après un envoi.
- « Découvrir » exclut le profil courant et les destinataires déjà contactés. Les filtres d’âge sont convertis en bornes sur la date de naissance et validés avant la requête.
- Les cartes limitent la description à 80 caractères. Les statistiques regroupent les profils actifs par ville et classent les destinataires par nombre de cœurs reçus.
- Les changements de profil utilisent POST et un jeton CSRF dédié, car ils modifient le contexte de navigation même sans écriture SQL.
- Les tris et filtres reçus par l’URL sont comparés à des listes blanches.
- L’âge d’un profil est calculé depuis `dateNaissance` ; il n’est pas stocké.
- La date de naissance est validée côté serveur, y compris le format exact et l’âge minimal de 18 ans.
- Le pseudo est unique en base et contrôlé dans le formulaire. En modification, le pseudo du profil courant reste autorisé.
- L’accroche est facultative et nullable : la seconde migration conserve les profils existants.
- Désactiver masque un profil des listes et de sa fiche sans supprimer sa ligne ; supprimer le retire définitivement de la base.
- Les filtres Twig `initiales` et `tel` sont dans `src/Twig/AppExtension.php`. Le HTML du filtre `tel` est échappé manuellement.
- Le `FormController` du TP1 n’était pas présent dans le squelette : le formulaire tuteur a été recréé avec civilité, coordonnées, entreprise, secteur, compétences et langues. Comme dans le TP4, sa validation ne persiste pas encore de tuteur.

## Vérifications

```bash
find src -name '*.php' -print0 | xargs -0 -n1 php -l
php bin/console lint:twig templates
php bin/console lint:yaml config
php bin/console debug:router
php bin/console debug:twig
php bin/console doctrine:schema:validate
php bin/console app:charger-profils
php bin/console app:charger-profils
composer audit --no-interaction
```

La campagne finale de la partie 6 a rejoué les 11 scénarios demandés : session, auto-cœur, doublon, match, retrait et propriété, découverte, âges invalides, CSRF et statistiques. Tous passent sans écriture lors des refus. Le détail des tests des parties 1 à 5 est dans le compte rendu lié ci-dessus.

Sur une base temporaire vierge, les 3 migrations sont appliquées et le schéma est validé. Le premier `app:charger-profils` ajoute 10 profils majeurs sur 3 villes, le second en ajoute 0. La base temporaire est ensuite supprimée. PHP, 20 templates Twig, 10 fichiers YAML, le conteneur et le schéma Doctrine sont valides ; `composer validate` réussit et `composer audit` ne signale aucune vulnérabilité connue.

Les tests sont nettoyés : la base de développement conserve 10 profils actifs et aucun cœur de test. Git ne versionne ni `.env.local`, ni `vendor/`, ni `var/`.

## Limites et points non vérifiés

- Le choix du profil est un outil de démonstration, pas une authentification.
- Les exercices facultatifs de blocage, pagination et tri des matchs ne sont pas implémentés.
- Le formulaire tuteur historique valide les saisies mais ne les persiste pas.
- L’image `mysql:latest` n’est pas figée ; adapter `serverVersion` dans `.env.local` si nécessaire.
- Le rendu visuel dans un navigateur et l’interface graphique de phpMyAdmin n’ont pas été contrôlés ; les vérifications ont été faites en HTTP et en SQL.
