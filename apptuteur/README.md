# Affinités — le petit site de rencontres

Projet Symfony 6.4 / Doctrine (MySQL) : un visiteur choisit un profil de démonstration, parcourt les autres profils et envoie des cœurs. Lorsque deux profils se sont envoyé un cœur, c'est un match.

Le [compte rendu du projet](../comptes-rendus/Projet-Affinites.md) détaille les réponses aux questions de l'énoncé et les preuves de tests.

## Démarrage

Prérequis : Docker avec Docker Compose. Depuis le dossier `Projet` :

```bash
docker compose up -d --build
docker exec -it symfony_app bash
cd /var/www/apptuteur
composer install
php bin/console doctrine:database:create --if-not-exists
php bin/console doctrine:migrations:migrate
php bin/console app:charger-profils
```

L'application est disponible sur <http://localhost:8000>, phpMyAdmin sur <http://localhost:8081>.

La commande `app:charger-profils` est idempotente : elle charge 10 profils majeurs répartis sur Brest, Rennes et Quimper, sans doublon si on la relance. La connexion MySQL se configure dans `.env` et `.env.local` (non versionné). Ne pas utiliser `docker compose down -v`, qui supprimerait les données.

## Routes

Sortie de `php bin/console debug:router`, hors route interne `_preview_error` :

| Nom | Méthode | Chemin | Rôle |
|---|---|---|---|
| `main_index` | GET | `/` | Accueil |
| `demo_connexion` | GET | `/demo/connexion` | Choisir le profil courant de démonstration |
| `demo_choisir` | POST | `/demo/connexion/{id}` | Enregistrer le profil en session |
| `demo_deconnexion` | POST | `/demo/deconnexion` | Retirer le profil courant de la session |
| `profil_index` | GET | `/profils` | Liste, recherche et tri de profils |
| `profil_show` | GET | `/profils/{id}` | Fiche profil et état de la relation |
| `profil_nouveau` | GET, POST | `/profils/nouveau` | Création d'un profil |
| `profil_modifier` | GET, POST | `/profils/{id}/modifier` | Modification d'un profil |
| `profil_desactiver` | POST | `/profils/{id}/desactiver` | Masquer le profil sans supprimer sa ligne |
| `profil_supprimer` | POST | `/profils/{id}/supprimer` | Suppression définitive |
| `profil_decouvrir` | GET | `/decouvrir` | Découvrir des profils avec filtres de ville et d'âge |
| `coeur_envoyer` | POST | `/profils/{id}/coeur` | Envoyer un cœur et détecter un match réciproque |
| `coeur_mes_coeurs` | GET | `/mes-coeurs` | Matchs, cœurs envoyés et reçus |
| `coeur_retirer` | POST | `/coeurs/{id}/retirer` | Retirer un cœur envoyé par le profil courant |
| `stats_index` | GET | `/statistiques` | Compteurs et classements |

## Choix d'implémentation

- Formulaires manuels comme demandé dans les TP ; tous les POST sont protégés par un jeton CSRF et suivent le motif Post/Redirect/Get avec messages flash.
- Le profil courant est un outil de démonstration, pas une authentification : seul son identifiant est conservé en session, puis le profil est rechargé en base à chaque requête pour vérifier qu'il existe et reste actif.
- `Coeur` relie un émetteur et un destinataire par deux relations `ManyToOne` obligatoires, avec une contrainte d'unicité sur le couple et `onDelete: CASCADE` sur les deux jointures.
- L'envoi d'un cœur refuse l'auto-envoi, les doublons et les profils absents ou inactifs ; l'existence d'un cœur inverse déclenche le message de match.
- « Mes cœurs » présente les matchs (trouvés par auto-jointure des cœurs réciproques), les envois et les réceptions triés par date. Le retrait vérifie l'émetteur côté serveur, pas seulement l'affichage du bouton.
- « Découvrir » exclut le profil courant et les destinataires déjà contactés ; les filtres d'âge sont convertis en bornes sur `dateNaissance`, car l'âge est calculé en PHP et n'est pas stocké.
- Les tris et filtres reçus par l'URL sont comparés à des listes blanches ; les cartes tronquent la description à 80 caractères.

## Limites

- Le choix du profil est un outil de démonstration : toute personne peut choisir n'importe quel profil actif.
- Les exercices facultatifs (blocage d'un profil, pagination de « Découvrir », tri des matchs) ne sont pas implémentés.
- L'image `mysql:latest` n'est pas figée ; adapter `serverVersion` dans `.env.local` si la version du conteneur change.
