# NetPulse V2.4.0 — Dossier académique
**Anas Mehdaoui & Anouar Chrinat — Projet universitaire**

## 1. Introduction et problématique
Dans un petit réseau, vérifier manuellement chaque équipement rend difficile le repérage des incidents, l’analyse des variations de performance et la conservation d’un historique. NetPulse propose une interface web centralisée pour transformer des mesures périodiques en états, séries temporelles et événements compréhensibles. Il ne prétend pas remplacer une plateforme de supervision industrielle.

## 2. Objectifs
- Centraliser un inventaire et l’état des équipements.
- Détecter les problèmes d’accessibilité et les dépassements de seuils.
- Observer CPU, RAM, qualité ICMP et trafic lorsque les appareils exposent les données.
- Faciliter l’analyse par historique, alertes, carte logique et rapports exportables.
- Démontrer la supervision sans matériel supplémentaire grâce à un simulateur explicitement identifié.

## 3. Analyse des besoins
| Domaine | Besoin fonctionnel |
|---|---|
| Accès | Connexion, profils Admin / Viewer, changement de mot de passe |
| Inventaire | Créer, éditer, rechercher, classer et consulter des appareils |
| Supervision | ICMP, SNMPv2c, collecte périodique, indicateur de fraîcheur |
| Analyse | Graphiques, intervalles, seuils, historique et disponibilité observée |
| Incidents | Détection, confirmation, acquittement, rétablissement, maintenance, notification |
| Cartographie | Liens logiques, zoom et placement ; découverte IPv4 autorisée facultative |
| Démonstration | Équipements virtuels, scénarios d’incident, données séparées |
| Rapports | Export CSV et PDF par période et source |

Besoins non fonctionnels : confidentialité des communautés stockées chiffrées, contrôle d’accès côté serveur, validation des IP et entrées, séparation réel/simulé, données absentes représentées par null, protection contre les collectes simultanées, intervalle configurable, stockage avec rétention, lisibilité de l’interface et maintenance simple. L’objectif de performance est qualitatif : aucune latence maximale garantie ni charge maximale mesurée ici.

## 4. Architecture technique
Monolithe Laravel MVC (Model View Controller), sans service distribué. Blade et JavaScript/CSS locaux présentent les vues. Controllers valident les requêtes et accèdent aux modèles Eloquent. Le scheduler planifie les jobs ; le worker lance les services ICMP/SNMP ou le simulateur ; une transaction enregistre mesures et transitions d’alerte. SQLite est le choix de laboratoire ; MySQL/MariaDB sont des options configurables. Les secrets SNMP sont chiffrés avec APP_KEY, et masqués dans la sérialisation.

```mermaid
flowchart LR
  A[Administrateur / Viewer] --> B[Blade + JavaScript]
  B --> C[Routes / Middleware / Controllers]
  C --> D[(Base de données)]
  S[Scheduler] --> Q[File Laravel]
  Q --> W[Worker]
  W --> R[Services ICMP / SNMP]
  W --> V[Simulateur interne]
  R --> E[Équipements autorisés]
  R --> M[Traitement et alertes]
  V --> M
  M --> D
  M --> N[Notifications réelles uniquement]
```

## 5. Diagramme de cas d’utilisation
```mermaid
flowchart LR
  V((Viewer)) --> A[Se connecter / compte]
  V --> B[Consulter tableau de bord et inventaire]
  V --> C[Consulter historique, topologie et alertes]
  V --> D[Exporter les rapports]
  AD((Admin)) --> A
  AD --> B
  AD --> C
  AD --> D
  AD --> E[Gérer appareils et seuils]
  AD --> F[Acquitter, maintenance, utilisateurs]
  AD --> G[Configurer liens et découverte]
  AD --> H[Gérer simulation et paramètres]
```
Viewer : lecture des informations et exports, changement de son propre mot de passe. Les mutations administratives passent par le middleware RequireAdmin et CSRF.

## 6. Modèle conceptuel de données (MCD)
```mermaid
erDiagram
  DEVICE ||--o{ MEASUREMENT : "historise"
  DEVICE ||--o{ NETWORK_INTERFACE : "expose"
  NETWORK_INTERFACE ||--o{ INTERFACE_SAMPLE : "historise"
  DEVICE ||--o{ ALERT : "déclenche"
  DEVICE ||--o{ ALERT_CANDIDATE : "confirme"
  DEVICE ||--o{ DEVICE_IDENTITY_HISTORY : "archive IP"
  DEVICE ||--o{ TOPOLOGY_LINK : "source"
  DEVICE ||--o{ TOPOLOGY_LINK : "destination"
  USER o|--o{ DISCOVERY_SCAN : "lance"
  DEVICE {
    int id PK
    string ip_address UK
    bool is_virtual
    int monitor_generation
    timestamp last_checked_at
  }
  MEASUREMENT {
    int id PK
    int device_id FK
    int generation
    timestamp measured_at
    float latency_ms
    float packet_loss
  }
  NETWORK_INTERFACE {
    int id PK
    int device_id FK
    int if_index
    int generation
  }
  INTERFACE_SAMPLE {
    int id PK
    int network_interface_id FK
    int generation
    float in_bps
    float out_bps
  }
  ALERT {
    int id PK
    int device_id FK
    int generation
    string event_key
    string severity
    timestamp resolved_at
  }
```
Les tables monitor_settings (paramètres globaux), users, sessions, jobs, cache et failed_jobs complètent le modèle. L’unicité IP et l’unicité (device_id, if_index) évitent les doublons d’inventaire et d’interface. Les historiques sont indexés par appareil ou interface, génération et date. Lors d’un changement IP, une génération est incrémentée, l’adresse précédente est archivée, les incidents ouverts de l’ancienne identité sont clôturés et les compteurs sont invalidés. Les mesures anciennes restent stockées sous la rétention ; la fiche liste les anciennes adresses mais les graphiques actuels les excluent.

## 7. Diagramme de séquence de supervision
```mermaid
sequenceDiagram
  participant S as Scheduler
  participant Q as File
  participant W as Worker
  participant M as Service de collecte
  participant E as équipement
  participant B as Base
  participant UI as Interface
  S->>Q: Planifier PollDevice (unique)
  Q->>W: Job à exécuter
  W->>M: Acquérir verrou par appareil
  alt équipement réel et IP autorisée
    M->>E: Échos ICMP et lectures SNMP
    E-->>M: Réponses / absence / erreurs
  else équipement virtuel
    M->>M: Générer valeurs synthétiques
  end
  M->>M: Calculer métriques et confirmer alertes
  M->>B: Écrire dans une transaction
  M-->>W: Libérer verrou
  UI->>B: Consulter état et historique via Laravel
  B-->>UI: Données fraîches ou valeur absente
```

## 8. Protocoles et calculs
ICMP (Internet Control Message Protocol) : trois échos par collecte ; un RTT (Round Trip Time) correspond à un aller-retour. L’équipement peut filtrer ICMP tout en restant fonctionnel. Si SNMP répond alors qu’ICMP échoue, l’état est dégradé. Une erreur locale non interprétable donne inconnu en l’absence de preuve SNMP.

- Latence moyenne = somme des RTT valides / nombre de RTT valides (ms).
- Perte = 100 × (sondes émises − réponses valides) / sondes émises (%). Avec trois sondes interprétables : 0, 33,33, 66,67 et 100 %. Une commande interrompue/non interprétable ne permet pas d’inventer une perte. Les seuils neufs sont 33,33 / 66,67 %. Une réponse « <1 ms » est approximée à 0,5 ms.
- Jitter RTT = somme de |RTT(i) − RTT(i−1)| / (nombre de RTT − 1). Au moins deux RTT nécessaires. Ce n’est pas la gigue aller simple.
- Disponibilité observée = observations accessibles (up + degraded) / observations d’état connues (up + degraded + down) × 100. Inconnus exclus ; couverture matérialisée par états connus / total. Pas de SLA, ni de disponibilité sur une durée continue.

SNMP (Simple Network Management Protocol) : lectures SNMPv2c en lecture seule. CPU : moyenne des valeurs valides de HOST-RESOURCES-MIB ou OID Cisco, repli UCD. RAM : ratio utilisé / taille, ou utilisé / (utilisé + libre) avec associations d’index. Les OID disponibles dépendent du système. L’uptime et les interfaces utilisent des OID standards.
- Débit entrant/sortant = 8 × (compteur actuel − compteur précédent) / secondes écoulées, en bit/s. Le compteur contient des octets. Aucune première mesure de débit. 64 bits privilégiés ; 32 bits invalidés si un tour complet est possible à la vitesse connue ; baisse, rupture, vitesse modifiée, redémarrage détecté ou débit incohérent invalidés.
- Utilisation = max(débit entrant, débit sortant) / vitesse nominale × 100 ; exige les deux débits et une vitesse valide. Ce n’est pas une mesure de saturation de bout en bout.
- Exemple théorique, non expérimental : 1000 octets supplémentaires en 10 s → 800 bit/s. Un compteur en baisse ne produit pas un débit inventé.
- Limites : résolution temporelle à la seconde, compatibilité OID et firmware, valeurs de compteur éventuellement lissées par l’agent, congestion, ICMP filtré, lectures non atomiques des différents OID. Un reset silencieux peut rester indétectable si les indicateurs de discontinuité/uptime sont absents.

## 9. Gestion de la fréquence et des alertes
La collecte est une cible de planification : défaut 30 s, Live 2 s. La dernière fréquence réellement observée est le temps entre deux fins de collecte. Un job unique et un verrou par appareil réduisent les doublons, sans garantir une fréquence sous charge. La fraîcheur au-delà de max(15 s, trois fois l’intervalle cible) devient périmée ; le statut ne doit pas être interprété comme inaccessible. Le scheduler a un horodatage de passage ; le worker a un horodatage de dernière activité de collecte, pas un heartbeat indépendant lorsqu’il est inactif.
Pour les appareils réels, deux observations concordantes sont nécessaires pour détecter un incident, changer sa sévérité ou le résoudre. Une mesure manquante interrompt la confirmation. Acquittement et résolution sont distincts. En maintenance, les mesures continuent et les transitions sont suspendues. Le simulateur conserve des réactions immédiates et n’envoie pas de notifications externes.

## 10. Méthode de validation
Tests PHPUnit disponibles : accès, appareils, calculs, réseau autorisé, simulation, pages et exports. La suite de régression couvre fraîcheur, identité, seuils hérités, transitions/maintenance, erreurs de sondes et agrégation. Exécuter sur SQLite :memory: ou copie de test, puis effectuer l’essai de migration sur une base sauvegardée et un test de navigateur. Les contrôles statiques et SQL isolés réellement effectués sont consignés dans 02-Rapport-de-tests.md. PHPUnit, PHP lint, migration/installation réelle et essais matériels non exécutés faute de PHP/Composer et d'équipements disponibles ; aucune mesure expérimentale n’est revendiquée.

## 11. Positionnement par rapport à Zabbix et Nagios
| Critère | NetPulse | Zabbix | Nagios Core |
|---|---|---|---|
| Périmètre | Petits réseaux / enseignement | Supervision générale à l’aide de modèles et découverte | Supervision hôtes/services extensible par plugins |
| Collecte | ICMP, SNMPv2c, simulateur local | Plusieurs méthodes de collecte dont SNMP | Vérifications via plugins selon configuration |
| Configuration | Inventaire manuel simple et seuils intégrés | Modèles et règles de découverte | Configuration des hôtes, services et plugins |
| Objectif | Comprendre la chaîne complète, démonstration | Infrastructure de supervision plus large | Moteur de supervision extensible |

Comparaison qualitative, sans benchmark ni affirmation de supériorité. Sources : documentation et pages officielles Zabbix (https://www.zabbix.com/network_monitoring ; https://www.zabbix.com/documentation/current/en/manual/config/items/itemtypes/snmp) et Nagios (https://www.nagios.org/projects/nagios-core/ ; https://www.nagios.org/downloads/nagios-plugins/).

## 12. Limites et perspectives
- SNMPv2c non chiffré sur le réseau : isoler le réseau de gestion, ACL et communauté lecture seule. SNMPv3 non implémenté.
- Les sondes périodiques ne garantissent ni disponibilité continue, ni collecte strictement toutes les 2 s. La file unique et les découvertes peuvent retarder les mesures ; sous Windows, les timeouts PCNTL sont limités.
- Compatibilité OID, gestion IPv6/SNMP et matériels hétérogènes à vérifier expérimentalement.
- Découverte IPv4 limitée aux plages autorisées ; liens manuels, non physiques.
- Les archives IP postérieures à V2.4 sont séparées, pas d’écran graphique d’archives. Les associations erronées antérieures ne sont pas reconstructibles et une interface réutilisée peut perdre son ancien libellé.
- Améliorations futures : SNMPv3, tests sur matériels réels, plus d’OID et de contrôles de discontinuité, collecte par lots, gestion des files et montée en charge mesurée, interface d’archives.

## 13. Conclusion
NetPulse met en œuvre une chaîne cohérente de supervision : acquisition, validation, calcul, stockage et interprétation. Sa valeur pédagogique réside dans la simplicité de déploiement, les métriques explicables et la séparation des scénarios simulés. La réussite de l’installation et des essais sur un vrai laboratoire reste la condition d’une validation finale fiable.
