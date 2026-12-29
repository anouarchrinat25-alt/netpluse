# NetPulse V2.4.0 — Supervision réseau
**Anas Mehdaoui & Anouar Chrinat | Projet universitaire**

Tableau de bord français pour surveiller les équipements d’un petit réseau : ICMP, SNMPv2c, historique, incidents, topologie logique, découverte autorisée, rapports PDF/CSV et simulation isolée. Laravel 13, PHP, Blade, CSS/JavaScript, SQLite/MySQL. Les équipements réels sont affichés par défaut.

> Cette version a fait l’objet d’une revue statique. Le démarrage Laravel et les tests PHP restent à confirmer sur une machine disposant de PHP et Composer (voir docs/02-Rapport-de-tests.md).

## 1. Prérequis
- PHP 8.3+ compatible avec `composer.lock`, Composer 2 et extensions PHP requises : PDO (SQLite ou MySQL), mbstring, openssl, fileinfo, XML, iconv, etc. Vérifier avec `php -v`, `php -m`, `composer check-platform-reqs`.
- Commande système `ping` accessible au processus PHP. Pour les métriques SNMP : extension PHP SNMP et agents SNMPv2c compatibles, communauté de lecture seule et ACL réseau.
- SQLite convient à un petit laboratoire. MySQL/MariaDB peuvent être configurés via `.env`. Aucun Node.js, npm ou Vite n’est requis pour les vues actuelles (assets locaux).
- Sous Windows, si nécessaire, définir le PATH vers PHP (p. ex. `$env:Path="C:\php83;$env:Path"` dans PowerShell). Aucun identifiant par défaut.

## 2. Nouvelle installation exclusivement
Extraire le ZIP, entrer dans le dossier contenant `artisan`, puis :

```sh
composer install
```

Sous Windows PowerShell (si les fichiers n’existent pas) :

```powershell
if (!(Test-Path .env)) { Copy-Item .env.example .env }
if (!(Test-Path database/database.sqlite)) { New-Item -ItemType File database/database.sqlite }
```

Sous Linux/macOS :

```sh
test -e .env || cp .env.example .env
test -e database/database.sqlite || touch database/database.sqlite
```

Dans `.env`, renseigner **uniquement** les plages dont vous êtes administrateur et autorisé à surveiller. Le défaut autorise uniquement 127.0.0.1 et ::1. Exemple pour un laboratoire autorisé : `NETPULSE_ALLOWED_CIDRS=127.0.0.1/32,192.168.1.0/24`. Les IP 192.0.2.0/24 sont réservées à la simulation par NetPulse et toujours interdites aux sondes réelles.

Si vous optez pour MySQL, créer la base et ajuster DB_CONNECTION/DB_HOST/DB_DATABASE/DB_USERNAME/DB_PASSWORD avant les migrations. Générer la clé **seulement pour une installation neuve** :

```sh
php artisan key:generate
php artisan migrate
php artisan netpulse:admin
```

La création du compte demande nom, email et mot de passe d’au moins 12 caractères, à confirmer. Ne pas réinitialiser les mots de passe d’une installation existante.

## 3. Démarrage
Sous Windows, lancer `Start-NetPulse.cmd` après installation. Il ouvre les trois processus. À défaut, ouvrir trois terminaux dans le projet :

| Processus | Commande |
|---|---|
| Interface | `php artisan serve --host=127.0.0.1 --port=8000` |
| Worker | `php artisan queue:work --sleep=1 --timeout=180 --tries=1` |
| Scheduler | `php artisan schedule:work` |

Ouvrir http://127.0.0.1:8000. Garder les trois terminaux actifs ; les arrêter proprement avec Ctrl+C. Diagnostic :

```sh
php artisan schedule:list
php artisan netpulse:poll --force
php artisan queue:failed
```

Ajouter d’abord 127.0.0.1 avec SNMP désactivé pour vérifier ICMP. Pour SNMP, activer l’extension correspondant à PHP (`php --ini`, `php -m`) et configurer le matériel de test autorisé. Le manque d’extension ne doit pas produire de valeurs CPU/RAM inventées.

## 4. Mise à jour sûre depuis V2.3.1 (et versions V2 migrables)
1. Arrêter les trois processus. Attendre la fin des travaux en cours. Faire une copie intégrale du dossier, du fichier `.env` et de la base. Pour MySQL, faire un export cohérent de la base. Conserver la sauvegarde hors du projet.
2. Extraire cette archive dans un **nouveau dossier**. Y copier l’ancien `.env` et la base SQLite existante (ou conserver la connexion MySQL existante). Préserver exactement APP_KEY, comptes, secrets et paramètres. Ne jamais remplacer la base par une base vide.
3. Vérifier `NETPULSE_ALLOWED_CIDRS` dans l’ancien .env ; réduire les plages à celles réellement autorisées. La configuration existante est préservée.
4. Exécuter depuis le nouveau dossier :
   ```sh
   composer install
   php artisan config:clear
   php artisan view:clear
   php artisan migrate:status
   php artisan migrate --force
   php artisan migrate:status
   ```
5. Redémarrer les trois processus et confirmer la connexion, le nombre d’équipements et l’historique. Vérifier les seuils de perte hérités : le défaut des nouvelles installations est 33,33 / 66,67 %, mais les valeurs explicitement enregistrées ne sont pas écrasées. Les intervalles existants sont également conservés.
6. En cas d’échec, arrêter les processus et revenir au dossier **et à la base sauvegardée ensemble**. Ne pas utiliser `migrate:fresh`, `migrate:refresh`, ni `key:generate` sur les données existantes. Ne pas exécuter un rollback de cette migration sans sauvegarde : il retirerait les métadonnées d’identité.

La migration V2.4 ajoute des colonnes, des index et des tables, sans effacer les historiques. La génération initiale est 1 pour toutes les anciennes mesures. Les changements IP antérieurs à cette version ne peuvent pas être reconstitués automatiquement. Les installations V1 doivent d’abord être migrées et sauvegardées avec la procédure V2 compatible ; leur parcours n’a pas été exécuté ici.

## 5. Fonctionnement
- **Collecte** : défaut 30 s (nouvelle installation), choix 2/5/10/15/30/60/300 s. Live 2 s pour un petit laboratoire; ordonnanceur toutes les 2 s, jobs uniques, verrou par équipement, worker séparé. Les temps de sonde et la file peuvent retarder la fréquence réelle. Le tableau de bord et les détails actualisent les valeurs périodiquement ; les graphiques ont une cadence de rafraîchissement moins fréquente.
- **Fraîcheur** : au-delà de max(15 s, 3 × intervalle cible), l’état est périmé; les métriques courantes sont masquées, les mesures restent en historique. Un état inconnu signifie première collecte en attente ou mesure non interprétable, pas une panne confirmée.
- **ICMP** : trois échos ; perte 0/33,33/66,67/100 % si les trois sondes sont interprétables. Latence moyenne des réponses, jitter = moyenne des écarts absolus de RTT consécutifs. Si ICMP est bloqué mais SNMP répond, l’état est dégradé. Aucun SLA continu.
- **SNMP** : collecte CPU/RAM/uptime selon compatibilité MIB, IF-MIB, débit à partir de deux compteurs, invalidation des compteurs ambigus, baisses, redémarrages/discontinuités détectés. Une lecture manquante reste nulle. SNMPv2c n’est pas chiffré en transit.
- **Incidents** : deux observations consécutives de même sévérité pour ouvrir, changer ou résoudre un incident réel ; une donnée manquante interrompt la confirmation. Acquitter ne résout pas. En maintenance, les mesures continuent, la progression des alertes est suspendue ; les incidents ouverts restent visibles. Simulation immédiate et sans notifications externes.
- **Historique** : rétention par défaut 90 jours, configurable 7–365. Les mesures sont agrégées par intervalle pour les longues périodes ; un changement d’IP démarre une nouvelle génération. Les archives IP apparaissent sur la fiche ; les anciennes mesures restent en base (sous rétention), sans être mélangées aux rapports actuels.
- **Découverte** : IPv4 /24 maximum, confirmation, aucun ajout automatique. Liens topologiques manuels, non découverts physiquement. Rapports et alertes filtrables par source.

## 6. Notifications et sécurité
Configurer dans .env MAIL_MAILER=smtp, MAIL_HOST, MAIL_PORT, MAIL_USERNAME, MAIL_PASSWORD, MAIL_FROM_ADDRESS, NETPULSE_NOTIFICATION_EMAIL et, si nécessaire, NETPULSE_TELEGRAM_TOKEN / NETPULSE_TELEGRAM_CHAT_ID, puis activer les canaux dans Paramètres. Le mailer log du modèle ne livre pas de courriel réel. Après modification : `php artisan config:clear`, redémarrer les processus. Utiliser HTTPS, APP_DEBUG=false, droit minimal sur la base, accès protégé au serveur, sauvegardes et réseau de gestion isolé ; consulter les logs sans y placer de secrets. N’exposer que le répertoire public. En production, préférer Linux avec gestionnaire de processus et extensions timeout adaptées.

## 7. Contrôles et documentation
Sur une copie de test (jamais une base de production) :

```sh
composer validate
composer check-platform-reqs
php artisan test
vendor/bin/pint --test
php artisan view:cache
php artisan view:clear
```

Le test utilise SQLite :memory:. Sous Windows, utiliser `vendor\bin\pint.bat --test` selon l’installation. PHP et Composer sont absents de l’environnement de préparation : ces validations sont à effectuer localement, sans inventer leur résultat.

- `CHANGELOG.md` : modifications de la version.
- `docs/01-Dossier-academique.md` : étude, architecture, modèles et limites.
- `docs/02-Rapport-de-tests.md` : vérifications faites et protocole restant.
- `docs/03-Guide-soutenance.md` : démonstration et questions techniques.
- `docs/04-Audit-final.md` : appréciation technique provisoire, note justifiée.
- `docs/Dossier-NetPulse-V2.4.0.pdf` : dossier imprimable.
