# Plateforme de location et de vente de véhicules

Cette plateforme permet aux entreprises de Cotonou et d’Abomey-Calavi de publier leurs voitures et motos, gérer leur parc et leur calendrier, recevoir des demandes de réservation ou d’achat, et produire des contrats de location et des états des lieux. Les clients et les entreprises règlent la location ou la vente directement entre eux. Le paiement traité par la plateforme concerne uniquement l’abonnement des entreprises, validé manuellement après règlement par mobile money.

Projet développé avec **Symfony 7.4 LTS, Doctrine ORM, PostgreSQL et Twig**,
avec des styles Tailwind CSS. Le point d’entrée web est `public/index.php`.

[Présentation sur le portfolio](https://dev-chris06.github.io/projets/vehicules-saas.html) ·
[Cahier des charges v1.2](cahier-des-charges-saas-vehicules-v1.2.md) ·
[Tests et CI](https://github.com/dev-Chris06/vehicules-saas/actions/workflows/ci.yml) ·
[Signaler une faille](SECURITY.md)

**Statut :** projet en cours de développement, démarré fin novembre 2026.
Les parcours principaux sont implémentés et testés avec des données fictives.
Aucune démo publique n’est déployée. Le nom public du service reste à choisir.
Ce README décrit le code de la branche `main` ; le cahier des charges contient
aussi des objectifs à vérifier avant une mise en service.

## Fonctionnalités

| Parcours | Comportement actuel |
|---|---|
| Catalogue | Voitures et motos en location ou en vente ; recherche, filtres et disponibilité par dates. |
| Entreprises | Inscription, vérification par l’administration, profil public et équipe avec rôles propriétaire, gestionnaire et agent. |
| Parc | Fiches véhicules, tarifs, 3 à 10 photos pour publier, ordre des photos, maintenance et archivage. |
| Réservations | Demandes en ligne, acceptation, refus, annulation, expiration et blocages manuels du calendrier. |
| Disponibilité | Verrous applicatifs et contrainte PostgreSQL refusant les chevauchements entre locations acceptées, en cours et blocages. |
| Location | Dépôt de documents privés, états des lieux de départ et de retour avec photos et contrat PDF. |
| Vente | Demandes d’achat et suivi de leur statut ; règlement directement entre le client et l’entreprise. |
| Abonnement | Essai, accès restreint à expiration, référence mobile money vérifiée manuellement et reçu PDF après validation. |
| Administration | Vérification des entreprises, abonnements, signalements, modération et journal d’audit. |
| Exploitation | File de notifications, rappels, purges, contrôle de santé et sauvegarde/restauration du stockage local. |

La plateforme n’encaisse pas les paiements de location ou de vente. Elle ne
vérifie pas automatiquement les transactions mobile money d’abonnement :
l’administrateur contrôle la référence avant d’activer la période payée.
Les notifications et les purges nécessitent des tâches planifiées ; leur
présence dans le code ne configure pas l’ordonnanceur de l’hébergement.

## Démarrer en local

### Prérequis

- PHP 8.4 ou supérieur avec `ctype`, `fileinfo`, `gd` avec WebP, `iconv`, `mbstring`, `pdo_pgsql`, `dom`, `simplexml`, `xml` et `xmlwriter`. Utilise `composer check-platform-reqs` pour vérifier les exigences des dépendances installées.
- Composer pour installer les dépendances PHP de `composer.lock`.
- Un serveur PostgreSQL accessible avec l’extension `btree_gist`. PostgreSQL 16 est la version prévue par la configuration fournie.
- Node.js et npm si tu modifies les styles ; la CI utilise Node.js 22. Le CSS compilé est déjà présent dans `public/assets/app.css`.
- Pour les sauvegardes : Bash, `tar`, `sha256sum` et les clients PostgreSQL `pg_dump` et `pg_restore`, de même version majeure que le serveur ciblé.

Commence par récupérer le dépôt :

```sh
git clone https://github.com/dev-Chris06/vehicules-saas.git
cd vehicules-saas
```

### Première installation avec PostgreSQL local

1. Démarre PostgreSQL et crée une base de développement ainsi qu’un rôle PostgreSQL disposant des droits de migration. Le rôle doit pouvoir créer `btree_gist` dans cette base, ou l’extension doit y être installée au préalable.
2. Crée un fichier `.env.local` à la racine. Remplace les identifiants de cet exemple et encode les caractères réservés à une URL dans le mot de passe.

   ```dotenv
   DATABASE_URL="postgresql://vehicules:mot-de-passe-local@127.0.0.1:5432/vehicules_dev?serverVersion=16&charset=utf8"
   ```

3. Installe les dépendances et applique les migrations.

   ```sh
   composer install
   composer check-platform-reqs
   php bin/console doctrine:migrations:migrate --no-interaction
   ```

### Lancements suivants

Depuis la racine du projet, avec PostgreSQL en cours d’exécution, lance le serveur de développement.

```sh
php -d variables_order=EGPCS -d upload_max_filesize=8M -d post_max_size=85M -S 127.0.0.1:8000 -t public
```

Ouvre [http://127.0.0.1:8000](http://127.0.0.1:8000). Arrête le serveur PHP avec `Ctrl+C`. Après une mise à jour qui ajoute des migrations, relance `php bin/console doctrine:migrations:migrate --no-interaction`. Les limites PHP permettent les envois de plusieurs photos de 8 Mo. L’application exige entre 3 et 10 photos pour publier un véhicule.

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

La commande est réservée au développement avec stockage local. Un second
chargement détecte la démonstration existante et conserve les données présentes.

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
php bin/console --env=test doctrine:schema:validate
php vendor/bin/phpunit
```

Autres vérifications exécutées en CI :

```sh
composer validate --no-check-publish
composer audit --locked
npm audit --audit-level=moderate
php bin/console lint:yaml config .github/workflows/ci.yml
php bin/console lint:twig templates
bash tests/deploy/restore.sh
```

Au **2 décembre 2026**, la [CI vérifiée](https://github.com/dev-Chris06/vehicules-saas/actions/runs/46942903273)
sur PHP 8.4 et PostgreSQL 16 valide **18 tests PHPUnit et 283 assertions**,
ainsi que **14 scénarios de restauration**, dont un cycle réel de sauvegarde
et de restauration et l’annulation d’un échec SQL. Les audits Composer et npm
ne remontent aucune alerte connue lors de ce passage. La CI bloque sur les
alertes Composer et sur les alertes npm de niveau modéré ou supérieur, et
vérifie que le CSS compilé correspond aux sources.

Les tests couvrent notamment l’isolation entre entreprises et rôles, les
documents privés, les réservations en conflit, les états des lieux, les PDF,
l’expiration des accès et le refus d’une seconde validation du même paiement.
Les tests HTTP utilisent le client de test Symfony ; ils ne remplacent pas
les essais du rendu dans un navigateur sur téléphone. La CI ne valide pas
la livraison réelle d’un SMS ou d’un e-mail ni un stockage S3 configuré chez
un hébergeur.

Sans configuration supplémentaire, `bash tests/deploy/restore.sh` exécute
12 scénarios isolés avec des commandes simulées. Les deux scénarios PostgreSQL
réels demandent une base dédiée **vide** dont le nom se termine par `_restore_test`,
fournie dans `RESTORE_TEST_DATABASE_URL`, avec `psql` dans le `PATH`.
`PG_BIN` permet de sélectionner le dossier de `pg_dump` et `pg_restore`.
La CI utilise pour cela l’image `postgres:16`,
identique à celle du serveur de test.

## Architecture

| Chemin | Rôle |
|---|---|
| `src/Controller/` | Parcours HTTP du catalogue, des entreprises, des clients et de l’administration. |
| `src/Entity/` | Modèle métier : entreprises, véhicules, réservations, états des lieux et abonnements. |
| `src/Identity/`, `src/Storage/`, `src/Fleet/` | Vérifications de contact, documents privés et traitement des photos. |
| `src/Notification/`, `src/Command/` | File d’envoi et commandes d’exploitation. |
| `templates/` | Pages Twig et modèles PDF. |
| `migrations/` | Migrations Doctrine, dont la contrainte de disponibilité PostgreSQL. |
| `assets/`, `public/` | Sources des styles, données de démonstration et point d’entrée web. |
| `tests/`, `deploy/` | Tests applicatifs, régressions de restauration et scripts d’exploitation. |

Les versions exactes sont verrouillées dans [composer.lock](composer.lock) et
[package-lock.json](package-lock.json). Ajoute une nouvelle migration pour
faire évoluer un schéma déjà utilisé ; conserve les migrations publiées.

## Exploitation

Le dépôt fournit les commandes à raccorder à l’ordonnanceur de l’hébergement. Un exemple complet est fourni dans [`deploy/crontab.example`](deploy/crontab.example) : expiration et file chaque minute, rappels le matin à l’heure du Bénin, purges quotidiennes, puis contrôle de santé toutes les quinze minutes. `app:health` retourne un code d’erreur si la base est inaccessible ou si des demandes expirées ou des notifications attendent depuis trop longtemps ; fais remonter ce code à la supervision pour être alerté d’un ordonnanceur interrompu.

```sh
php bin/console app:bookings:expire
php bin/console app:subscriptions:remind
php bin/console app:notifications:send
```

Planifie aussi la purge quotidienne des pièces clients. Les documents déposés par les clients sont supprimés du stockage et de la base après `DOCUMENT_RETENTION_MONTHS` mois (12 par défaut) à compter de la date de retour de la location. La valeur se règle dans `.env.local` ou dans l’environnement d’exploitation.

```sh
php bin/console app:documents:purge
```

La conservation des entreprises suit la même durée. Les deux commandes suivantes fonctionnent en simulation par défaut ; `--apply` exécute réellement l’opération. La première supprime les pièces d’identité d’une entreprise refusée ou dont l’accès est terminé depuis plus de douze mois. La seconde anonymise les entreprises expirées depuis plus de douze mois : nom, contacts, description, logo, identifiant fiscal, pièces et contrats sont neutralisés, tandis que les paiements et l’historique comptable sont conservés. Une entreprise suspendue ou ayant un paiement en attente n’est jamais traitée automatiquement.

```sh
php bin/console app:companies:purge-documents --apply
php bin/console app:companies:anonymize --apply
```

Pour une mise en service, utilise un serveur web pointant vers `public/` sous HTTPS et configure `APP_ENV=prod`, `APP_DEBUG=0`, un `APP_SECRET` propre à l’environnement, `DEFAULT_URI` et la base de production. L’application refuse de démarrer en production avec un `APP_SECRET` vide. Renseigne aussi `TRUSTED_HOSTS` avec les domaines réels, séparés par des virgules (par exemple `vehicules.bj,www.vehicules.bj`) : les autres domaines sont rejetés. Si un proxy inverse termine le HTTPS, indique ses adresses IP ou plages CIDR dans `TRUSTED_PROXIES`. Configure `MAILER_DSN`, `MAIL_FROM`, `TWILIO_VERIFY_SERVICE_SID`, `TWILIO_ACCOUNT_SID`, `TWILIO_AUTH_TOKEN` et `TWILIO_MESSAGING_SERVICE_SID` pour les vérifications et notifications réelles.

Pour vérifier un envoi réel avant d’ouvrir aux entreprises, utilise la commande de test avec un numéro ou une adresse que tu contrôles. Elle appelle le prestataire même en développement, contrairement au parcours d’inscription qui affiche le code localement.

```sh
php bin/console app:messaging:test +22901XXXXXXXX --channel=sms
php bin/console app:messaging:test toi@example.com --channel=email --subject="Test de la plateforme"
```

Un échec affiche le motif renvoyé par la configuration (identifiants Twilio, numéro expéditeur, `MAILER_DSN` ou `MAIL_FROM`).

Renseigne aussi les variables des pages légales avant l’ouverture : `LEGAL_PLATFORM_NAME` (nom public), `LEGAL_PUBLISHER` (éditeur), `LEGAL_ADDRESS`, `LEGAL_EMAIL`, `LEGAL_HOST` et `LEGAL_HOST_ADDRESS`. Les pages `/conditions-generales`, `/confidentialite` et `/mentions-legales` sont publiques et liées depuis le pied de page et l’inscription. Les textes fournis sont des modèles à faire valider par un juriste.

### Sauvegarde et restauration

`deploy/backup.sh` sauvegarde la base PostgreSQL au format personnalisé et le stockage privé local `var/private` dans `var/backups`, avec un manifeste SHA-256. Il conserve quatorze jours par défaut. `deploy/restore.sh` vérifie le manifeste, demande une confirmation, restaure la base et les fichiers, puis vide le cache.

```sh
./deploy/backup.sh
./deploy/restore.sh 20261128T120000Z
```

Les deux scripts lisent `DATABASE_URL` depuis l’environnement ou `.env.local`. Une variable déjà exportée prime sur les fichiers `.env`. Si `pg_dump` et `pg_restore` ne sont pas dans le `PATH`, renseigne `PG_BIN` avec le dossier des binaires PostgreSQL. La restauration remplace la base cible : arrête l’application et sauvegarde l’état courant avant de l’exécuter. `--database-only` restaure uniquement la base ; `--yes` supprime la confirmation interactive.

Utilise les clients de même version majeure que le serveur de destination,
par exemple PostgreSQL 16 pour l’environnement fourni. Une sauvegarde produite
ou restaurée avec des outils plus récents peut contenir des commandes que ce
serveur ne connaît pas. Les fichiers de sauvegarde ne sont pas chiffrés par
ces scripts ; le manifeste SHA-256 sert à contrôler leur intégrité.

La restauration vérifie le manifeste et prépare l’archive avant de remplacer
entièrement `var/private` : les fichiers ajoutés après la sauvegarde ne sont pas
conservés. La base est restaurée dans une transaction PostgreSQL. Si cette
étape échoue, la transaction est annulée et les fichiers précédents sont remis
en place. Une sauvegarde vide remet le stockage privé à vide. L’application et
les tâches planifiées doivent rester arrêtées pendant toute l’opération ; une
coupure brutale de l’appareil peut nécessiter une reprise manuelle. Le vidage
du cache intervient après la restauration des données.

Les régressions de restauration sont vérifiables avec
`bash tests/deploy/restore.sh`. La CI complète ces scénarios avec une vraie base
PostgreSQL dédiée, pour vérifier une restauration et l’annulation d’un échec SQL.

Teste la restauration sur une base de recette avant chaque mise en production. Si les fichiers privés sont stockés sur S3, sauvegarde aussi le bucket : ces scripts ne couvrent que le stockage local.

## Aide, licence et sécurité

Projet développé par [Christopher AHO GLELE](https://github.com/dev-Chris06).
Pour un bug fonctionnel ou une proposition, ouvre une
[issue](https://github.com/dev-Chris06/vehicules-saas/issues) avec le commit
concerné, les étapes de reproduction et le résultat attendu. Utilise des
données fictives dans les exemples et captures. Avant de proposer une
modification, exécute les vérifications ci-dessus et décris les essais réalisés.

Le code est propriétaire, tous droits réservés : voir [LICENSE](LICENSE). Une faille doit être signalée selon [SECURITY.md](SECURITY.md), jamais dans une issue publique.

Le stockage local se trouve dans `var/private`. Pour un stockage objet privé, configure `S3_BUCKET`, `S3_REGION` et les identifiants AWS, puis `S3_ENDPOINT` et `S3_PATH_STYLE` si le fournisseur compatible S3 le demande. Avant de collecter des pièces réelles, valide le modèle de contrat, les pages légales et la politique de conservation avec un juriste.
