# Guide de démonstration — NetPulse V2.4.0
Durée conseillée : 8 à 12 minutes. Anas Mehdaoui & Anouar Chrinat.

## Avant la soutenance
- Installer, migrer et démarrer le serveur, le scheduler et le worker sur une copie de démonstration.
- Créer un admin et un Viewer de test (mot de passe non affiché au public).
- Préparer 127.0.0.1 dans le périmètre autorisé et, si possible, un équipement SNMPv2c de lecture seule du laboratoire. Préparer un rapport de secours exporté après vérification réelle.
- Déclencher les tests localement et noter les résultats réellement observés. Ne pas annoncer des performances non mesurées.

## Démonstration
1. **Projet** — Ouvrir À propos ; expliquer la problématique : une seule interface pour surveiller les équipements et les incidents.
2. **Architecture** — Présenter la chaîne équipement → ICMP/SNMP → service → base → interface. Scheduler planifie, worker exécute.
3. **Équipement réel** — Ajouter 127.0.0.1, désactiver SNMP si absent. Choisir 2 s seulement pour la démonstration, vérifier et attendre les mesures. Montrer l’intervalle cible et observé, pas de promesse de temps réel.
4. **Historique** — Consulter 1/5 minutes, puis 24 heures. Expliquer qu’une lacune n’est pas une valeur zéro. Avec ICMP seul, CPU/RAM peuvent rester N/D. Si le vrai matériel SNMP est disponible, montrer les métriques correspondantes.
5. **Simulation** — Mode Simulation → Générer le réseau démo → Tableau de bord démo. Montrer les badges SIMULATION et la source distincte. Sélectionner un appareil virtuel, scénario « Hors ligne ».
6. **Alerte et résolution** — Attendre la mesure simulée, ouvrir le journal Simulation, acquitter l’événement ; rétablir le scénario Normal et montrer la résolution. Les mesures simulées ne sont jamais envoyées par notification. Le réel nécessite deux observations concordantes.
7. **Topologie** — Ouvrir la source Simulation, déplacer puis enregistrer les nœuds ; préciser que les liens sont déclarés, pas des câbles découverts.
8. **Rapport** — Choisir la période et une source, télécharger CSV/PDF ; expliquer « états connus / mesures » et « disponibilité observée ».
9. **Permissions** — Connexion avec Viewer ; montrer la lecture des tableaux et l’absence des actions de gestion (les routes sont aussi protégées côté serveur).
10. **Limites et perspectives** — Arrêter le worker en environnement de démo, attendre le seuil de péremption puis le relancer ; expliquer le caractère périodique, SNMPv2c, SNMPv3 futur et tests de charge à réaliser.

## Questions difficiles et réponses courtes
| Question | Réponse |
|---|---|
| Pourquoi Laravel ? | MVC, validation, sécurité de session, Eloquent, jobs et scheduler dans une architecture maintenable. |
| Pourquoi ne pas collecter directement depuis le navigateur ? | Les sondes et secrets restent côté serveur ; les travaux potentiellement lents ne bloquent pas les requêtes web. |
| Live 2 s garanti ? | Non. C’est une cible de planification ; worker, latence et OID peuvent retarder les résultats. La date et le dernier intervalle observé sont affichés. |
| Une machine qui ne répond pas au ping est-elle forcément éteinte ? | Non. ICMP peut être filtré. Si SNMP répond, NetPulse affiche dégradé ; si la commande échoue localement, inconnu. |
| Pourquoi 33,33 % de perte ? | Trois sondes : une réponse absente correspond à un tiers des sondes. C’est un échantillon très petit. |
| Jitter ? | Moyenne des différences absolues entre RTT successifs valides, pas une mesure aller simple. |
| Pourquoi CPU/RAM à N/D ? | SNMP absent, incompatible, désactivé ou OID non disponible. Zéro serait une invention. |
| Comment calculez-vous un débit ? | Différence des compteurs en octets × 8 / durée réelle entre deux échantillons, sous réserve de validité. |
| Si un compteur déborde ? | Une baisse ou un tour 32 bits ambigu invalide le débit ; si détecté, un reset ou changement d’identité invalide le compteur. |
| Comment éviter les alertes répétées ? | Clé appareil/événement, incident actif dédupliqué et deux observations réelles de même sévérité pour confirmer la transition. |
| Acquitter = résoudre ? | Non. Acquitter indique une prise en compte ; la résolution dépend du retour mesuré à un état acceptable. |
| Maintenance ? | La collecte continue ; les transitions d’alertes sont suspendues. Les incidents existants sont conservés. |
| Si le worker s’arrête ? | La dernière mesure finit par devenir périmée et les valeurs actuelles sont masquées ; elle n’est pas déclarée hors ligne pour autant. |
| Pourquoi préserver APP_KEY ? | Elle permet de déchiffrer les communautés déjà stockées ; une rotation naïve les rendrait illisibles. |
| Que se passe-t-il quand l’IP change ? | L’identité change de génération. L’historique ancien est conservé mais isolé ; la nouvelle adresse commence avec des compteurs vides. |
| Sécurité de SNMPv2c ? | Communauté chiffrée dans la base mais pas sur le réseau. Lecture seule, ACL et réseau isolé ; SNMPv3 futur. |
| La topologie est-elle physique ? | Non, les liens sont déclaratifs ; leur couleur représente les états des extrémités. |
| Quelle différence avec Zabbix/Nagios ? | NetPulse vise les petits laboratoires et la compréhension de la chaîne. Zabbix propose modèles/découverte plus avancés ; Nagios Core est extensible par plugins. |
| Qu’avez-vous réellement testé ? | Présenter le rapport distinguant contrôles statiques, test SQLite isolé, tests PHP locaux effectivement exécutés et essais qui restent nécessaires. |
| Quel est le principal risque ? | La compatibilité SNMP et le débit réel de collecte selon le matériel. Une campagne de tests matérielle et de charge reste nécessaire. |

**Phrase de conclusion :** NetPulse fournit des mesures contextualisées et des incidents exploitables, sans confondre les données réelles, simulées ou indisponibles.
