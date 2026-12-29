# Compte rendu — TP3 : routes et contrôleurs Symfony

- **Filière :** L3 MIAGE — Programmation Web
- **Projet de référence :** `Projet/apptuteur`
- **Source pédagogique :** `TP/TP3/TP PW 03.md`
- **Date des vérifications :** 29/12/2026
- **Périmètre initial :** correction et finalisation du compte rendu uniquement. Conformément au périmètre choisi, les exercices TP n'étaient pas réintégrés dans le livrable Affinités lors de cette passe.

## Addendum ultérieur — application TP3 autonome

Le code du TP3 est livré dans [`TP3/apptuteur`](../../TP3/apptuteur/README.md), séparément de `Projet/apptuteur`. Cette application Symfony 6.4 / Twig ne contient ni Doctrine ni fonctionnalité Affinités. Elle implémente les routes `/`, `/index`, `/bonjour/{nom}` et `/calcul/{nombre}`.

Vérification indépendante sur copie temporaire : installation Composer, lints PHP/YAML/Twig/conteneur et routes conformes. Les requêtes ont confirmé `/` et `/index` en 200, `/bonjour` avec `Inconnu`, `/bonjour/Alice` en 200, `/bonjour/35` en 404 et POST `/bonjour/Alice` en 405. Après correction de la commande de serveur documentée, une seconde passe a rejoué ces contrôles avec succès. Aucun `vendor/` ni `var/` n'est livré.

La route `calcul` repose sur une **hypothèse explicitement documentée**, et non sur une exigence officielle confirmée : `indexter(int $nombre)` calcule une table de 1 à 10 pour un entier de 1 à 6 chiffres, avec la contrainte `[1-9]\d{0,5}`. La vérification indépendante a confirmé `/calcul/18` en 200 avec dix lignes et les résultats 18/180, `/calcul/999999` en 200, les rejets 404 de zéro, zéros initiaux, sept chiffres et valeurs non numériques, ainsi que POST en 405. Les anciennes routes ont été rejouées sans régression. La suite du sujet reste nécessaire pour confirmer ou corriger cette hypothèse.

## 1. Méthode et état des sources

Ce document distingue cinq sortes d'informations :

- **[Sujet]** : question présente dans le rapport source du TP3 ;
- **[Code Git]** : fait vérifiable dans un commit du dépôt `Projet` ;
- **[Vérifié]** : commande ou requête exécutée pendant une passe de finalisation ;
- **[Réponse attendue]** : explication pédagogique ou comportement Symfony attendu, sans prétendre qu'il a été rejoué dans l'état actuel ;
- **[Hypothèse]** : choix d'implémentation réalisé faute de consigne complète, explicitement soumis à confirmation.

Le rapport source mélange parfois la réponse attendue et le code réellement livré. Les sections suivantes corrigent cette confusion. L'historique Git consulté contient notamment les commits `d2fc355`, `bc83421`, `5fbbf07` et `92d2270`.

### Synthèse

| Partie | État établi |
|---|---|
| Partie 1, questions 1 à 8 | Les réponses sont présentes dans le rapport source, mais plusieurs explications et extraits doivent être corrigés ; voir section 3 |
| Partie 2, questions 1 à 3 | La route `/bonjour/{nom}` avec la valeur par défaut `Inconnu` existe dans les versions Git d'avant nettoyage |
| Partie 2, question 4 | Sans contrainte, la valeur `35` est acceptée comme paramètre de route de type chaîne |
| Partie 2, question 5 | La contrainte `[A-Za-z]+` n'apparaît dans aucun commit de `MainController.php` ; l'affirmation du rapport source n'est donc pas confirmée par le code |
| Partie 2, question 6 | La limitation `methods: ['GET']` est bien présente dans les versions Git d'avant nettoyage |
| Partie 2, question 7 | La source s'arrête après la demande de `indexter()` / `/calcul/18` et aucun code historique n'existe ; l'application TP3 séparée implémente désormais une hypothèse documentée et testée, à confirmer par le sujet complet |
| État actuel | Les routes TP ont été retirées volontairement du livrable Affinités par le commit `92d2270` |

## 2. Rappel : rôle d'un contrôleur et d'une route

Un **contrôleur** est une classe PHP qui reçoit une requête et retourne une réponse. Dans Symfony, une **route** associe une URL et éventuellement une méthode HTTP à une méthode du contrôleur.

Le déroulé simplifié est :

```text
Requête HTTP -> routeur Symfony -> méthode du contrôleur -> objet Response -> réponse HTTP
```

Le contrôleur peut construire directement une `Response` ou rendre un template Twig grâce à `AbstractController`. La route ne contient pas la logique métier : elle indique seulement quel code doit traiter l'URL.

## 3. Partie 1 — Découverte des routes et des contrôleurs

### Question 1 — Créer `MainController`

**[Sujet]** Le rapport source demande un contrôleur avec une route `/index`.

**[Réponse attendue]** La classe doit se trouver dans `src/Controller/MainController.php`, utiliser le namespace `App\Controller` et importer `Response` ainsi que l'attribut `Route`. Un extrait de méthode correct est :

```php
#[Route('/index', name: 'tp3_index', methods: ['GET'])]
public function index(): Response
{
    return new Response('<html><body>Votre première page</body></html>');
}
```

Cet extrait suppose les imports et la classe qui l'entourent. Il ne s'agit pas d'un fichier complet à copier dans le projet Affinités actuel. La balise fermante `?>` est inutile dans un fichier PHP qui ne contient que du code.

### Question 2 — Tester `http://localhost:8000`

**[Réponse attendue]** Une route déclarée sur `/index` ne répond pas automatiquement à `/`. Pour obtenir la page à la racine, il faut déclarer `/`, ajouter une seconde route vers la même action, ou configurer une redirection.

Le comportement de `/` dépend donc des routes déjà présentes dans le projet ; il ne faut pas affirmer que Symfony affiche toujours une page standard dans ce cas.

**[Vérifié — état actuel]** `GET /` répond **200** avec la page Affinités, tandis que `GET /index` répond **404** depuis le nettoyage. Ce 404 actuel ne décrit pas le comportement de l'ancien exercice.

### Question 3 — Ajouter une action sur `/bonjour`

**[Réponse attendue]** Une seconde méthode peut porter l'attribut `#[Route('/bonjour', ...)]` et retourner une `Response`. Le HTML doit être bien formé : le rapport source contient notamment des balises fermantes mal orthographiées, qu'il ne faut pas recopier.

Dans la version ultérieure avec paramètre de route, `/bonjour` devient possible grâce à la valeur par défaut du paramètre `{nom}`.

### Question 4 — Requêtes et réponses HTTP

**[Réponse attendue]** Une requête HTTP comprend :

1. une ligne de départ avec la méthode, la ressource et la version du protocole ;
2. des en-têtes ;
3. éventuellement un corps, par exemple pour un formulaire POST.

Exemple de forme générale :

```http
GET /bonjour?nom=Alice HTTP/1.1
Host: localhost:8000
```

La réponse comprend :

1. une ligne de statut avec la version et le code ;
2. des en-têtes ;
3. un corps contenant la ressource ou le résultat.

Exemple pour une page HTML :

```http
HTTP/1.1 200 OK
Content-Type: text/html; charset=UTF-8

<html><body><h1>Bonjour Alice</h1></body></html>
```

Le code `200` indique un succès, `404` une ressource qui ne correspond à aucune route ou à aucune ressource trouvée, et `405` une méthode HTTP non autorisée pour une route existante. L'exemple JSON du rapport source ne doit pas être associé à une réponse HTML : le `Content-Type` doit décrire le corps réellement renvoyé.

### Question 5 — Récupérer un paramètre de l'URL

**[Réponse attendue]** Pour une URL comme `/bonjour?nom=Alice`, `nom` est un paramètre de la **query string**. Dans une action Symfony, le plus simple est de faire injecter la requête courante :

```php
$nom = $request->query->get('nom', 'Inconnu');
```

Le second argument est la valeur utilisée si le paramètre est absent. Il ne faut pas confondre cette query string avec une variable de chemin comme `{nom}` dans `/bonjour/{nom}`.

### Question 6 — Rôle de `Request::createFromGlobals()`

**[Réponse attendue]** Cette méthode fabrique un objet `Request` à partir des superglobales PHP, notamment `$_GET`, `$_POST`, `$_COOKIE`, `$_FILES` et `$_SERVER`.

Dans un contrôleur Symfony, il est préférable de recevoir l'objet `Request` déjà construit par le framework :

```php
public function bonjour(Request $request): Response
{
    $nom = $request->query->get('nom', 'Inconnu');

    return $this->render('main/bonjour.html.twig', [
        'nom' => $nom,
    ]);
}
```

L'appel manuel à `createFromGlobals()` dans l'action est donc généralement inutile. Cet exemple suppose que le contrôleur étend `AbstractController` et que le template `main/bonjour.html.twig` existe.

### Question 7 — Fonction après modification et sécurité

**[Réponse attendue]** La valeur récupérée peut être transmise à un template Twig :

```php
return $this->render('main/bonjour.html.twig', [
    'nom' => $nom,
]);
```

Le template peut ensuite afficher `{{ nom }}`. Twig échappe automatiquement cette sortie dans un contexte HTML.

**[Correction importante]** Concaténer directement `$nom` dans du HTML avec `'...' . $nom . '...'` sans échappement crée une faille XSS si la valeur contient du HTML ou du JavaScript. Si une `Response` HTML est construite sans Twig, il faut notamment utiliser :

```php
htmlspecialchars($nom, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
```

La solution Twig est préférée dans la suite du TP, car elle sépare le contrôleur de la vue et applique l'échappement automatique.

### Question 8 — Méthode HTTP utilisée par le navigateur

**[Réponse attendue]** La saisie d'une URL dans la barre d'adresse et le clic sur un lien utilisent normalement **GET**. Un formulaire utilise la méthode déclarée dans son attribut `method`, couramment `GET` ou `POST`.

GET demande une ressource et ne doit pas être utilisé pour une action qui modifie des données. Les envois de formulaires du projet Affinités utilisent donc POST pour les écritures.

## 4. Partie 2 — Routes paramétrables

### Questions 1 et 2 — Variable `{nom}` et argument de l'action

**[Réponse attendue]** La route `/bonjour/{nom}` déclare un paramètre de chemin. Symfony transmet sa valeur à l'argument de même nom dans l'action :

```php
public function bonjour(string $nom): Response
```

Ainsi, `/bonjour/Alice` fournit la chaîne `Alice`. Sans valeur par défaut, `/bonjour` ne satisfait pas une route dont le paramètre est obligatoire.

**[Code Git]** Les versions `d2fc355` et `bc83421` de `MainController.php` contiennent bien une action `bonjour(string $nom)` associée à `/bonjour/{nom}`.

### Question 3 — Valeur par défaut

**[Réponse attendue]** L'option `defaults` rend le paramètre facultatif :

```php
#[Route('/bonjour/{nom}', defaults: ['nom' => 'Inconnu'], methods: ['GET'])]
```

`/bonjour` peut alors utiliser `Inconnu`, tandis que `/bonjour/Alice` utilise `Alice`.

**[Code Git]** Cette valeur par défaut et la limitation à GET sont présentes dans les versions d'avant nettoyage. Le nom de l'action dans le dépôt était `bonjour`, et non `indexbis` comme dans certains extraits du rapport source.

### Question 4 — Que se passe-t-il avec `/bonjour/35` ?

**[Réponse attendue]** Sans `requirements`, `35` satisfait le paramètre de route. La valeur issue de l'URL est une chaîne ; avec l'action déclarée ci-dessus, `$nom` vaut donc `'35'`.

Il ne suffit pas que la valeur ressemble à un entier pour qu'elle soit refusée ou convertie. Une contrainte de route ou une validation explicite est nécessaire si seules les lettres sont acceptées.

**[Code Git]** Aucune contrainte `requirements` n'accompagnait la route dans les versions consultées. Le rapport source laissait cette question sous forme d'interrogation ; la réponse est donc que `35` était accepté comme chaîne dans cette version.

### Question 5 — Contrainte avec une expression régulière

**[Réponse attendue]** La contrainte demandée est :

```php
requirements: ['nom' => '[A-Za-z]+']
```

L'attribut complet de référence, hors livrable actif, serait :

```php
#[Route(
    '/bonjour/{nom}',
    name: 'tp3_bonjour',
    defaults: ['nom' => 'Inconnu'],
    requirements: ['nom' => '[A-Za-z]+'],
    methods: ['GET']
)]
public function bonjour(string $nom): Response
```

Avec cette expression :

- `Alice` est accepté ;
- `35` ne correspond pas à la route et produit une erreur 404 ;
- les lettres accentuées ne sont pas acceptées par `[A-Za-z]`, qui ne couvre que l'alphabet ASCII non accentué.

**[Code Git]** La commande `git log --all -S'requirements' -- apptuteur/src/Controller/MainController.php` ne retourne aucun commit. La contrainte n'apparaît donc dans aucun commit de l'historique du dépôt actif. Le rapport source ne doit pas présenter son résultat 404 comme une preuve que cette contrainte était réellement en place.

### Question 6 — Restreindre la route à GET

**[Réponse attendue]** L'option à ajouter est :

```php
methods: ['GET']
```

Une requête POST sur un chemin qui correspond par ailleurs à cette route est refusée, généralement avec un statut **405 Method Not Allowed**.

**[Code Git]** Cette option était bien présente sur les routes `/index`, `/` et `/bonjour/{nom}` avant leur suppression.

### Question 7 — Méthode `indexter()` et route `/calcul/18` (hypothèse documentée)

**[Sujet disponible]** La source se termine par la phrase :

> Créer une méthode indexter dans ce même contrôleur, dont la route sera /calcul/18.

**[Code Git]** La commande `git log --all -S'indexter' -- apptuteur/src/Controller/MainController.php` ne retourne aucun commit. Aucune méthode `indexter()` n'existe dans l'historique du livrable Affinités.

**[Vérifié — projet Affinités]** `GET /calcul/18` répond **404** sur `Projet/apptuteur`, et son `debug:router` ne liste aucune route de calcul. Ce résultat concerne uniquement le livrable Affinités, qui exclut volontairement les exercices TP.

**[Code TP séparé]** L'application [`TP3/apptuteur`](../../TP3/apptuteur/README.md) contient désormais `MainController::indexter(int $nombre)`, la route GET `calcul` sur `/calcul/{nombre}`, la contrainte `[1-9]\d{0,5}` et le template `main/calcul.html.twig`. La table de 1 à 10 est calculée dans le contrôleur.

**[Hypothèse]** La généralisation en `/calcul/{nombre}`, la table de 1 à 10 et la limite de 1 à 6 chiffres sont des choix d'implémentation, pas des exigences officielles confirmées. Ils sont signalés dans le template, sur la page d'accueil et dans la section « Hypothèse à confirmer » du README. La suite du sujet reste nécessaire pour les confirmer ou les corriger.

**[Vérifié — application TP3 séparée]** La revue indépendante a confirmé quatre routes applicatives, `/calcul/18` en 200 avec dix lignes et les résultats 18/180, `/calcul/1` et `/calcul/999999` en 200, les rejets 404 de `/calcul/0`, `/calcul/000018`, `/calcul/1000000`, `/calcul/abc`, `/calcul/-1` et `/calcul`, ainsi que POST `/calcul/18` en 405. Les routes `/`, `/index` et `/bonjour` ont été rejouées sans régression.

## 5. Vérifications de l'état actuel

Ces contrôles décrivent le livrable nettoyé ; ils ne sont pas présentés comme des tests de l'ancienne implémentation TP3.

### Routes Symfony

`php bin/console debug:router --show-controllers` liste 15 routes applicatives et la route interne `_preview_error`. Pour `MainController`, seule la route suivante subsiste :

| Nom | Méthode | Chemin | Action |
|---|---|---|---|
| `main_index` | GET | `/` | `MainController::index()` |

### Requêtes HTTP exécutées

| Requête | Code observé | Interprétation |
|---|---:|---|
| `GET /` | 200 | Accueil Affinités actif |
| `GET /index` | 404 | Ancienne route TP retirée |
| `GET /bonjour` | 404 | Ancienne route TP retirée |
| `GET /bonjour/Alice` | 404 | Ancienne route TP retirée |
| `GET /bonjour/35` | 404 | Route retirée, pas démonstration de la contrainte `[A-Za-z]+` |
| `GET /calcul/18` | 404 | Hors périmètre du livrable Affinités ; la route existe seulement dans l'application TP3 séparée, sous hypothèse documentée |

## 6. Corrections rédactionnelles apportées au rapport source

- distinction entre paramètre de query string `?nom=...` et paramètre de chemin `{nom}` ;
- remplacement du conseil général d'appeler `Request::createFromGlobals()` dans le contrôleur par l'injection de `Request` ;
- ajout de l'avertissement XSS sur la concaténation HTML non échappée ;
- correction des exemples HTTP et de l'association entre `Content-Type` et corps de réponse ;
- suppression de l'affirmation non prouvée selon laquelle la contrainte `[A-Za-z]+` était présente ;
- distinction entre un 404 causé par une contrainte et un 404 causé par la suppression de toute la route ;
- signalement explicite du caractère hypothétique de l'implémentation de `/calcul/{nombre}` faute de suite de l'énoncé, avec distinction entre les tests de l'application TP3 et le 404 du livrable Affinités.

## 7. Conclusion

Les notions du TP3 sont maintenant documentées avec des réponses corrigées et une trace précise de ce qui existait réellement dans Git. Le livrable Affinités reste volontairement séparé de ces exercices.

L'application TP3 séparée est désormais livrée avec quatre routes et des tests indépendants concluants, y compris pour `indexter()` / `/calcul/{nombre}`. Cette dernière implémentation reste une hypothèse à confirmer par la suite du sujet ; elle n'a pas été réintégrée dans Affinités. Aucun code du livrable Affinités n'a été modifié.
