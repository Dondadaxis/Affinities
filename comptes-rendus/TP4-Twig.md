# Compte rendu historique — TP4 : les templates Twig
### Héritage, inclusions, macros… et retour sur les formulaires du TP 1

**Filière :** L3 MIAGE — Programmation Web (Symfony)
**Projet :** `apptuteur` (dossier `Projet/apptuteur`)
**Date des vérifications historiques :** 29/12/2026.
**Addendum d'état actuel :** 29/12/2026, en fin de document.

## Addendum ultérieur — application TP4 autonome

Le code du TP4 est livré dans [`TP4/apptuteur`](../../TP4/apptuteur/README.md), séparément de `Projet/apptuteur`. Il comprend les contrôleurs pédagogiques, `TuteurProvider`, les filtres Twig, les macros et 11 templates, sans Doctrine ni fonctionnalité Affinités. L'absence de CSRF suit la question explicitement laissée ouverte par le PDF.

La revue indépendante a validé l'installation, les lints, les routes, l'échappement XSS, les tris, les filtres maison et le formulaire PRG. Elle a aussi détecté une commande de serveur PHP intégré qui cassait les fichiers statiques. Après correction du README, la seconde passe a confirmé les pages en 200, le POST en 302 et `GET /css/app.css` en **200 `text/css`**, avec 2958 octets identiques au fichier source et aucune erreur PHP. La variante `symfony server:start` n'a pas été testée, la CLI étant absente ; la commande avec le serveur PHP intégré a été testée. Aucun `vendor/` ni `var/` n'est livré.

> **Cadre temporel — à lire avant le corps du rapport.** Le corps ci-dessous conserve les preuves de l'exercice telles qu'elles ont été observées avant le nettoyage `92d2270`. Il décrit notamment `TuteurProvider`, les contrôleurs Tuteur/Etudiant/Sujet/Form, les filtres `initiales`/`tel` et les routes `/bonjour`, `/tuteurs`, `/sujets`, `/etudiants`. Ces éléments ont ensuite été retirés intentionnellement du livrable Affinités pour respecter le périmètre du projet. Les verbes au présent dans le corps se rapportent donc à cet instantané pédagogique, pas à l'arborescence actuelle. L'addendum final fait foi pour l'état actuel.

---

## Méthode et légende

Ce compte rendu distingue l'origine de chaque information par un libellé texte :

- **[Code]** : lecture des fichiers du projet (contrôleurs, templates, configuration, CSS).
- **[Commande]** : commande réellement exécutée (dans le conteneur `symfony_app`, PHP 8.1.34, ou requête HTTP via `curl` sur `http://localhost:8000`), ou test direct dont le résultat est reporté tel quel (tests Twig via `ArrayLoader`, tests unitaires de filtres).
- **[Documentation]** : comportement documenté de Twig/Symfony, non observé dans ce compte rendu.
- **[Écart]** : implémentation différente du sujet (y compris ajouts au-delà du sujet).
- **[Non vérifié]** : point non testé en conditions réelles.

Seuls sont conservés les résultats réellement exécutés ou les tests directs reportés ici ; aucun résultat n'est inventé.

Environnement [Commande] : `docker ps` montre `symfony_app` (image `projet-app`, PHP 8.1.34), `symfony_web` (nginx, port hôte **8000**), `symfony_db` (mysql) et `projet-phpmyadmin-1` (port 8081) en état *Up*. Le code est dans `/var/www/apptuteur` dans le conteneur (montage bind de `Projet/`). Dans cet environnement, l'application est servie par **nginx + php-fpm** (voir `docker-compose.yml` et `nginx.conf`, `root /var/www/apptuteur/public`) et non par `symfony server:start` : toutes les URLs ci-dessous ont donc été testées sur `http://localhost:8000` (`APP_ENV=dev`).

---

## Étape 0 — Reprise de l'environnement et installation de Twig

**Commandes du sujet :** `docker-compose up -d`, `docker exec -it symfony_app bash`, `cd apptuteur`, `composer require twig`, `composer require symfony/asset`, puis `symfony server:start -d`.

### Question 1 — Fichiers créés/modifiés par `composer require twig` et `composer require symfony/asset`, et rôle des recettes Flex

Constats dans le projet :

| Fichier / dossier | État constaté | Source |
|---|---|---|
| `composer.json` | ajout de `symfony/twig-bundle: 6.4.*`, `twig/twig: ^2.12\|^3.0`, `twig/extra-bundle: ^2.12\|^3.0`, `symfony/asset: 6.4.*` (ainsi que `symfony/security-csrf` et les packages Doctrine des TP voisins) | [Code] |
| `composer.lock` | régénéré ; versions installées [Commande] `composer show` : `twig/twig 3.32.1`, `symfony/twig-bundle 6.4.48`, `symfony/twig-bridge 6.4.51`, `twig/extra-bundle 3.32.0`, `symfony/asset 6.4.34` | [Commande] |
| `config/bundles.php` | `TwigBundle::class => ['all' => true]` et `TwigExtraBundle::class => ['all' => true]` enregistrés (plus `DebugBundle` en dev, partie 7) | [Code] |
| `config/packages/twig.yaml` | **créé** par la recette ; contenu **identique** à la recette officielle [Commande] (comparé au fichier `symfony/twig-bundle/6.4/config/packages/twig.yaml` du dépôt `symfony/recipes`) : `file_name_pattern: '*.twig'` + `strict_variables: true` en test | [Commande] |
| `templates/` + `templates/base.html.twig` | **créés** par la recette `symfony/twig-bundle` [Commande] (l'API GitHub liste `config/`, `templates/`, `manifest.json` dans la recette 6.4) ; `base.html.twig` a depuis été réécrit (partie 2) | [Commande] |
| `symfony.lock` | entrées `symfony/twig-bundle` (recette 6.4) et `twig/extra-bundle` présentes ; **aucune entrée `symfony/asset`** | [Code] |
| `config/packages/assets.yaml` | **inexistant** [Code] (`config/packages/` ne contient que `cache.yaml`, `debug.yaml`, `doctrine*.yaml`, `framework.yaml`, `routing.yaml`, `twig.yaml`) : `composer require symfony/asset` n'a appliqué **aucune recette** et n'a créé aucun fichier de configuration — le composant Asset est pris en charge automatiquement par FrameworkBundle dès que la classe est présente | [Code] |
| `git` (historique et arbre de travail) | [Commande] Les commits `d2fc355` et `bc83421` sont présents dans l'historique. L'arbre de travail est **en cours de modification** (rapports et CSS) : `git status` ne permet pas d'isoler les changements apportés par les recettes, noyés dans le commit initial | [Commande] |

**Remarque sur `composer require twig`** [Commande] : un `composer require twig --dry-run --no-interaction` exécuté dans le conteneur montre que le nom `twig` est résolu en **`symfony/twig-pack` v1.0.1** (« Running composer update symfony/twig-pack »). Le `composer.json` du projet liste toutefois les packages unitaires (`symfony/twig-bundle`, etc.) : le dry-run n'a laissé aucune trace — 0 occurrence de `twig-pack` dans `composer.lock` et `vendor/symfony/twig-pack` absent (vérifié après coup).

**Rôle des recettes Symfony Flex** [Documentation], cohérent avec les fichiers observés [Code] : une recette est un script d'installation associé à un package qui automatise le post-install — enregistrer le bundle dans `config/bundles.php`, copier les fichiers de configuration dans `config/packages/`, créer les dossiers (`templates/`), ajouter des entrées `.gitignore`, et journaliser le tout dans `symfony.lock` (ce qui permet à Flex de tracer, mettre à jour ou désinstaller ce que la recette a créé).

### Question 2 — Blocs du `templates/base.html.twig` généré automatiquement

[Commande] Le `base.html.twig` d'origine n'est plus dans le projet (réécrit à la partie 2), mais la recette officielle `symfony/twig-bundle/6.4/templates/base.html.twig` a été récupérée sur GitHub : elle contient **4 blocs `{% block %}`** : `title` (dans `<title>`, valeur « Welcome! »), `stylesheets` et `javascripts` (dans le `<head>`), `body` (dans le `<body>`). (La version actuelle de la recette sur `main` contient en plus un extrait *FrankenPHP hot reload*, sans bloc supplémentaire.)

### Démarrage du serveur

[Commande] Dans cet environnement, pas de `symfony server:start` : le service est assuré par `symfony_web` (nginx, port 8000) + `symfony_app` (php-fpm, port 9000). Toutes les pages testées répondent (codes HTTP en annexe A).

---

## Partie 1 — Un premier template

[Code] `MainController` hérite bien de `AbstractController` et expose `#[Route('/bonjour/{nom}', name: 'bonjour', defaults: ['nom' => 'Inconnu'], methods: ['GET'])]` sur la méthode `bonjour(string $nom)` qui renvoie `$this->render('main/bonjour.html.twig', ['nom' => $nom])`. La contrainte `requirements` du TP 1 a bien été retirée [Commande] (la route `/bonjour/{nom}` n'a pas de requirement dans `debug:router`, et `/bonjour/<i>John` aboutit — voir Q3). [Écart] Ajout par rapport au sujet : le contrôleur contient aussi une action `index()` (routes `/` nommée `main_index` et `/index` nommée `main_index_alias`) rendant `main/index.html.twig` (page d'accueil).

### Question 2 — Page « Bonjour X »

[Code] `templates/main/bonjour.html.twig` existe. [Commande] `GET /bonjour/John` -> **200**, HTML reçu : `<h1>Bonjour John</h1>`.

### Question 3 — Tests XSS : que fait Twig automatiquement ?

[Commande] Requêtes réelles et code source reçu :

| URL testée | Extrait du HTML reçu |
|---|---|
| `/bonjour/%3Ci%3EJohn` (`<i>John`) | `<h1>Bonjour &lt;i&gt;john</h1>` |
| `/bonjour/%3Cimg%20src%3Dx%20onerror%3Dalert(%27XSS%27)%3E` | `<h1>Bonjour &lt;img src=x onerror=alert(&#039;xss&#039;)&gt;</h1>` |

Les balises sont **échappées** (`&lt;`, `&gt;`, `&#039;`) : elles s'affichent comme du texte inerte, aucun script ne s'exécute. **Twig échappe automatiquement les sorties `{{ ... }}`** (stratégie `html` par défaut, filtre `escape` visible dans `debug:twig` [Commande]) : c'est exactement ce que devait faire à la main `htmlspecialchars()` à la question 6 de la partie 3.1 du TP 1. On note au passage que `|capitalize` met la première lettre en majuscule **et le reste en minuscules** (`<i>John` -> `&lt;i&gt;john`).

### Question 4 — `{{ nom|raw }}`

[Commande] Test direct via `ArrayLoader` : pour la chaîne `<img src=x onerror=alert(1)>`, la sortie obtenue est `&lt;img src=x onerror=alert(1)&gt;|<img src=x onerror=alert(1)>` — sans `raw` la chaîne est échappée, avec `raw` elle est écrite telle quelle. **`raw` désactive donc bien l'échappement** : le HTML serait interprété par le navigateur (XSS avérée sur une donnée utilisateur). [Code] Aucun `|raw` ne subsiste dans les templates du projet (`grep -rn "|raw" templates/` -> aucun). [Documentation] Usage légitime, rare : afficher du HTML **de confiance** déjà assaini en amont (contenu de CMS validé, HTML produit par une bibliothèque maîtrisée) — jamais une donnée saisie par un utilisateur.

### Question 5 — Filtres `upper`, `capitalize`, `length`, chaînage

[Commande] Sur `GET /bonjour/John`, le HTML reçu contient : `<h1>Bonjour John</h1>` (`|capitalize`) et `<p>Nom en majuscules : JOHN. Nombre de caractères : 4.</p>` (`|upper`, `|length`). Sur `/bonjour` (défaut) : `INCONNU`, `7`.
[Commande] Test direct de la chaîne `{{ nom|lower|capitalize }}` : **`jOHN` donne `John`** — `lower` passe tout en minuscules (`jOHN` -> `john`), puis `capitalize` remet la première lettre en majuscule (`john` -> `John`) ; les filtres se chaînent de gauche à droite, chacun recevant le résultat du précédent.

### Question 6 — Paragraphe conditionnel

[Commande] Les deux branches sont vérifiées en conditions réelles :
- `GET /bonjour/John` -> `<p>Ravi de vous rencontrer.</p>` ;
- `GET /bonjour` (valeur par défaut `Inconnu`) -> `<p>Vous ne vous êtes pas présenté.</p>`.

[Code] Le template utilise bien `{% if nom == 'Inconnu' %} … {% else %} … {% endif %}`. [Écart] Formulation légèrement différente du sujet (« Vous ne vous êtes pas présenté·e ! » -> « Vous ne vous êtes pas présenté.").

### Question 7 — `php bin/console debug:twig`

[Commande] Commande exécutée dans le conteneur. Elle liste **4 sections** : `Functions` (ligne 2), `Filters` (ligne 34), `Tests` (ligne 97), `Globals` (ligne 115) — c'est-à-dire toutes les fonctions, filtres, tests et variables globales disponibles dans les templates. On y retrouve notamment :
- filtres : `upper`, `lower`, `capitalize`, `default(default="")`, `date(format, timezone)` (ainsi que `date_modify`), `length`, `raw`, `escape`/`e`, `sort`, `merge`, `join`, `first`, `last`, `keys`, `column`… ;
- **les deux filtres maison `initiales` et `tel`** (partie 7) ;
- fonctions : `path`, `asset`, `asset_version`, `include`, `include_only`, `parent`, `constant`, `csrf_token`, `dump`, `controller`, `render`.

---

## Partie 2 — Le layout principal et l'héritage de templates

### Question 1 — Réécriture de `base.html.twig` (4 blocs)

[Code] `templates/base.html.twig` définit bien les **4 blocs** demandés : `title` (dans `<title>`, valeur par défaut `App Tuteur`), `stylesheets` (dans le `<head>`), `body` (contenu principal, dans `<main class="contenu">`) et `javascripts` (juste avant `</body>`). [Commande] Vérifié sur les pages rendues : `<title>Tuteurs - App Tuteur</title>`, `<title>Bonjour - App Tuteur</title>`.

### Question 2 — Barre de navigation

[Code] Le layout contient une `<nav class="navigation">` avec la marque « App Tuteur » (`path('main_index')`) et les liens **Tuteurs** (`path('tuteur_index')`), **Étudiants** (`path('etudiant_index')`), **Sujets** (`path('sujet_index')`). [Écart] Le sujet demandait de laisser « Étudiants » vers `#` « pour l'instant » : dans l'état final, les trois liens sont branchés ; un 4e lien **Profils** (`path('profil_index')`) a été ajouté pour le TP Doctrine suivant. [Écart] Ajout : le lien de la page courante est surligné via `app.request.attributes.get('_route')` (partie 7, Q3) — [Commande] vérifié : sur `/sujets`, le HTML contient `<a href="/sujets" class="actif">Sujets</a>`.

### Question 3 — `public/css/app.css` et fonction `asset()`

[Code] `public/css/app.css` existe (police Arial, barre de navigation `background: #243b53`, etc.) et le layout le référence par `<link rel="stylesheet" href="{{ asset('css/app.css') }}">` dans le bloc `stylesheets`.
[Commande] URL réellement générée : `<link rel="stylesheet" href="/css/app.css">` et `GET /css/app.css` -> **200**.
[Documentation] **Pourquoi ne pas écrire `href="/css/app.css"` en dur ?** `asset()` gère le chemin de base de l'application (déploiement dans un sous-répertoire), la **version** des assets (`asset_version`, stratégie de versioning pour le cache navigateur), les *packages* d'assets (CDN éventuel) et les assets des bundles (`assets:install`). Ici, aucune stratégie de version n'est configurée [Code], donc l'URL générée est identique à l'URL en dur — mais le jour où l'on ajoute un versioning ou un CDN, seul l'appel `asset()` suit.

### Question 4 — `bonjour.html.twig` étend le layout ; contenu hors blocs

[Code] La première ligne est `{% extends 'base.html.twig' %}` et tout le contenu est dans les blocs `title` et `body` [Commande] (rendu conforme, cf. partie 1).
[Commande] **Test direct** : laisser du texte en dehors des blocs dans un template qui étend un autre **ne l'ignore pas** — Twig refuse le template avec une erreur de syntaxe :
`Twig\Error\SyntaxError: A template that extends another one cannot include content outside Twig blocks...`
Autrement dit, dans un template enfant, tout contenu doit se trouver dans des blocs, sinon la compilation échoue.

### Question 5 — Redéfinition du bloc `title` et `parent()`

[Code] `{% block title %}Bonjour - {{ parent() }}{% endblock %}`. [Commande] HTML reçu : `<title>Bonjour - App Tuteur</title>`.
[Documentation] **`parent()`** renvoie le contenu **rendu du même bloc dans le template parent** (ici « App Tuteur ») : on réutilise le titre du layout au lieu de le recopier, et toute modification du layout se propage automatiquement.

### Question 6 — Pied de page avec l'année en cours

[Code] Le layout se termine par `<footer class="pied"><p>App Tuteur - {{ 'now'|date('Y') }}</p></footer>`. [Commande] Présent sur **toutes** les pages testées (`/`, `/bonjour/John`, `/tuteurs`, `/tuteurs/1`, `/sujets`, `/etudiants`, `/tuteurs/nouveau`) avec la valeur « App Tuteur - **2026** » (année de l'horloge du conteneur [Commande] `date` -> `Tue Dec 29 … 2026`).
**Réponse :** il n'y a **qu'un seul fichier** à modifier (`templates/base.html.twig`) pour que le pied de page apparaisse sur toutes les pages — c'est tout l'intérêt de l'héritage.

---

## Partie 3 — La liste des tuteurs : boucles, filtres et tri

### 3.1 — Les données de travail

[Code] `src/Service/TuteurProvider.php` est créé avec la constante privée `TUTEURS` (3 tuteurs : Paul Johnson/Acme, Mark Walberg/Globex sans étudiant, Maëlle Le Gall/Acme avec téléphone vide — données identiques au sujet), les méthodes `findAll(): array` et `find(int $id): ?array`. [Écart] Ajout : le service expose aussi `public const COMPETENCES` (code -> libellé : `java`->Java, `devops`->DevOps, `web`->Développement web, `cyber`->Cybersécurité, `data`->Data) et `getCompetences(): array`, utilisés par les parties 5 et 6. `TuteurController::index(TuteurProvider $provider)` est bien injecté.

### Question 1 — Qui crée l'objet `TuteurProvider` ?

[Documentation] **Réponse :** c'est le **conteneur de services** (injection de dépendances). `config/services.yaml` [Code] déclare `_defaults: autowire: true, autoconfigure: true` et expose `App\` via `resource: '../src/'` : chaque classe de `src/` devient un service dont l'identifiant est son FQCN. Quand une action type-hinte `TuteurProvider $provider`, le conteneur **autowire** par type : il instancie le service (une seule fois, *shared*) et le passe en argument — d'où l'absence de `new TuteurProvider()`.
[Commande] Vérifié par `php bin/console debug:container App\Service\TuteurProvider` :

```
Service ID       App\Service\TuteurProvider
Class            App\Service\TuteurProvider
Autowired        yes
Autoconfigured   yes
Shared           yes
Public           no
```

[Commande] `php bin/console debug:autowiring Tuteur` a aussi été exécuté : il liste les types autowirables correspondant à « Tuteur ».

### Question 2 — Intérêt de placer les données dans un service

- **Réutilisation** [Code] constatée : `TuteurProvider` est injecté dans **quatre** contrôleurs (`TuteurController`, `SujetController`, `EtudiantController`, `FormController`) — les données ne sont écrites qu'une fois et partagées par les pages des parties 3, 4, 5 et 6.
- **Préparation du passage à Doctrine** [Documentation] : le jour où les données viendront de la base, on remplacera l'implémentation du service (ou on injectera un `Repository`) **sans changer les templates ni la signature des actions**.
- **Séparation des responsabilités / testabilité** [Documentation] : la logique d'accès aux données est isolée du contrôleur (qui ne fait qu'orchestrer) et de la vue ; le service est remplaçable par un mock en test.

### 3.2 — Affichage en tableau

### Question 3 — Template `tuteur/index.html.twig`

[Code] Le template étend `base.html.twig` et affiche un tableau dont les colonnes sont `#`, Nom, Prénom, Entreprise, Email, Téléphone, Nb étudiants, Actions. [Commande] HTML réel de `/tuteurs` conforme (voir annexe A). [Documentation] La notation `tuteur.nom` fonctionne sur un tableau associatif (résolution d'attribut Twig : clé de tableau puis propriété d'objet — même syntaxe dans les deux cas).

### Question 4 — `upper`, `length`, `default`, `for…else`

- [Code] `{% set colonnes = ['Nom', 'Prénom', 'Entreprise', 'Email', 'Téléphone', 'Nb étudiants', 'Actions'] %}` puis boucle avec `{{ colonne|upper }}` [Commande] rendu : `NOM`, `PRÉNOM`, `ENTREPRISE`, `EMAIL`, `TÉLÉPHONE`, `NB ÉTUDIANTS`, `ACTIONS`.
- [Code] `{{ tuteur.etudiants|length }}` [Commande] rendu : `2` (Johnson), `1` (Le Gall), `0` (Walberg).
- [Code] `{{ tuteur.telephone|default('-') }}` [Commande] rendu : la ligne de Maëlle Le Gall (téléphone vide) affiche `-` ; les autres affichent leur numéro. [Écart] Le sujet suggérait `default('—')` (tiret cadratin) : l'implémentation utilise `'-'`.
- [Code] `{% for tuteur in tuteurs %} … {% else %} <tr><td colspan="8">Aucun tuteur.</td></tr> {% endfor %}` (et équivalent dans la vue cartes) : le `else` est **présent dans le code** mais [Non vérifié] **avec une liste réellement vide** (cela aurait demandé de modifier temporairement le contrôleur).

### Question 5 — Variable `loop` et compteur sous le tableau

[Commande] `{{ loop.index }}` est utilisé et rendu : lignes numérotées `1`, `2`, `3`.
[Documentation] **Contenu des autres variables :** `loop.index0` (index commençant à 0), `loop.first` (booléen, vraie à la 1re itération), `loop.last` (booléen, vraie à la dernière), `loop.length` (nombre total d'itérations). [Code] Seul `loop.index` est utilisé dans les templates (`grep loop.` -> une seule occurrence).
[Code] Pour « 3 tuteur(s) » sous le tableau, l'implémentation utilise `{{ tuteurs|length }} tuteur{{ tuteurs|length > 1 ? 's' : '' }}` [Commande] rendu : `<p>3 tuteurs.</p>`. [Écart] Le sujet suggérait d'utiliser une variable `loop` : `loop.length` n'étant disponible **qu'à l'intérieur** de la boucle, `tuteurs|length` hors boucle est l'équivalent utilisable sans variable supplémentaire du contrôleur.

### Question 6 — Liens « Voir » et `path()`

[Code] `<a href="{{ path('tuteur_show', {id: tuteur.id}) }}">Voir</a>` [Commande] rendu : `href="/tuteurs/1"`, `/tuteurs/3`, `/tuteurs/2`. Le lien « Tuteurs » de la navbar utilise `path('tuteur_index')` [Commande] rendu `href="/tuteurs"`.
[Documentation] **Intérêt de `path()`** : l'URL n'est écrite qu'à **un seul endroit** (l'attribut `#[Route]`). Si l'on renomme `/tuteurs` en `/tuteurs-entreprise`, tous les liens générés par `path('tuteur_index')` suivent automatiquement, sans chasse au `href` en dur dans les templates ; `path()` gère aussi l'encodage des paramètres et le chemin de base.

### 3.3 — Tri des colonnes

### Question 7 — Tri dans le contrôleur

[Code] `index(Request $request, TuteurProvider $provider)` lit `sort`, `dir` (et `vue`) dans la query string, puis trie avec `usort()` en s'appuyant sur une table de comparateurs : `nom` -> `strcmp($a['nom'], $b['nom'])`, `entreprise` -> `strcmp`, `nbEtudiants` -> `count($a['etudiants']) <=> count($b['etudiants'])` ; le sens `desc` inverse le résultat (`-$resultat`).
[Commande] Tris réels vérifiés : `?sort=nbEtudiants&dir=desc` -> Johnson (2), Le Gall (1), Walberg (0) ; `?sort=entreprise&dir=asc` -> Johnson, Le Gall (Acme) puis Walberg (Globex).

### Question 8 — Sécurité : liste blanche

[Code] Le contrôleur applique une **liste blanche** : `sort` doit être une clé de `$comparateurs` (`nom`, `entreprise`, `nbEtudiants`), sinon repli sur `nom` ; `dir` doit être dans `['asc', 'desc']` (après `strtolower`), sinon `asc` ; `vue` dans `['tableau', 'cartes']`, sinon `tableau`.
[Commande] Test réel : `GET /tuteurs?sort=motdepasse&dir=nimportequoi` -> **200**, tableau trié par `nom` **asc** (ordre rendu : Johnson, Le Gall, Walberg) — les valeurs fantaisistes sont silencieusement ramenées aux défauts. [Documentation] Sans liste blanche, `?sort=motdepasse` provoquerait un accès à une clé de tableau inexistante (`$comparateurs['motdepasse']`) -> erreur PHP ; et une `dir` quelconque rendrait le tri imprévisible.

### Question 9 — Liens de tri dans la vue, variable `app`, filtre `merge`

[Code] Les en-têtes de colonnes Nom / Entreprise / Nb étudiants sont des liens du type :
`path('tuteur_index', app.request.query.all|merge({vue: vue, sort: 'nom', dir: (sort == 'nom' and dir == 'asc') ? 'desc' : 'asc'}))`.
[Commande] Vérifié sur `/tuteurs` (tri courant `nom`/`asc`) : le lien NOM rendu est `href="/tuteurs?vue=tableau&sort=nom&dir=desc"` — le sens est **inversé** au clic et les **autres paramètres sont conservés** (`vue=tableau`).
- **Variable globale `app`** [Documentation] (usages réels [Code]) : elle expose l'environnement d'exécution — `app.request` (utilisé : `app.request.query.all`, `app.request.attributes.get('_route')`), `app.session`, `app.user`, `app.flashes()` (utilisé dans le layout), `app.environment`, etc.
- **Filtre `merge`** [Documentation] : fusionne deux tableaux (ici les paramètres de query string courants + les nouveaux paramètres de tri, les nouvelles valeurs écrasant les anciennes) — c'est ce qui permet de « conserver les autres paramètres de l'URL ».
- [Écart] **Indicateur de tri** : le sujet proposait des flèches asc/desc ; l'implémentation affiche le texte **`(asc)` / `(desc)`** à côté de la colonne triée [Commande] rendu : `NOM (asc)`.

### Question 10 (bonus) — Style du tableau

[Code] `public/css/app.css` contient `tr:nth-child(even) { background: #f8fafc; }` (lignes zébrées, ligne 90) **et** `tr:hover { background: #eaf0f6; }` (survol, ligne 94) ; [Commande] le fichier est bien servi (`GET /css/app.css` -> 200). [Non vérifié] Le **rendu visuel dans un navigateur** (zébrage, survol) n'a pas été contrôlé.

---

## Partie 4 — Page de détail : include, embed et for/else

### Question 1 — Méthode `show()`, route `/tuteurs/{id}` et codes HTTP

[Code] `#[Route('/tuteurs/{id<\d+>}', name: 'tuteur_show', methods: ['GET'])]` sur `show(int $id, TuteurProvider $provider)` ; si `find($id)` renvoie `null` : `throw $this->createNotFoundException('Tuteur introuvable.')`.
[Commande] Codes HTTP réels (`curl -o /dev/null -w "%{http_code}"`) :

| URL | Code | Origine du 404 (corps de réponse réel) |
|---|---|---|
| `/tuteurs/1` | **200** | — (fiche affichée) |
| `/tuteurs/99` | **404** | « Tuteur introuvable. (404 Not Found) » + en-tête `X-Debug-Exception: Tuteur introuvable.` -> exception levée **par le contrôleur** (`createNotFoundException`) |
| `/tuteurs/abc` | **404** | « No route found for "GET …/tuteurs/abc" (404 Not Found) » -> la **contrainte `{id<\d+>}`** n'a matché aucune route |

Les deux 404 ont donc des **origines différentes** : l'une vient du contrôleur (id numérique inconnu), l'autre du routeur (id non numérique rejeté par la requirement).

### Question 2 — Partial `partials/_tuteur_card.html.twig`

[Code] Fragment HTML (aucun `{% extends %}`) affichant : nom complet précédé des initiales (`{{ tuteur|initiales }}`), entreprise, email en `mailto:`, téléphone (via le filtre `tel` si non vide, sinon `-`), compétences (macro `ui.competences`) et un bloc vide `{% block actions %}{% endblock %}` en bas de carte.

### Question 3 — `include()` et convention du tiret bas

[Code] La carte est incluse dans `tuteur/index.html.twig` (vue cartes) : `{{ include('partials/_tuteur_card.html.twig', {tuteur: tuteur, competences: competences}) }}` [Commande] rendu réel sur `/tuteurs?vue=cartes` (3 cartes).
- **Tiret bas `_`** [Documentation] : convention de nommage pour les **partials/fragments** — fichiers destinés à être inclus, pas rendus seuls comme pages complètes ; cela les distingue visuellement des vraies vues.
- **`with_context = false`** [Documentation] : par défaut, `include()` transmet **tout le contexte courant** en plus des variables explicites ; avec `with_context = false`, seules les variables passées explicitement (`{tuteur: …}`) sont visibles dans le partial — inclusion plus explicite et plus sûre. Ici, toutes les variables nécessaires (`tuteur`, `competences`) sont passées explicitement.

### Question 4 — Section « Étudiants encadrés » (for…else)

[Code] `show.html.twig` boucle sur `tuteur.etudiants`, chaque étudiant dans un `<article class="carte">` avec son sujet affiché par la macro `{{ ui.badge(etudiant.sujet) }}`, et `{% else %}<p>Aucun étudiant pour ce tuteur.</p>`.
[Commande] Vérifié : `/tuteurs/1` -> Léa Martin et Noah Durand, chacun avec `<span class="badge badge-info">Détection d&#039;anomalies sur flux bancaires</span>` (sujet **mis en valeur** par un badge ; apostrophe échappée) ; `/tuteurs/2` (Mark Walberg) -> `<p>Aucun étudiant pour ce tuteur.</p>`.

### Question 5 — Lien « Retour à la liste »

[Code] `<a href="{{ path('tuteur_index') }}">Retour à la liste</a>` [Commande] rendu `href="/tuteurs"`. **Fonction utilisée : `path()`** avec le nom de route (jamais l'URL en dur). [Écart] Le sujet écrivait « <- Retour à la liste » ; la flèche n'est pas reprise.

### Question 6 — Vue en cartes réutilisant le partial

[Code] Implémentée via un paramètre `vue` : `/tuteurs?vue=cartes` (liste blanche `tableau`/`cartes` dans le contrôleur, liens « Vue tableau » / « Vue cartes » dans la vue). [Commande] `GET /tuteurs?vue=cartes` -> **200**, grille de 3 cartes toutes produites par **le même partial** inclus dans la boucle `{% for tuteur in tuteurs %}`.
**Réponse :** **0 ligne de HTML de carte dupliquée** — le markup de la carte n'existe que dans `partials/_tuteur_card.html.twig` ; la liste ne fait que l'inclure.

### Question 7 — `embed` : combiner include et extends

[Code] `show.html.twig` remplace l'include par :
```
{% embed 'partials/_tuteur_card.html.twig' with {tuteur: tuteur, competences: competences} %}
    {% block actions %}
        <a class="bouton" href="mailto:{{ tuteur.email }}">Contacter</a>
    {% endblock %}
{% endembed %}
```
[Commande] Vérifié : le bouton « Contacter » apparaît sur `/tuteurs/1` **et** `/tuteurs/2` (pages de détail) mais est **absent** de `/tuteurs?vue=cartes` (include simple).
[Documentation] **Réponse :** `embed` combine `include` (il **rend** le template cité, avec les variables passées par `with`) et `extends` (le template cité est traité comme un parent dont on peut **redéfinir les blocs** — ici `actions`). C'est donc une inclusion **paramétrable par surcharge de blocs**, là où `include` ne permet que de passer des variables.

---

## Partie 5 — Macros et page « Sujets de stage »

### 5.1 — Une bibliothèque de macros

### Question 1 — `templates/macros/ui.html.twig` et styles des badges

[Code] La macro `{% macro badge(texte, variante = 'info') %}<span class="badge badge-{{ variante }}">{{ texte }}</span>{% endmacro %}` est créée (paramètre `variante` **avec valeur par défaut** `'info'`).
[Code] Côté CSS, `app.css` contient bien les styles demandés : `.badge` (fond, `border-radius`, petite police) ainsi que les variantes `.badge-info` (`background: #e3f8ff; color: #14532d`), `.badge-success` (`background: #dcfce7`) et `.badge-warning` (`background: #fef3c7; color: #92400e`). Le HTML émet `class="badge badge-info"` et la variante correspondante s'applique.

### Question 2 — Import et paramètre omis

[Code] `{% import 'macros/ui.html.twig' as ui %}` est présent dans `show.html.twig` (aussi dans le partial et `sujet/index.html.twig`), et les sujets sont affichés par `{{ ui.badge(etudiant.sujet) }}`.
[Commande] Vérifié : sans passer `variante`, le HTML rendu est `class="badge badge-info"` -> **la valeur par défaut `'info'` s'applique** quand le paramètre est omis. [Documentation] Rappel : une macro ne voit **pas** le contexte de la vue appelante (seulement ses paramètres et les globales) — d'où le passage explicite de `competences` en argument (Q3).

### Question 3 — Macro `competences` et correspondance code -> libellé

[Code] Seconde macro : `{% macro competences(codes, libelles = {}) %}` qui boucle sur les codes et affiche `{{ _self.badge(libelles[code]|default(code)) }}` — libellé si connu, code sinon.
**Comment rendre la constante disponible ?** [Code] L'implémentation expose `TuteurProvider::COMPETENCES` en `public const` + `getCompetences()`, et **passe la liste depuis les contrôleurs** (`'competences' => $provider->getCompetences()` dans `TuteurController::index`, `::show` et `FormController`) ; le partial appelle `ui.competences(tuteur.competences, competences|default({}))`. L'alternative `constant()` évoquée par le sujet existe bien [Commande] (fonction `constant` listée dans `debug:twig`) mais n'a pas été retenue.
[Commande] Vérifié en conditions réelles sur `/tuteurs?vue=cartes` : les badges affichent **« Java », « DevOps », « Développement web », « Cybersécurité », « Data »** (libellés) et non les codes `java`, `devops`, `web`, `cyber`, `data`.

### 5.2 — La page des sujets

### Question 4 — `SujetController` et route `/sujets`

[Code] `#[Route('/sujets', name: 'sujet_index', methods: ['GET'])]` : double boucle sur les tuteurs puis leurs étudiants pour construire un **tableau plat** avec, pour chaque sujet, `sujet`, `etudiant` (prénom + nom), `tuteur` (prénom + nom), `entreprise`, `tuteurId`. Le lien « Sujets » de la navbar est branché [Commande] (`path('sujet_index')` -> `href="/sujets"`).

### Question 5 — Template `sujet/index.html.twig`

[Code] Cartes affichant le sujet dans un badge (`ui.badge(sujet.sujet)`), l'étudiant, l'entreprise, et le tuteur **en lien** vers sa fiche : `path('tuteur_show', {id: sujet.tuteurId})`.
[Commande] Vérifié sur `/sujets` : 3 cartes, ex. `<span class="badge badge-info">Dashboard risques crédit</span>` … `<a href="/tuteurs/1">Paul Johnson</a>`.

### Question 6 — Tri alphabétique : vue ou contrôleur ?

[Écart] Le sujet suggérait de trier **dans la vue** avec `{% for s in sujets|sort((a, b) => a.sujet <=> b.sujet) %}`. [Code] L'implémentation **trie dans le contrôleur** (`usort($sujets, fn ($a, $b) => strcmp($a['sujet'], $b['sujet']))`) et le filtre `|sort` n'apparaît dans **aucun** template (`grep` -> aucun). [Commande] Ordre réel rendu sur `/sujets` : « Dashboard risques crédit », « Détection d'anomalies sur flux bancaires », « Pipeline MLOps pour la prévision de la demande » (ordre alphabétique).
**Avis** [Documentation] : trier dans la vue mélange logique métier et présentation et re-trie à chaque rendu ; pour des données de **100 000 lignes** issues d'une base, on préfère très nettement un tri **côté contrôleur/repository, idéalement en SQL (`ORDER BY`) avec pagination** — jamais charger 100 000 lignes pour les trier en Twig. Le choix de l'implémentation (tri contrôleur) va dans ce sens.

### Question 7 — Filtre par entreprise (formulaire GET)

[Code] Formulaire `<form method="get" action="{{ path('sujet_index') }}">` avec `<select name="entreprise">` : option « Toutes » (`value=""`) + une option par entreprise. La liste `$entreprises` est construite dans le contrôleur par `array_values(array_unique(array_column($tuteurs, 'entreprise')))` puis `sort()` [Commande] (pas de doublon : options réelles « Acme », « Globex »). Le contrôleur lit `?entreprise=...` (`trim`), et filtre par comparaison stricte `===`.
[Commande] Vérifié : `/sujets?entreprise=Acme` -> l'option reste **sélectionnée** : `<option value="Acme" selected>Acme</option>` ; le procédé Twig est `{{ entreprise == choix ? 'selected' : '' }}`.
[Documentation] **Comparaison avec la Q18 du TP 1** : même principe de **ré-affichage de l'état** après soumission, mais l'attribut `selected` est généré par un ternaire Twig dans le template au lieu d'`echo` PHP manuels accompagnés de `htmlspecialchars()`.

### Question 8 — Message vide et pluriel

[Code] `{% else %}<p>{{ entreprise != '' ? 'Aucun sujet pour cette entreprise.' : 'Aucun sujet de stage.' }}</p>` et compteur `{{ sujets|length }} sujet{{ sujets|length > 1 ? 's' : '' }} affiché{{ sujets|length > 1 ? 's' : '' }}`.
[Commande] Vérifié : `/sujets?entreprise=Globex` (et `ZZZ`) -> « **Aucun sujet pour cette entreprise.** » + « **0 sujet affiché.** » ; `/sujets` et `?entreprise=Acme` -> « **3 sujets affichés.** » (dans ce jeu de données, les 3 sujets sont chez Acme). [Non vérifié] Le cas « 1 sujet affiché. » (singulier) n'est **pas observable** avec ce jeu de données (Acme = 3, Globex = 0) — code relu seulement.

---

## Partie 6 — Retour sur le formulaire d'inscription du TP 1

### Question 1 — `FormController` migré

[Code] `FormController extends AbstractController` ; routes nommées [Commande] (`debug:router`) : `tuteur_nouveau` **GET** `/tuteurs/nouveau` et `tuteur_enregistrer` **POST** `/tuteurs/enregistrer`. Les listes de choix sont passées à la vue via `renderFormulaire()` : `civilites`, `secteurs`, `langues` (constantes privées du contrôleur) et `competences` (via `TuteurProvider::getCompetences()`), plus `valeurs` et `erreurs`.

### Question 2 — `templates/form/_formulaire.html.twig`

[Code] Le partial reproduit le formulaire complet à partir de `valeurs` / `erreurs` / listes : boutons radio `civilite` avec `{{ valeurs.civilite|default('') == code ? 'checked' : '' }}`, champs texte `value="{{ valeurs.nom|default('') }}"` (etc.), liste `secteur` avec ternaire `selected`, cases à cocher `competences[]` et `langues[]` générées par boucle avec l'opérateur `in` : `{{ code in valeurs.competences|default([]) ? 'checked' }}`.
[Écart] Ajout par rapport au sujet : le formulaire contient aussi un champ caché **CSRF** : `<input type="hidden" name="_token" value="{{ csrf_token('tuteur_enregistrer') }}">` (voir Q5).
[Commande] `GET /tuteurs/nouveau` -> **200**, formulaire complet rendu (radios Madame/Monsieur/Autre, champs, select des 5 secteurs, cases compétences/langues, jeton `_token` présent dans le HTML réel).

### Question 3 — `nouveau.html.twig`, erreurs et inclusion

[Code] `templates/form/nouveau.html.twig` étend le layout, affiche les erreurs en haut (`{% for erreur in erreurs %}<p class="erreur">{{ erreur }}</p>{% endfor %}`) puis `{{ include('form/_formulaire.html.twig') }}`. `nouveau()` et `enregistrer()` rendent **toutes deux** ce template via la méthode privée `renderFormulaire()` ; la validation reste dans le contrôleur (`valider()` : champs obligatoires `nom/prenom/email/entreprise`, `filter_var` pour l'email, `array_key_exists` pour civilité/secteur, `array_diff` sur les clés autorisées pour compétences/langues).
[Commande] Vérifié en conditions réelles : un POST avec champs invalides renvoie **200** avec les messages `<p class="erreur">Le champ prenom est obligatoire.</p>`, `Le champ entreprise est obligatoire.`, `Adresse email invalide.`, `Sélectionnez au moins une compétence valide.`, `Sélectionnez au moins une langue valide.` affichés **en haut de page**.

### Question 4 — Test XSS et bilan de la migration

[Commande] Test XSS rejoué en conditions réelles : POST `/tuteurs/enregistrer` avec `nom=<script>alert(1)</script>` (jeton valide, autres champs invalides) -> la valeur est ré-affichée **échappée** : `value="&lt;script&gt;alert(1)&lt;/script&gt;"`. [Commande] `grep -rn "htmlspecialchars" src/Controller/` -> **aucun** : plus aucun `htmlspecialchars()` n'est nécessaire, Twig échappe tout seul (y compris dans les attributs `value=""`).
[Non vérifié] **Comparaison du nombre de lignes avant/après non chiffrable** : la version TP 1 de `FormController` n'existe pas dans ce dépôt [Commande] (historique Git disponible ne contenant pas cette version). **Qualitativement**, ce qui a disparu : la génération du HTML dans des chaînes PHP (guillemets à échapper), les `htmlspecialchars()` manuels, le ré-affichage des valeurs reconstruit à la main. Ce qui reste : la lecture de la requête, les règles de validation, les messages d'erreur et les listes de choix.

### Question 5 — Problème du F5 : Post/Redirect/Get (PRG) et messages flash

[Code] Après validation sans erreur : `$this->addFlash('success', sprintf('Le formulaire de %s %s a été validé.', …))` puis `return $this->redirectToRoute('tuteur_index');`. Le layout affiche les flashs au-dessus du bloc `body` : `{% for message in app.flashes('success') %}<div class="flash flash-succes">{{ message }}</div>{% endfor %}` (et une boucle équivalente pour `app.flashes('error')`).
[Commande] **Preuve PRG directe** (curl avec jar de cookies + jeton CSRF réel) :

| Étape | Résultat observé |
|---|---|
| 1. `POST /tuteurs/enregistrer` (champs valides + jeton valide) | **302** `Found` + `Location: /tuteurs` |
| 2. Premier `GET /tuteurs` | **200** avec `<div class="flash flash-succes">Le formulaire de PRG Observation a été validé.</div>` affiché au-dessus du bloc body |
| 3. Second `GET /tuteurs` (F5) | **200** **sans** flash : le message a été consommé |

[Documentation] **Explication** : en **Post/Redirect/Get**, le POST n'est jamais suivi directement d'un rendu : le serveur répond **302** et le navigateur émet un **GET** (les deux échanges successifs observés : `POST -> 302`, puis `GET -> 200`). Un F5 sur la page résultat **rejoue le GET**, pas le POST : plus de double soumission. Le message flash est stocké en **session**, lu puis **supprimé** par `app.flashes()` lors du premier affichage — d'où sa disparition au second rechargement.
[Écart] **Écart notable par rapport au sujet** : le sujet indique que le formulaire « est toujours vulnérable aux attaques CSRF ». L'implémentation a **ajouté une protection CSRF manuelle** : champ `csrf_token('tuteur_enregistrer')` dans le template, `isCsrfTokenValid('tuteur_enregistrer', …)` dans `enregistrer()` (sinon `createAccessDeniedException`), `symfony/security-csrf` dans `composer.json` [Code] et `csrf_protection: true` dans `config/packages/framework.yaml` [Code]. [Commande] Vérifié en conditions réelles : `POST /tuteurs/enregistrer` avec un **faux jeton** -> **HTTP 403**. Autres écarts : texte du flash différent de l'exemple du sujet, commentaire de code indiquant une validation **sans persistance** (Doctrine au TP suivant), et classe CSS réelle `flash-succes` (un seul « s »), cohérente avec `.flash-succes` dans `app.css`. [Commande] `grep addFlash src/` -> uniquement des `addFlash('success', …)` : la boucle `app.flashes('error')` du layout n'est jamais alimentée dans l'état actuel.

---

## Partie 7 — Pour aller plus loin (exercices facultatifs)

### Question 1 — Déboguer une vue avec `dump()`

[Commande] `symfony/debug-bundle` **est installé** : `composer.json` (`require-dev: symfony/debug-bundle 6.4.*`, version installée 6.4.35 via `composer show`), `config/bundles.php` (`DebugBundle::class => ['dev' => true]`), entrée dans `symfony.lock`, et `config/packages/debug.yaml` [Code] qui configure `when@dev: debug: dump_destination: "tcp://%env(VAR_DUMPER_SERVER)%"`. [Commande] La fonction Twig **`dump()` est bien listée** par `debug:twig`.
[Code] Aucun `{{ dump(...) }}` ne subsiste dans les templates (`grep -rn "dump(" templates/` -> aucun). [Code] `symfony/web-profiler-bundle` est **absent** de `composer.json`. [Commande] `VAR_DUMPER_SERVER` n'est **définie nulle part** : absente de `.env`, `.env.dev`, `Dockerfile`, `docker-compose.yml` et de l'environnement du conteneur. [Commande] Le HTML de `/tuteurs` ne contient **aucune** occurrence de `sf-toolbar`/`_wdt` (pas de barre de debug).
**Utilisation de `{{ dump(tuteur) }}` et emplacement du résultat : [Non vérifié].** Ce point facultatif n'a pas été testé en conditions réelles : on ne peut donc pas affirmer où le résultat apparaîtrait (rendu dans la page, barre de debug ou serveur de dump) — la configuration `debug.yaml` pointe vers `tcp://%env(VAR_DUMPER_SERVER)%` alors que cette variable n'est pas définie et que `web-profiler-bundle` est absent.
[Documentation] **Avantage attendu sur `var_dump()`** (à confirmer par un test réel) : `dump()` s'intègre à VarDumper — sortie HTML structurée et repliable, profiler éventuel, sans interrompre l'exécution ni casser les en-têtes HTTP, et possibilité de centraliser les dumps via `server:dump`.

### Question 2 — Filtres maison `initiales` et `tel`

[Code] `src/Twig/AppExtension.php` (extension `AbstractExtension`, auto-enregistrée grâce à `autoconfigure: true`) déclare :
- `new TwigFilter('initiales', [$this, 'initiales'])` : `initiales(array $personne)` prend la 1re lettre du prénom et du nom (`mb_substr` + `mb_strtoupper`), ex. « P. J. » ;
- `new TwigFilter('tel', [$this, 'tel'], ['is_safe' => ['html']])` : `tel()` renvoie `<a href="tel:…">…</a>` en **échappant lui-même** le numéro (`htmlspecialchars` sur l'affichage et sur le `href` après `preg_replace('/[^0-9+]/', '', …)`) ; numéro vide -> chaîne vide.
[Commande] Vérifié en conditions réelles : les cartes affichent `<span class="initiales">P. J.</span>` (aussi `M. L.`, `M. W.`) et `<a href="tel:0600000001">06 00 00 00 01</a>` ; le téléphone vide de Maëlle Le Gall affiche `-`. [Commande] `debug:twig` liste bien les filtres **`initiales`** et **`tel`**.
[Commande] **Test direct de `is_safe`** : **sans** l'option, le HTML renvoyé par le filtre est échappé par Twig (`&lt;a...&gt;` s'affiche comme du texte) ; **avec** `is_safe: ['html']`, le lien est bien rendu et les données restent échappées par le filtre lui-même.
[Documentation] **Pourquoi échapper soi-même avec `is_safe`** : cette option dit à Twig de **ne plus échapper** le résultat (il est déclaré « sûr » en HTML) ; la responsabilité de l'échappement retombe donc sur le filtre — d'où les `htmlspecialchars` sur le numéro affiché et sur le `href` dans `tel()`, pour qu'un numéro malveillant ne puisse pas injecter du HTML ou des attributs.

### Question 3 — Page `/etudiants` et lien de menu actif

[Code] `EtudiantController` : `#[Route('/etudiants', name: 'etudiant_index', methods: ['GET'])]` construit une liste plate (`nom`, `sujet`, `tuteur`, `tuteurId`) sur le modèle de la page sujets. `templates/etudiant/index.html.twig` : tableau ÉTUDIANT / SUJET / TUTEUR, tuteur en lien `path('tuteur_show', {id: etudiant.tuteurId})`, `for…else` « Aucun étudiant. ».
[Commande] Vérifié : `GET /etudiants` -> **200**, 3 lignes (Léa Martin, Noah Durand, Erwan Kerboul) avec leurs sujets et liens tuteurs. Le dernier lien de la navbar est branché (`path('etudiant_index')`).
**Lien de la page courante surligné** [Code] dans `base.html.twig` : `{% set route = app.request.attributes.get('_route') %}` puis classe conditionnelle `actif` (avec regroupement de routes pour Tuteurs : `tuteur_index`, `tuteur_show`, `tuteur_nouveau`). [Commande] Vérifié : sur `/sujets`, `<a href="/sujets" class="actif">Sujets</a>`.

---

## Vérification finale et arrêt des conteneurs

[Commande] `php bin/console debug:router` exécuté — **15 routes applicatives** (auxquelles s'ajoute la route de dev `_preview_error`) ont toutes un **nom explicite** et la **bonne méthode** :

| Nom | Méthode | Chemin |
|---|---|---|
| `main_index` / `main_index_alias` | GET | `/` / `/index` |
| `bonjour` | GET | `/bonjour/{nom}` |
| `tuteur_index` | GET | `/tuteurs` |
| `tuteur_show` | GET | `/tuteurs/{id}` |
| `tuteur_nouveau` | GET | `/tuteurs/nouveau` |
| `tuteur_enregistrer` | **POST** | `/tuteurs/enregistrer` |
| `sujet_index` | GET | `/sujets` |
| `etudiant_index` | GET | `/etudiants` |
| `profil_index`, `profil_show`, `profil_nouveau`, `profil_modifier`, `profil_desactiver`, `profil_supprimer` | GET / GET\|POST / POST | `/profils…` (ajout : TP Doctrine suivant) |
| `_preview_error` | ANY | `/_error/{code}.{_format}` (dev, hors routes applicatives) |

[Commande] Contrôles de syntaxe : `php bin/console lint:twig templates` -> `[OK] All 15 Twig files contain valid syntax.` ; `php bin/console lint:yaml config` -> `[OK] All 10 YAML files contain valid syntax.`

[Non vérifié] **Arrêt final des conteneurs** : il n'a pas été effectué à la fin de ce compte rendu. La pile Projet est laissée en cours d'exécution pour consultation. Des arrêts et redémarrages ont été réalisés pendant les tests de persistance, sans suppression de volume.

---

## Question de réflexion (vers le TP 3) — De quoi le composant Form aurait-il besoin ?

[Documentation] Pour générer **et** valider seul le formulaire d'inscription d'un tuteur, le composant Form de Symfony aurait besoin de :

1. **La liste des champs et leur type** : `TextType` (nom, prénom, téléphone, entreprise), `EmailType` (email), `ChoiceType` **expanded** (radios civilité), `ChoiceType` *multiple* expanded (cases compétences, langues), `ChoiceType` simple (select secteur) ;
2. **Les règles de validation de chaque champ** : contraintes `NotBlank`, `Email`, `Choice` avec les valeurs autorisées — soit exactement les règles aujourd'hui écrites à la main dans `valider()` ;
3. **Le modèle de données** sur lequel mapper : un tableau `valeurs` ou une classe (ex. future entité `Tuteur`) avec les *property paths* de chaque champ ;
4. **Les listes de choix** elles-mêmes (civilités, secteurs, compétences, langues) sous forme de tableaux code -> libellé ;
5. **Des options de rendu** : labels, attributs HTML, thème Twig (`form_theme`) pour contrôler le HTML produit ;
6. **L'identifiant du jeton CSRF** et l'URL/méthode de soumission (`action`, `method`).

Avec ces informations, le composant génère chaque champ, **hydrate** les données soumises, **valide** les contraintes, **ré-affiche** les valeurs et les erreurs — c'est-à-dire tout ce qui a dû être fait manuellement en partie 6 (et la protection CSRF, déjà esquissée ici à la main).

---

## Annexe A — Commandes exécutées et résultats

Commandes réellement exécutées dans `symfony_app` (`docker exec symfony_app bash -lc 'cd /var/www/apptuteur && …'`) ou sur l'hôte :

| Commande | Résultat obtenu |
|---|---|
| `docker ps` | `symfony_app` (PHP 8.1.34), `symfony_web` (nginx, `0.0.0.0:8000->80`), `symfony_db`, `phpmyadmin` : *Up* |
| `php bin/console debug:router` | 15 routes applicatives + `_preview_error` (table reproduite ci-dessus) |
| `php bin/console lint:twig templates` | `[OK] All 15 Twig files contain valid syntax.` |
| `php bin/console lint:yaml config` | `[OK] All 10 YAML files contain valid syntax.` |
| `php bin/console debug:twig` | sections `Functions` / `Filters` / `Tests` / `Globals` ; filtres `upper`, `default`, `date`, `raw`, `sort`, `merge`, `initiales`, `tel`… ; fonctions `path`, `asset`, `include`, `parent`, `constant`, `csrf_token`, `dump`… |
| `php bin/console debug:container App\Service\TuteurProvider` | `Autowired yes`, `Autoconfigured yes`, `Shared yes`, `Public no` |
| `php bin/console debug:autowiring Tuteur` | types correspondant à « Tuteur » listés |
| `composer show` | `twig/twig 3.32.1`, `symfony/twig-bundle 6.4.48`, `symfony/asset 6.4.34`, `twig/extra-bundle 3.32.0`, `symfony/debug-bundle 6.4.35`, `symfony/security-csrf 6.4.31` |
| `composer require twig --dry-run` | résolution vers `symfony/twig-pack v1.0.1` ; aucune trace laissée : 0 occurrence de `twig-pack` dans `composer.lock`, `vendor/symfony/twig-pack` absent (vérifié après coup) |
| `git log --oneline` | historique contenant `d2fc355` et `bc83421`, avec des modifications de finalisation en cours (rapports, CSS) |
| Recettes GitHub `symfony/recipes` (`twig-bundle/6.4`) | `base.html.twig` d'origine (4 blocs) et `twig.yaml` (identique à celui du projet) récupérés et comparés |
| `grep` divers (code et CSS) | aucun `\|raw`, `dump(`, `\|sort` dans `templates/` ; aucun `htmlspecialchars` dans `src/Controller/` ; seuls `addFlash('success', …)` dans `src/` ; `tr:hover` (ligne 94) et `.badge-info`/`.badge-success`/`.badge-warning` (lignes 121/126/131) présents dans `app.css` ; `VAR_DUMPER_SERVER` absente de `.env`, `.env.dev`, `Dockerfile`, `docker-compose.yml` et de l'environnement du conteneur |

### Tests directs complémentaires (résultats reportés tels quels)

| Test | Résultat |
|---|---|
| Contenu hors blocs dans un template qui étend un autre | `Twig\Error\SyntaxError: A template that extends another one cannot include content outside Twig blocks...` (le contenu n'est pas ignoré, le template est refusé) |
| `raw` via `ArrayLoader` sur `<img src=x onerror=alert(1)>` | `&lt;img src=x onerror=alert(1)&gt;|<img src=x onerror=alert(1)>` — `raw` désactive bien l'échappement |
| Chaîne `lower\|capitalize` sur `jOHN` | `John` |
| Filtre `tel` sans / avec `is_safe: ['html']` | sans : lien échappé (`&lt;a...&gt;`) ; avec : lien rendu, données toujours échappées par le filtre |

### Requêtes HTTP réelles (base `http://localhost:8000`, curl)

| Requête | Résultat |
|---|---|
| `GET /`, `/bonjour`, `/bonjour/John`, `/tuteurs`, `/tuteurs/1`, `/sujets`, `/etudiants`, `/tuteurs/nouveau`, `/css/app.css` | **200** chacun |
| `GET /tuteurs/99` | **404** « Tuteur introuvable. » (+ en-tête `X-Debug-Exception`) |
| `GET /tuteurs/abc` | **404** « No route found… » (requirement `\d+`) |
| `GET /bonjour/<i>John` et `/bonjour/<img src=x onerror=alert('XSS')>` | sortie **échappée** (`&lt;i&gt;john`, `&lt;img …&gt;`) |
| `GET /tuteurs?sort=motdepasse&dir=nimportequoi` | **200**, repli sur tri `nom`/`asc` (liste blanche) |
| `GET /tuteurs?sort=nbEtudiants&dir=desc` | ordre Johnson (2) -> Le Gall (1) -> Walberg (0) |
| `GET /tuteurs?vue=cartes` | 3 cartes via le partial, initiales + liens `tel:` + badges de compétences, **sans** bouton Contacter |
| `GET /tuteurs/1` / `/tuteurs/2` | fiche avec bouton **Contacter** (embed) ; `/tuteurs/2` -> « Aucun étudiant pour ce tuteur. » |
| `GET /sujets?entreprise=Acme` | option `selected` conservée, « 3 sujets affichés. » |
| `GET /sujets?entreprise=Globex` (ou `ZZZ`) | « Aucun sujet pour cette entreprise. » + « 0 sujet affiché. » |
| `POST /tuteurs/enregistrer` avec **faux jeton** CSRF | **403** |
| `POST /tuteurs/enregistrer` jeton valide, champs invalides (dont `nom=<script>alert(1)</script>`) | **200**, 5 messages d'erreur en haut, valeur ré-affichée **échappée** |
| `POST /tuteurs/enregistrer` tout valide (preuve PRG) | **302** `Location: /tuteurs` -> 1er `GET /tuteurs` : **200** avec flash « Le formulaire de PRG Observation a été validé. » -> 2e `GET /tuteurs` : **200 sans flash** |

---

## Annexe B — Points laissés explicitement non vérifiés

1. **`for…else` « Aucun tuteur » avec liste vide** (partie 3, Q4) : présent dans le code mais jamais déclenché en conditions réelles (cela aurait demandé de modifier le contrôleur).
2. **Rendu visuel dans un navigateur** (partie 3, Q10 et partie 5, Q1) : `tr:nth-child(even)`, `tr:hover` et les variantes `.badge-info`/`.badge-success`/`.badge-warning` sont présents dans `app.css` [Code] et le fichier est servi en HTTP 200 [Commande], mais aucun contrôle visuel navigateur n'a été fait.
3. **Cas « 1 sujet affiché. »** (partie 5, Q8) : non observable avec le jeu de données (Acme = 3 sujets, Globex = 0) ; code relu seulement.
4. **Comparatif du nombre de lignes de `FormController` avant/après migration** (partie 6, Q4) : impossible — version TP 1 absente du dépôt (historique Git disponible ne contenant pas cette version).
5. **`{{ dump(tuteur) }}`** (partie 7, Q1) : non testé — `debug.yaml` configure `dump_destination: "tcp://%env(VAR_DUMPER_SERVER)%"` alors que `VAR_DUMPER_SERVER` n'est définie nulle part (`.env`, `.env.dev`, `Dockerfile`, `docker-compose.yml`, environnement du conteneur), `web-profiler-bundle` est absent et aucun `dump()` ne figure dans les templates ; l'emplacement du résultat n'a pas été observé (aucun rendu inline affirmé).
6. **Boucle flash `app.flashes('error')`** du layout : présente mais jamais alimentée ni testée (aucun `addFlash('error', …)` dans le code).
7. **`symfony server:start`** (étape 0) : non utilisé — application servie par nginx/`symfony_web:8000` + php-fpm ; toutes les URLs testées via `http://localhost:8000`. **`docker-compose down` / CTRL+D** (fin de TP) : non exécuté à la fin du compte rendu ; la pile Projet est laissée active, les tests de persistance ayant été faits sans suppression de volume.
8. **Persistance du formulaire** : hors périmètre — le code indique explicitement une validation sans enregistrement en base (Doctrine introduit au TP suivant).

Les écarts d'implémentation par rapport au sujet (sans être des points « non vérifiés ») sont signalés **[Écart]** dans le corps du rapport : formulation du message « Inconnu », `default('-')` au lieu de `'—'`, compteur basé sur `tuteurs|length`, indicateur de tri textuel `(asc)/(desc)` au lieu de flèches graphiques, liens de navigation tous branchés + lien Profils, page d'accueil `/` et `/index`, tri des sujets dans le contrôleur, protection CSRF ajoutée manuellement, texte du flash et classe `flash-succes`, `COMPETENCES` exposée par le provider.

---

## Addendum de finalisation — état actuel vérifié

**Date :** 29/12/2026. **Précédence :** cet addendum décrit le livrable après le nettoyage `92d2270` et prévaut sur les inventaires de fichiers et de routes du corps historique.

| Contrôle | Résultat observé dans l'état actuel |
|---|---|
| Anciens fichiers TP4 | `TuteurController`, `EtudiantController`, `SujetController`, `FormController`, `TuteurProvider`, `AppExtension` et `templates/main/bonjour.html.twig` sont absents |
| Anciennes routes TP | `GET /bonjour`, `/tuteurs`, `/sujets` et `/etudiants` répondent **404** : leur retrait est volontaire, pas une régression |
| Routes du projet | `GET /`, `/profils`, `/demo/connexion` et `/statistiques` répondent **200** |
| Templates actuels | 11 fichiers Twig ; `lint:twig templates` réussit |
| Filtres Twig maison | `initiales` et `tel` n'apparaissent plus dans `debug:twig` |
| Données de démonstration | 10 profils et 0 cœur |

Les annexes A et B ci-dessus restent des preuves de l'exercice historique. Elles ne constituent plus une liste d'URL à tester sur le livrable actuel. Les notions Twig expliquées dans ce rapport restent applicables aux templates Affinités ; les fonctionnalités et les routes effectivement livrées sont documentées dans `Projet-Affinites.md`.

Aucun code, template ou paramètre applicatif n'a été modifié lors de la rédaction de cet addendum.
