# Projet Affinités — suivi d’implémentation

## État au 29/12/2026

- Étape 0 : socle Symfony/Doctrine, CRUD des profils, migrations et 10 profils fictifs disponibles.
- Partie 1 : **terminée et testée** — choix d’un profil courant en session et déconnexion.
- Parties 2 à 6 : cœurs, matchs, découverte, statistiques et vérification finale **à implémenter**.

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

## Prochaine étape

Partie 2 : créer l’entité `Coeur` avec ses deux relations `ManyToOne` vers `Profil`, générer la migration, puis implémenter l’envoi d’un cœur avec les refus « soi-même » et « déjà envoyé », ainsi que la détection d’un match réciproque.
