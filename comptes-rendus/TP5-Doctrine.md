# TP5 – Bases de données avec Doctrine — Compte rendu historique et addendum final

**Projet :** `apptuteur` (fil conducteur « Affinités ») — **Date d'inspection historique :** 2026-12-29 (UTC), seconde passe intégrant les tests réalisés sur le livrable.
**Environnement constaté lors de l'inspection :** conteneurs Docker en fonctionnement (`symfony_app` PHP 8.1-FPM, `symfony_web` nginx sur le port 8000, `symfony_db` MySQL, phpMyAdmin sur le port 8081), Symfony 6.4.53 (env `dev`).

> **Cadre temporel — à lire avant le corps du rapport.** Le corps de ce document est une inspection pédagogique antérieure au nettoyage `92d2270` et aux derniers ajouts du projet. Ses nombres de migrations, listes de routes et de fichiers, ainsi que ses références à `TuteurProvider`, décrivent cet instantané. Dans le livrable actuel, `TuteurProvider` et les contrôleurs des TP précédents ont été retirés, tandis que l'entité `Coeur` et une troisième migration ont été ajoutées pour Affinités. Les explications Doctrine sur `Profil` demeurent la réponse au TP5 ; l'addendum final, en fin de document, fait foi pour les compteurs et l'arborescence actuels.

## Addendum ultérieur — application TP5 autonome

Le code du TP5 est livré dans [`TP5/apptuteur`](../../TP5/apptuteur/README.md), hors de `Projet/apptuteur`. Il contient uniquement le périmètre du PDF : entité `Profil`, repository, commande de quatre profils, CRUD avec validation et CSRF, vues Twig et deux migrations. `Coeur`, les matchs, la connexion de démonstration, les statistiques et « Découvrir » en sont exclus.

Vérification indépendante exécutée sur une copie temporaire : installation Composer avec l'image fournie et avec le Dockerfile livré, deux migrations rejouées sur base vide, schéma Doctrine synchronisé, quatre profils conservés après quatre chargements successifs, lints PHP/Twig/YAML/conteneur et routes conformes. Les validations, le CRUD, l'échappement HTML et les refus CSRF 403 sans écriture ont également été exercés. La configuration Compose est valide avec l'application sur le port 8012 et phpMyAdmin sur 8092. Aucun `vendor/` ni `var/` n'est livré.

**Méthode et libellés de preuve** (texte uniquement) :

- **[Vérifié]** : résultat obtenu par les commandes de lecture et requêtes HTTP sans écriture exécutées pendant l'inspection.
- **[Preuve livrable]** : test exécuté sur le livrable pendant l'implémentation, résultat rapporté et intégré ici ; recoupé avec l'état final lorsque c'est possible.
- **[Code]** : fait établi par la lecture du code source, non rejoué dynamiquement.
- **[Attendu]** : comportement documenté, non observé.

Aucune modification de code, de configuration ou de données n'a été faite pendant l'inspection. Les seules commandes à effet potentiel ont été exécutées dans des conditions garantissant l'absence d'écriture (jeton CSRF volontairement invalide ; commande de chargement rejouée alors que tous les pseudos existent déjà), avec contrôle de l'état de la base avant/après.

---

## Étape 0 : Reprise de l'environnement et installation

### 1. Service `db` du `docker-compose.yml`

Fichier lu : `Projet/docker-compose.yml`. **[Vérifié]**

| Élément | Valeur dans le Compose |
|---|---|
| Image / conteneur | `mysql:latest` / `symfony_db` |
| Base (`MYSQL_DATABASE`) | `symfony_db` |
| Utilisateur (`MYSQL_USER`) | `user` |
| Mot de passe (`MYSQL_PASSWORD`) | `password` |
| Mot de passe root | `root` |
| Volume | `db_data:/var/lib/mysql` (données persistantes) |
| Port | 3306 interne au réseau Docker (non publié sur l'hôte) |

Version réelle du serveur, mesurée par `SELECT VERSION();` dans le conteneur : **26.7.0** **[Vérifié]**. L'image est référencée par le tag mobile `latest` : la version n'est pas figée dans le Compose (réserve maintenue, voir points non vérifiés). Les identifiants n'ont pas été modifiés, conformément à la consigne.

Autres services : `app` (build du `Dockerfile` `php:8.1-fpm` + extension `pdo_mysql`, conteneur `symfony_app`, volume `.:/var/www`), `webserver` (`nginx:alpine`, port `8000:80`, conteneur `symfony_web`), `phpmyadmin` (port `8081:80`, `PMA_HOST=db`).

### 2. Configuration de `DATABASE_URL` : deux fichiers, deux rôles

**[Vérifié]** La configuration repose désormais sur deux fichiers complémentaires :

- **`apptuteur/.env.local` — surcharge locale non versionnée.** Le fichier existe et contient :

  ```dotenv
  # Surcharge locale non versionnée pour le service MySQL du Compose.
  DATABASE_URL="mysql://user:password@db:3306/symfony_db?serverVersion=26.7.0&charset=utf8mb4"
  ```

  Son rôle est de porter la configuration propre à la machine locale : identifiants réels du Compose et **`serverVersion=26.7.0` épinglé à la version réellement utilisée** (26.7.0 mesuré par `SELECT VERSION()`), comme le demande le sujet. Selon les règles Dotenv de Symfony, `.env.local` est chargé après `.env` et **prime** sur lui. Il est bien **ignoré par Git** : `git check-ignore -v .env.local` répond `apptuteur/.gitignore:3:/.env.local`, et `git ls-files` ne liste que `.env` et `.env.dev`. La consigne « Ne versionnez pas .env.local » est donc respectée.

- **`apptuteur/.env` — valeur de développement versionnée pour un clone propre.** Il conserve (ligne 29) :

  ```dotenv
  DATABASE_URL="mysql://user:password@db:3306/symfony_db?charset=utf8mb4"
  ```

  sans `serverVersion`. Son rôle est de fournir une **URL MySQL de développement par défaut**, commitée avec le projet : sur un clone propre (sans `.env.local`), Doctrine détecte la version du serveur à la première connexion. Les identifiants qu'elle contient sont ceux, non sensibles, de l'environnement Docker local de développement.

Les deux URL ciblent le service `db`, nom du service MySQL résolu par le réseau Docker interne ; depuis le conteneur PHP, `localhost` désignerait le conteneur PHP lui-même, d'où l'usage de `db`. **[Vérifié]** `doctrine:schema:validate` reste concluant avec la surcharge `.env.local` active (mapping OK, schéma synchronisé) : la version épinglée correspond bien au serveur.

### 3. Création de la base, accès et génération

- `php bin/console list doctrine` **[Vérifié]** : répond sous « Symfony 6.4.53 (env: dev, debug: true) » et liste les commandes `doctrine:database:create`, `doctrine:migrations:*`, `doctrine:schema:*`, etc. L'accès à la base est prouvé par les `SELECT` et par `doctrine:schema:validate`.
- `doctrine:database:create --if-not-exists` n'a pas été rejouée pendant l'inspection (commande à effet de création, base déjà existante) ; la base et les tables sont présentes **[Vérifié]**.
- En cas de refus d'accès, la piste indiquée par le sujet est la bonne : vérifier les variables `MYSQL_*` du Compose et les droits de l'utilisateur, sans suppression de volume.

**Génération pendant l'implémentation vs non-rejeu dans le test de clone.** **[Preuve livrable / Code]** `make:migration`, `doctrine:migrations:migrate` et `doctrine:database:create --if-not-exists` ont été exécutés pendant l'implémentation. L'entité `Profil` et la commande `ChargerProfilsCommand` ont été **écrites directement**, sans `make:entity` ni `make:command`. Ces commandes n'ont **pas été rejouées dans le test de clone** : un clone propre s'appuie sur les fichiers versionnés (entité, commande, migrations, `.env`) et reconstruit le schéma en rejouant les migrations.

**Packages installés** **[Vérifié]** (`composer.json` + `config/bundles.php`) : `doctrine/orm ^3.8`, `doctrine/doctrine-bundle ^2.19`, `doctrine/doctrine-migrations-bundle ^3.7`, `symfony/security-csrf 6.4.*`, et en dev `symfony/maker-bundle ^1.67`. Les bundles `DoctrineBundle`, `DoctrineMigrationsBundle` (tous environnements) et `MakerBundle` (dev) sont bien enregistrés.

---

## Séance 1 – Partie 1 : Une classe PHP, une table MySQL

### 1. Entité `Profil` — propriétés et colonnes réelles

`src/Entity/Profil.php` **[Vérifié par lecture + `DESCRIBE profil` en base]** :

| Propriété | Type Doctrine | Colonne réelle en base | Contraintes |
|---|---|---|---|
| `id` | `ORM\Id` + `ORM\GeneratedValue` | `id INT AUTO_INCREMENT` | clé primaire, générée automatiquement (non recréée) |
| `pseudo` | `string`, `length: 50`, `unique: true` | `pseudo VARCHAR(50) NOT NULL` | index unique (voir Q4) |
| `dateNaissance` | `Types::DATE_IMMUTABLE` | `date_naissance DATE NOT NULL` | date sans heure |
| `ville` | `string`, `length: 100` | `ville VARCHAR(100) NOT NULL` | |
| `description` | `Types::TEXT` | `description LONGTEXT NOT NULL` | |
| `dateInscription` | `Types::DATETIME_IMMUTABLE` | `date_inscription DATETIME NOT NULL` | date + heure |
| `actif` | `Types::BOOLEAN` | `actif TINYINT(1) NOT NULL` | |
| `accroche` | `string`, `length: 120`, `nullable: true` | `accroche VARCHAR(120) DEFAULT NULL` | ajout de l'exercice facultatif 1 |

Toutes les propriétés demandées sont obligatoires (`NOT NULL`), sauf `accroche` qui est volontairement nullable.

### 2. Rôle des deux fichiers

**[Code]** `src/Entity/Profil.php` : classe métier persistante. L'attribut `#[ORM\Entity(repositoryClass: ProfilRepository::class)]` la déclare comme entité Doctrine et la lie à son repository ; `#[ORM\Id]`/`#[ORM\GeneratedValue]` marquent la clé primaire auto-générée ; chaque `#[ORM\Column(...)]` associe une propriété à une colonne (type, longueur, unicité, nullabilité). Les getters/setters forment l'API d'accès aux données.

`src/Repository/ProfilRepository.php` : classe `ServiceEntityRepository` construite avec le `ManagerRegistry` et `Profil::class`. C'est le point d'accès aux requêtes : elle hérite de `find()`, `findBy()`, `findOneBy()`… et ajoute la méthode métier `rechercher()` (QueryBuilder, séance 2). Elle est injectable dans les contrôleurs et les commandes.

### 3. Initialisation à la construction

**[Code]** Le constructeur demandé est présent à l'identique dans `Profil` :

```php
public function __construct()
{
    $this->dateInscription = new \DateTimeImmutable();
    $this->actif = true;
}
```

Tout `new Profil()` reçoit donc une date d'inscription « maintenant » et le statut actif, sans passer par les setters.

### 4. `unique: true` sur `pseudo`

**[Vérifié]** `SHOW INDEX FROM profil;` montre `UNIQ_E6D6B29786CC499D` sur la colonne `pseudo` (`Non_unique = 0`), en plus de la clé primaire.

**Règle imposée par la base :** le SGBD refuse tout doublon de `pseudo`, quelle que soit l'application qui écrit. **Différence avec une vérification PHP :** un contrôle `findOneBy()` suivi d'un `INSERT` n'est pas atomique — deux soumissions simultanées peuvent toutes deux constater « pseudo libre » puis insérer (condition de course) ; la contrainte unique, elle, est évaluée par MySQL au moment de l'écriture et garantit l'unicité même en concurrence. Le contrôle PHP reste utile pour afficher un message d'erreur propre ; la contrainte SQL est le filet de sécurité final.

### 5. Génération et application des migrations

Commandes du sujet : `make:migration`, `doctrine:migrations:migrate`, `doctrine:schema:validate`. Les deux premières **ont été exécutées pendant l'implémentation** **[Preuve livrable]** et n'ont pas été rejouées pendant l'inspection ; leurs effets sont observables **[Vérifié]** :

- deux fichiers dans `migrations/` : `Version20261229103141.php` (création de la table) et `Version20261229103846.php` (ajout d'`accroche`) ;
- `php bin/console doctrine:schema:validate` -> **`[OK] The mapping files are correct.`** et **`[OK] The database schema is in sync with the mapping files.`** ;
- `php bin/console doctrine:migrations:status` -> 2 migrations exécutées, 0 nouvelle, « Already at latest version ».

### 6. Observation dans phpMyAdmin (faite en SQL direct)

**[Vérifié]** via `DESCRIBE profil`, `SHOW INDEX FROM profil` et `SELECT * FROM doctrine_migration_versions` (phpMyAdmin graphique n'a pas été ouvert, voir points non vérifiés) :

- `dateNaissance` et `dateInscription` sont devenues **`date_naissance`** et **`date_inscription`** (snake_case). Cause : `naming_strategy: doctrine.orm.naming_strategy.underscore_number_aware` dans `config/packages/doctrine.yaml`.
- Index unique `UNIQ_E6D6B29786CC499D` sur `pseudo` : repéré (voir Q4).
- Table de suivi **`doctrine_migration_versions`** (colonnes `version`, `executed_at`, `execution_time`) contenant les deux versions, exécutées le `2026-12-29 10:57:38`.

### 7. Générer une migration != l'exécuter

**[Code + Vérifié]** `make:migration` compare le mapping des entités au schéma actuel de la base et **écrit un fichier PHP** (`up()`/`down()`) dans `migrations/` : la base n'est pas touchée. `doctrine:migrations:migrate` **exécute** le `up()` des versions pas encore enregistrées dans `doctrine_migration_versions`, puis marque ces versions comme exécutées.

**Non, modifier `Profil.php` ne suffit pas** à modifier une table existante : tant qu'aucune migration n'a été générée *puis appliquée*, le schéma en base reste inchangé. Preuve dans ce projet : l'ajout de la propriété `accroche` dans l'entité a nécessité une seconde migration (`Version20261229103846` : `ALTER TABLE profil ADD accroche VARCHAR(120) DEFAULT NULL`) pour que la colonne existe réellement.

### 8. Afficher un âge sans le stocker

**[Code]** `Profil::getAge(): int` est présente, **sans aucun attribut `ORM\Column`** : elle n'est associée à aucune colonne. Elle calcule `$this->dateNaissance->diff(new \DateTimeImmutable('today'))->y`, avec une garde `LogicException` si la date de naissance est nulle.

**Cohérence vérifiée** **[Vérifié]** : Lune29, née le 1998-05-12, affiche « 28 ans » dans le HTML au 2026-12-29.

**Pourquoi stocker la date de naissance plutôt que l'âge :** l'âge est une donnée *dérivée* qui change avec le temps ; le stocker le figerait (faux dès le prochain anniversaire) et empêcherait le contrôle de majorité. La date de naissance est la donnée source ; l'âge se calcule à la volée.

**Notation Twig :** `{{ profil.age }}` — l'opérateur point de Twig résout `getAge()` (comme `{{ profil.pseudo }}` résout `getPseudo()`).

---

## Séance 1 – Partie 2 : Enregistrer puis relire des objets

### 1. La commande `app:charger-profils`

**[Code]** `src/Command/ChargerProfilsCommand.php`, écrite directement dans le projet : attribut `#[AsCommand(name: 'app:charger-profils', description: 'Charge dix profils fictifs majeurs sans créer de doublon.')]`, classe `final` héritant de `Command`, constructeur `public function __construct(private readonly EntityManagerInterface $em) { parent::__construct(); }`, méthode `execute(InputInterface $input, OutputInterface $output): int`, imports conformes au sujet. Le repository est obtenu par `$this->em->getRepository(Profil::class)`.

**Écarts avec le listing du sujet (assumés par le projet) :** le jeu de données contient **10 profils** au lieu de 4 (les 4 du sujet + 6 autres, tous majeurs, 3 villes), chacun avec une **accroche** (5ᵉ valeur du tableau) ; les setters sont chaînés ; un compteur `$ajoutes` est incrémenté et le message final est `sprintf('%d profil(s) ajouté(s).', $ajoutes)` au lieu de « Profils enregistrés. ». Le principe demandé (test d'existence, `persist()` dans la boucle, `flush()` unique) est respecté.

### 2. Pourquoi la commande n'ajoute pas deux fois les mêmes profils

**[Code]** Pour chaque ligne : `if ($repo->findOneBy(['pseudo' => $pseudo]) !== null) { continue; }` — un pseudo déjà présent en base est ignoré. La contrainte unique SQL (Q4) garantit en dernier recours l'absence de doublon.

**[Vérifié]** Exécution réelle de `php bin/console app:charger-profils` pendant l'inspection, alors que les 10 pseudos existent déjà :

```
0 profil(s) ajouté(s).
```

Empreinte MD5 du contenu complet de la table (`id, pseudo, date_naissance, ville, description, date_inscription, actif, accroche`) **identique avant et après** (`a76423aa8c5c4bdddf3ed39376a457d2`) et `COUNT(*) = 10` : la commande est bien **idempotente** (rejouable sans effet).

### 3. Observation de l'identifiant autour de `persist()` et `flush()`

**[Preuve livrable]** Un test direct a été réalisé avec un script chargeant la configuration par **Dotenv**, sur un profil d'« Observation », en mesurant `getId()` à trois instants :

| Instant de mesure | `getId()` |
|---|---|
| Avant `persist()` | `NULL` |
| Après `persist()`, avant `flush()` | `NULL` |
| Après `flush()` | **id 12** |

La ligne d'observation a ensuite été supprimée. **[Vérifié à l'inspection]** aucun profil « Observation » ne subsiste en base (0 ligne) et les 10 profils initiaux (ids 1 à 10) sont intacts.

**Explication :** `persist()` ne déclenche aucun `INSERT` — l'identifiant reste `NULL` car l'auto-incrément est attribué par MySQL au moment de l'insertion. `flush()` exécute l'`INSERT`, MySQL attribue l'id (12 ici) et Doctrine le reporte dans l'objet. Un seul `flush()` en fin de boucle enregistre toutes les entités préparées.

**À retenir :** `persist()` signale une nouvelle entité à Doctrine (elle passe à l'état *managed*, insertion planifiée dans l'UnitOfWork) ; `flush()` synchronise l'UnitOfWork avec la base (exécution des `INSERT`/`UPDATE`/`DELETE` nécessaires).

---

## Séance 1 – Partie 3 : Des profils dans les vues Twig

### 1–2. Contrôleur et liste

**[Code]** `src/Controller/ProfilController.php` hérite de `AbstractController` avec les imports demandés. Route : `#[Route('/profils', name: 'profil_index', methods: ['GET'])]`.

La version actuelle de `index()` injecte `Request` et `ProfilRepository` et appelle `$repo->rechercher($ville, $pseudo, $tri, $dir)` (évolution de la séance 2) au lieu du `findBy()` initial. **Sans critère**, `rechercher('', '', 'pseudo', 'ASC')` applique `actif = true` + tri `pseudo ASC`, ce qui est équivalent au `findBy(['actif' => true], ['pseudo' => 'ASC'])` du sujet.

**[Vérifié]** `GET /profils` -> **HTTP 200**, liste triée par pseudo : Boreale, CapHorne, Escapade, Etoile, Kauna, Lune29, Maree29, Nomade, Pixel35, Soline42 (10 profils actifs).

### 3. Templates

**[Code]** `templates/profil/index.html.twig` étend `base.html.twig`, affiche un lien « Nouveau profil », le formulaire de recherche GET, les liens de tri, puis une boucle `{% for profil in profils %}` avec `{% else %}` -> `<p>Aucun profil.</p>`, et inclut la carte par `{{ include('profil/_carte.html.twig', {profil: profil}) }}`.

`templates/profil/_carte.html.twig` : `<article class="carte">` avec `profil.pseudo`, `profil.age` (âge calculé), `profil.ville` et un lien « Voir le profil » vers `path('profil_show', {id: profil.id})`.

Le menu « Profils » est présent dans `templates/base.html.twig` (`path('profil_index')`, classe `actif` sur les routes `profil_*`).

### 4–5. Fiche détail et tests d'identifiants

**[Code]** `#[Route('/profils/{id<\d+>}', name: 'profil_show', methods: ['GET'])]` — `show(int $id, ProfilRepository $repo)` charge le profil via `find($id)` dans la méthode privée `trouverProfil()`, qui lève `createNotFoundException('Profil introuvable.')` si le profil est absent **ou inactif**. La contrainte `\d+` évite tout conflit avec `/profils/nouveau`.

**[Vérifié]**

| Requête | Résultat |
|---|---|
| `GET /profils/1` | HTTP 200 — fiche complète |
| `GET /profils/999` (identifiant absent) | HTTP **404** |
| `GET /profils/abc` | HTTP **404** (la contrainte `\d+` fait échouer le routage ; pas d'erreur 500) |

`templates/profil/show.html.twig` **[Vérifié au rendu]** : carte du profil, section « Présentation » avec accroche (si présente) et description complète, date d'inscription formatée par le filtre `date` : `{{ profil.dateInscription|date('d/m/Y à H:i') }}` -> rendu réel « **29/12/2026 à 10:57** », lien « Retour à la liste », lien « Modifier » et formulaires POST « Désactiver » / « Supprimer définitivement » avec jetons CSRF propres.

### 6. Comparaison historique avec `TuteurProvider` (fichier retiré du livrable actuel)

**[Code — instantané historique]** Dans la version inspectée, `src/Service/TuteurProvider.php` retournait des **tableaux PHP associatifs** (`findAll(): array`, `find(int $id): ?array`) lus dans une constante de classe — aucune base, aucune persistance. `ProfilRepository` retourne, lui, des **objets** `Profil` hydratés par Doctrine depuis MySQL.

On peut néanmoins écrire `profil.pseudo` dans Twig dans les deux cas car l'opérateur point est polymorphe : sur un tableau, il lit la **clé** `'pseudo'` ; sur un objet, il appelle le **getter** `getPseudo()` (ou `isPseudo()`/`hasPseudo()`, ou une propriété publique). La syntaxe est uniforme, mais la nature des données diffère : tableau en mémoire vs objet métier persistant.

### Point d'arrêt – fin de la séance 1

- Base : **10 profils** (la commande du projet en charge 10 ; le sujet en décrivait 4) **[Vérifié]** ;
- `/profils` affiche une liste triée **[Vérifié]** ; chaque fiche est accessible **[Vérifié]** ; identifiant absent -> 404 **[Vérifié]**.
- **Redémarrage complet des conteneurs** **[Preuve livrable]** : **10 profils avant, 10 profils après**, `GET /profils` -> **HTTP 200**, **zéro ligne « Observation » restante**. **[Vérifié à l'inspection]** `GET /profils` -> 200 avec 10 cartes ; base : 10 lignes, toutes actives, ids 1 à 10 avec leurs `date_inscription` initiales (2026-12-29 10:57:39). La persistance repose sur le volume `db_data` et le SGBD, pas sur la mémoire du processus PHP : les données survivent à l'arrêt et à la relance.

---

## Séance 2 – Partie 4 : Créer un profil depuis un formulaire

### 4.1 – Préparation

1. **[Vérifié]** `symfony/security-csrf` est installé (`composer.json` : `"symfony/security-csrf": "6.4.*"`).
2. **[Vérifié]** `config/packages/framework.yaml` contient, sous `framework:` : `csrf_protection: true` et une section `session:` active (`handler_id: null`, `cookie_samesite: lax`) — sans duplication de clés.
3. **[Code]** Route `#[Route('/profils/nouveau', name: 'profil_nouveau', methods: ['GET', 'POST'])]` sur `nouveau(Request $request, ProfilRepository $repo, EntityManagerInterface $em)`. `debug:router` **[Vérifié]** confirme les routes distinctes `profil_show` (`/profils/{id}`, GET) et `profil_nouveau` (`/profils/nouveau`, GET|POST) : la contrainte numérique `\d+` de la route de détail évite le conflit avec « nouveau ».

### 4.2 – Template du formulaire

**[Code]** `templates/profil/formulaire.html.twig` reprend le gabarit du sujet : `titre`, boucle sur `erreurs`, `<form method="post" action="{{ path(action, parametres) }}">`, champ caché `_token` avec `{{ csrf_token(token_id) }}`, champs `pseudo` (maxlength 50), `dateNaissance` (type date), `ville` (maxlength 100), `description` (textarea) préremplis par `valeurs.*|default('')`, bouton « Enregistrer », retour à la liste. **Ajout du projet :** un champ facultatif `accroche` (maxlength 120).

### 4.3 – Traitement de la soumission

3. **En GET** **[Code + Vérifié]** : `renderFormulaire('Nouveau profil', 'profil_nouveau', [], 'profil_nouveau', [], [])` rend le template avec `titre`, `valeurs = []`, `erreurs = []`, `action = profil_nouveau`, `parametres = []`, `token_id = profil_nouveau`. Le lien « Nouveau profil » est présent dans la liste. `GET /profils/nouveau` -> **HTTP 200**, formulaire avec jeton `_token` rendu.
4. **Contrôle du jeton en POST** **[Code + Vérifié]** : `verifierJeton()` appelle `$this->isCsrfTokenValid($jeton, $request->request->get('_token'))` et lève `createAccessDeniedException('Jeton CSRF invalide.')` si le jeton est incorrect — avant toute écriture. Test réel : `POST /profils/nouveau` avec `_token=jeton-invalide` -> **HTTP 403**, et base inchangée (`COUNT(*) = 10` avant/après, aucune ligne créée).
5. **Validation côté serveur** **[Code]** (`validerProfil()`, privée, mutualisée création/modification) : `trim()` sur chaque champ ; pseudo non vide et <= 50 caractères (`mb_strlen`) ; ville non vide et <= 100 ; description non vide ; accroche <= 120 si renseignée ; date contrôlée par `\DateTimeImmutable::createFromFormat('!Y-m-d', $valeur)` **puis** vérification de `getLastErrors()` (warnings/errors) **et** de l'identité `$date->format('Y-m-d') === saisie` — ce double contrôle refuse les dates normalisées silencieusement (ex. 30 février) ; majorité : refus si `$date > (new \DateTimeImmutable('today'))->modify('-18 years')` (ce qui refuse aussi les dates futures) ; unicité : `findOneBy(['pseudo' => ...])` -> erreur « Ce pseudo est déjà utilisé. » si le pseudo existe et appartient à un autre profil.
6. **Erreurs / succès** **[Code]** : en cas d'erreurs, le même template est rendu avec les valeurs saisies et les messages (formulaire prérempli) ; sinon `new Profil()` + `hydraterProfil()` (setters ; `accroche` passée à `null` si vide), `persist()`, `flush()`, `addFlash('success', 'Le profil a été créé.')`, puis `redirectToRoute('profil_show', ['id' => $profil->getId()])`.
7. **Tests POST réels sur le livrable** **[Preuve livrable]** :

| Cas testé | Résultat observé |
|---|---|
| Jeton CSRF invalide | **403**, aucune écriture |
| Personne mineure | **Refusée** côté serveur |
| Pseudo dupliqué | **Refusé**, formulaire réaffiché avec les valeurs saisies |
| Description vide | **Refusée** côté serveur |
| Création valide A | **Une ligne créée, id 13** |
| Création valide B | **Une ligne créée, id 14** |

**[Vérifié à l'inspection]** le cas CSRF invalide a été rejoué pendant l'inspection (403, base strictement inchangée) ; après le nettoyage final, la base compte **10 profils actifs**, sans ligne A, B ou Observation. **[Attendu]** le rechargement de la page après une création réussie n'a pas été rejoué isolément : la redirection vers `profil_show` après le POST (motif Post/Redirect/Get) fait qu'actualiser la page finale rejoue un GET, pas le POST -> pas de second profil créé. La contrainte unique en base reste nécessaire en cas de soumissions simultanées (condition de course sur `findOneBy`, voir Q4 de la partie 1).

---

## Séance 2 – Partie 5 : Modifier un objet existant

1. **[Code]** `#[Route('/profils/{id<\d+>}/modifier', name: 'profil_modifier', methods: ['GET', 'POST'])]` sur `modifier(int $id, Request $request, ProfilRepository $repo, EntityManagerInterface $em)`. Le profil est chargé par `trouverProfil()` (404 si absent ou inactif). Le lien « Modifier » figure sur la fiche (`show.html.twig`).
2. **En GET** **[Code + Vérifié]** : réutilisation de `formulaire.html.twig` avec `valeurs` construites depuis les getters, `dateNaissance` formatée par `format('Y-m-d')`, `action = profil_modifier`, `parametres = ['id' => $id]`, `token_id = 'profil_modifier_'.$id`. Test réel : `GET /profils/1/modifier` -> **HTTP 200**, `action="/profils/1/modifier"`, champs préremplis : `Lune29`, `1998-05-12`, `Brest`, accroche « Toujours partante pour un bon film. », description « Cinéma et randonnée. ».
3. **En POST** **[Code]** : vérification du jeton dédié `profil_modifier_{id}`, puis reprise de `validerProfil($request, $repo, $profil)` — pour l'unicité du pseudo, le résultat de `findOneBy()` est **autorisé s'il correspond au profil en cours** (`$existant->getId() !== $profilCourant->getId()` sinon erreur). L'objet chargé est modifié par ses setters via `hydraterProfil()`.
4. **Flush seul** **[Code]** : seul `$em->flush()` est appelé, puis flash « Le profil a été modifié. » et redirection vers la fiche.

**Pourquoi ne pas créer un nouvel objet `Profil` ? Pourquoi `persist()` est-il inutile ?** **[Code]** L'objet retourné par `find()` est déjà à l'état *managed* : l'EntityManager le suit (identity map + suivi des changements) et `flush()` compare ses propriétés pour générer le `UPDATE` correspondant. Créer un nouvel objet avec le même id romprait cette identité (risque d'`INSERT` indu ou d'erreur), et `persist()` ne sert qu'à faire passer une **nouvelle** entité à l'état *managed* — sans objet pour une entité déjà gérée.

**[Preuve livrable]** la modification a été testée effectivement : **ville et accroche modifiées**, avec **id et `date_inscription` conservés** après relecture en base. **[Code]** `hydraterProfil()` ne touche ni à l'id ni à `dateInscription` — le résultat observé est cohérent avec le code : la modification conserve le même identifiant et la date d'inscription initiale.

**Messages flash** **[Vérifié]** : `base.html.twig` affiche `app.flashes('success')` et `app.flashes('error')` dans `<main>`.

---

## Séance 2 – Partie 6 : Rechercher avec le QueryBuilder

1. **[Code + Vérifié]** Au-dessus de la liste, `index.html.twig` contient un formulaire **GET** avec les champs `ville` et `pseudo` (ainsi que `tri`/`dir` en champs cachés), un bouton « Rechercher » et un lien « Réinitialiser ». Une valeur vide signifie « aucun filtre » (conditions conditionnelles dans `rechercher()`). Les critères restent affichés : `value="{{ ville }}"` / `value="{{ pseudo }}"` — après `GET /profils?ville=Brest&pseudo=Lune`, le HTML rendu contient bien `value="Brest"` et `value="Lune"`.
2. **[Code]** `ProfilRepository::rechercher(string $ville, string $pseudo, string $tri = 'pseudo', string $direction = 'ASC'): array` : `createQueryBuilder('p')`, `andWhere('p.actif = :actif')->setParameter('actif', true)`, `orderBy(...)` ; si `$ville !== ''` -> `andWhere('p.ville = :ville')->setParameter('ville', $ville)` ; si `$pseudo !== ''` -> la partie « à compléter » du sujet est implémentée : `andWhere('p.pseudo LIKE :pseudo')->setParameter('pseudo', '%'.$pseudo.'%')`. Résultat : `$qb->getQuery()->getResult()`.
3. **[Code]** `index()` injecte aussi `Request`, récupère les critères avec `$request->query->get(...)`, applique `trim()`, appelle `rechercher()` et passe les critères à Twig pour réaffichage.
4. **Tests réels** **[Vérifié]** :

| Requête | Résultat observable |
|---|---|
| `GET /profils` (aucun critère) | 10 profils, tri pseudo ASC |
| `GET /profils?ville=Brest` | Boreale, Kauna, Lune29, Maree29 |
| `GET /profils?pseudo=29` | Lune29, Maree29 (LIKE `%29%`) |
| `GET /profils?ville=Brest&pseudo=Lune` | **Lune29 seul** — les deux critères se cumulent (`andWhere`) |
| `GET /profils?ville=Inexistante` | message « **Aucun profil.** » (bloc `else` du `for`) |

5. **Pourquoi `setParameter()` plutôt que concaténer ? Que représentent `p` et `p.ville` ? Où le filtrage s'exécute-t-il ?** **[Code]**
   - `setParameter()` **lie une valeur** à un paramètre nommé : la valeur est transmise séparément de la requête (mécanisme de requête préparée), ce qui neutralise toute injection SQL par la saisie. Concaténer la saisie dans le DQL permettrait de modifier la structure de la requête.
   - `p` est un **alias DQL désignant l'entité `Profil`** (pas une table SQL) ; `p.ville` est une **propriété de l'entité** (pas directement une colonne — la correspondance propriété -> colonne, ex. `dateNaissance` -> `date_naissance`, est assurée par le mapping).
   - Le filtrage **s'exécute dans MySQL** : le QueryBuilder construit du DQL, traduit en SQL exécuté par le SGBD ; `getResult()` ramène les lignes, hydratées en objets `Profil`. Seule la *construction* de la requête a lieu en PHP.

---

## Vérification : le prototype est-il fonctionnel ?

| Action du sujet | Résultat attendu | Statut |
|---|---|---|
| Relancer le serveur Symfony | Profils toujours présents | **Vérifié** **[Preuve livrable + inspection]** : redémarrage complet des conteneurs, 10 profils avant et après, `/profils` -> 200 ; à l'inspection, 10 lignes actives en base |
| Consulter un identifiant absent | HTTP 404 | **Vérifié** : `/profils/999` -> 404, `/profils/abc` -> 404 |
| Créer un profil valide puis actualiser | Une seule ligne supplémentaire | **Vérifié** **[Preuve livrable]** : création A/B puis deux GET successifs sur la fiche, une seule ligne conservée (PRG sans doublon) |
| Réutiliser un pseudo | Erreur affichée, formulaire prérempli | **Vérifié** **[Preuve livrable]** : pseudo dupliqué refusé, formulaire réaffiché avec les valeurs |
| Soumettre une date future ou un mineur | Refus côté serveur | **Vérifié** **[Preuve livrable]** : mineur et date future (2999-01-01) refusés sans écriture |
| Modifier une ville | Même identifiant, nouvelle ville après relecture | **Vérifié** **[Preuve livrable]** : ville et accroche modifiées, id et `date_inscription` conservés |
| Filtrer sur Brest et Lune | Le profil Lune29 avec les données initiales | **Vérifié** : seul Lune29 affiché |
| Modifier le jeton CSRF avant soumission | HTTP 403, aucune écriture | **Vérifié** : 403 sans écriture sur `nouveau` et `desactiver` (inspection) ; également observé avant la suppression **[Preuve livrable]** |
| Chercher une ville inexistante | Message « Aucun profil » | **Vérifié** : « Aucun profil. » affiché |

Commandes de fin de séance **[Vérifié]** : `doctrine:schema:validate` -> mapping OK + schéma synchronisé (y compris avec la surcharge `.env.local`) ; `debug:router` -> chaque route `profil_*` possède un nom et les bonnes méthodes (`profil_index` GET, `profil_show` GET, `profil_nouveau` GET|POST, `profil_modifier` GET|POST, `profil_desactiver` POST, `profil_supprimer` POST).

**À conserver pour la suite** **[Vérifié]** : code, migrations (2 fichiers versionnés) et configuration Docker sont en place. `.env.local` existe, est **ignoré par Git** et porte l'URL locale avec `serverVersion=26.7.0` ; `.env` versionné conserve l'URL MySQL de développement sans `serverVersion` pour un clone propre. Un redémarrage complet des conteneurs a été effectué dans le cadre des tests **[Preuve livrable]** ; à l'inspection, les conteneurs sont en fonctionnement et le volume `db_data` est préservé (pas de `docker-compose down -v`).

---

## Pour aller plus loin – exercices facultatifs

### 1. Une seconde migration (`accroche`)

**[Vérifié]** Propriété `#[ORM\Column(length: 120, nullable: true)] private ?string $accroche` avec getter/setter dans `Profil` ; migration `Version20261229103846` (`ALTER TABLE profil ADD accroche VARCHAR(120) DEFAULT NULL` / `DROP` en `down()`), exécutée (ligne dans `doctrine_migration_versions`, `migrations:status` : « Already at latest version »). Colonne réelle : `accroche VARCHAR(120) DEFAULT NULL` (`Null = YES` au `DESCRIBE`).

**Profils existants conservés** **[Vérifié]** : les 10 lignes (ids 1 à 10) sont toujours présentes avec leurs données initiales ; la commande les a ensuite renseignées avec une accroche.

**Pourquoi `nullable` facilite cette évolution :** sur une table déjà peuplée, ajouter une colonne `NOT NULL` sans valeur par défaut obligerait MySQL à remplir les lignes existantes et ferait échouer ou alourdir l'`ALTER TABLE`. Avec `NULL`, la colonne s'ajoute immédiatement, les lignes existantes reçoivent `NULL`, et le champ peut être rempli progressivement. Le formulaire (champ facultatif, validation <= 120, `null` si vide) et la fiche (affichage conditionnel) gèrent ce caractère optionnel **[Code]**.

### 2. Désactiver un profil

**[Code]** Route `POST /profils/{id<\d+>}/desactiver` (`profil_desactiver`) : chargement par `trouverProfil()`, jeton CSRF propre `'profil_desactiver_'.$id` vérifié par `verifierJeton()`, puis `$profil->setActif(false); $em->flush();`, flash, redirection vers la liste. Le formulaire POST correspondant, avec `csrf_token('profil_desactiver_' ~ profil.id)`, est sur la fiche (`show.html.twig`).

**[Preuve livrable]** la désactivation a été testée effectivement : **la ligne est conservée en base** (`actif` passe à 0, aucun `remove()`), **la fiche répond 404** (trouverProfil refuse les profils inactifs) et le profil est **masqué dans la liste et la recherche** (`rechercher()` filtre `actif = true`).

**[Vérifié]** `POST /profils/1/desactiver` avec un jeton invalide -> **HTTP 403** et `actif` inchangé : la protection fonctionne sans effet de bord. **[Vérifié à l'inspection]** après le nettoyage final, la base compte 10 profils, tous actifs.

### 3. Supprimer définitivement

**[Code]** Route `POST /profils/{id<\d+>}/supprimer` (`profil_supprimer`) : `find($id)` + 404 si absent, jeton dédié `'profil_supprimer_'.$id`, puis `$em->remove($profil); $em->flush();` -> `DELETE` SQL, flash, redirection liste. Formulaire POST avec jeton propre sur la fiche.

**[Preuve livrable]** la suppression a été testée effectivement, **précédée d'un refus CSRF 403 sans effet** (jeton invalide : le traitement s'arrête avant `remove()`/`flush()`), puis réalisée avec un jeton valide -> ligne supprimée.

**Comparaison avec la désactivation :** la désactivation est un `UPDATE` (`actif = 0`) — ligne conservée, profil masqué, opération réversible ; la suppression est un `DELETE` — ligne détruite définitivement, pseudo à nouveau disponible, opération irréversible.

**Une suppression doit-elle être déclenchée par un simple lien GET ?** Non : un GET peut être déclenché sans intention réelle (préchargement, robots, prévisualisation de liens, rejoué par l'historique) et ne porte pas de jeton CSRF vérifiable. Une action destructive doit exiger une intention explicite : **POST + jeton CSRF propre à l'action**, ce que l'implémentation respecte (`methods: ['POST']`, formulaires avec `_token`).

### 4. Choisir le tri

**[Code]** Double liste blanche :

- dans `index()` : `$tris = ['pseudo' => 'pseudo', 'date' => 'dateInscription']` (le choix reçu est traduit en propriété connue, repli sur `pseudo`) et `in_array($dir, ['asc', 'desc'], true)` (repli sur `asc`) ;
- dans `rechercher()` : `$colonnes = ['pseudo' => 'p.pseudo', 'dateInscription' => 'p.dateInscription']` avec repli, direction validée par `in_array($direction, ['ASC', 'DESC'], true)`, puis `orderBy($colonne, $direction)` et `addOrderBy('p.pseudo', 'ASC')` lorsque le tri principal n'est pas le pseudo (départage stable).

Les liens « Pseudo » / « Date d'inscription » de `index.html.twig` conservent les critères `ville`/`pseudo` et basculent `asc`/`desc`.

**Deux faits complémentaires, tous deux établis :**

- **[Vérifié]** les **fixtures initiales partagent le même horodatage** (`date_inscription = 2026-12-29 10:57:39` pour les 10 profils, insertion groupée par un seul `flush()`) : sur ce jeu, le tri par date est non discriminant et l'ordre visible suit le tri secondaire par pseudo.
- **[Preuve livrable]** le **test ciblé A/B** (créations A id 13 et B id 14, aux **horodatages distincts**) prouve le tri par date : **`date` asc -> A puis B ; `date` desc -> B puis A**.

Ces deux faits sont compatibles : le tri SQL sur `dateInscription` fonctionne correctement ; il est simplement invisible lorsque les valeurs triées sont identiques, le `addOrderBy('p.pseudo')` assurant alors le départage.

**Pourquoi une liste blanche :** `setParameter()` lie des **valeurs**, pas des **identifiants** (noms de propriétés/colonnes, mots-clés `ASC`/`DESC`) qui, eux, sont injectés dans la structure de la requête. Sans liste blanche traduisant les choix reçus en propriétés connues, une saisie du paramètre `tri` pourrait altérer le DQL/SQL généré.

---

## Question de réflexion (vers les API et les services)

**Réutiliser `rechercher()` pour du JSON.** La méthode vit dans le repository et ne dépend ni de Twig, ni de la session, ni de la requête HTTP : un contrôleur API peut injecter `ProfilRepository`, appeler `rechercher($ville, $pseudo, $tri, $dir)` puis retourner un `JsonResponse` après sérialisation des entités (composant Serializer avec groupes de normalisation pour n'exposer que les champs voulus, ou mapping manuel en tableaux). La même méthode alimente ainsi la page HTML et l'endpoint JSON, sans dupliquer la logique de filtrage ; seule la *présentation* change (template Twig vs sérialisation).

**Rôle d'un service de suggestion.** Un service dédié (par exemple `SuggestionProfils`) injectant `ProfilRepository` encapsulerait une règle métier — « proposer d'autres profils actifs de la même ville » — en appelant `rechercher($profil->getVille(), '')`, puis en excluant le profil courant et en limitant le nombre de résultats. Ce service serait réutilisable par plusieurs contrôleurs (page HTML, API JSON) et testable isolément, sans charger les contrôleurs de requêtes DQL.

---

## Annexe — Preuves et commandes

### A. Commandes exécutées pendant l'inspection (lecture seule ou sans écriture contrôlée)

| Commande | Résultat observé |
|---|---|
| `docker ps -a` | `symfony_app`, `symfony_web` (8000), `symfony_db`, phpMyAdmin (8081) : `Up` |
| `cat apptuteur/.env.local` | `DATABASE_URL="mysql://user:password@db:3306/symfony_db?serverVersion=26.7.0&charset=utf8mb4"` |
| `git check-ignore -v .env.local` / `git ls-files` | ignoré via `apptuteur/.gitignore:3:/.env.local` ; seuls `.env` et `.env.dev` sont versionnés |
| `grep DATABASE_URL apptuteur/.env` | ligne 29 : URL sans `serverVersion` (défaut de dev pour clone propre) |
| `mysql … -e "SELECT VERSION();"` (dans `symfony_db`) | `26.7.0` |
| `mysql … -e "SHOW TABLES; DESCRIBE profil; SHOW INDEX FROM profil;"` | tables `profil` + `doctrine_migration_versions` ; colonnes conformes (voir tableau partie 1) ; index `UNIQ_E6D6B29786CC499D` (pseudo) + PRIMARY (id) |
| `mysql … -e "SELECT * FROM doctrine_migration_versions;"` | 2 versions exécutées le 2026-12-29 10:57:38 |
| `mysql … -e "SELECT COUNT(*), SUM(actif), MAX(id) FROM profil;"` | 10 profils, 10 actifs, max id 10 ; 0 ligne Observation/A/B ; ids 1–10 avec `date_inscription` initiales |
| `php bin/console doctrine:schema:validate` | `[OK] The mapping files are correct.` / `[OK] The database schema is in sync with the mapping files.` (avec `.env.local` actif) |
| `php bin/console doctrine:migrations:status` | 2 exécutées, 0 nouvelle, « Already at latest version » |
| `php bin/console debug:router` | routes `profil_index`, `profil_show`, `profil_nouveau`, `profil_modifier`, `profil_desactiver`, `profil_supprimer` avec les bonnes méthodes |
| `php bin/console list doctrine` | Symfony 6.4.53 (env dev) ; commandes Doctrine disponibles |
| `curl http://localhost:8000/profils` (et déclinaisons) | 200, 10 cartes ; liste triée ; filtres `ville`/`pseudo` cumulables ; « Aucun profil. » si aucun résultat ; critères réaffichés |
| `curl … /profils/1`, `/profils/999`, `/profils/abc`, `/profils/nouveau`, `/profils/1/modifier` | 200, 404, 404, 200 (formulaire + jeton), 200 (formulaire prérempli) |
| `curl -X POST … /profils/nouveau` et `/profils/1/desactiver` avec `_token=jeton-invalide` | HTTP 403 dans les deux cas ; base inchangée (comptes et `actif` identiques avant/après) |
| `php bin/console app:charger-profils` (tous les pseudos déjà présents) | `0 profil(s) ajouté(s).` ; empreinte MD5 de la table identique avant/après ; `COUNT(*) = 10` |

### B. Tests réalisés sur le livrable pendant l'implémentation (preuves rapportées, intégrées au rapport)

| Test | Résultat rapporté |
|---|---|
| Persist/flush direct avec Dotenv (profil « Observation ») | id `NULL` avant persist, `NULL` après persist avant flush, **id 12** après flush ; ligne supprimée ensuite |
| Redémarrage complet des conteneurs | 10 profils avant, 10 après ; `/profils` -> HTTP 200 ; zéro ligne Observation restante |
| POST création : CSRF invalide | 403, aucune écriture |
| POST création : personne mineure | refusée côté serveur |
| POST création : pseudo dupliqué | refusé, formulaire réaffiché avec les valeurs |
| POST création : description vide | refusée côté serveur |
| POST création : profils A et B valides | A -> **id 13**, B -> **id 14**, une ligne chacun |
| Tri par date sur A/B (horodatages distincts) | asc -> A puis B ; desc -> B puis A |
| Modification ville + accroche | effective ; **id et `date_inscription` conservés** |
| Désactivation | effective ; ligne conservée, fiche 404, liste et recherche masquées |
| Suppression | précédée d'un refus CSRF 403 sans effet, puis effective |
| Date future | refusée côté serveur, aucune écriture |
| Actualisation après création | deux GET successifs, une seule ligne conservée |
| Nettoyage final | 10 profils actifs — **[Vérifié à l'inspection]** : 10 lignes, toutes actives, ids 1–10 intacts, 0 ligne de test |

---

## Points explicitement non vérifiés

1. **Générateurs non rejoués dans le test de clone** : `make:entity` et `make:command` n'ont pas été utilisés, les fichiers ayant été écrits directement. `make:migration`, `doctrine:migrations:migrate` et `doctrine:database:create --if-not-exists` ont été exécutés pendant l'implémentation, mais pas relancés lors du test de clone.
2. **phpMyAdmin graphique** : non ouvert ; la structure a été lue directement en SQL (`DESCRIBE`, `SHOW INDEX`), ce qui répond aux questions posées.
3. **`mysql:latest` reste non épinglé** : le `serverVersion=26.7.0` déclaré dans `.env.local` correspond à la version constatée, mais le tag d'image `latest` peut évoluer et désynchroniser la version déclarée de la version réelle.

---

## Addendum de finalisation — état actuel vérifié

**Date :** 29/12/2026. **Précédence :** cet addendum décrit le livrable après le nettoyage `92d2270` et prévaut sur les compteurs du corps historique, notamment les mentions de deux migrations.

| Contrôle | Résultat observé dans l'état actuel |
|---|---|
| Migrations | 3 exécutées, 3 disponibles, 0 nouvelle ; version courante et dernière : `Version20261229112918` |
| Schéma Doctrine | Mapping valide et base synchronisée avec le mapping (`doctrine:schema:validate`) |
| Tables métier | `profil` et `coeur`, en plus de `doctrine_migration_versions` |
| Référence TP4 | `src/Service/TuteurProvider.php` est absent ; la comparaison de la section 6 est historique |
| Code du projet | Les entités `Profil` et `Coeur`, leurs repositories et les contrôleurs Affinités sont présents |
| Routes du projet | `GET /`, `/profils`, `/demo/connexion` et `/statistiques` répondent **200** |
| Données de démonstration | 10 profils et 0 cœur |

La troisième migration et l'entité `Coeur` appartiennent aux développements ultérieurs du projet Affinités, pas à l'inventaire initial du TP5. Leurs relations, les matchs et les règles de suppression sont documentés dans `Projet-Affinites.md`.

Aucune modification de code, de configuration ou de données métier n'a été faite lors de la rédaction de cet addendum.
