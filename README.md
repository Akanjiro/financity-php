# Financity 💸 (version PHP)

Lien : https://financity.alwaysdata.net/

Financity est un site de gestion de budget pensé pour les étudiants : bourse, job, loyer, abonnements, investissements, imprévus.
Cette version reprend le design de la [version GitHub Pages](https://akanjiro.github.io) et passe les données côté serveur, en **PHP + MySQL**, avec des comptes utilisateurs.

Projet PHP de Développement Web, L2 Informatique (2026/2027).

**Version actuelle : 1.4.0** (journal complet sur la page `nouveautes.php` du site).

## Installation

Il faut PHP 8 (avec l'extension `mysqli`) et MySQL ou MariaDB : MAMP sur Mac, XAMPP sur Windows.

1. Cloner le dépôt dans le dossier `htdocs` du serveur :
   ```
   git clone https://github.com/Akanjiro/financity-php.git
   ```
2. Copier `config.example.php` en `config.php` et le remplir :

   | | MAMP (Mac) | XAMPP (Windows) |
   |---|---|---|
   | `DB_HOST` | `localhost` (socket MAMP) | `localhost` |
   | `DB_PORT` | ignoré avec `localhost` | `3306` |
   | `DB_USER` / `DB_PASS` | `root` / `root` | `root` / (vide) |

3. Démarrer le serveur, puis ouvrir `http://localhost:8888/financity-php/install.php` (MAMP) ou `http://localhost/financity-php/install.php` (XAMPP).
4. Créer le compte administrateur. `install.php` crée la base, les 7 tables, les catégories et les étiquettes. Une fois l'admin créé, la page se bloque.

`install.php` sait gérer une base qui contient déjà une ancienne version de Financity : les tables qui n'ont pas la bonne structure sont renommées en `ancien_...` (rien n'est effacé), et les données de l'ancien site (base `financity`) peuvent être reprises dans le compte admin.

### Mise en ligne (ex. AlwaysData, offre gratuite)

1. Dans le panneau de l'hébergeur : créer une base MySQL (ex. `compte_financity`) et noter l'hôte (`mysql-compte.alwaysdata.net`).
2. En SSH : `git clone https://github.com/Akanjiro/financity-php.git` dans le dossier du site, puis `cp config.example.php config.php` et le remplir (`DEBUG` à `false`, `SITE_URL` en `https://...`).
3. Ouvrir `https://.../install.php`, créer l'admin, puis bloquer `install.php` sur le serveur : `chmod 000 install.php` (remettre `chmod 644` avant un `git pull`).
   Cacher le dossier `.git` : `echo 'RedirectMatch 404 /\.git' > .htaccess` (ce `.htaccess` est propre au serveur, il n'est pas dans Git).
4. Activer « Forcer HTTPS » dans les réglages du site.
5. Mises à jour : passer en maintenance (Administration → « Passer en maintenance », ou `touch maintenance.flag`), `git pull`, tester en admin, puis « Rouvrir le site » (ou `rm maintenance.flag`).

### Mode maintenance

Tant que le fichier `maintenance.flag` existe à la racine du site, les visiteurs et les utilisateurs voient une page « Maintenance » (code HTTP 503) et `api.php` refuse les modifications. Les administrateurs voient le site normalement (avec un bandeau) pour tester la mise à jour, et la page de connexion reste ouverte. Le bouton se trouve dans Administration.

### Prêt pour de vrais utilisateurs

- RGPD : page `confidentialite.php` (mentions légales, données gardées, cookies, droits), case à cocher obligatoire à l'inscription, `export.php` (« Télécharger mes données » dans Mon compte), suppression du compte.
- Sécurité : requêtes préparées, CSRF sur tous les formulaires, mots de passe hashés, limite d'essais de connexion et de mails « mot de passe oublié », session `httponly`, en-têtes de sécurité (+ HSTS en HTTPS), erreurs PHP masquées quand `DEBUG` est à `false`.
- Mails : n'importe quel SMTP. En ligne, Brevo est conseillé (exemple dans `config.example.php`).

## Fonctionnalités

Le site garde tout ce que faisait la version GitHub Pages, avec le même design « liquid glass » :

- Vue par jour, mois ou année : solde, revenus, dépenses, argent investi, comparaison avec la période précédente
- Graphique d'évolution, répartition par catégorie, recherche et filtres (catégories et étiquettes)
- Fenêtre d'ajout / modification d'une opération, avec étiquettes ; raccourcis clavier ← → , N et Échap
- Opérations mensuelles enregistrées une seule fois, bouton « Arrêter » qui garde l'historique ; un mois qui a déjà son vrai paiement (même libellé) n'est pas compté deux fois
- Reste à vivre jusqu'à la prochaine bourse, été sans bourse, objectifs d'épargne, simulateur d'investissement, coût en temps
- Masquer une opération, mode discret, thème clair ou sombre, loupe en verre (`loupe.js`)
- Export de toutes ses opérations en CSV (Excel, Numbers), réimportable à l'identique dans « Importer » (les anciennes sauvegardes JSON sont aussi acceptées)
- Comptes : inscription (avec mail de bienvenue), connexion, modification du profil et du mot de passe, mot de passe oublié (lien par mail), suppression du compte (avec mail)
- **Import de relevé bancaire** (`importer.php`) : CSV de n'importe quelle banque, OFX et QIF. Le séparateur, la ligne d'en-tête, les colonnes (date, libellé, montant ou débit / crédit), le format des dates et la virgule décimale sont devinés ; l'utilisateur corrige chaque choix avec des listes déroulantes et voit l'aperçu se mettre à jour. Les réglages sont mémorisés par utilisateur et par type de fichier. Doublons évités (identifiant d'import unique, même jour + même montant, opérations « Chaque mois »). Catégorie devinée (libellé déjà connu, sinon mots-clés). Abonnements détectés : même commerçant payé tous les 20 à 45 jours et encore payé récemment ; le dernier paiement devient « Chaque mois »
- **Donner son avis** (`avis.php`) : note sur 5 étoiles et commentaire, un avis par personne (modifiable), moyenne, nombre de votes, répartition et liste des avis
- **Weather report** (`weather-report.php`) : les membres signalent un problème et suivent son état ; l'admin le gère dans `admin/weather-report.php` (statut, réponse envoyée par mail, export texte)
- Administration réservée aux comptes `admin`
- **Installable comme une appli** (`manifest.json` + `sw.js`) : icône sur l'écran d'accueil, plein écran ; le CSS, le JavaScript et les icônes restent sur l'appareil (jamais les données)
- **Numéro de version** affiché en bas des pages, et page **Nouveautés** (`nouveautes.php`)

## Numéro de version

Il est défini à un seul endroit : `FIN_VERSION` dans `includes/version.php`, avec le journal des nouveautés juste en dessous.

- chaque optimisation ou nouvelle fonctionnalité : +1 au 2e chiffre (`1.3.0` → `1.4.0`) ;
- une simple correction de bug : +1 au 3e chiffre (`1.4.0` → `1.4.1`) ;
- une refonte complète : +1 au 1er chiffre (`2.0.0`).

Le numéro est aussi ajouté à l'adresse du CSS et du JavaScript (`style.css?v=1.4.0`) : **il faut l'augmenter après chaque modification de ces fichiers**, sinon les navigateurs (et l'appli installée) gardent l'ancienne version.

| Version | Contenu |
|---|---|
| 1.4.0 | Installable comme une appli, annonce des nouveautés |
| 1.3.0 | Sécurité : CSP, sessions coupées au changement de mot de passe, limites anti-robots |
| 1.2.0 | Performances : tableau de bord jusqu'à 10× plus rapide, pages compressées, requêtes regroupées |
| 1.1.0 | Export CSV réimportable, restauration des sauvegardes (CSV et anciens JSON) |
| 1.0.0 | Version de départ (15/12/2026) |

## Comment les données circulent

1. `index.php` lit les données de l'utilisateur connecté dans MySQL et les écrit dans la page (`window.FINANCITY`).
2. Le JavaScript de `assets/js/` affiche tout, sans rechargement.
3. À chaque modification, `donnees.js` compare avec ce qui est déjà en base et envoie seulement les différences à `api.php` (tout de suite si on ferme l'onglet).
4. `api.php` fait un `INSERT`, un `UPDATE` ou un `DELETE` par élément, toujours avec `WHERE user_id = ?`.

## Correspondance avec le sujet

| Exigence | Où dans le code |
|---|---|
| Gestionnaire de données MySQL (ajout, modification, suppression) | `api.php`, `includes/data.php`, `includes/db.php` |
| Créer, modifier et supprimer un compte | `inscription.php`, `compte.php`, `mot-de-passe-oublie.php`, `reinitialiser.php` |
| Cookies utiles (ajout, modification, suppression) | boutons du tableau de bord (`assets/js/evenements.js`), `preferences.php`, `connexion.php`, « Mes cookies » dans `compte.php` |
| Relation many to many | table `transaction_tag` : une opération a plusieurs étiquettes, une étiquette est sur plusieurs opérations |
| Vue principale | `index.php` |
| Administration protégée, CRUD sur 3 tables | `admin/` : utilisateurs, catégories, étiquettes, signalements (Weather report). Chaque page appelle `require_admin()` |
| Mail automatique via SMTP | `includes/mail.php` (protocole SMTP écrit à la main avec `fsockopen`) : bienvenue, lien « mot de passe oublié », mot de passe modifié, compte supprimé, nouveau signalement (à l'admin), réponse à un signalement (au membre) |
| Déployable depuis le dépôt | `install.php` + `config.example.php` |

### Les cookies

| Cookie | Rôle | Ajout / modification | Suppression |
|---|---|---|---|
| `fin_theme` | thème clair ou sombre (lu par PHP pour afficher la page directement dans le bon thème) | bouton ☀️ / 🌙 | « Mes cookies » |
| `fin_discret` | mode discret | bouton 👁️ | « Mes cookies » |
| `fin_vue` | dernière vue choisie (jour, mois, année), reprise à la prochaine visite | sélecteur Jour / Mois / Année | « Mes cookies » |
| `fin_email` | email pré-rempli à la connexion | case « Se souvenir de mon email » | case décochée, ou « Mes cookies » |

## Base de données

```
users (id, username, email, password_hash, role, created_at)
categories (id, slug, name, emoji, color, type, position)
transactions (id, user_id → users, uid, category_id → categories, label, amount, date, recurring, end_date, hidden, created_at)   ← recurring : 0 = une fois, 1 = chaque mois, 12 = chaque année
tags (id, name, color)
transaction_tag (transaction_id → transactions, tag_id → tags)   ← many to many
goals (id, user_id → users, uid, emoji, name, target, saved, monthly)
settings (user_id → users, name, value)
password_resets (id, user_id → users, token_hash, expires_at)   ← liens « mot de passe oublié »
login_attempts (id, email, ip, attempted_at)   ← limite d'essais de connexion
import_formats (user_id → users, signature, settings, updated_at)   ← réglages d'import mémorisés
reviews (id, user_id → users UNIQUE, rating, comment, created_at, updated_at)   ← un avis par personne
reports (id, user_id → users, kind, page, title, description, user_agent, status, admin_reply, created_at, updated_at)   ← Weather report
```

Après une mise à jour qui ajoute des tables, relancer `install.php` : il crée seulement les tables manquantes (rien n'est effacé).

Supprimer un utilisateur supprime ses opérations, objectifs et réglages (`ON DELETE CASCADE`). Une catégorie utilisée ne peut pas être supprimée (`ON DELETE RESTRICT`).

## Sécurité

- Requêtes préparées partout (`mysqli_prepare` + `mysqli_stmt_bind_param`) : pas d'injection SQL
- Mots de passe hachés avec `password_hash` / `password_verify`
- Tout texte affiché passe par `htmlspecialchars` (fonction `e()`) : pas d'injection de HTML / JS
- Jeton CSRF sur tous les formulaires et sur `api.php` (en-tête `X-CSRF-Token`)
- Chaque requête sur une opération vérifie `user_id` : impossible de modifier celles d'un autre
- `api.php` revérifie tout ce qu'envoie le navigateur (montant, date, catégorie, étiquettes)
- Pages d'administration protégées par le rôle, relu en base à chaque page
- 5 essais de connexion ratés pour un email (ou 20 pour une adresse IP) en 15 minutes = blocage 15 minutes
- En-têtes `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy`, `Cross-Origin-Opener-Policy` et `Cross-Origin-Resource-Policy` sur toutes les pages, `X-Powered-By` retiré
- `Content-Security-Policy` : seuls les fichiers JavaScript du site s'exécutent (le seul script écrit dans une page, dans `index.php`, porte un `nonce` aléatoire) ; aucun attribut `onclick` / `onchange`
- Changer ou réinitialiser son mot de passe déconnecte ses autres sessions (empreinte du mot de passe gardée dans la session) ; session en mode strict, cookies seulement
- Inscription limitée à 5 comptes par heure et par adresse IP, avec un champ piège invisible pour les robots ; « mot de passe oublié » limité aussi par adresse IP
- Mot de passe re-haché à la connexion si `password_needs_rehash` le demande
- Noms de catégories et d'étiquettes échappés aussi dans le JavaScript, et refusés s'ils contiennent `< > "`
- Sauvegarde importée (CSV ou ancien JSON) revérifiée ligne par ligne côté serveur, avec les mêmes règles que `api.php` ; export CSV protégé contre l'injection de formules Excel
- Relevé bancaire : 2 Mo et 3000 opérations maximum, extension et contenu vérifiés, fichier jamais enregistré sur le serveur (seulement lu), réglages renvoyés par le formulaire revérifiés
- Avis et signalements : un seul avis par compte (clé unique), 10 signalements par jour maximum, suppression limitée à ses propres avis / signalements (sauf admin)
- Mot de passe oublié : jeton aléatoire de 64 caractères, seule son empreinte SHA-256 est en base, valable 1 heure et une seule fois, 3 demandes par heure maximum, même message que le compte existe ou non
- `config.php` (mots de passe) n'est pas envoyé sur Git
- Les fichiers de `includes/` (et `config.php`) ouverts directement dans le navigateur répondent 404 : ce sont des morceaux de pages, pas des pages
- Une adresse comme `index.php/admin` (chemin collé après le nom d'une page) redirige vers la vraie page au lieu d'afficher une page sans style

## Contraintes respectées

PHP procédural (mysqli sans objet), pas de POO, pas de npm, pas de moteur de templates, pas de librairie JavaScript (tous les fichiers de `assets/js/` sont écrits à la main), CSS fait maison.

## Organisation

```
index.php              point d'entrée (accueil visiteur ou tableau de bord)
install.php            création de la base et du premier admin
confidentialite.php    mentions légales et politique de confidentialité (RGPD)
export.php             export de toutes ses opérations en CSV, réimportable (RGPD)
nouveautes.php         numéro de version et journal des nouveautés
manifest.json  sw.js   appli installable (icône, fichiers gardés sur l'appareil)
api.php                enregistrement des modifications (INSERT / UPDATE / DELETE)
config.example.php     modèle de configuration
inscription.php  connexion.php  deconnexion.php  compte.php  preferences.php
mot-de-passe-oublie.php  reinitialiser.php   mot de passe oublié (lien par mail)
importer.php           import de relevé bancaire (CSV, OFX, QIF) avec aperçu, ou restauration d'une sauvegarde
avis.php               donner son avis (étoiles + commentaire)
weather-report.php     signaler un problème et suivre son état
admin/                 index, utilisateurs, catégories, étiquettes, weather-report
includes/              db, fonctions, auth, données, mail, import (lecture des relevés),
                       backup (export / restauration), version (numéro + nouveautés),
                       reports (listes du Weather report), haut et bas de page
assets/css/            style.css (design du site) + php.css (pages PHP)
assets/js/             tableau de bord, chargé dans cet ordre :
                         donnees.js (données + envoi à api.php), graphiques.js,
                         affichage.js, etudiant.js, evenements.js
                       + loupe.js (bulle de verre), outils.js, pwa.js ; app.js pour les autres pages
assets/img/            icônes de l'appli installable
```

Réalisé avec l'aide d'une IA (LLM) pour générer et corriger une partie du code.
