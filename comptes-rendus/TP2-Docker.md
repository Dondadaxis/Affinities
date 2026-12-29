# Compte rendu — TP2 : environnement Docker pour Symfony

- **Filière :** L3 MIAGE — Programmation Web
- **Projet :** `Projet/apptuteur`
- **Date des vérifications :** 29/12/2026
- **Périmètre initial :** rédaction du compte rendu uniquement ; aucun code PHP, template ou configuration Docker n'avait été modifié lors de cette passe.

## Addendum ultérieur — stack TP2 séparée

Le code de la stack TP2 est livré dans [`TP2/mon_projet_docker`](../../TP2/mon_projet_docker/README.md), séparément du livrable Affinités. Son dossier `apptuteur` est une ancienne archive de travail TP4/TP5 avec un dépôt Git imbriqué et des modifications locales, conservée sans écrasement pour démontrer la stack. Les versions de référence sont les applications séparées [`TP3`](../../TP3/apptuteur/README.md), [`TP4`](../../TP4/apptuteur/README.md) et [`TP5`](../../TP5/apptuteur/README.md). Dans l'archive, `vendor/`, `var/` et `.env.local` sont ignorés et non suivis par Git ; ils restent sur disque comme artefacts locaux et ne doivent pas être commités.

- Le `docker-compose.yml` séparé est aligné sur la stack validée ; le champ `version`, obsolète, a été retiré.
- Un `README.md` racine documente le démarrage, l'arrêt, la conservation du volume et le conflit de noms de conteneurs et de ports avec Affinités.
- Vérification exécutée après correction : `docker compose config --quiet` réussit sans avertissement.
- Ne pas démarrer simultanément cette stack et `Projet` : elles utilisent les mêmes conteneurs `symfony_*` et les ports 8000/8081.

## 1. Objectif

Le TP2 fournit un environnement de développement reproductible pour une application Symfony. Il repose sur quatre services :

- PHP-FPM pour exécuter Symfony ;
- nginx pour recevoir les requêtes HTTP et les transmettre à PHP-FPM ;
- MySQL pour conserver les données ;
- phpMyAdmin pour administrer la base via une interface web.

L'intérêt de Docker est d'isoler ces outils dans des conteneurs tout en partageant le code du projet avec la machine hôte. Les modifications faites dans `Projet/` sont donc immédiatement visibles dans les conteneurs grâce au montage de volume.

## 2. Architecture réellement utilisée

| Service | Image ou construction | Rôle | Accès depuis l'hôte | Persistance |
|---|---|---|---|---|
| `app` | Dockerfile basé sur `php:8.1-fpm`, image locale `projet-app` | Exécute PHP-FPM, Symfony, Composer et les commandes Doctrine | Port 9000 interne au réseau Docker | Code partagé par `.:/var/www` |
| `webserver` | `nginx:alpine` | Sert les fichiers publics et transmet les scripts PHP à `app:9000` | `http://localhost:8000` (`8000:80`) | Code et configuration nginx montés depuis l'hôte |
| `db` | `mysql:latest` | Stocke la base `symfony_db` | Port 3306 interne, non publié sur l'hôte | Volume nommé `db_data` monté sur `/var/lib/mysql` |
| `phpmyadmin` | `phpmyadmin:latest` | Interface d'administration MySQL | `http://localhost:8081` (`8081:80`) | Aucune donnée métier stockée dans ce service |

Chemin d'une requête applicative :

```text
Navigateur -> nginx (port hôte 8000) -> PHP-FPM (app:9000) -> Symfony
                                                              -> MySQL (db:3306)
```

phpMyAdmin suit un chemin distinct : navigateur -> port hôte 8081 -> phpMyAdmin -> MySQL.

## 3. Analyse des fichiers fournis et adaptés

### 3.1 `docker-compose.yml`

Le fichier actuel définit les quatre services attendus.

- **`app`** : `build: .` utilise le `Dockerfile` local. Le répertoire de travail est `/var/www` et le dossier `Projet` est monté sur `/var/www`. La dépendance `db` indique à Compose de démarrer MySQL avant ce service.
- **`webserver`** : le port 80 du conteneur est publié sur le port 8000 de l'hôte. Le montage `./nginx.conf:/etc/nginx/conf.d/default.conf` remplace la configuration nginx par défaut.
- **`db`** : les variables `MYSQL_DATABASE`, `MYSQL_USER`, `MYSQL_PASSWORD` et `MYSQL_ROOT_PASSWORD` initialisent la base et ses comptes. Le volume `db_data` conserve les fichiers MySQL après l'arrêt ou la recréation du conteneur.
- **`phpmyadmin`** : `PMA_HOST=db` utilise le nom du service MySQL sur le réseau Docker, et non `localhost`, qui désignerait le conteneur phpMyAdmin lui-même.
- **`volumes: db_data:`** : déclare le volume nommé partagé par la configuration.

`depends_on` contrôle l'ordre de démarrage, mais ne garantit pas que MySQL a fini son initialisation. Une première migration peut donc devoir être relancée si MySQL n'est pas encore prêt.

### 3.2 `Dockerfile`

Le Dockerfile réel effectue les opérations suivantes :

1. partir de `php:8.1-fpm` ;
2. installer `curl`, `git` et `unzip`, puis nettoyer les listes de paquets APT ;
3. compiler et activer `pdo_mysql` avec `docker-php-ext-install` ;
4. installer le CLI Symfony dans `/usr/local/bin/symfony` ;
5. installer Composer dans `/usr/local/bin/composer`.

L'ajout de `pdo_mysql` est indispensable pour la partie Doctrine du projet. Les versions effectivement observées dans le conteneur sont :

| Outil | Version ou état vérifié |
|---|---|
| PHP | 8.1.34 |
| Extension PHP | `pdo_mysql` présente |
| Composer | 2.11.4 |
| CLI Symfony | 5.23.0 |

### 3.3 `nginx.conf`

La configuration active contient les éléments essentiels :

- `listen 80` et `server_name localhost` ;
- `root /var/www/apptuteur/public`, qui limite les fichiers web au dossier public de Symfony ;
- `try_files $uri $uri/ /index.php$is_args$args`, qui sert les fichiers existants et transmet les autres URL au contrôleur frontal `public/index.php` ;
- `fastcgi_pass app:9000`, qui envoie l'exécution PHP au service `app` ;
- `try_files $uri =404` dans le bloc PHP, qui évite d'exécuter un script PHP inexistant ;
- `deny all` pour les fichiers `.ht`.

Le test `nginx -t` confirme que la configuration chargée dans le conteneur est syntaxiquement valide.

## 4. Écarts entre le PDF explicatif et les fichiers actifs

Ces écarts sont des adaptations au projet, pas des résultats supposés.

| Élément | PDF explicatif | Fichier actif | Conséquence |
|---|---|---|---|
| Racine web | `/var/www/projet_miage/public` | `/var/www/apptuteur/public` | La racine correspond au nom réel du dossier Symfony |
| Extension Doctrine | Absente du Dockerfile du PDF | `pdo_mysql` installé | PHP peut se connecter à MySQL avec PDO |
| Installation du CLI Symfony | Ancien chemin `~/.symfony*/bin/symfony` | `"$HOME/.config/symfony-cli/bin/symfony"` | Chemin adapté à l'installateur réellement utilisé |
| Version Compose | `version: '3.8'` | Champ absent | Champ optionnel avec les versions modernes de Compose ; les services et volumes restent définis |
| Script PHP FastCGI | `$document_root$fastcgi_script_name` | `$realpath_root$fastcgi_script_name` | Variante active, validée par `nginx -t` et les requêtes HTTP |

## 5. Commandes de démarrage et d'installation

Depuis le dossier `Projet` sur la machine hôte :

```bash
docker compose up -d --build
docker compose ps
docker exec -it symfony_app bash
```

Dans le conteneur `symfony_app`, pour installer le projet Affinités :

```bash
cd /var/www/apptuteur
composer install
php bin/console doctrine:database:create --if-not-exists
php bin/console doctrine:migrations:migrate
php bin/console app:charger-profils
```

La dernière commande est propre au projet Affinités : elle charge les dix profils de démonstration de manière idempotente. Elle ne fait pas partie de la configuration Docker générique du TP2.

Pour arrêter les services sans supprimer les données :

```bash
docker compose stop
```

`docker compose down` arrête et supprime les conteneurs, mais conserve le volume nommé. Il ne faut pas ajouter `-v` : `docker compose down -v` supprimerait aussi les données MySQL.

## 6. Vérifications exécutées

Les résultats suivants ont été obtenus le 29/12/2026 sur la stack active.

| Vérification | Résultat observé |
|---|---|
| `docker compose config --quiet` | Code de sortie 0 ; `compose_config=OK` |
| `docker compose ps` | `symfony_app`, `symfony_web`, `symfony_db` et `projet-phpmyadmin-1` à l'état `Up` |
| `docker exec symfony_web nginx -t` | Syntaxe OK ; test de configuration réussi |
| Versions dans `symfony_app` | PHP 8.1.34, `pdo_mysql` présent, Composer 2.11.4, CLI Symfony 5.23.0 |
| `GET http://localhost:8000/` | HTTP 200 |
| `GET http://localhost:8000/profils` | HTTP 200 |
| `GET http://localhost:8081/` | HTTP 200 |
| `SELECT VERSION()` dans MySQL | 26.7.0 |
| Compteurs de la base de démonstration | 10 profils, 0 cœur |

Ces contrôles valident la configuration et le fonctionnement de la stack. Ils ne prétendent pas tester à eux seuls toutes les fonctionnalités métier, qui sont couvertes par le compte rendu du projet Affinités.

## 7. Diagnostic en cas de problème

Commandes de première analyse, sans destruction de données :

```bash
docker compose ps
docker compose logs --tail=100 app
docker compose logs --tail=100 webserver
docker compose logs --tail=100 db
docker exec symfony_web nginx -t
curl -i http://localhost:8000/
```

Pistes de lecture :

- conteneur arrêté ou redémarrant : consulter `docker compose ps` puis les logs du service ;
- erreur 502 : vérifier que `app` et `webserver` sont actifs et que nginx joint bien `app:9000` ;
- erreur de connexion Doctrine : vérifier `DATABASE_URL`, le nom d'hôte `db`, les identifiants Compose et l'état de MySQL ;
- page PHP téléchargée ou erreur 404 inattendue : vérifier `root`, `try_files` et le montage de `nginx.conf` ;
- ancienne donnée encore présente après reconstruction : le volume `db_data` a volontairement été konservé.

## 8. Limites et conclusion

- Les tags `mysql:latest` et `phpmyadmin:latest` sont mobiles : une reconstruction future peut utiliser une version différente. Pour une reproductibilité stricte, il faudrait épingler des versions après validation.
- Les identifiants présents dans le Compose sont ceux d'un environnement local pédagogique ; ils ne conviennent pas à une mise en production.
- Le code est partagé par un montage de dossier, tandis que MySQL utilise un volume nommé. Ces deux mécanismes n'ont pas le même rôle et ne doivent pas être confondus.
- L'application utilise le port 8000 et phpMyAdmin le port 8081. Le port 8080 n'appartient pas à cette stack.

La base Docker du TP2 est donc documentée et opérationnelle : la configuration est valide, les quatre services répondent et les données MySQL sont persistantes. Aucune modification supplémentaire du code n'était nécessaire pour cette finalisation documentaire.
