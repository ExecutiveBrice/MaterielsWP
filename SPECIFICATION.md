# Matériel — spécification fonctionnelle

Référence pour les prochains lots de MaterielsWP. Sources consultées dans les dépôts voisins le 10 décembre 2026, aux révisions `07cc7e4` d’Adhesion et `6b9ebbc` de SimpleKanbanWP.

## Parcours évènementiel — évolution de MaterielsWP

Cette évolution remplace le parcours d’emprunt direct et la règle historique de chevauchement libre décrits ci-dessous pour Adhesion.

1. Seul un administrateur Matériel peut créer un évènement nommé, pour lui-même ou pour un emprunteur autorisé, avec début et fin incluant les heures de Paris. La fin doit suivre strictement le début. Un évènement peut durer plusieurs jours. Une fois connecté, l’administrateur voit dans **Mes évènements à venir** tous les évènements dont il est l’emprunteur et dont le début est à venir. Il peut les modifier depuis cette liste.
2. Sélectionner l’évènement et lui associer une ou plusieurs fiches de matériel avec leurs quantités. Les dates et l’emprunteur ne se ressaisissent pas au niveau du matériel. La disponibilité se calcule au pic d’occupation simultanée sur le créneau, en déduisant le hors service, les réservations ouvertes et les soldes des prêts. Les créneaux sont semi-ouverts : une fin à 20 h ne chevauche pas un début à 20 h. Un prêt en dépassement continue de bloquer le stock.

Chaque affectation est une réservation. Une remise explicite la transforme en prêt pendant le créneau de l’évènement ; les retours libèrent le stock physique et l’annulation libère l’affectation. Les vérifications sont réalisées côté serveur, sous le verrou de la fiche. Une réduction du stock ou une augmentation du hors service doit aussi couvrir les affectations futures. Aucun ajout n’est accepté après la fin de l’évènement.

Le calendrier conserve les évènements sans matériel et affiche les noms et horaires des évènements associés aux opérations. Les deux interfaces demeurent publiables sur des pages séparées. La migration vers le schéma 5 conserve les anciennes opérations sans évènement ; les nouvelles associations exigent un évènement existant.

## Parcours

- **Consulter.** Les fiches affichent la photo, le zonage et les quantités totales, disponibles, empruntées, réservées et hors service (HS). On filtre par zonage ou état et on recherche par matériel, zonage ou emprunteur d’une opération ouverte. Le calendrier repliable affiche deux mois et le détail du jour. Le journal conserve les noms, dates, retours et changements HS, y compris après suppression d’un compte. [Page Matériel](../Adhesion/client/src/app/page/materiel/materiel.component.html) · [Journal](../Adhesion/client/src/app/template/historique-materiel-modal/historique-materiel-modal.component.html)
- **Gérer le stock.** La Logistique crée et modifie les zonages (nom et couleur) et supprime les zonages vides. Une fiche exige un nom, un zonage existant et une quantité entière positive. La Logistique gère la photo recadrable en 4:3 et le stock, qui doit couvrir les unités restant à rendre et les unités HS. À la création, elle peut déclarer tout le stock initial HS. [Service Matériel](../Adhesion/app/src/main/java/com/wild/corp/adhesion/services/MaterielServices.java)
- **Emprunter ou réserver.** Le bouton **Emprunter** ouvre un formulaire de quantité et de dates, avec aujourd’hui et demain par défaut. La fin peut être égale au début. Le CA emprunte en son nom. L’administrateur choisit un membre du CA, avec son propre compte présélectionné s’il en fait partie. Le journal permet d’enregistrer la remise d’une réservation ou de l’annuler après confirmation. Le calendrier permet aussi de lancer une annulation ou une restitution. [Formulaire d’emprunt](../Adhesion/client/src/app/template/emprunt-materiel-modal/emprunt-materiel-modal.component.html) · [Calendrier](../Adhesion/client/src/app/template/calendrier-materiel/calendrier-materiel.component.html)

## Transitions d’état

| Action | Effet et conditions |
| --- | --- |
| Créer un emprunt avec un début aujourd’hui ou antérieur | **En cours** immédiatement, dans la limite du stock disponible. Le serveur compare les dates à la date du jour à Paris. |
| Créer un emprunt avec un début futur | **Réservé** dans le journal, **Programmé** au calendrier. Chaque réservation est plafonnée au stock en service. Les créneaux peuvent se chevaucher et les réservations laissent le stock immédiatement disponible tel quel. |
| Enregistrer la remise | **Réservé → En cours**, sur action explicite, à partir de la date de début et si toute la quantité demandée est disponible. La réservation reste ouverte après les dates prévues jusqu’à sa remise ou son annulation si la fiche est conservée. |
| Annuler la réservation | **Réservé → Annulé**. L’entrée datée reste au journal et disparaît du calendrier et des opérations ouvertes. |
| Restituer | Sélectionner l’emprunt et la quantité à rendre. Un retour partiel libère les unités rendues et laisse l’emprunt **En cours**. Le retour du solde le clôture comme **Rapporté** au journal et **Terminé** au calendrier. Après la fin prévue, le calendrier affiche **En dépassement** tant qu’il reste des unités à rendre. |
| Ajuster le nombre d’unités HS | Le stock disponible vaut **total − HS − unités restant à rendre**. Le changement HS porte sur les unités non empruntées et conserve les emprunts en cours. Un changement effectif exige un motif ou un commentaire de réparation et journalise l’écart de quantité, l’auteur et la date. La même quantité laisse le journal inchangé. |

Sources et contrôles. [Service Matériel](../Adhesion/app/src/main/java/com/wild/corp/adhesion/services/MaterielServices.java) · [Tests de persistance](../Adhesion/app/src/test/java/com/wild/corp/adhesion/services/MaterielPersistenceTest.java) · [Tests du calendrier](../Adhesion/client/src/app/template/calendrier-materiel/calendrier-materiel.component.spec.ts)

## Matrice des droits

Les colonnes supposent un seul des trois rôles. Le cumul de rôles donne accès aux actions de chacun. La consultation est réservée aux comptes connectés qui possèdent au moins l’un de ces rôles.

| Action | Membre du CA (`ROLE_MEMBRECA`) | Logistique (`ROLE_LOGISTIQUE`) | Administrateur (`ROLE_ADMIN`) |
| --- | --- | --- | --- |
| Consulter fiches, zonages, calendrier et journal | Oui | Oui | Oui |
| Créer un emprunt ou une réservation | Pour soi | Non | Pour un membre du CA |
| Enregistrer la remise, annuler une réservation ou restituer | Pour ses propres opérations | Non | Pour tout emprunteur |
| Lister les membres du CA pour choisir l’emprunteur | Non | Non | Oui |
| Modifier la quantité HS d’une fiche existante | Oui | Non | Oui |
| Créer, modifier ou supprimer les fiches et les zonages, gérer les photos et le HS initial | Non | Oui | Non |

Sources et contrôles. [Contrôleur Matériel](../Adhesion/app/src/main/java/com/wild/corp/adhesion/controllers/MaterielController.java) · [Tests des droits REST](../Adhesion/app/src/test/java/com/wild/corp/adhesion/controllers/MaterielControllerTest.java) · [Tests de la page](../Adhesion/client/src/app/page/materiel/materiel.component.spec.ts)

## Suppression d’une fiche

La Logistique passe par **Modifier → Supprimer → Confirmer la suppression**. Tant qu’il reste une unité à rendre, même après un retour partiel, le bouton est désactivé et l’API refuse la suppression (`409`). Avec zéro unité à rendre, la suppression (`204`) efface définitivement la fiche, sa photo et tout son journal dans la même transaction, y compris les réservations ouvertes ou annulées, les emprunts terminés, les retours et les événements HS. Les réservations seules laissent la suppression possible et disparaissent du calendrier avec la fiche. [Service Matériel](../Adhesion/app/src/main/java/com/wild/corp/adhesion/services/MaterielServices.java#L86) · [Suppression des entrées par fiche](../Adhesion/app/src/main/java/com/wild/corp/adhesion/repository/EmpruntMaterielRepository.java#L34) · [Test de suppression après restitution](../Adhesion/app/src/test/java/com/wild/corp/adhesion/services/MaterielPersistenceTest.java#L314)

## Écarts avec le README d’Adhesion

- La règle d’exclusivité décrite dans le README vaut pour une fiche dont le stock en service est d’un exemplaire. Les tests de persistance valident les emprunts simultanés dans la limite du stock, les réservations qui se chevauchent et les retours partiels.
- Le README décrit le HS comme indépendant de l’emprunt. Le journal distingue bien ces opérations, mais chaque unité HS réduit le stock empruntable et une restitution conserve le HS. Les tests vérifient le refus de l’emprunt lorsque tout le stock est HS.
- Le README met en avant la sélection de l’emprunteur côté administrateur. Les tests d’écran montrent que le CA ouvre lui aussi le formulaire pour choisir la quantité et les dates. Le README confirme l’effacement du journal, dont font également partie les réservations selon le service et le dépôt de données.

[README d’Adhesion](../Adhesion/README.md#L87) · [Tests de persistance](../Adhesion/app/src/test/java/com/wild/corp/adhesion/services/MaterielPersistenceTest.java) · [Tests du formulaire](../Adhesion/client/src/app/template/emprunt-materiel-modal/emprunt-materiel-modal.component.spec.ts)

## Conventions de SimpleKanbanWP pour les prochains lots

- Reprendre la séparation WordPress entre contrôleurs REST, services métier, persistance, autorisations, écrans d’administration et rendu par shortcode. Utiliser des vues échappées, des ressources locales chargées à la demande et des libellés français traduisibles. Adhesion répartit déjà ces responsabilités entre Spring et Angular. [Architecture et conventions](../SimpleKanbanWP/AGENTS.md)
- Employer les sessions et capacités WordPress, un `permission_callback` par route et le nonce `X-WP-Nonce` pour les sessions par cookie. Appliquer la matrice Matériel côté serveur, avec le contrôle du titulaire de l’emprunt ou de la réservation. SimpleKanbanWP autorise la lecture publique et donne à `manage_options` la gestion de tous les tableaux. Matériel donne un accès automatique aux administrateurs WordPress via `manage_options`. Dans **Matériel → Rôles Matériel**, ils attribuent **Utilisateur Matériel** pour la consultation et les opérations à son nom, ou **Administrateur Matériel** pour gérer aussi le stock et les opérations de tous les utilisateurs. Chaque compte conserve ses rôles WordPress. [Droits de SimpleKanbanWP](../SimpleKanbanWP/simple-kanban-wp/src/Security/BoardAccess.php) · [API du Kanban](../SimpleKanbanWP/README.md#L174)
- Suivre le schéma versionné (`dbDelta`, tables InnoDB préfixées) et les contrôles backend, navigateur et cycle de vie du ZIP. Verrouiller la fiche pendant le contrôle et la mutation du stock, comme Adhesion le fait avec JPA et le Kanban avec le verrou de tableau. La convention WordPress du dépôt voisin conserve les données lors des mises à jour et de la désactivation. [Conventions](../SimpleKanbanWP/AGENTS.md) · [Validation de l’archive](../SimpleKanbanWP/README.md#L137)
