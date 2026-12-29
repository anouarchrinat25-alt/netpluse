# Audit final — évaluation académique provisoire

Évaluation du code révisé, non d’une application exécutée. Elle n’anticipe pas le barème de l’enseignant et ne garantit pas la note de soutenance.

| Axe | Barème | Note provisoire | Justification |
|---|---:|---:|---|
| Objectifs et couverture fonctionnelle | 3 | 2,75 | Fonctionnalités préservées, source réelle par défaut ; recette non jouée |
| Fiabilité technique | 3 | 2 | Verrous, génération IP, fraîcheur, confirmations d’alerte ; migrations et worker à valider |
| Précision réseau | 3 | 2 | Calculs explicités et garde-fous compteurs ; compatibilité matérielle inconnue |
| Sécurité | 2,5 | 2 | Autorisation, CSRF existant, chiffrement, périmètre limité ; SNMPv2c et test dynamique restant |
| Performance | 2 | 1,5 | Agrégation SQL, index et cadence UI ; pas de benchmark et file unique |
| Qualité du code | 1,5 | 1 | Architecture préservée, migration additive ; mise en forme complète Pint non disponible |
| Interface | 1,5 | 1,25 | Améliorations ciblées, À propos, indication de fraîcheur ; rendu navigateur non vérifié |
| Documentation et valeur pédagogique | 1,5 | 1,5 | Dossier, diagrammes, procédure d’installation et démonstration |
| Tests et préparation | 2 | 1 | Tests de régression écrits et contrôles statiques ; suite non exécutée |
| **Total** | **20** | **15/20** | **Note de revue statique, à réévaluer après validation** |

Points forts : projet complet et cohérent pour un laboratoire, architecture accessible, séparation explicite des sources, métriques transparentes, conservation des données lors de la mise à jour.

Points à vérifier avant présentation :
- Installer les dépendances et exécuter les 24 tests ; valider la migration sur une sauvegarde, inspecter les logs et tester le navigateur.
- Recette ICMP/SNMP sur matériel réel, notamment OID, compteurs et comportements en cas de panne. Pas de support SNMPv3, ni garantie de durée ou fréquence.
- Tester une charge réaliste et l’occupation de la file. À 2 s, un appareil peut produire théoriquement au plus 43 200 échantillons/jour si chaque collecte aboutit au rythme cible ; les interfaces multiplient les lignes. Choisir 30 s ou plus si nécessaire.
- La découverte et les notifications partagent la file ; les grands appareils SNMP peuvent prendre longtemps. Limiter le périmètre et organiser la démonstration.
- Les plages existantes du .env et paramètres ne sont pas écrasés par la migration, mais doivent être révisés.
- L’ancienne archive ne permet pas de reconstituer l’IP de mesures déjà mélangées avant V2.4. Les anciennes générations restent en base, sans visualiseur historique dédié. La suppression volontaire d’un appareil cascade ses données et liens, conformément au modèle existant.
- Les incidents restent dans le journal jusqu’à effacement manuel ; surveiller aussi le volume des jobs et logs.
- Le PDF de supervision est un export simple, paginé, sans graphiques intégrés ; CSV est préférable pour analyse détaillée.
- Aucune validation d’installation ou d’interface ne peut être garantie avant la recette.

Pour viser 18–19/20 : le code seul ne suffit pas. Le dossier doit être accompagné d’une installation réussie, des vrais résultats de tests, d’une démonstration réelle et simulée et d’explications précises sur les protocoles. Ne pas annoncer une note garantie.
