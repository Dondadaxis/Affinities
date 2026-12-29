# Projet Affinités — suivi d’implémentation

## État au 29/12/2026

- Étape 0 : socle Symfony/Doctrine, CRUD des profils, migrations et 10 profils fictifs disponibles.
- Partie 1 : **terminée et testée** — choix d’un profil courant en session et déconnexion.
- Partie 2 : **terminée et testée** — entité `Coeur`, migration, envoi en POST, refus métier et détection d’un match réciproque.
- Partie 3 : **terminée et testée** — page « Mes cœurs », matchs, badges de relation et retrait sécurisé.
- Partie 4 : **terminée et testée** — page « Découvrir », exclusions et filtres de ville et d’âge.
- Partie 5 : **terminée et testée** — finitions Twig et statistiques des profils et des cœurs.
- Partie 6 : **terminée et testée** — scénarios de vérification, base vierge et livrables Git contrôlés.

Ce choix de profil est un outil de démonstration : il ne constitue ni une authentification ni une protection des comptes. Toute personne peut choisir n’importe quel profil actif.

## Partie 1 — Le profil courant

### Routes ajoutées

| Nom | Méthode | Chemin | Rôle |
|---|---|---|---|
| `demo_connexion` | GET | `/demo/connexion` | Liste les profils actifs triés par pseudo |
| `demo_choisir` | POST | `/demo/connexion/{id}` | Enregistre le profil choisi en session |
| `demo_deconnexion` | POST | `/demo/deconnexion` | Retire le profil courant de la session |

`SessionController` hérite d’`AbstractController`. Le template `templates/demo/connexion.html.twig` présente une carte et un formulaire POST par profil, avec le bouton « Utiliser ce profil » et un jeton `csrf_token('demo_choisir')`.

Lors du choix, le contrôleur vérifie le jeton, charge le profil et refuse un identifiant absent ou inactif avec une erreur 404. Il enregistre ensuite deux valeurs en session :

- `profil_id` : identifiant numérique du profil ;
- `profil_pseudo` : pseudo utilisé pour l’affichage dans le layout.

La déconnexion vérifie son propre jeton `demo_deconnexion`, puis appelle `remove()` sur ces deux clés. Les autres données de session, notamment celles liées aux jetons CSRF, sont préservées.

Le layout `base.html.twig` affiche le pseudo et un formulaire « Changer de profil » lorsque `profil_pseudo` est présent. Sinon, il affiche le lien « Choisir un profil ». Cette logique est commune à toutes les pages.

La méthode privée `ProfilController::profilCourant()` a également été ajoutée pour les parties suivantes : elle relit l’identifiant en session, recharge le profil avec le repository et ne le retourne que s’il existe encore et reste actif.

## Réponses aux questions de l’énoncé

### Pourquoi conserver l’identifiant plutôt que l’objet `Profil` en session ?

L’identifiant est une donnée simple, stable et légère à sérialiser. Stocker un objet Doctrine complet pourrait figer un état devenu obsolète et poser des problèmes de sérialisation, notamment avec les relations paresseuses et le suivi d’identité de l’EntityManager. La session conserve seulement une référence ; l’objet métier est reconstruit au besoin.

### Pourquoi relire le profil en base à chaque requête ?

La relecture permet de vérifier que le profil existe toujours et qu’il est toujours actif. Elle évite de continuer à utiliser un profil désactivé ou supprimé après l’ouverture de la session. Elle fournit aussi les données à jour sans faire confiance à un objet sérialisé potentiellement ancien. Si l’identifiant est absent, inconnu ou inactif, `profilCourant()` retourne `null`.

### Pourquoi utiliser POST et CSRF pour modifier la session, sans écriture en base ?

Changer de profil modifie l’état de sécurité et le contexte des actions de l’utilisateur, même si aucune ligne SQL n’est écrite. Un simple lien GET pourrait être déclenché par un préchargement, un robot ou une page tiers et imposer un changement d’identité ou une déconnexion. POST matérialise une action volontaire et le jeton CSRF vérifie que la requête vient bien d’un formulaire de l’application. Cela protège contre le « login CSRF », le « logout CSRF » et le remplacement de l’identité de démonstration.

## Preuves de tests

Les tests ont été exécutés avec `curl`, un jar de cookies et les jetons CSRF réellement rendus par l’application.

| Vérification | Résultat obtenu |
|---|---|
| `GET /demo/connexion` | HTTP 200, 10 profils actifs et 10 formulaires « Utiliser ce profil » |
| `GET /demo/connexion/{id}` | HTTP 405 : le choix est réservé à POST |
| Choix avec jeton invalide | HTTP 403, aucun `profil_id` ni `profil_pseudo` enregistré |
| Choix valide de Lune29 | HTTP 302 vers `/profils`, message flash et pseudo affiché |
| Navigation après connexion | Pseudo présent sur `/`, `/profils` et `/tuteurs` |
| Choix de l’identifiant 999 | HTTP 404, session Lune29 inchangée |
| Profil inactif | Absent de la liste et refusé avec HTTP 404 |
| Déconnexion avec jeton invalide | HTTP 403, session Lune29 conservée |
| Déconnexion valide | HTTP 302 vers `/demo/connexion`, flash affiché et retour à l’état initial |
| Nettoyage | Base inchangée : 10 profils, aucune ligne de test conservée |

## Partie 2 — Envoyer un cœur

### Entité et migration

L’entité `Coeur` possède deux relations `ManyToOne` obligatoires vers `Profil` : `emetteur` et `destinataire`. Les deux colonnes de jointure sont `nullable: false` et utilisent `onDelete: 'CASCADE'`. La propriété `dateEnvoi` est un `datetime_immutable` initialisé par le constructeur avec `new \DateTimeImmutable()`.

La contrainte `coeur_unique` porte sur le couple (`emetteur_id`, `destinataire_id`). Elle complète le contrôle applicatif : même si deux requêtes concurrentes dépassent le contrôle du contrôleur, la base refuse le second doublon.

La migration `Version20261229112918` crée la table, les deux clés étrangères et l’index unique. L’inspection avec `SHOW CREATE TABLE coeur` confirme la présence de `coeur_unique` et des deux `ON DELETE CASCADE`. Cette vérification SQL a été exécutée ; le rendu graphique de phpMyAdmin n’a pas été contrôlé.

### Route et formulaire

| Nom | Méthode | Chemin | Rôle |
|---|---|---|---|
| `coeur_envoyer` | POST | `/profils/{id}/coeur` | Envoyer un cœur au profil actif désigné |

Le fragment `profil/_bouton_coeur.html.twig` contient un formulaire POST et un jeton `csrf_token('coeur_envoyer_' ~ profil.id)`. Il est inclus dans `profil/show.html.twig` uniquement si un profil courant actif existe et si son identifiant diffère de celui de la fiche.

`CoeurController::envoyer()` applique les contrôles dans l’ordre demandé : jeton CSRF, profil courant, destinataire existant et actif, refus de l’auto-envoi, refus du doublon, puis `persist()` et `flush()`. Une recherche du cœur inverse après l’écriture choisit le message « C’est un match avec … ! » ou « Cœur envoyé ». Tous les refus métier redirigent avec un message flash sans écriture ; un jeton invalide produit HTTP 403 et un destinataire absent ou inactif produit HTTP 404.

### Réponses aux questions de l’énoncé

**Quel est le type PHP de `$emetteur` ?** C’est un objet `?Profil`, pas un entier. Doctrine convertit cet objet en colonne SQL `emetteur_id INT NOT NULL`. Dans l’autre sens, il peut reconstruire la référence vers l’objet `Profil`.

**Que devient la relation dans phpMyAdmin ?** Les propriétés `emetteur` et `destinataire` deviennent deux colonnes de clés étrangères vers `profil(id)`. L’index unique empêche deux lignes avec le même couple. Grâce aux cascades, supprimer définitivement un profil supprime aussi les cœurs qu’il a émis et ceux qu’il a reçus.

**Que compare `findOneBy()` avec des objets `Profil` ?** Doctrine utilise les identifiants des objets pour construire les comparaisons SQL sur les clés étrangères. Il ne compare pas les instances PHP entre elles.

**Pourquoi ne pas utiliser un lien GET ?** L’envoi modifie la base. Un GET pourrait être déclenché par un préchargement, un robot ou une page tierce, et un rechargement pourrait répéter l’action. POST exprime une action volontaire ; le jeton CSRF vérifie son origine et l’unicité en base bloque les doublons.

### Preuves de tests de la partie 2

Les tests HTTP ont utilisé `curl`, des jars de cookies et les jetons réellement rendus par les formulaires. Des profils temporaires ont servi aux cas 404 et aux cascades.

| Vérification | Résultat obtenu |
|---|---|
| `GET /profils/2/coeur` | HTTP 405 : envoi réservé à POST |
| Jeton CSRF invalide | HTTP 403, nombre de cœurs inchangé |
| Bouton sans profil courant ou sur sa propre fiche | Formulaire absent |
| Bouton sur la fiche d’un autre profil | Formulaire POST et jeton présents |
| Envoi sans profil courant avec jeton valide | HTTP 302 vers le choix du profil, flash explicite, aucune écriture |
| Auto-envoi avec jeton valide | Message de refus, aucune ligne ajoutée |
| Lune29 vers Pixel35 | HTTP 302, message de succès, une ligne avec `date_envoi` renseignée |
| Second envoi identique | Message « déjà envoyé », toujours une seule ligne |
| Insertion SQL du même couple | Erreur de doublon refusée par `coeur_unique` |
| Pixel35 vers Lune29 après le premier envoi | Message de match, deux lignes réciproques |
| Destinataire supprimé ou désactivé après rendu du jeton | HTTP 404, aucune écriture |
| Suppression d’un profil avec cœurs émis et reçus | Les deux relations sont supprimées par cascade |
| Nettoyage | 10 profils actifs, 0 cœur et 0 profil temporaire |

La validation finale passe également : syntaxe de tous les fichiers PHP, 17 templates Twig, 10 fichiers YAML, mapping et schéma Doctrine, route `coeur_envoyer`, et HTTP 200 sur `/`, `/demo/connexion`, `/profils`, `/profils/1` et `/tuteurs`.

## Partie 3 — Mes cœurs et les matchs

### Page et requêtes

| Nom | Méthode | Chemin | Rôle |
|---|---|---|---|
| `coeur_mes_coeurs` | GET | `/mes-coeurs` | Afficher les matchs, les cœurs envoyés et les cœurs reçus |
| `coeur_retirer` | POST | `/coeurs/{id}/retirer` | Retirer un cœur envoyé par le profil courant |

Sans profil courant actif, `mesCoeurs()` redirige vers `demo_connexion` avec un message flash. Sinon, les cœurs envoyés et reçus sont lus avec `findBy()` et triés par `dateEnvoi` décroissant. `CoeurRepository::findMatchs()` utilise une auto-jointure de `Coeur` pour ne retenir que les cœurs envoyés dont l’inverse existe.

Le template `coeur/mes_coeurs.html.twig` présente trois sections, chacune avec une boucle `for/else` et la carte `profil/_carte.html.twig`. Les dates sont affichées et seuls les cœurs envoyés ont un formulaire de retrait. Le lien « Mes cœurs » est ajouté au menu uniquement dans le bloc de profil connecté.

### Retrait et état de la relation

`retirer()` vérifie le jeton `coeur_retirer_{id}`, recharge le profil courant et le cœur, puis contrôle que l’émetteur est bien le profil courant. Un cœur absent produit HTTP 404, une propriété incorrecte HTTP 403. La suppression utilise `remove()` puis `flush()`, suivie d’un message flash et d’une redirection vers `coeur_mes_coeurs`.

Dans `ProfilController::show()`, deux recherches calculent `envoye` et `recu` ; `match` vaut `envoye && recu`. Le template affiche le badge correspondant et ne montre le bouton d’envoi que si `not envoye`. Ainsi, un cœur reçu seul laisse le bouton disponible pour créer un match, tandis qu’un cœur déjà envoyé le masque.

### Réponses aux questions de l’énoncé

**Que représentent `c` et `r` ?** `c` est le cœur candidat, envoyé par le profil courant. `r` est le cœur réciproque joint à `c`. La condition inverse les rôles : `r.emetteur = c.destinataire` et `r.destinataire = c.emetteur`. Elle recherche donc le trajet opposé, et non une seconde copie du même envoi. Le filtre `c.emetteur = :moi` permet à chaque profil de voir ses propres matchs.

**Que fait Twig avec `coeur.destinataire.pseudo` ?** Twig appelle `getDestinataire()` puis `getPseudo()`. Si le profil n’est pas déjà dans le map d’identité Doctrine, la relation ManyToOne est chargée paresseusement au moment de l’affichage.

**Combien de requêtes la page exécute-t-elle ?** Avec le jeu mesuré de un match, deux cœurs envoyés et deux cœurs reçus, le journal général MySQL a compté **7 requêtes** : une pour recharger le profil courant, trois pour les listes et trois chargements paresseux de profils. Le map d’identité évite de recharger un profil déjà rencontré. Ce nombre dépend du jeu de données. La mesure a été faite avec le journal MySQL, puis celui-ci a été désactivé ; la barre de debug Symfony n’était pas activée.

**Pourquoi vérifier l’émetteur côté serveur ?** Masquer un bouton ne protège pas une route : un client peut forger ou rejouer une requête et les identifiants sont énumérables. Le CSRF vérifie l’origine du formulaire, pas le droit de supprimer la ligne. Le contrôle de l’identifiant de l’émetteur dans `retirer()` constitue donc la véritable autorisation.

### Preuves de tests de la partie 3

| Vérification | Résultat obtenu |
|---|---|
| `/mes-coeurs` sans profil courant | HTTP 302 vers le choix du profil et lien masqué |
| Page sans aucun cœur | HTTP 200, trois sections et trois messages `else` |
| Jeu de quatre cœurs | Matchs, envoyés et reçus corrects, tris décroissants |
| Boutons de retrait | Deux sur les cœurs envoyés, aucun sur les cœurs reçus |
| Match réciproque | Visible dans les pages des deux profils |
| Fiches profil | Badges match, envoyé et reçu corrects ; bouton masqué seulement après envoi |
| `GET /coeurs/{id}/retirer` | HTTP 405, aucune suppression |
| Jeton de retrait invalide | HTTP 403, aucune suppression |
| Retrait du cœur d’un autre profil avec jeton valide | HTTP 403, aucune suppression |
| Cœur absent avec jeton valide | HTTP 404 |
| Retrait de son propre cœur | Ligne supprimée, flash et HTTP 302 vers `/mes-coeurs` |
| Retrait d’un côté d’un match | Match disparu chez les deux profils, badges mis à jour |
| Mesure SQL | 7 requêtes pour 1 match, 2 envoyés et 2 reçus |
| Nettoyage | 10 profils actifs et 0 cœur de test |

La validation finale passe : syntaxe de tous les fichiers PHP, 18 templates Twig, 10 fichiers YAML, injection du conteneur, mapping et schéma Doctrine. Les pages principales répondent HTTP 200, ainsi que `/mes-coeurs` avec un profil connecté.

## Partie 4 — Découvrir des profils

### Route et filtrage

| Nom | Méthode | Chemin | Rôle |
|---|---|---|---|
| `profil_decouvrir` | GET | `/decouvrir` | Découvrir des profils actifs avec filtres facultatifs |

Sans profil courant actif, la route redirige vers `demo_connexion`. Le contrôleur nettoie les paramètres avec `trim()` et convertit uniquement les valeurs composées de chiffres avec `ctype_digit()` ; une autre valeur devient `null`, comme demandé. Les âges numériques hors de 18–99 et un minimum supérieur au maximum produisent une erreur sans appel à la recherche.

La liste d’exclusion contient toujours l’identifiant du profil courant, puis les identifiants des destinataires de ses cœurs. `ProfilRepository::decouvrir()` filtre les profils actifs avec `NOT IN (:exclus)`, applique la ville exacte et trie par date d’inscription décroissante, puis par pseudo pour départager les dates identiques.

Les filtres d’âge sont traduits en bornes sur `dateNaissance` :

- âge minimum : `dateNaissance <= aujourd’hui - ageMin années` ;
- âge maximum : `dateNaissance > aujourd’hui - (ageMax + 1) années`.

La seconde borne est stricte : une personne qui a déjà `ageMax + 1` ans aujourd’hui est exclue, tandis qu’une personne qui a exactement `ageMax` ans reste incluse.

Le template `profil/decouvrir.html.twig` contient le formulaire GET avec les champs `ville`, `ageMin` et `ageMax` de type number entre 18 et 99. Les critères validés restent affichés. Chaque carte réutilise `_carte.html.twig` et `_bouton_coeur.html.twig`. Le lien « Découvrir » est présent dans le menu avec sa classe active.

### Réponses aux questions de l’énoncé

**Pourquoi la liste d’exclusion n’est-elle jamais vide ?** Elle contient au minimum l’identifiant du profil courant. La clause `NOT IN (:exclus)` reçoit donc toujours au moins une valeur, ce qui évite une liste SQL vide ou une expansion de paramètre incorrecte. Cette première valeur exclut aussi soi-même de la découverte.

**Pourquoi ne peut-on pas écrire `p.age` dans la requête ?** Le DQL porte sur les champs mappés et stockés en base. `age` n’est pas une colonne : c’est une méthode `getAge()` calculée en PHP à partir de `dateNaissance`. Twig peut appeler ce getter sur un objet `Profil` déjà hydraté, mais Doctrine ne peut pas l’utiliser dans une clause SQL. Le repository compare donc directement les dates de naissance.

### Preuves de tests de la partie 4

| Vérification | Résultat obtenu |
|---|---|
| `/decouvrir` sans profil courant | HTTP 302 vers le choix du profil |
| Aucun critère | 9 profils actifs, profil courant absent, menu actif |
| Ville Brest | 3 profils attendus et critère conservé |
| Tranche 25–30 ans | 5 profils attendus et critères conservés |
| Minimum 30, maximum 25 | Message d’erreur, aucun résultat ni recherche |
| Âges 17 et 100 | Message de limites, aucun résultat |
| Âge non numérique | Conversion en `null` et absence de filtre sur cette borne |
| Ville sans correspondance | Message « Aucun profil à découvrir » |
| Bornes temporaires exactes | 25 et 30 ans inclus, 24 et 31 ans exclus |
| Profil temporaire inactif | Absent des résultats |
| Envoi depuis « Découvrir » | Le destinataire disparaît de la page suivante |
| Nettoyage | 10 profils actifs et 0 cœur de test |

La validation passe avec 19 templates Twig, 10 fichiers YAML, le conteneur Symfony et le mapping/schéma Doctrine. `/decouvrir` répond HTTP 200 avec un profil connecté.

## Partie 5 — Finitions Twig et statistiques

### Finitions des vues

Le menu utilise la route courante pour appliquer la classe `actif`, y compris sur « Découvrir » et « Statistiques ». La carte `profil/_carte.html.twig` affiche désormais `profil.description|slice(0, 80)` et ajoute une ellipse uniquement si `profil.description|length > 80`.

La feuille `public/css/app.css`, déjà liée depuis `base.html.twig` avec `asset()`, style les cartes, badges, tableaux et messages flash sans framework CSS. L’audit des templates n’a trouvé aucun lien ou action en dur et aucun calcul métier dans Twig. Seuls `base.html.twig` et les fragments (`_carte`, `_bouton_coeur`, `_formulaire`, `_tuteur_card` et `macros/ui`) n’étendent pas le layout, ce qui est attendu.

### Page de statistiques

| Nom | Méthode | Chemin | Rôle |
|---|---|---|---|
| `stats_index` | GET | `/statistiques` | Afficher les compteurs et classements |

`StatistiqueController` transmet le nombre de profils actifs, le nombre total de cœurs, les profils actifs par ville et les trois profils ayant reçu le plus de cœurs. `ProfilRepository::compterParVille()` groupe les profils actifs par ville. `CoeurRepository::lesPlusAimes()` joint le destinataire, groupe par identifiant et pseudo, trie par nombre décroissant puis pseudo, et applique `setMaxResults(3)`.

Le template `statistique/index.html.twig` présente deux compteurs et deux tableaux avec des messages lorsqu’ils sont vides. Les tris secondaires par ville ou pseudo rendent les égalités déterministes.

**Pourquoi `ligne.ville` fonctionne-t-il avec un tableau ?** L’opérateur d’attribut Twig recherche d’abord la clé correspondante dans un tableau. Pour une ligne issue de `getArrayResult()`, `ligne.ville` est donc équivalent à `ligne['ville']`. Sur un objet, Twig rechercherait au contraire une propriété ou une méthode comme `getVille()`.

### Preuves de tests de la partie 5

| Vérification | Résultat obtenu |
|---|---|
| Statistiques initiales | 10 profils actifs, 0 cœur, Brest 4, Quimper 3, Rennes 3 |
| Description de 80 caractères | Texte complet, aucune ellipse |
| Description de 81 caractères | 80 caractères suivis d’une ellipse |
| Description Unicode de 81 caractères | 80 caractères accentués conservés, puis ellipse |
| Profil actif et inactif temporaires | Compteur 11 et Brest 5 ; l’inactif est ignoré |
| Dix cœurs avec classement 4/3/2/1 | Pixel35 4, Lune29 3, Maree29 2 ; Boreale 1 exclue par la limite |
| Cohérence SQL | Compteurs et classement identiques aux requêtes directes |
| Audit Twig | Aucun lien en dur ni calcul métier ; fragments identifiés |
| Nettoyage | 10 profils actifs et 0 cœur de test |

La validation passe pour tous les fichiers PHP, 20 templates Twig, 10 fichiers YAML, le conteneur et le schéma Doctrine. `/statistiques` répond HTTP 200.

## Partie 6 — Vérification et livraison

### Campagne finale

Les 11 scénarios de l’énoncé ont été rejoués avec de vrais formulaires, des cookies de session et des jetons CSRF. Les compteurs SQL ont été contrôlés après chaque refus.

| Action | Résultat obtenu |
|---|---|
| Ouvrir « Mes cœurs » sans profil courant | HTTP 302 vers le choix du profil |
| Choisir Lune29 | Pseudo présent dans le menu sur les six pages testées |
| Envoyer un cœur à soi-même | Message de refus, 0 ligne ajoutée |
| Envoyer deux fois au même profil | Message « déjà envoyé », une seule ligne |
| Lune29 vers Pixel35, puis Pixel35 vers Lune29 | Message de match et match visible chez les deux |
| Retirer un cœur | Ligne supprimée et match disparu chez les deux |
| Retirer le cœur d’un autre profil | HTTP 403 avec jeton valide, aucune suppression |
| Découvrir sans critère | Lune29 (soi-même) et Pixel35 (déjà contacté) absents des 8 résultats |
| Âge minimum 30 et maximum 25 | Message d’erreur et aucun résultat |
| Modifier un jeton CSRF | HTTP 403, nombre de cœurs inchangé |
| Consulter `/statistiques` | 10 actifs, 1 cœur, villes 4/3/3 et Lune29 1, identiques à SQL |

Après le nettoyage, la base de développement contient 10 profils actifs et 0 cœur.

### Base vierge et dépendances

Une base temporaire `symfony_db_verification` a été créée pour tester l’installation sans réutiliser les données de développement :

- les 3 migrations sont exécutées et `doctrine:schema:validate` passe ;
- le premier `app:charger-profils` ajoute 10 profils, le second 0 ;
- les 10 pseudos sont distincts, tous majeurs et répartis sur 3 villes ;
- la table `coeur` est vide et la base temporaire est supprimée après le contrôle.

`composer validate --no-check-publish` réussit et `composer audit` ne signale aucune vulnérabilité connue. Les syntaxes PHP, les 20 templates Twig, les 10 fichiers YAML, le conteneur et le mapping/schéma Doctrine sont également valides.

### Livrables Git

- Le livrable est le dépôt Git local sur `main` ; aucun distant n’est configuré.
- Les 3 migrations sont versionnées.
- `.env.local`, `vendor/` et `var/` ne sont pas suivis par Git.
- Le README documente le démarrage, les routes applicatives de `debug:router`, les choix et les limites.

### Limites assumées

Les exercices facultatifs de blocage, pagination et tri des matchs ne sont pas implémentés. L’image `mysql:latest` reste non figée. Le rendu visuel dans un navigateur et l’interface graphique de phpMyAdmin n’ont pas été contrôlés : les preuves sont basées sur les réponses HTTP et les requêtes SQL.

Le projet est prêt à être rendu sous forme de dépôt local ou d’archive, avec les migrations et la commande de démonstration.

### Note de nettoyage du livrable

Le code des TP1 à TP4 (pages tuteurs, étudiants, sujets, formulaire tuteur, service `TuteurProvider`, filtres Twig `initiales` et `tel`, route `/bonjour`) a été retiré : il est hors du périmètre du sujet Affinités. L’application ne contient plus que le socle du projet (15 routes, 11 templates Twig), avec un branding « Affinités » et un README recentré. Les preuves de tests ci-dessus ont été produites avant ce retrait ; les routes et templates supprimés ne sont plus référencés.
