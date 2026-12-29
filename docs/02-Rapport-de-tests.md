# Rapport de tests et validation — V2.4.0

## 1. Environnement et périmètre
Archive source V2.3.1 extraite dans un dossier de travail et modifiée sans utiliser de base de données réelle. Environnement Debian 13, sans exécutable PHP ni Composer, sans dépendances vendor. La tentative `php artisan test` retourne le code 127 (commande absente). L’installation des prérequis n’a pas pu être réalisée : pas de sudo et téléchargement du bootstrap PHP non accessible dans le délai testé. Aucun appareil du laboratoire autorisé, ni serveur SMTP/Telegram de test n’est fourni.

## 2. Contrôles réellement exécutés
| Contrôle | Résultat réel | Portée |
|---|---|---|
| `node --check public/assets/netpulse.js` | Réussi | Syntaxe JavaScript uniquement |
| Lexing/délimiteurs via Pygments sur 68 fichiers PHP hors Blade | Aucune incohérence de délimiteurs détectée | Pas de parseur PHP, ne remplace pas `php -l` |
| Lecture JSON de composer.json et composer.lock | Réussie | Ne remplace pas composer validate/install |
| Noms de routes littérales Blade | 38 références trouvées dans routes/web.php | Pas de rendu Blade ni d’appel HTTP |
| Logo, composer.lock et deux boutons LinkedIn | Identiques octet pour octet / texte exact | Vérification sur archive originale |
| Test SQL SQLite isolé (Python) | Réussi | Expression de regroupement temporel : moyenne d’un lot (10, 30, null) = 20 ; lot absent non fabriqué ; lot nul conservé ; génération 1 préservée mais exclue de la génération 2 |
| Contrôle du contenu final | Pas de .env, AGENTS.md, CLAUDE.md, favicon vide | Aucun secret d'installation ni fichiers d’agent livrés |

Les résultats SQL sont issus d’une base miniature de test dédiée, pas des migrations Laravel ou de données réseau. La vérification de l’archive finale est un contrôle d’intégrité du ZIP, pas une installation.

## 3. Tests automatisés du projet
24 méthodes de tests PHPUnit présentes, dont 9 nouvelles (MonitoringIntegrityTest : 7, PingParsingTest : 2). Les tests préexistants restent, sauf le test booléen trivial ; le test de l’intervalle neuf attend désormais 30 s.

| Domaine | Cas prévu | Exécution ici |
|---|---|---|
| Auth + autorisation | Redirection guest, API 401, Admin / Viewer, mutations interdites | Non exécuté |
| Inventaire et secrets | CRUD autorisé, IP refusée, communauté chiffrée | Non exécuté |
| ICMP | Deux réponses sur trois, RTT/jitter, erreur locale, émission partielle | Non exécuté |
| SNMP | Erreur mockée, débit mathématique, compteur reset/overflow, métrique null | Non exécuté |
| Fraîcheur et cadence | Valeurs périmées masquées ; cadence cible et planning Live | Non exécuté |
| Incidents | Déduplication, deux confirmations, sévérité, acquittement, résolution, maintenance et valeur manquante | Non exécuté |
| Historique | Changement IP sans destruction, génération courante, agrégation SQL | Non exécuté en PHP |
| Simulation | Absence de sondes et notifications, scénario incident/reprise, demo idempotente | Non exécuté |
| Réseaux | Périmètre, /24 max, adresse de simulation et IPv4-mapped | Non exécuté |
| Vues et exports | Accès aux écrans et téléchargement PDF/CSV | Non exécuté |

## 4. Protocole de recette locale obligatoire
1. Sur un dossier neuf, installer les dépendances, créer .env/base, générer APP_KEY et migrer. Vérifier `composer validate`, `composer check-platform-reqs`, `php artisan migrate:status`, `php artisan view:cache`, `php artisan test` et `vendor/bin/pint --test`. Utiliser PHP lint et Pint ; corriger les éventuelles erreurs. La mise en forme automatique Pint n’a pas pu être exécutée.
2. Sur une copie de la base V2.3.1 et du .env, noter nombre d’utilisateurs/équipements/mesures/alertes et vérifier une communauté existante sans l’afficher. Migrer, vérifier comptes, paramètres, nombres et chiffrement ; effectuer un changement d’IP sur un appareil de test et constater la séparation. Ne pas essayer sur la base de production.
3. Navigateur : auth Admin/Viewer, largeurs 360 px / 768 px / 1440 px, thème clair/sombre, clavier, À propos, formulaires, messages, simulation, topologie et export. Vérifier qu’une session expirée ou une connexion coupée ne présente pas des valeurs actuelles fiables.
4. Collecte réelle : ping loopback puis IP autorisée, filtrage ICMP et erreur locale. Activer SNMP sur un hôte/MIB compatible. Comparer CPU/RAM avec une mesure de référence et compteurs avec l’équipement. Tester interface inactive, recherche SNMP non supportée, différence de compteur et débits. Noter les limites de compatibilité (Windows/Linux, IPv6).
5. Scheduler/worker : observer intervalle cible et mesuré, arrêter chaque processus à tour de rôle, vérifier péremption au seuil, relancer et confirmer le retour des valeurs. Tester plusieurs appareils et analyser la file, erreurs et croissance du stockage. Aucun benchmark n’a été exécuté ici.
6. Simuler normal → incident → normal ; vérifier résolution, séparation des exports, absence de notification externe simulée. Pour le réel, tester deux observations et maintenance. Réaliser l’essai SMTP/Telegram sur destinataires de test autorisés.
7. Découverte : scanner seulement le laboratoire autorisé ; tenter une plage hors périmètre (doit être refusée), vérifier les résultats et l’absence d’ajout automatique. Comparer résultats et présence réelle des hôtes.
8. Rapports : vérifier fichier PDF lisible, CSV en tableur, nombres connus/total, nulls, filtre réel/virtuel, génération actuelle et unités.

## 5. Statut de livraison
**Code révisé et contrôles statiques effectués. Validation d’exécution en attente.** Aucun nombre de tests PHPUnit réussis, aucune installation propre réussie, aucune mesure réseau réelle, aucun contrôle visuel du site Laravel ni test de charge ne peut être revendiqué dans cet environnement.
