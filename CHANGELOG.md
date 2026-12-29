# Changelog

## 2.4.0 — Révision académique
- Réel par défaut ; vue mixte explicite et indicateurs séparés ; badge et filtrage Simulation conservés.
- Intervalle global neuf à 30 s ; mode 2 s conservé. Intervalle effectivement observé, états périmés et signalisation de l’actualisation interrompue.
- Migration additive : génération d’identité IP, archive de l’adresse précédente, séparation historique et rapports, index de temps, suivi des candidats d’alerte, horodatage de discontinuité SNMP.
- Alertes réelles confirmées deux fois ; données manquantes interrompent les confirmations, acquittement inchangé, transition de sévérité et rétablissement suivis. Pas de notification d’une simulation ni d’une alerte obsolète.
- Contrôle des seuils hérités avant une modification globale ; plages autorisées plus restrictives pour les nouvelles installations ; réserve de simulation toujours exclue de la collecte réelle. Normalisation IPv4-mapped IPv6.
- Calcul ICMP avec vérification des sondes émises quand disponible. Garde-fous SNMP : compteurs ambigus, interfaces manquantes, vitesse inconnue, redémarrages, discontinuités, agrégation RAM par index.
- Requêtes historiques agrégées en SQL SQLite/MySQL ; rétention par lots ; moins de requêtes dans le navigateur, aucune actualisation de pages statiques ; historique long rafraîchi moins souvent.
- Rapports : états connus, jitter, sources explicites et identités IP courantes. Topologie logique conservée.
- À propos restructurée, liens LinkedIn conservés à l’identique, correction des intitulés, unités et affichage responsive. Suppression de l’icône vide, du squelette Vite non référencé, des fichiers de consignes agents et du test booléen inutile.
- Documentation, procédure de migration sûre, cas de tests de régression ajoutés. Aucun package Composer supplémentaire, aucune nouvelle architecture.
- **Validation à terminer :** exécution PHP/Laravel, Pint, migrations réelles, navigateur et équipements SNMP/ICMP (environnement de préparation dépourvu de PHP/Composer). Voir rapport de tests.
