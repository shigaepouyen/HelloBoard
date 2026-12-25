![Status: Stable](https://img.shields.io/badge/status-Stable-brightgreen)

# 🎭 HelloBoard 2

HelloBoard 2 est une application web PHP dediee au pilotage de campagnes HelloAsso pour les associations.
Elle combine un dashboard live, un module d'emargement, un module de mailing avec suivi de lecture, et un module satisfaction avec reporting.

## 📚 Sommaire

- 🎯 Presentation
- ✨ Fonctionnalites
- 🏗️ Architecture
- ⚙️ Fonctionnement detaille
- 🚀 Installation
- 🔧 Configuration
- 🧭 Exploitation quotidienne
- 🔐 Securite et bonnes pratiques
- 🛠️ Depannage
- 📄 Licence

## 🎯 Presentation

L'objectif de HelloBoard 2 est de transformer les donnees HelloAsso (inscriptions, commandes, dons, adhesions) en outils actionnables pour les equipes terrain:

- Suivi en temps reel des performances.
- Gestion de la presence (check-in / guestlist).
- Relances email personnalisees.
- Collecte et analyse de la satisfaction post-evenement.

Le projet privilegie la simplicite:

- PHP natif (sans framework).
- Stockage local JSON + SQLite.
- Interface admin centralisee.

## ✨ Fonctionnalites

### 📊 1) Dashboard live

- KPIs: recettes, volume, dons, progression vs objectifs.
- Visualisations: timeline, heatmap, repartitions, vues adaptees au type de formulaire.
- Support de plusieurs types HelloAsso: `Event`, `Shop`, `Membership`, `Donation`, `Crowdfunding`, etc.
- Partage securise d'un board via `shareToken`.

### 📝 2) Guestlist / emargement

- Pointage en temps reel.
- Synchronisation entre plusieurs postes : chacun n'envoie que ses propres pointages, et les garde en attente si le reseau coupe.
- Export CSV.
- Impression optimisee.

### 📧 3) Mailing

- Brouillons par campagne.
- Envoi test, envoi unitaire, envoi de masse.
- Pieces jointes par campagne.
- Historique d'envoi (aucun suivi d'ouverture : pas de pixel dans les emails).

### 😊 4) Satisfaction

- Envoi de questionnaires via token unique.
- Lien public de satisfaction par campagne avec saisie de l'email utilise lors de la reservation, commande, adhesion ou don.
- Formulaire public dedie (`public/satisfaction.php`).
- Tableau de bord satisfaction global.
- Export CSV des retours.
- Analyse IA optionnelle des verbatims.

### 🤖 5) IA (optionnel)

- Generation de contenu email.
- Analyse de campagnes satisfaction.
- Integration Mistral via `mistralApiKey`.

## 🏗️ Architecture

```text
HelloBoard/
|-- config/
|   |-- campaigns/                  # Config boards (JSON)
|   |-- checkins/                   # Etats d'emargement
|   |-- mailing/                    # Historiques mailing + pieces jointes
|   |-- settings.json               # Configuration globale sensible
|   |-- satisfaction.db             # Base SQLite satisfaction
|   `-- .htaccess                   # Protection du dossier
|-- public/
|   |-- index.php                   # Supervision et affichage dashboard
|   |-- admin.php                   # Console d'administration
|   |-- api.php                     # Endpoint stats JSON
|   `-- satisfaction.php            # Formulaire satisfaction public
|-- src/Services/
|   |-- HelloAssoClient.php         # Appels API HelloAsso
|   |-- StatsEngine.php             # Calculs statistiques
|   |-- Storage.php                 # Persistance locale
|   |-- MailService.php             # SMTP + templates dynamiques
|   |-- SatisfactionService.php     # Gestion questionnaires/stats
|   `-- AiService.php               # Integration Mistral
|-- templates/
|   |-- dashboard.php
|   |-- guestlist.php
|   |-- mailing.php
|   |-- satisfaction.php
|   `-- satisfaction_global.php
`-- readme.md
```

## ⚙️ Fonctionnement detaille

### 🔄 Cycle standard d'utilisation

1. Configurer les identifiants globaux dans l'admin (`action=settings`).
2. Scanner les formulaires HelloAsso.
3. Creer/editer un board (slug, regles, mappings, objectifs).
4. Ouvrir le dashboard et suivre la campagne.
5. Utiliser les modules selon le besoin:
- guestlist pour l'accueil / emargement
- mailing pour rappels et communication
- satisfaction pour feedback post-action

### 💾 Stockage des donnees

- `config/settings.json`: credentials et reglages globaux.
- `config/campaigns/*.json`: configuration metier par board.
- `config/live.db`: pointages et essais de connexion. SQLite, car le verrou de fichier ne protege pas les ecritures simultanees sur OVH.
- `config/checkins/*.json`: anciens pointages, repris automatiquement dans `live.db` puis gardes comme copie jusqu'a la purge.
- `config/mailing/*.json`: historique d'envois/lectures.
- `config/satisfaction.db`: questionnaires/reponses/statistiques.

### 😊 Parcours satisfaction

Le module satisfaction supporte deux modes d'entree sur `public/satisfaction.php`:

- Lien individuel tokenise: utilise dans les emails (`?t=<token>`).
- Lien public de campagne: utilise pour un partage libre (`?campaign=<slug>&access=<satisfactionAccessToken>`).

Quand un lien public de campagne est utilise:

1. Le visiteur saisit l'email utilise lors de sa reservation, commande, adhesion ou don.
2. HelloBoard verifie cet email contre les donnees HelloAsso de la campagne.
3. L'application reutilise le token existant pour cet email ou en genere un nouveau.
4. Le visiteur est redirige vers le questionnaire standard, avec le meme traitement qu'un lien tokenise.

## 🚀 Installation

### ✅ Prerequis

- PHP 8.0 ou superieur.
- Extension PHP `curl`.
- Droits en ecriture pour le processus PHP sur:
- `config/`
- `logs/` (si debug active)

### 💻 Installation locale (rapide)

Depuis la racine du projet:

```bash
php -S localhost:8080 -t public
```

Puis ouvrir:

- `http://localhost:8080/admin.php` (configuration et pilotage)
- `http://localhost:8080/index.php` (supervision / dashboards)

### 🌐 Installation serveur (Apache/Nginx)

- Pointer le `DocumentRoot` sur `public/`.
- Interdire l'acces HTTP direct au dossier `config/`.
- Sur un hebergement mutualise ou le depot entier est sous la racine web, le `.htaccess` racine bloque tout sauf `public/` (`config/`, `logs/`, `src/`...) et desactive le listing des dossiers.
- Mode debug : les journaux `logs/debug_*.log` masquent les secrets (client_secret, jetons, mots de passe, cles API) et ne contiennent ni commandes ni participants HelloAsso. Le dossier `logs/` est verrouille automatiquement. Desactiver le mode debug apres usage.
- Verifier les droits d'ecriture sur `config/`.
- Utiliser HTTPS en production.

## 🔧 Configuration

La configuration centrale est `config/settings.json`.

Champs principaux:

- HelloAsso: `clientId`, `clientSecret`, `orgSlug`
- SMTP: `smtpHost`, `smtpPort`, `smtpUser`, `smtpPass`, `smtpFromName`
- Admin: `adminPassword` (voir ci-dessous)
- IA: `mistralApiKey` (optionnel)
- Interface: `customLogo`, `debugMode`

### 🔑 Mot de passe admin

Sans mot de passe, l'administration reste fermee. Pour le definir (premiere installation) ou le reinitialiser (mot de passe perdu), ajouter dans `config/settings.json` :

```json
"adminPassword": "votre mot de passe",
```

A la premiere visite, HelloBoard remplace cette ligne par une empreinte (`adminPasswordHash`) : le mot de passe n'est plus lisible dans le fichier. Il se change ensuite dans Reglages, ce qui deconnecte les autres appareils.

Au-dela de 10 essais rates en 15 minutes depuis une meme adresse, la connexion est bloquee jusqu'a la fin des 15 minutes. Pour debloquer tout de suite : redefinir `adminPassword` dans `config/settings.json`, comme ci-dessus.

Configuration par campagne:

- Creee depuis `admin.php` puis stockee dans `config/campaigns/<slug>.json`.
- Inclut slug, type de formulaire, objectifs, regles de mapping, token de partage (`shareToken`) et token d'acces public satisfaction (`satisfactionAccessToken`).

## 🧭 Exploitation quotidienne

- Ouvrir la supervision pour consulter l'etat de toutes les campagnes.
- Entrer dans une campagne pour visualiser les KPIs live.
- Lancer un rappel mailing avant l'evenement.
- Utiliser la guestlist le jour J.
- Envoyer un questionnaire satisfaction apres la campagne.
- Si besoin, copier le lien public "sans email" depuis l'ecran Satisfaction pour permettre une auto-identification par email selon le type de campagne.
- Exporter les CSV pour archivage ou reporting.

## 🔐 Securite et bonnes pratiques

- Ne jamais versionner `config/settings.json`.
- Conserver la protection du dossier `config/`.
- Definir un mot de passe admin robuste.
- Toute action de l'admin qui modifie des donnees passe par un POST avec jeton anti-CSRF (`AdminAuth`), jamais par un lien.
- Regenerer les `shareToken` si un lien public fuite.
- Regenerer les `satisfactionAccessToken` si un lien public satisfaction fuite.
- Desactiver le debug en production.
- Sauvegarder regulierement `config/` (incluant `satisfaction.db` et `live.db`).

## 🎨 Ressources front (aucun CDN)

Toutes les ressources sont servies par l'application : aucune requete vers un CDN, donc aucune adresse IP de visiteur transmise a un tiers.

- `public/assets/css/tailwind.css` : feuille Tailwind 3.4.17 compilee depuis les classes de `public/`, `templates/` et `src/`. **Apres ajout de classes Tailwind**, la regenerer :

```bash
npm install
npm run build:css
```

- `public/assets/lib/` : Font Awesome 6.4.0, Chart.js 4.5.1, chartjs-plugin-annotation 3.0.1, marked 15.0.12, SortableJS 1.15.0, blueimp-md5 2.19.0 (versions dans le nom du dossier).
- `public/assets/fonts/` : Plus Jakarta Sans.

## 🧹 Conservation des donnees (RGPD)

Une campagne sans activite (envoi, pointage, reponse) depuis `retentionMonths` mois (12 par defaut, reglable dans Reglages) perd ses donnees nominatives :

- pointages (`config/live.db`, `config/checkins/`) et historique d'envoi (`config/mailing/*.json`) supprimes ;
- questionnaires de satisfaction anonymises : email, nom et commande retires, tentatives d'envoi supprimees ; notes et commentaires conserves.

La verification tourne au plus une fois par jour a l'ouverture de l'admin. Pour un hebergement avec cron :

```bash
php scripts/purge.php            # simulation
php scripts/purge.php --apply    # purge reelle
```

## 🧪 Tests

```bash
php tests/securite.php
```

Le script copie l'application dans un dossier temporaire, la lance sur `127.0.0.1` et verifie la connexion, le jeton anti-CSRF et le pointage a plusieurs. Il ne touche pas a `config/`.

## 🛠️ Depannage

- Si le dashboard ne charge pas: verifier `clientId/clientSecret/orgSlug`.
- Si le mailing echoue: verifier SMTP (hote, port, auth, TLS).
- Si les check-ins ne se sauvegardent pas: verifier les droits d'ecriture sur `config/` et `config/live.db`.

## 📄 Licence

Copyright (c) 2025 Shigaepouyen - Jean-Christophe CAMuS - Tous droits reserves.

La redistribution ou l'utilisation commerciale de ce projet est interdite sans autorisation.
Voir le fichier `LICENSE.md` pour plus de details.
