# Matériel pour WordPress

`materiels-wp` est une extension autonome pour WordPress 6.7 ou ultérieur et PHP 8.3 ou ultérieur. Publiez une page contenant `[materiels_wp]` pour ouvrir l’espace de travail du matériel. Les cartes du catalogue affichent le zonage, la photo éventuelle et les quantités totale, disponible, empruntée, réservée et hors service. Filtrez les cartes par matériel, zonage, statut de stock ou emprunteur. Le filtre par emprunteur recherche les prêts restant à rendre et les réservations ouvertes dans le catalogue. Le menu **Matériel** donne également accès à l’inventaire dans l’administration WordPress.

Un administrateur Matériel crée d’abord un zonage dans **Matériel → Zonages**, puis ajoute une fiche dans **Matériel → Fiches**. Cliquez sur le nom d’une fiche ou d’un zonage pour le modifier. Le formulaire de fiche permet de cadrer une photo JPEG, PNG ou WebP en 4:3, de la remplacer ou de la retirer. Pour supprimer un zonage, réaffectez d’abord toutes les fiches qui l’utilisent.

Choisissez **Ouvrir la fiche** dans le catalogue pour consulter le journal et accéder aux actions autorisées. Saisissez une quantité, une date de début et une date de retour prévue pour emprunter ou réserver. Un utilisateur Matériel emprunte pour lui-même. Un administrateur Matériel peut choisir un autre compte autorisé comme emprunteur. Une date de début future crée une réservation. Les réservations peuvent se chevaucher et la quantité disponible reste inchangée. À partir de la date de début, l’emprunteur ou un administrateur peut enregistrer la remise si toute la quantité est disponible. L’emprunteur et l’administrateur peuvent également annuler une réservation ouverte ou rapporter une partie ou la totalité d’un prêt. Après une opération, le catalogue, le calendrier et le journal sont actualisés.

Le **Calendrier mensuel** indique le nombre d’opérations par jour et détaille les réservations, les prêts en cours, les dépassements, les prêts terminés et les retours du mois. La navigation conserve les filtres sélectionnés. Une réservation annulée reste visible au journal de la fiche et disparaît du calendrier. Un administrateur Matériel peut aussi ajuster la quantité hors service avec un motif. Les règles métier sont détaillées dans la [spécification fonctionnelle](SPECIFICATION.md).

## Installation et mise à jour

1. Téléchargez [materiels-wp.zip](dist/materiels-wp.zip). Dans l’administration WordPress, ouvrez **Extensions → Ajouter une extension → Téléverser une extension**, choisissez le ZIP, puis cliquez sur **Installer maintenant** et **Activer**.
2. Ouvrez **Matériel** avec un compte administrateur WordPress. Pour donner accès à un autre compte, allez dans **Matériel → Réglages**, choisissez son rôle puis enregistrez.
3. Dans **Matériel**, copiez `[materiels_wp]`. Ouvrez une page existante ou cliquez sur **Créer une page**. Ajoutez un bloc **Code court**, collez le code, puis publiez la page. Cette étape nécessite le droit de modifier les pages WordPress. Les visiteurs et les comptes WordPress sans profil Matériel voient un message d’accès réservé. Si le site utilise un cache de pages ou un CDN, excluez cette page et les routes REST `materiels-wp/v1` du cache partagé.

Pour mettre à jour l’extension, faites une sauvegarde, puis téléversez le nouveau ZIP et choisissez le remplacement de la version déjà installée. Avec WP-CLI, utilisez `wp plugin install /chemin/vers/materiels-wp.zip --force`. Ouvrez ensuite la page Matériel et vérifiez le catalogue et le journal. Si l’extension était désactivée, réactivez-la. Le schéma est mis à niveau à l’activation ou au chargement de WordPress si nécessaire.

## Rôles Matériel

Dans **Matériel → Réglages**, un administrateur WordPress attribue un rôle par compte. Choisissez **Aucun accès Matériel** pour retirer un rôle. Les administrateurs WordPress ont automatiquement tous les droits Matériel et peuvent gérer les attributions. Les rôles Matériel sont indépendants des rôles WordPress.

| Rôle | Droits Matériel |
| --- | --- |
| Utilisateur Matériel | Consulter le catalogue, emprunter et réserver pour soi, enregistrer ses remises et ses retours, annuler ses propres réservations. |
| Administrateur Matériel | Gérer les fiches, les zonages et le hors service, emprunter et réserver pour tout compte autorisé et gérer toutes les opérations. |

Les anciens profils **Membre du CA** et **Logistique** donnent respectivement les rôles **Utilisateur Matériel** et **Administrateur Matériel**. Le profil **Administrateur Matériel** conserve son accès et inclut désormais la gestion du stock. Les anciens profils cumulés prennent le rôle le plus élevé.

Les deux rôles peuvent lire `GET /materiels` et `GET /zonages` dans l’espace de noms `materiels-wp/v1`. Chaque fiche inclut son zonage et un champ `photo_url`, qui vaut `null` lorsqu’elle n’a pas de photo. Lorsqu’une photo existe, son URL donne accès au JPEG recadré avec les mêmes droits que le catalogue. La route `GET /membres-ca` conserve son URL et liste désormais les emprunteurs autorisés. Elle est réservée aux administrateurs Matériel. Pour l’authentification REST par cookie, envoyez le nonce `wp_rest` de la session dans `X-WP-Nonce`. L’API renvoie `401` pour une requête anonyme et `403` pour une session authentifiée dont le rôle ne donne pas accès à la route.

| Route | Paramètres et résultat |
| --- | --- |
| `POST /materiels/{id}/emprunts` | `quantity`, `borrower_id` (par défaut le compte connecté), `start_date` et `due_date` (par défaut aujourd’hui et demain à Paris, au format `AAAA-MM-JJ`). La réponse `201` contient l’identifiant du prêt ou de la réservation dans `operation_id`. |
| `POST /materiels/{id}/reservations/{reservation_id}/remise` | Enregistre la remise de toute la quantité réservée. La réponse `201` contient l’identifiant du prêt à utiliser pour les retours. |
| `POST /materiels/{id}/reservations/{reservation_id}/annulation` | Annule une réservation ouverte. La réponse `201` contient l’identifiant de l’annulation au journal. |
| `POST /materiels/{id}/emprunts/{loan_id}/retours` | `quantity` (par défaut le solde de l’emprunt). La réponse `201` contient l’identifiant du retour. |
| `POST /materiels/{id}/hors-service` | `quantity` (nouvelle quantité HS) et `reason` si la quantité change. La réponse est `201` pour un changement et `200` pour une quantité inchangée. |
| `GET /materiels/{id}/journal` | Opérations de la plus récente à la plus ancienne. Le champ `recorded_at` est en UTC. Une réservation (`kind: reserve`) porte le statut `scheduled`, `handed_over` ou `cancelled`. La remise et l’annulation référencent la réservation via `reservation_id`. Pour le hors service, `quantity` contient l’écart signé et `previous_quantity` la quantité précédente. |
| `GET /calendrier` | `start_date` et `end_date` obligatoires et inclusives, au format `AAAA-MM-JJ` (Paris). Les entrées indiquent la quantité, le statut (`scheduled`, `in_progress`, `overdue`, `completed`, `returned`), la date de fin au calendrier (`end_date`) et, pour les prêts, le solde (`remaining`). Chaque retour est visible à sa date réelle. |

`GET /materiels` expose les compteurs `quantity`, `available`, `borrowed`, `reserved` et `out_of_service`. `reserved` additionne les quantités des réservations ouvertes. Une réservation est plafonnée au stock en service. Un prêt immédiat et une remise sont plafonnés au stock disponible. Un conflit de stock ou d’état reçoit une réponse `409`.

## Sauvegarde et restauration

Sauvegardez la base WordPress complète avant une mise à jour ou une migration. Elle contient les zonages, les fiches et leurs photos JPEG, le journal (dont les prêts, réservations, retours et ajustements HS), les profils des utilisateurs et la page du shortcode. Les tables métier sont `<préfixe>materiels_wp_zones`, `<préfixe>materiels_wp_items` et `<préfixe>materiels_wp_operations`. L’option `materiels_wp_schema_version` se trouve dans la table WordPress des options. L’export de contenu depuis **Outils → Exporter** ne couvre pas les tables métier.

Depuis la racine du site, exportez la base vers un emplacement privé. L’option `--hex-blob` encode les photos binaires dans le fichier SQL.

```sh
wp db export /chemin/prive/materiels-wordpress.sql --single-transaction --hex-blob
```

Conservez aussi le ZIP de la version installée et la sauvegarde habituelle des fichiers WordPress pour pouvoir restaurer le site entier. Pour vérifier une restauration, utilisez une instance isolée et vide configurée avec le préfixe de la sauvegarde. Importez le SQL avec `wp db import /chemin/prive/materiels-wordpress.sql`, remettez les fichiers et installez le ZIP correspondant. Vérifiez la page, les accès des profils, des photos et le journal de quelques fiches avec des opérations ouvertes. Une importation SQL complète peut remplacer les tables d’un site existant.

## Développement local

Docker Compose démarre WordPress avec Apache et PHP 8.3, MariaDB 11.4 et une commande WP-CLI. Compose monte le dossier `materiels-wp/` dans WordPress pour rendre les changements PHP immédiatement disponibles. Le port HTTP écoute sur la boucle locale.

```sh
cp .env.example .env
docker compose config --quiet
docker compose up -d --wait
docker compose run --rm wpcli core install --url=http://127.0.0.1:8087 --title=MaterielsWP \
  --admin_user=materiel-local --admin_email=admin@example.test --skip-email --prompt=admin_password
docker compose run --rm wpcli plugin activate materiels-wp
```

Si vous changez `WP_PORT` dans `.env`, utilisez le même port dans l’URL d’installation. L’activation installe le schéma InnoDB via `dbDelta`. WordPress ajoute son préfixe aux tables `materiels_wp_zones`, `materiels_wp_items` et `materiels_wp_operations`. L’option `materiels_wp_schema_version` enregistre la version du schéma. Les données persistent lors d’une mise à jour, d’une désactivation ou d’une suppression de l’extension.

Les libellés français utilisent le domaine de traduction `materiels-wp`. Pour régénérer le catalogue POT avec WP-CLI depuis la racine du dépôt, lancez la commande suivante.

```sh
docker compose run --rm -T --entrypoint sh wpcli -c \
  'wp --quiet i18n make-pot /var/www/html/wp-content/plugins/materiels-wp /tmp/materiels-wp.pot &&
   cat /tmp/materiels-wp.pot' > materiels-wp/languages/materiels-wp.pot
```

## Fabriquer et vérifier le ZIP

Depuis la racine du dépôt, lancez la commande suivante pour recréer `dist/materiels-wp.zip`. Elle utilise Bash et `zip` et ne démarre pas Docker.

```sh
bash scripts/build.sh
```

Avec Bash, Python 3.9 ou ultérieur, `zip` et Docker Compose 2.24.4 ou ultérieur, lancez `bash tests/verify.sh`. Le script reconstruit `dist/materiels-wp.zip` et installe l’archive dans un WordPress vierge, sans montage du code source de l’extension. Il utilise un préfixe de tables personnalisé et le port local 8097, configurable via `MATERIELS_TEST_PORT`.

### Résultats historiques de la version 0.1.0, le 10 décembre 2026

Archive 0.1.0 installée et activée depuis le ZIP sur WordPress 7.2, PHP 8.3.37 et MariaDB 11.4.13. Contrôles réussis avec `bash tests/verify.sh`.

| Contrôle | Résultat |
| --- | --- |
| Membre du CA | Consultation, emprunt pour soi, retour partiel et changement HS. Actions sur les opérations d’un tiers refusées |
| Logistique | Création et modification de fiches et zonages, suppression d’un zonage après réaffectation, recadrage et remplacement d’une photo privée. Prêts, retours et changement HS refusés |
| Administrateur Matériel | Liste du CA, prêt pour un membre du CA, retour pour un tiers et gestion de ses réservations. Attribution et révocation depuis un compte administrateur WordPress vérifiées séparément |
| Visiteur et comptes sans profil | Shortcode protégé. REST `401` pour le visiteur ou une session par cookie sans nonce et `403` pour les comptes authentifiés sans droit, y compris un administrateur WordPress sans profil Matériel |
| Stock et REST | Deux prêts concurrents sur la dernière unité donnent `201` et `409`, avec un seul prêt au journal. Retour de 3 sur 8, solde de 5, unités rendues réutilisées immédiatement et clôture au retour du solde. Chevauchement des réservations, remise, annulation et calendrier également contrôlés |
| Conservation des données | Migration d’un schéma 1 reconstitué vers le schéma 4. Contenu des trois tables (photo et journal compris), profils et page identiques après remplacement du ZIP à version égale, désactivation et réactivation, puis suppression et réinstallation |

Les parcours combinent des soumissions de formulaires WordPress et des appels REST sur l’instance de recette. Les scripts JavaScript ont été vérifiés syntaxiquement. La recette ne couvre pas leur exécution dans un navigateur graphique, l’installation sur WordPress 6.7 ni une restauration SQL.

SHA-256 du ZIP testé `1272049e89084871a7fcacd884869a166a46646c7204c2c28484ad907d0f0613`.

## Écarts avec Adhesion

Comparaison avec le code d’Adhesion à la révision `07cc7e4`.

| Surface | Adhesion | Matériel pour WordPress 0.2.0 |
| --- | --- | --- |
| Gestion du catalogue | Depuis l’interface Matériel et les routes d’écriture de l’API `/materiel` | Depuis **Matériel → Fiches** et **Zonages** dans l’administration WordPress |
| Suppression d’une fiche | Disponible pour la Logistique une fois tous les prêts soldés, avec suppression du journal | Action indisponible. Un administrateur Matériel peut supprimer un zonage vide |
| Hors service initial | La Logistique peut créer une fiche entièrement hors service | Après création, un administrateur Matériel peut déclarer la quantité HS |
| Calendrier côté utilisateur | Deux mois, détail du jour avec actions de restitution et d’annulation | Un mois, agenda du mois et lien vers la fiche pour agir |
| Photo | JPEG/PNG, limite de 5 Mo et 40 mégapixels, export en 640 × 480 | JPEG/PNG/WebP, limite d’envoi WordPress et de 32 mégapixels, JPEG recadré à 640 × 480 au maximum |
| Comptes et API | Rôles d’Adhesion et API Spring | Deux rôles Matériel attribués dans les réglages et API `materiels-wp/v1`. Aucun import automatique des données ni des comptes Adhesion |
