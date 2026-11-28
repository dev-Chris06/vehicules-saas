# Cahier des charges v1.2 : SaaS de visibilité et de gestion pour entreprises de location et de vente de véhicules (Bénin)

**Version 1.2, MVP avec abonnement** — mise à jour du 2 novembre 2026 (essai porté de 14 à 30 jours)
**Remplace les v1.0 et v1.1** : le paiement client → entreprise est supprimé ; le revenu vient uniquement de l'abonnement des entreprises.
**Statut du projet :** départ de zéro.

---

## 0. Décisions de cette version

| # | Décision | Origine |
|---|---|---|
| D1 | La plateforme est un **intermédiaire entre elle et les entreprises** de location et de vente (voitures, motos). Elle leur donne de la visibilité et des outils de gestion. | Vous |
| D2 | **Aucun paiement entre le client final et l'entreprise** dans la plateforme. Ils règlent entre eux, hors plateforme. | Vous |
| D3 | **Revenu unique : l'abonnement des entreprises.** | Vous |
| D4 | **Essai gratuit, avec toutes les fonctions ouvertes.** | Vous |
| D5 | **À la fin de l'essai, l'entreprise doit s'abonner** ; sinon, des fonctions sont bloquées pour l'y pousser. Elles reviennent dès le paiement. | Vous |
| D6 | **Durée de l'essai : 30 jours**, à compter de la validation de l'entreprise (valeur modifiable). Objectif : laisser à l'entreprise le temps de s'approprier la plateforme et d'en constater l'utilité avant de s'abonner. | Vous (2 novembre 2026, à la place des 14 jours proposés) |
| D7 | **Paiement de l'abonnement manuel au départ** : l'entreprise paie en mobile money au numéro de la plateforme, saisit sa référence, et l'administrateur active son compte. Le paiement en ligne de l'abonnement viendra plus tard. | Ma proposition, acceptée par défaut |
| D8 | **Une seule formule payante** au départ (durées au choix : 1, 3 ou 12 mois). Les formules à niveaux viendront après. | Ma proposition |
| D9 | La **vente** reste un simple catalogue avec demande de contact. | v1.0 |
| D10 | Site web adaptable au mobile (PWA), pas d'application native ; notifications par e-mail, SMS et liens WhatsApp. | v1.0 |
| D11 | **Villes de lancement de la V1 : Cotonou et Abomey-Calavi.** | Vous |

---

## 1. Contexte et objectifs

### 1.1 Contexte
Les loueurs et vendeurs de véhicules et de motos au Bénin reçoivent leurs demandes par WhatsApp, Facebook et téléphone, tiennent leur planning sur papier ou tableur, et sont peu visibles en ligne. Plusieurs plateformes de mise en relation existent déjà (par exemple Wakoun, Eyalocar, AfreeCar) : votre valeur doit venir de **l'outil de gestion** et de la **visibilité** fournis à l'entreprise, car c'est ce qu'elle paiera.

### 1.2 Objectifs du produit
1. Donner à chaque entreprise un **espace de gestion** : parc, planning, demandes, contrats, états des lieux.
2. Lui donner de la **visibilité** : page publique de marque et présence dans la marketplace.
3. Transformer les entreprises en essai en **abonnés payants**.

### 1.3 Objectifs mesurables (3 mois après le lancement)
- 20 entreprises inscrites et validées.
- 100 véhicules publiés.
- Au moins 30 % des entreprises en fin d'essai deviennent abonnées (hypothèse à tester).
- Une entreprise publie son premier véhicule en moins de 5 minutes.

---

## 2. Périmètre

### 2.1 Inclus dans la v1
- Inscription, vérification et gestion des employés d'une entreprise.
- Parc de véhicules (voitures, motos), photos, tarifs, statuts.
- Calendrier de disponibilité et blocages manuels.
- Demandes de réservation envoyées par les clients ; réponse de l'entreprise.
- Contrat de location en PDF et états des lieux avec photos.
- Mini-site public par entreprise et marketplace publique avec filtres.
- Catalogue de vente avec demandes de contact.
- Avis clients après location.
- **Abonnement : essai, expiration, rappels, activation manuelle, mode restreint.**
- Administration de la plateforme.
- Notifications par e-mail, SMS et liens WhatsApp.

### 2.2 Exclu de la v1
- Tout paiement client → entreprise (acompte, caution, solde), commissions, reversements, remboursements.
- Paiement en ligne de l'abonnement (prévu après).
- Formules d'abonnement à niveaux (nombre de véhicules, options).
- Location-vente de motos avec échéancier.
- API WhatsApp Business, chat interne, GPS, assurance, application native, multi-langues.

---

## 3. Acteurs et rôles

| Acteur | Droits principaux |
|---|---|
| **Visiteur** | Parcourir la marketplace et les mini-sites |
| **Client** | Envoyer une demande de réservation ou d'achat, déposer ses documents, voir ses demandes, laisser un avis |
| **Propriétaire d'entreprise** | Tous les droits sur son entreprise, dont l'abonnement |
| **Gestionnaire** | Parc, planning, demandes, contrats ; pas d'accès à l'abonnement |
| **Agent** | Consulter les départs et retours du jour, faire les états des lieux |
| **Administrateur plateforme** | Valider les entreprises, activer les abonnements, modérer, traiter les litiges |

---

## 4. Parcours clés

### UC1 — Inscription et vérification d'une entreprise
1. Le propriétaire crée un compte (téléphone ou e-mail, mot de passe) et vérifie son téléphone par SMS.
2. Il renseigne l'entreprise : nom, ville, téléphone, logo, description, identifiant fiscal si disponible, pièce d'identité du responsable.
3. L'entreprise est **en attente de vérification**. Elle peut préparer son parc, mais rien n'est publié.
4. L'administrateur valide ou refuse (avec motif). À la **validation**, l'**essai de 30 jours démarre** et le badge « Vérifiée » apparaît.

### UC2 — Publication d'un véhicule
Ajout d'un véhicule (voiture ou moto), fiche, 3 à 10 photos, tarifs, mode (location, vente ou les deux), publication sur le mini-site et la marketplace. *Possible uniquement si l'abonnement est en essai ou actif.*

### UC3 — Demande de réservation (location)
1. Le client choisit un véhicule et des dates, voit le prix indicatif, puis envoie une **demande** (connexion requise).
2. L'entreprise reçoit une notification (e-mail, SMS) et peut répondre depuis la plateforme ou sur WhatsApp.
3. Elle **accepte** (les dates sont alors bloquées) ou **refuse** (avec motif). Sans réponse après 12 heures, la demande expire.
4. Le client et l'entreprise s'arrangent hors plateforme (paiement, caution, remise).
5. À la remise : état des lieux de départ et contrat PDF. L'entreprise marque la réservation **en cours**.
6. Au retour : état des lieux de retour, réservation **terminée**, demande d'avis au client.

### UC4 — Demande d'achat (vente)
Le client remplit un formulaire sur l'annonce ou clique sur « Contacter sur WhatsApp ». L'entreprise voit la demande dans sa liste et marque le véhicule **réservé** ou **vendu**.

### UC5 — Cycle d'abonnement
1. **Essai** (30 jours) : toutes les fonctions sont ouvertes. Une **checklist de démarrage** (publier 3 véhicules, partager son mini-site, répondre à une première demande) et des messages d'accompagnement (J+1, J+7, J+14, J+21) aident l'entreprise à découvrir la valeur de la plateforme.
2. **Rappels** par e-mail, SMS et bandeau dans l'application à J-7, J-3, J-1 et le jour de la fin.
3. **Expiré** : le compte passe en **mode restreint** (voir 6.2).
4. L'entreprise clique sur **S'abonner**, choisit la durée (1, 3 ou 12 mois), voit le montant et les instructions de paiement (numéro mobile money de la plateforme, motif à indiquer), paie, puis saisit la **référence de la transaction** (capture d'écran facultative).
5. L'administrateur vérifie la réception de l'argent et **valide**. L'abonnement passe à **actif** et **toutes les fonctions reviennent immédiatement**. Un reçu d'abonnement est envoyé.
6. À l'approche de la fin d'une période payée, mêmes rappels qu'en 2 ; si l'entreprise renouvelle avant la fin, la nouvelle période s'ajoute à la fin de la période en cours.

### UC6 — Suspension
L'administrateur peut suspendre une entreprise (abus, fraude, signalements). Elle est alors bloquée comme en mode restreint, avec un motif affiché.

---

## 5. Exigences fonctionnelles
Priorités : **M** = indispensable au MVP, **S** = souhaitable.

### 5.1 Comptes et accès
| ID | Exigence | P |
|---|---|---|
| F-ACC-01 | Inscription et connexion par e-mail ou téléphone | M |
| F-ACC-02 | Vérification du téléphone par SMS | M |
| F-ACC-03 | Réinitialisation du mot de passe | M |
| F-ACC-04 | Création d'entreprise, invitation d'employés avec rôle | M |
| F-ACC-05 | Isolation stricte des données entre entreprises | M |
| F-ACC-06 | Un seul essai gratuit par entreprise (contrôle par téléphone, identifiant fiscal et pièce du responsable) | M |

### 5.2 Parc
| ID | Exigence | P |
|---|---|---|
| F-PAR-01 | Créer, modifier, archiver un véhicule | M |
| F-PAR-02 | Photos avec compression et réordonnancement | M |
| F-PAR-03 | Tarifs de location : jour, week-end, semaine, kilométrage inclus, caution indicative | M |
| F-PAR-04 | Statuts : disponible, en location, en maintenance, vendu, archivé | M |
| F-PAR-05 | Import depuis un tableur | S |
| F-PAR-06 | Rappels d'entretien, d'assurance et de visite technique | S |

### 5.3 Calendrier et demandes
| ID | Exigence | P |
|---|---|---|
| F-RES-01 | Calendrier par véhicule et pour tout le parc | M |
| F-RES-02 | Blocage manuel de dates | M |
| F-RES-03 | Liste des demandes : accepter, refuser, expiration automatique à 12 h (durée réglable) | M |
| F-RES-04 | Création manuelle d'une réservation (client venu par téléphone ou WhatsApp) | M |
| F-RES-05 | Interdiction des chevauchements de dates | M |
| F-RES-06 | Vue « aujourd'hui » : départs et retours | S |

### 5.4 Contrats et états des lieux
| ID | Exigence | P |
|---|---|---|
| F-CON-01 | Contrat de location en PDF généré automatiquement | M |
| F-CON-02 | États des lieux départ et retour avec photos, kilométrage, carburant, remarques, depuis un téléphone | M |
| F-CON-03 | Comparaison départ / retour pour constater les dommages | S |
| F-CON-04 | Signature à l'écran | S |

### 5.5 Abonnement (nouveau)
| ID | Exigence | P |
|---|---|---|
| F-ABO-01 | Statuts d'abonnement : essai, actif, expiré, suspendu | M |
| F-ABO-02 | Démarrage automatique de l'essai à la validation de l'entreprise | M |
| F-ABO-03 | Tâche quotidienne automatique : passage en expiré à la date de fin, envoi des rappels | M |
| F-ABO-04 | Page « Mon abonnement » : statut, jours restants, historique des paiements, bouton S'abonner | M |
| F-ABO-05 | Bandeau d'alerte dans l'application pendant les 7 derniers jours et en mode restreint | M |
| F-ABO-06 | Mode restreint à l'expiration (règles en 6.2) | M |
| F-ABO-07 | Demande de paiement d'abonnement : durée, montant, référence mobile money, capture facultative | M |
| F-ABO-08 | Validation ou rejet par l'administrateur ; en cas de validation, activation immédiate et prolongation de la date de fin | M |
| F-ABO-09 | Reçu d'abonnement en PDF et notification | M |
| F-ABO-10 | Réglage par l'administrateur : durée de l'essai, prix par durée, prolongation exceptionnelle de l'essai | M |
| F-ABO-11 | Paiement en ligne de l'abonnement via agrégateur (mobile money) | S, après le MVP |
| F-ABO-12 | Formules à niveaux (nombre de véhicules, employés, options) | S, après le MVP |
| F-ABO-13 | Accompagnement pendant l'essai : checklist de démarrage dans l'application et messages (e-mail ou SMS) à J+1, J+7, J+14 et J+21 | M |

### 5.6 Visibilité
| ID | Exigence | P |
|---|---|---|
| F-VIS-01 | Mini-site par entreprise (`plateforme.bj/nom-entreprise`) : logo, description, véhicules, contacts, avis | M |
| F-VIS-02 | Partage WhatsApp et Facebook, lien direct par véhicule | M |
| F-VIS-03 | Marketplace avec filtres (ville, type, dates, prix, marque) et tri | M |
| F-VIS-04 | Pages optimisées pour le référencement | M |
| F-VIS-05 | Badge « Entreprise vérifiée » | M |
| F-VIS-06 | Statistiques : vues, clics WhatsApp, demandes | S |
| F-VIS-07 | Mise en avant payante | S, après le MVP |

### 5.7 Vente
| ID | Exigence | P |
|---|---|---|
| F-VEN-01 | Annonce de vente : prix, année, kilométrage, état, photos, description | M |
| F-VEN-02 | Formulaire de contact et liste des demandes d'achat | M |
| F-VEN-03 | Bouton « Contacter sur WhatsApp » avec message pré-rempli | M |
| F-VEN-04 | Statuts : disponible, réservé, vendu | M |

### 5.8 Espace client
| ID | Exigence | P |
|---|---|---|
| F-CLI-01 | Profil et téléphone vérifié | M |
| F-CLI-02 | Dépôt de la pièce d'identité et du permis | M |
| F-CLI-03 | Liste de ses demandes avec statut | M |
| F-CLI-04 | Avis après une location terminée | M |
| F-CLI-05 | Favoris | S |

### 5.9 Administration
| ID | Exigence | P |
|---|---|---|
| F-ADM-01 | Validation ou refus d'une entreprise, avec motif | M |
| F-ADM-02 | **Liste des paiements d'abonnement à valider** | M |
| F-ADM-03 | Vue de toutes les entreprises par statut d'abonnement et date de fin | M |
| F-ADM-04 | Suspension ou réactivation d'une entreprise | M |
| F-ADM-05 | Modération des annonces, photos, avis | M |
| F-ADM-06 | Gestion des signalements et litiges | M |
| F-ADM-07 | Tableau de bord : entreprises en essai, abonnées, expirées, taux de conversion, revenus d'abonnement | S |

### 5.10 Notifications
| ID | Exigence | P |
|---|---|---|
| F-NOT-01 | E-mail : nouvelle demande, réponse, rappels d'abonnement, reçu | M |
| F-NOT-02 | SMS : code de vérification, nouvelle demande, fin d'essai, expiration | M |
| F-NOT-03 | Liens « Discuter sur WhatsApp » avec message pré-rempli | M |

---

## 6. Règles de gestion

### 6.1 Statuts d'une demande de réservation
`Envoyée` → `Acceptée` (dates bloquées) ou `Refusée` ou `Expirée` → `En cours` → `Terminée` ; `Annulée` possible avant `En cours` par l'une ou l'autre partie.
Aucune notion de paiement dans ces statuts.

### 6.2 Mode restreint (essai terminé ou abonnement expiré)
Principe : **on garde les données de l'entreprise, on bloque ce qui lui apporte de la visibilité et des clients**. Cela l'incite à s'abonner sans lui faire perdre son travail.

| Reste accessible | Bloqué tant qu'elle n'a pas payé |
|---|---|
| Connexion, consultation de tout son parc, ses réservations, ses contrats, son historique | **Annonces et mini-site masqués** de la marketplace (le mini-site affiche « page temporairement indisponible ») |
| Page « Mon abonnement » et paiement | Réception de **nouvelles demandes** de clients |
| Export de ses données (fichier tableur) | Ajout et modification de véhicules, d'annonces de vente |
| Terminer les locations déjà en cours (état des lieux de retour, clôture) | Création de réservations et génération de nouveaux contrats |
| Support | Statistiques, invitations d'employés, avis publics |

- Les employés peuvent se connecter en **lecture seule**.
- Dès la validation d'un paiement : **tout est rétabli immédiatement**, y compris les annonces.
- Conservation des données d'une entreprise expirée : 12 mois, puis anonymisation (*à valider avec un juriste*).

### 6.3 Essai et abonnement
- Un seul essai par entreprise, jamais relancé automatiquement ; seul l'administrateur peut le prolonger.
- Durée de l'essai : 30 jours à partir de la validation (réglable).
- Période payée : 1, 3 ou 12 mois ; un renouvellement avant la fin s'ajoute à la période en cours.
- Prix : **à fixer après les entretiens avec les loueurs** (fourchette de départ à tester : 5 000 à 15 000 FCFA par mois, avec réduction sur 3 et 12 mois).
- Paiement manuel : un paiement est « en attente » jusqu'à validation ; l'administrateur peut le rejeter (montant faux, référence introuvable) avec motif.

### 6.4 Fiche véhicule (champs minimaux)
Type, marque, modèle, année, plaque (non publique), carburant, boîte (voiture), places, cylindrée (moto), couleur, kilométrage, photos, description, ville, mode, statut.

### 6.5 Prix affiché
Prix indicatif = nombre de jours × tarif (avec tarif week-end et tarif semaine si définis), affiché comme **estimation** : le prix final est convenu entre le client et l'entreprise.

### 6.6 Avis
Un avis par location terminée, avec modération (mots interdits, signalement).

### 6.7 Données sensibles
Pièces d'identité visibles seulement par l'entreprise concernée et par l'administrateur ; conservation limitée (proposition : 12 mois après la fin de la location) ; consentement explicite du client.

---

## 7. Modèle de données

```mermaid
erDiagram
    COMPANY ||--o{ MEMBERSHIP : emploie
    USER ||--o{ MEMBERSHIP : appartient
    COMPANY ||--|| SUBSCRIPTION : possede
    SUBSCRIPTION ||--o{ SUBSCRIPTION_PAYMENT : recoit
    COMPANY ||--o{ VEHICLE : possede
    VEHICLE ||--o{ PHOTO : illustre
    VEHICLE ||--o{ RATE : tarifie
    VEHICLE ||--o{ AVAILABILITY_BLOCK : bloque
    VEHICLE ||--o{ BOOKING_REQUEST : concerne
    USER ||--o{ BOOKING_REQUEST : envoie
    BOOKING_REQUEST ||--o| CONTRACT : produit
    BOOKING_REQUEST ||--o{ INSPECTION : contient
    BOOKING_REQUEST ||--o| REVIEW : recoit
    VEHICLE ||--o{ SALE_LISTING : propose
    SALE_LISTING ||--o{ LEAD : recoit
    USER ||--o{ LEAD : envoie
    USER ||--o{ IDENTITY_DOCUMENT : depose
```

| Entité | Champs clés |
|---|---|
| **User** | id, nom, téléphone, e-mail, mot de passe haché, téléphone vérifié, rôle global (client ou admin) |
| **Company** | id, nom, slug, ville, téléphone, description, logo, identifiant fiscal, statut de vérification, délai d'expiration des demandes |
| **Membership** | id, user, company, rôle (propriétaire, gestionnaire, agent) |
| **Subscription** | id, company, statut (essai, actif, expiré, suspendu), début d'essai, fin d'essai, début de période payée, fin de période payée, motif de suspension |
| **SubscriptionPayment** | id, subscription, durée achetée (mois), montant, mode (mobile money), référence saisie, capture, statut (en attente, validé, rejeté), motif de rejet, validé par, validé le |
| **Vehicle** | id, company, type, marque, modèle, année, plaque, carburant, boîte, places, cylindrée, kilométrage, description, ville, mode, statut |
| **Photo / Rate / AvailabilityBlock** | comme en v1.0 |
| **BookingRequest** | id, vehicle, client, début, fin, prix indicatif, statut, motif de refus ou d'annulation, source (en ligne ou manuelle) |
| **Contract / Inspection / Review** | comme en v1.0 |
| **SaleListing / Lead / IdentityDocument** | comme en v1.0 |
| **AuditLog** | id, utilisateur, action, entité, date |

*Supprimés par rapport à la v1.0 : Payment (client), Payout.*

---

## 8. Écrans

**Public :** accueil et recherche · résultats avec filtres · fiche véhicule (location) · fiche véhicule (vente) · mini-site d'entreprise · connexion / inscription.

**Client :** mes demandes · détail d'une demande · mes documents · laisser un avis.

**Entreprise :** tableau de bord (avec bandeau d'abonnement) · parc · calendrier · demandes et réservations · détail d'une réservation (contrat, états des lieux) · ventes et demandes d'achat · équipe · paramètres de l'entreprise et de la page publique · **Mon abonnement** (statut, jours restants, S'abonner, historique).

**Administration :** entreprises à valider · **paiements d'abonnement à valider** · liste des entreprises par statut d'abonnement · litiges · modération.

*Maquettes à faire en premier (basse fidélité) : fiche véhicule, liste des demandes, calendrier, mini-site, Mon abonnement, écran « mode restreint ».*

---

## 9. Exigences techniques

### 9.1 Pile proposée
| Brique | Choix |
|---|---|
| Back-end | Symfony 7.4 LTS, Doctrine ORM |
| Base de données | PostgreSQL |
| Interface | Twig + JavaScript léger ; React reporté |
| Multi-entreprise | Base unique ; identifiant d'entreprise sur chaque table métier ; filtre automatique ; tests d'isolation |
| Tâches planifiées | Tâche quotidienne (expiration des abonnements, rappels, expiration des demandes) via le planificateur Symfony ou cron |
| Files asynchrones | Symfony Messenger pour notifications et PDF |
| Fichiers | Stockage objet compatible S3 ; images compressées |
| E-mail / SMS | Service d'e-mail transactionnel ; fournisseur SMS couvrant le Bénin |
| Hébergement | Cloud avec sauvegardes quotidiennes, HTTPS |
| Qualité | Tests automatisés sur isolation des données, abonnement (dates, expiration, réactivation), chevauchement de dates |

*Plus d'agrégateur de paiement dans la v1.* Quand le paiement en ligne de l'abonnement sera ajouté (F-ABO-11), prévoir une interface interne pour pouvoir changer de prestataire.

### 9.2 Exigences non fonctionnelles
- Pages principales en moins de 3 secondes sur connexion mobile moyenne ; mobile d'abord ; images compressées.
- Disponibilité visée : 99 % ; sauvegarde quotidienne et restauration testée.
- Sécurité : mots de passe hachés, protection contre injection, XSS, CSRF, limitation des tentatives de connexion, journal d'audit, accès restreint aux documents.
- Données personnelles : conformité au cadre béninois (*à faire valider par un juriste*).
- Français et FCFA.

### 9.3 Précision sur les dates d'abonnement
Toutes les dates d'essai et de période sont comparées en heure du Bénin (UTC+1). L'expiration prend effet à la fin du dernier jour (23 h 59) pour éviter de couper un abonné en pleine journée.

---

## 10. Planification

Hypothèse : un développeur (vous), environ 20 à 25 heures par semaine.

| Sprint | Durée | Contenu | Résultat vérifiable |
|---|---|---|---|
| **0. Cadrage** | 2 semaines | 10 entretiens avec des loueurs (dont le **prix qu'ils paieraient**), maquettes des 6 écrans clés, textes (conditions, contrat type) | Maquettes validées par 3 loueurs ; une fourchette de prix |
| **1. Fondations** | 3 semaines | Projet Symfony, authentification, SMS, entreprises, rôles, isolation | Deux entreprises ne voient jamais les données de l'autre |
| **2. Parc et calendrier** | 3 semaines | Fiches, photos, tarifs, calendrier, blocages | Un véhicule publié en moins de 5 minutes |
| **3. Demandes et visibilité** | 3 semaines | Marketplace, mini-site, demandes, réponses, expirations, notifications | Parcours complet de la demande à l'acceptation |
| **4. Abonnement** | 2 semaines | Essai, accompagnement et checklist de démarrage, rappels, expiration, mode restreint, paiement manuel, activation par l'administrateur, reçu | Essai → expiré → paiement validé → tout rétabli |
| **5. Contrats, vente, avis** | 2 semaines | Contrat PDF, états des lieux, catalogue de vente, avis | Contrat et état des lieux faits depuis un téléphone |
| **6. Bêta** | 2 semaines | Administration, sécurité, sauvegardes, 5 à 10 entreprises pilotes | 5 entreprises utilisent le produit en réel |

**Durée totale : environ 17 semaines** à temps partiel (le sprint de paiement de la v1.0 est retiré).

---

## 11. Recette

| Fonction | Critère d'acceptation |
|---|---|
| Multi-entreprise | L'entreprise A ne peut ni voir ni modifier les données de l'entreprise B |
| Disponibilité | Deux demandes acceptées sur des dates qui se chevauchent pour un même véhicule sont impossibles, même simultanées |
| Essai | L'essai démarre à la validation, dure exactement la durée réglée, et n'est accordé qu'une fois par entreprise |
| Rappels | Les rappels J-7, J-3, J-1 et jour J sont envoyés une seule fois chacun |
| Expiration | Le lendemain de la fin, les annonces sont masquées, les nouvelles demandes sont refusées, les données restent consultables |
| Réactivation | Dès la validation d'un paiement, annonces et fonctions sont rétablies sans action supplémentaire |
| Renouvellement | Un paiement validé avant la fin ajoute la durée à la fin de la période en cours |
| Paiement manuel | Un paiement rejeté n'active rien et affiche son motif |
| Mobile | Parcours de demande et état des lieux utilisables sur téléphone modeste et connexion lente |
| Données | Pièces d'identité accessibles seulement aux personnes autorisées |

---

## 12. Risques et hypothèses

| Risque ou hypothèse | Effet | Mesure |
|---|---|---|
| **Les entreprises ne s'abonnent pas à la fin de l'essai** | Aucun revenu | Faire apporter de **vraies demandes de clients pendant l'essai** (donc prévoir du marketing côté clients avant le lancement) ; relances ; entretiens du sprint 0 pour fixer le prix |
| **Essai de 30 jours : premier revenu d'abonnement retardé d'un mois, risque d'oubli de l'abonnement à la fin** | Trésorerie plus lente, conversion plus faible | Accompagnement pendant l'essai (F-ABO-13), rappels de fin d'essai, prévoir au moins 2 mois sans revenu d'abonnement ; possibilité de prolongation par l'administrateur |
| **Demandes fausses ou non honorées** (pas de paiement en ligne) | Perte de confiance | Vérification du téléphone, pièce d'identité, avis, signalements, suspension |
| **Validation manuelle des abonnements** | Charge pour vous, délai pour l'entreprise | Délai visé : moins de 2 heures en journée ; automatiser dès que possible (F-ABO-11) |
| **Concurrents déjà installés** | Difficulté d'acquisition | Spécialiser l'outil de gestion, offrir un essai complet, soigner l'onboarding |
| **Protection des données** | Sanctions, perte de confiance | Collecte minimale, conservation limitée, juriste |
| **Charge de travail d'un développeur seul** | Retards | Respecter l'exclusion du 2.2, livrer par sprints testables |
| **Retour des entreprises expirées** | Données périmées | Conservation 12 mois, relances par SMS |

---

## 13. Questions ouvertes

1. Nom de la plateforme et domaine.
2. Prix mensuel de l'abonnement (à fixer après les entretiens) et réductions sur 3 et 12 mois.
3. **Décidé.** L'essai démarre à la validation de l'entreprise par l'administrateur.
4. **Décidé.** Une demande de réservation requiert un compte avec un téléphone vérifié.
5. **Décidé.** La V1 est lancée à Cotonou et Abomey-Calavi.
6. Mode « avec chauffeur » : oui ou non ?
7. Plusieurs agences par entreprise ?
8. Qui assure le support et à quelles heures ?

---

## 14. Glossaire
- **SaaS** : logiciel en ligne vendu par abonnement.
- **Multi-entreprise** : plusieurs entreprises utilisent la même application avec des données séparées.
- **Mode restreint** : état d'une entreprise dont l'essai ou l'abonnement est terminé.
- **Mini-site** : page publique de marque d'une entreprise dans la plateforme.
- **Marketplace** : catalogue public regroupant les véhicules de toutes les entreprises.
- **Lead** : demande de contact d'un acheteur potentiel.
- **PWA** : site web qui se comporte comme une application sur téléphone.
