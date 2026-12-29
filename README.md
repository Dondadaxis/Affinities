# Affinités — le petit site de rencontres

Projet Symfony 6.4 / Doctrine (MySQL) : un visiteur choisit un profil de démonstration, parcourt les autres profils et envoie des cœurs. Lorsque deux profils se sont envoyé un cœur, c'est un match.

La page d’accueil présente le projet dans une section Hero (titre, texte de présentation, sans bouton), puis détaille les trois parcours dans des cartes qui portent seules les accès — chaque libellé d’action n’apparaît ainsi qu’une fois sur la page.

Les trois exercices bonus de la page 8 sont également implémentés : blocage orienté d'un profil, pagination de « Découvrir » et tri des matchs.

Le [compte rendu du projet](../comptes-rendus/Projet-Affinites.md) détaille les réponses aux questions de l'énoncé et les preuves de tests. Le [document de livraison](../LIVRAISON.md) inventorie les changements conservés, la campagne de vérification du 29/12/2026 et le contenu de l'archive remise.

## Refonte visuelle — direction « éditorial chaleureux »

La feuille `public/css/app.css` applique une direction éditoriale chaleureuse inspirée de Hinge, sans image, illustration, police externe ni JavaScript : fond crème, accents corail, titres affirmés, boutons en pilule et cartes arrondies. Seuls les styles changent : aucun template, contenu, élément HTML, route ou comportement n'est modifié.

- **Hiérarchie de l'accueil** : la section `.hero` constitue le premier niveau visuel (titre en `clamp(2rem, 1.5rem + 2.4vw, 2.7rem)`, décor en dégradé radial CSS pur, bordure haute corail) ; les trois `.carte-action` forment le second niveau.
- **Composants** : boutons en pilule (`--rayon-pilule`), style dédié pour `.bouton-coeur`, état actif de la pagination (`.actions a.actif`, lié au `aria-current="page"` déjà présent dans le template), zébrage subtil des tableaux, ombre légère de l'en-tête, bordure affirmée au survol des cartes.
- **Accessibilité conservée** : cibles tactiles ≥ 44 px (`--cible-min`), focus visible, contrastes WCAG AA vérifiés par calcul (texte ≥ 4,5:1, composants ≥ 3:1), y compris pour les nouveaux couples de couleurs introduits.
- **Responsive** : breakpoint unique 640 px conservé, padding du hero réduit sur petit écran.
- **Variables** : aucune variable nouvelle ; toutes les règles réutilisent les variables `:root` existantes.

Le détail des modifications, des commandes exécutées et de leurs résultats réels figure dans le [document de livraison](../LIVRAISON.md) (§9).

## Démarrage

Prérequis : Docker avec Docker Compose.

1. Depuis le dossier `Projet`, construire les conteneurs et ouvrir celui de l'application :

```bash
docker compose up -d --build
docker exec -it symfony_app bash
cd /var/www/apptuteur
composer install
```

2. Dans `apptuteur/.env.local` (non versionné), configurer la connexion depuis le conteneur :

```bash
DATABASE_URL="mysql://USER:MOT_DE_PASSE@db:3306/symfony_db?serverVersion=VERSION_MYSQL&charset=utf8mb4"
```

Remplacer les identifiants par ceux des variables `MYSQL_*` du service `db`. L'hôte doit être `db`, nom du service Compose, et non `127.0.0.1`. Aligner `VERSION_MYSQL` sur la version retournée par la requête SQL `SELECT VERSION()`.

3. Toujours dans `/var/www/apptuteur`, initialiser la base et les données de démonstration :

```bash
php bin/console doctrine:database:create --if-not-exists
php bin/console doctrine:migrations:migrate
php bin/console app:charger-profils
```

L'application est disponible sur <http://localhost:8000>, phpMyAdmin sur <http://localhost:8081>.

La commande `app:charger-profils` est idempotente : elle charge 10 profils majeurs répartis sur Brest, Rennes et Quimper, sans doublon si on la relance. Le fichier `.env` est versionné et limité aux valeurs de développement ; `.env.local` est non versionné et reçoit la configuration locale. Ne pas utiliser `docker compose down -v`, qui supprimerait les données.

## Vérifications

Dans le conteneur `symfony_app`, depuis `/var/www/apptuteur`, lancer les contrôles statiques :

```bash
composer validate --no-check-publish
php bin/console lint:twig templates
php bin/console lint:yaml config
php bin/console lint:container
php bin/console doctrine:schema:validate
```

Pour les tests fonctionnels, définir `TEST_ADMIN_DATABASE_URL` avec un compte MySQL autorisé à administrer uniquement les bases jetables, puis lancer :

```bash
export TEST_ADMIN_DATABASE_URL="mysql://USER_ADMIN:MOT_DE_PASSE@db:3306/symfony_db"
bash tests/run-functional.sh
```

Le script résout un nom unique avec le suffixe Doctrine de l'environnement `test`, refuse toute base existante, crée un fichier de propriété à jeton aléatoire dans `var/`, vérifie la connexion, applique les migrations et supprime la base et son fichier même en cas d'échec. Sans `TEST_ADMIN_DATABASE_URL`, il s'arrête avant toute création.

Ne pas lancer `php vendor/bin/phpunit` sans la configuration du script : `DatabaseTestCase` exige le nom attendu et un fichier de propriété valide, puis vérifie la base connectée avant tout `TRUNCATE`. L'outil `database-tool.php drop` exige également cette preuve avant toute suppression.

## Dépannage

- **HTTP 500 « SQLSTATE[42S02] … Table 'symfony_db.blocage' doesn't exist »** sur « Découvrir », une fiche profil ou l'envoi d'un cœur après choix d'un profil : la migration `Version20261229160922` (table `blocage`) n'est pas appliquée sur la base configurée, alors que le code l'interroge sur les branches qui atteignent ces requêtes. Dans le conteneur, depuis `/var/www/apptuteur` : `php bin/console doctrine:migrations:migrate`, puis vérifier que `php bin/console doctrine:schema:validate` affiche « The database schema is in sync with the mapping files ». Constat établi le 29/12/2026 : mapping et 4 migrations validés sur base jetable par la suite complète (35 tests, 394 assertions, exécutés le 29/12/2026) ; la base locale était en retard sur les migrations.

## Routes

Sortie de `php bin/console debug:router`, hors route interne `_preview_error` :

| Nom | Méthode | Chemin | Rôle |
|---|---|---|---|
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
| `profil_decouvrir` | GET | `/decouvrir` | Profils filtrés par ville et âge, paginés par 6 avec `?page=` |
| `coeur_envoyer` | POST | `/profils/{id}/coeur` | Envoyer un cœur et détecter un match réciproque |
| `coeur_mes_coeurs` | GET | `/mes-coeurs` | Matchs triables par `tri=date` ou `tri=pseudo`, cœurs envoyés et reçus |
| `coeur_retirer` | POST | `/coeurs/{id}/retirer` | Retirer un cœur envoyé par le profil courant |
| `stats_index` | GET | `/statistiques` | Compteurs et classements |

## Choix d'implémentation

- Formulaires manuels comme demandé dans les TP ; tous les POST sont protégés par un jeton CSRF. Les traitements valides suivent le motif Post/Redirect/Get avec messages flash ; en cas d'erreur de validation, le formulaire est rendu directement avec ses erreurs et sans écriture.
- Le profil courant est un outil de démonstration, pas une authentification : son identifiant et son pseudo sont conservés en session, puis le profil est rechargé en base à partir de l'identifiant pour vérifier qu'il existe et reste actif.
- `Coeur` relie un émetteur et un destinataire par deux relations `ManyToOne` obligatoires, avec une contrainte d'unicité sur le couple et `onDelete: CASCADE` sur les deux jointures.
- `Blocage` relie un bloqueur et un profil bloqué par deux relations obligatoires, avec unicité du couple et suppressions en cascade. Le blocage est orienté : la cible disparaît du « Découvrir » du bloqueur et ne peut plus lui envoyer de cœur, sans interdire le trajet inverse.
- L'envoi d'un cœur refuse l'auto-envoi, les doublons, les profils absents ou inactifs et le trajet d'un profil bloqué vers son bloqueur ; l'existence d'un cœur inverse déclenche le message de match.
- Les collisions d'unicité concurrentes (cœur, pseudo, blocage) sont confirmées avec un gestionnaire Doctrine réinitialisé ; les autres erreurs SQL sont relancées. Les profils liés aux cœurs sont chargés par jointure et les exclusions de « Découvrir » sont récupérées en une requête.
- « Mes cœurs » présente les matchs (trouvés par auto-jointure des cœurs réciproques), les envois et les réceptions. Les matchs peuvent être triés par date ou par pseudo avec `tri` et `dir`, comparés à des listes blanches ; le tri initial reste la date décroissante. Le retrait vérifie l'émetteur côté serveur, pas seulement l'affichage du bouton.
- « Découvrir » exclut le profil courant, les destinataires déjà contactés et les profils bloqués ; les filtres d'âge sont convertis en bornes sur `dateNaissance`, car l'âge est calculé en PHP et n'est pas stocké. Les résultats sont paginés par 6 avec `setFirstResult()` et `setMaxResults()` ; les liens de page conservent ville et âges, et une page invalide ou trop grande est bornée.
- Les tris et directions reçus par l'URL (`tri`, `dir`) sont comparés à des listes blanches ; les filtres `ville` et `pseudo` sont liés comme paramètres SQL et les âges validés numériquement ; les cartes tronquent la description à 80 caractères.

## Limites

- Le choix du profil est un outil de démonstration : toute personne peut choisir n'importe quel profil actif.
- Le bonus ne propose ni déblocage ni liste des profils bloqués ; un blocage se retire uniquement par suppression directe en base. La pagination utilise des liens numérotés, sans liens précédent/suivant.
- Les images `mysql:latest` et `phpmyadmin:latest` ne sont pas figées ; adapter `serverVersion` dans `.env.local` si la version du conteneur change.
- `ProfilController` reste dense et `profilCourant()` est dupliqué comme demandé par le sujet ; une factorisation en service n'a pas été réalisée.
- Le pseudo du layout provient de la session : après une désactivation ou un renommage dans une autre session, il peut rester affiché jusqu'à la reconnexion.
- PHP 8.1 est en fin de support depuis le 31/12/2025 ; prévoir une version de PHP soutenue avant toute exposition.
- Les identifiants Compose et l'auto-connexion phpMyAdmin sont destinés au développement local ; ne pas déployer cette configuration sur un réseau non maîtrisé.
- La preuve de propriété des bases de test n’est pas atomique avec `DROP`/`TRUNCATE` : un acteur SQL privilégié concurrent pourrait théoriquement remplacer la base entre les deux (TOCTOU), malgré le nom et le jeton aléatoires.
