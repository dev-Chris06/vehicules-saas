# Plateforme de location et de vente de véhicules

[![CI](https://github.com/dev-Chris06/vehicules-saas/actions/workflows/ci.yml/badge.svg)](https://github.com/dev-Chris06/vehicules-saas/actions/workflows/ci.yml)

Cette plateforme permet aux entreprises de Cotonou et d’Abomey-Calavi de publier leurs voitures et motos, gérer leur parc et leur calendrier, recevoir des demandes de réservation ou d’achat, et produire des contrats de location et des états des lieux. Les clients et les entreprises règlent la location ou la vente directement entre eux. Le paiement traité par la plateforme concerne uniquement l’abonnement des entreprises, validé manuellement après règlement par mobile money.

L’application utilise Symfony 7.4 LTS, Doctrine ORM, PostgreSQL et Twig. Le point d’entrée web est `public/index.php`. [Cahier des charges v1.2](cahier-des-charges-saas-vehicules-v1.2.md)

## Démarrer en local

### Prérequis

- PHP 8.4 ou supérieur avec `ctype`, `fileinfo`, `gd` avec WebP, `iconv`, `mbstring`, `pdo_pgsql`, `dom`, `simplexml`, `xml` et `xmlwriter`. Utilise `composer check-platform-reqs` pour vérifier les exigences des dépendances installées.
- Composer pour installer les dépendances PHP de `composer.lock`.
- Un serveur PostgreSQL accessible avec l’extension `btree_gist`. PostgreSQL 16 est la version prévue par la configuration fournie.
- Node.js et npm si tu modifies les styles. Le CSS compilé est déjà présent dans `public/assets/app.css`.

### Première installation avec PostgreSQL local

1. Démarre PostgreSQL et crée une base de développement ainsi qu’un rôle PostgreSQL disposant des droits de migration. Le rôle doit pouvoir créer `btree_gist` dans cette base, ou l’extension doit y être installée au préalable.
2. Crée un fichier `.env.local` à la racine. Remplace les identifiants de cet exemple et encode les caractères réservés à une URL dans le mot de passe.

   ```dotenv
   DATABASE_URL="postgresql://vehicules:mot-de-passe-local@127.0.0.1:5432/vehicules_dev?serverVersion=16&charset=utf8"
   ```

3. Installe les dépendances et applique les migrations.

   ```sh
   composer install
   php bin/console doctrine:migrations:migrate --no-interaction
   ```

### Lancements suivants

Depuis la racine du projet, avec PostgreSQL en cours d’exécution, lance le serveur de développement.

```sh
php -d variables_order=EGPCS -d upload_max_filesize=8M -d post_max_size=85M -S 127.0.0.1:8000 -t public
```

Ouvre [http://127.0.0.1:8000](http://127.0.0.1:8000). Arrête le serveur PHP avec `Ctrl+C`. Après une mise à jour qui ajoute des migrations, relance `php bin/console doctrine:migrations:migrate --no-interaction`. Les limites PHP permettent les envois de plusieurs photos de 8 Mo. L’application exige entre 3 et 10 photos pour publier un véhicule.

### Raccourci sur le poste déjà configuré

Si `var/local-runtime/start` existe, utilise ce raccourci depuis la racine du projet. Il démarre PostgreSQL si nécessaire, puis Symfony à la même adresse. Cette installation est locale au poste. Sur un nouveau clone, suis la procédure de première installation ci-dessus.

```sh
./var/local-runtime/start
```

Sur cette installation, préfixe les commandes Symfony et PHPUnit par `./var/local-runtime/php` à la place de `php` pour charger les extensions locales.

### PostgreSQL avec Docker Compose (facultatif)

Si tu as déjà Docker et que tu veux l’utiliser pour la base, démarre le seul service défini dans `compose.yaml`.

```sh
docker compose up -d --wait database
```

Ce service utilise le port local `5432`, la base `vehicules` et les identifiants de développement définis dans `compose.yaml`. La configuration `.env` fournie correspond à cette base. Si tu utilises `.env.local`, adapte-le à la base que tu veux employer. Lance Symfony avec la même commande PHP.

## Explorer les parcours

### Données de démonstration

Utilise une base locale dédiée dont le nom contient le segment `demo`, `dev` ou `test`, par exemple `vehicules_demo`. Renseigne son URL dans `.env.local`, garde `APP_ENV=dev` et laisse `S3_BUCKET` vide. La création de base par la console exige les droits PostgreSQL correspondants.

```sh
php bin/console doctrine:database:create --if-not-exists
php bin/console doctrine:migrations:migrate --no-interaction
php bin/console app:demo:seed
```

La commande charge des entreprises, des véhicules, des réservations et des justificatifs fictifs. Elle affiche les identifiants de démonstration lors du premier chargement. Les comptes proposés sont `loueur@example.test`, `client@example.test`, `agent@example.test` et `admin-demo@example.test`. Le mot de passe de ces comptes fictifs est `VehiculesDemo2026!`.

### Base de développement vide

- Crée un compte depuis `/inscription`. En développement, les codes de vérification s’affichent dans le parcours et la file de notifications ne contacte aucun prestataire.
- Avec le compte vérifié, crée une entreprise. Prépare ensuite son parc dans l’espace privé.
- Crée un compte d’administration avec la commande ci-dessous, puis valide l’entreprise depuis `/administration/entreprises`.
- Publie un véhicule et envoie une demande depuis le catalogue avec un second compte dont le téléphone est vérifié. Explore ensuite l’acceptation, les états des lieux et le contrat.
- Pour tester l’abonnement sur une base de développement vide, configure des prix et un numéro mobile money fictifs dans `/administration/abonnements/parametres`.

```sh
php bin/console app:user:create "Administration locale" --email=admin@example.test --administrateur
```

Le mot de passe est demandé dans le terminal.

## Styles et tests

```sh
npm ci
npm run build:css
```

`npm run watch:css` recompile les styles pendant le développement. La source principale est `assets/styles/app.css`.

La suite PHPUnit utilise PostgreSQL. Symfony ignore `.env.local` en environnement `test`. Si tu utilises une configuration PostgreSQL personnalisée, définis aussi `DATABASE_URL` dans `.env.test.local` ou dans le shell. Doctrine ajoute le suffixe `_test` au nom de la base configurée. Lance les commandes suivantes avec un rôle qui peut créer cette base, ou fais-la créer au préalable.

```sh
php bin/console --env=test doctrine:database:create --if-not-exists
php bin/console --env=test doctrine:migrations:migrate --no-interaction
php vendor/bin/phpunit
```

## Exploitation

Le dépôt fournit trois commandes à raccorder à l’ordonnanceur de l’hébergement. Planifie l’expiration des demandes et le traitement de la file régulièrement, par exemple chaque minute. Planifie les rappels chaque matin à l’heure du Bénin. Les dates d’expiration des abonnements sont évaluées par l’application.

```sh
php bin/console app:bookings:expire
php bin/console app:subscriptions:remind
php bin/console app:notifications:send
```

Planifie aussi la purge quotidienne des pièces clients. Les documents déposés par les clients sont supprimés du stockage et de la base après `DOCUMENT_RETENTION_MONTHS` mois (12 par défaut) à compter de la date de retour de la location. La valeur se règle dans `.env.local` ou dans l’environnement d’exploitation.

```sh
php bin/console app:documents:purge
```

Pour une mise en service, utilise un serveur web pointant vers `public/` sous HTTPS et configure `APP_ENV=prod`, `APP_DEBUG=0`, un `APP_SECRET` propre à l’environnement, `DEFAULT_URI` et la base de production. L’application refuse de démarrer en production avec un `APP_SECRET` vide. Renseigne aussi `TRUSTED_HOSTS` avec les domaines réels, séparés par des virgules (par exemple `vehicules.bj,www.vehicules.bj`) : les autres domaines sont rejetés. Si un proxy inverse termine le HTTPS, indique ses adresses IP ou plages CIDR dans `TRUSTED_PROXIES`. Configure `MAILER_DSN`, `MAIL_FROM`, `TWILIO_VERIFY_SERVICE_SID`, `TWILIO_ACCOUNT_SID`, `TWILIO_AUTH_TOKEN` et `TWILIO_MESSAGING_SERVICE_SID` pour les vérifications et notifications réelles.

Le stockage local se trouve dans `var/private`. Pour un stockage objet privé, configure `S3_BUCKET`, `S3_REGION` et les identifiants AWS, puis `S3_ENDPOINT` et `S3_PATH_STYLE` si le fournisseur compatible S3 le demande. Prévois la sauvegarde et la restauration de la base et des fichiers. Avant de collecter des pièces réelles, valide le modèle de contrat et la politique de conservation. Le code actuel ne fournit pas de purge automatique des pièces client.
