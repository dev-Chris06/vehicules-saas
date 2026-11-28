# Sécurité

## Signaler une vulnérabilité

N’ouvre pas d’issue publique pour une faille de sécurité. Écris à
`christopherahoglele9@gmail.com` avec :

- la description du problème et son impact ;
- les étapes de reproduction ;
- la version ou le commit concerné ;
- les journaux ou captures utiles, sans données personnelles réelles.

Tu recevras un accusé de réception. La correction et la publication sont
coordonnées avec toi avant toute divulgation.

## Périmètre

Sont concernés l’authentification, l’isolation entre entreprises, les accès
aux documents privés, les paiements d’abonnement, les téléversements et les
routes d’administration. Les environnements de démonstration et les données
fictives ne sont pas des cibles prioritaires.

## Bonnes pratiques d’exploitation

- `APP_ENV=prod`, `APP_DEBUG=0` et un `APP_SECRET` non vide ;
- `TRUSTED_HOSTS` limité aux domaines réels ;
- HTTPS terminé par le serveur ou un proxy de confiance ;
- sauvegardes chiffrées et restauration testée ;
- purge planifiée des pièces clients et des pièces d’entreprise.
