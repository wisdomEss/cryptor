# CRYPTOR

Application web de **PKI légère** : générer des paires de clés (RSA / ECDSA) avec certificat X.509,
signer des documents et vérifier des signatures, en interne ou via une page publique.

Interface en **français et en anglais**, thème **clair, sombre ou celui du système**, pour tous les visiteurs
(connectés ou non).

Stack : Laravel 12 · PHP 8.4 · Fortify (auth + 2FA) · Inertia 2 · Vue 3 · TypeScript · Tailwind 4 · Wayfinder.

## Prérequis

| Outil | Version | Remarque |
|---|---|---|
| PHP | 8.2 ou plus (8.4 recommandé) | extensions `openssl`, `mbstring`, `pdo_sqlite`, `fileinfo`, `dom` |
| Composer | 2.x | |
| Node.js | 20.19 ou plus | avec npm |

Aucun service externe n'est nécessaire : la base par défaut est **SQLite** (un simple fichier).

## Installation rapide

```bash
git clone https://github.com/wisdomEss/cryptor.git
cd cryptor
composer setup      # dépendances, .env, clé d'application, base SQLite, migrations, build front
composer dev        # serveur + file d'attente + logs + Vite
```

L'application est alors disponible sur <http://localhost:8000>. Créez un compte depuis la page d'inscription.

`composer setup` est idempotent : il peut être relancé sans risque (il ne remplace pas un `.env` existant).

### Sans `composer dev`

```bash
php artisan serve        # backend
npm run dev              # frontend avec rechargement à chaud
```

## Configuration

Tout se règle dans `.env` (copie de `.env.example`).

- **MySQL / MariaDB** : remplacez `DB_CONNECTION=sqlite` par `mysql` et renseignez `DB_HOST`, `DB_PORT`,
  `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, puis `php artisan migrate`.
- **E-mails** : par défaut `MAIL_MAILER=log` (les e-mails de vérification et de réinitialisation sont écrits
  dans `storage/logs/laravel.log`). Configurez un vrai SMTP pour les envoyer.
- **Envoi par Brevo** (recommandé en production, 300 e-mails/jour gratuits) : `MAIL_MAILER=smtp`,
  `MAIL_HOST=smtp-relay.brevo.com`, `MAIL_PORT=587`, `MAIL_USERNAME` = le « login SMTP » et `MAIL_PASSWORD` = la
  « clé SMTP », tous deux affichés dans Brevo > SMTP & API (ce ne sont pas les identifiants du compte).
  `MAIL_FROM_ADDRESS` doit être un **expéditeur validé** dans Brevo, idéalement une adresse de **votre domaine**
  (`no-reply@votre-domaine`) dont le domaine est authentifié (enregistrements DNS SPF/DKIM/DMARC fournis par Brevo) :
  sans cela, les messages finissent souvent en spam. Si Brevo refuse la connexion (« unrecognised IP address »),
  ajoutez l'IP publique du serveur dans Brevo > Sécurité > Adresses IP autorisées.
- **Envoi par Gmail** : `MAIL_MAILER=smtp` (sans lui, rien n'est envoyé), `MAIL_HOST=smtp.gmail.com`, `MAIL_PORT=587`,
  `MAIL_USERNAME` (l'adresse), `MAIL_PASSWORD` = un **mot de passe d'application** (Compte Google > Sécurité >
  Validation en deux étapes > Mots de passe des applications). La validation en deux étapes doit rester **activée**
  : c'est elle qui permet de créer ce mot de passe. `MAIL_ENCRYPTION` n'existe plus depuis Laravel 11 ; le STARTTLS du
  port 587 est négocié automatiquement (`MAIL_SCHEME=smtps` seulement pour le port 465). Limite de Gmail : environ
  500 destinataires par jour ; au-delà, utilisez un service d'envoi transactionnel.
- **Confirmation de l'adresse e-mail** : obligatoire par défaut. Un compte non confirmé ne peut utiliser ni clés,
  ni signatures, ni vérifications (il peut renvoyer le lien, corriger son adresse et se déconnecter). En essai
  local sans serveur d'e-mail, ouvrez le lien dans `storage/logs/laravel.log` ou lancez
  `php artisan cryptor:verify-user adresse@exemple.org` (`--all` pour tous les comptes). Pour une instance privée
  sans e-mail : `CRYPTOR_REQUIRE_VERIFIED_EMAIL=false`.
- **Autorité de certification** : stockée dans `storage/app/private/pki/`. Sauvegardez ce dossier avec `.env`.
- **Proxy de confiance** : si l'application est derrière un reverse proxy, renseignez `TRUSTED_PROXIES`
  (voir la checklist de mise en production).
- **Langue** : choisie dans l'ordre suivant : choix fait sur ce navigateur (sélecteur de langue, cookie
  `locale`), langue enregistrée sur le compte, langue du navigateur, puis anglais. Les e-mails partent dans la
  langue du compte. Langues proposées : `config/cryptor.php` (`locales`).
- **Contact** : `CRYPTOR_CONTACT_EMAIL` (et `CRYPTOR_CONTACT_LOCATION`, texte libre, facultatif) affiche une
  section Contact sur la page d'accueil et un lien dans le menu. Vide par défaut : rien n'est affiché.

### ⚠️ Sauvegardez `APP_KEY` et vos clés

Les clés privées des utilisateurs sont **chiffrées en base avec `APP_KEY`**. Si cette clé est perdue ou
régénérée (`php artisan key:generate` sur une base existante), toutes les clés privées deviennent
**irrécupérables**. Conservez `APP_KEY` dans un gestionnaire de secrets, hors du dépôt.

Chaque utilisateur peut aussi exporter une **sauvegarde chiffrée (.p12)** de sa clé (page de la clé > menu >
*Export encrypted backup*), protégée par une phrase secrète de 12 caractères minimum, et la restaurer avec
*Keys > Import backup*. C'est la seule copie qui survit à la perte d'`APP_KEY`.

## Commandes utiles

```bash
composer test                 # pint --test puis php artisan test
php artisan test --filter=Nom # un test précis
vendor/bin/pint               # formatage PHP
npm run lint                  # ESLint (corrige automatiquement)
npx vue-tsc --noEmit          # vérification des types
npm run build                 # build de production
```

## Traductions

L'anglais est la langue source : les textes sont écrits en anglais dans le code et servent de clés dans
`lang/fr.json` (le fichier JSON partagé par Laravel et par l'interface).

- PHP : `__('Key pair generated successfully.')` ;
- Vue : `$t('My Keys')` dans un template, `t('...')` dans un script (`@/lib/i18n`), avec remplacements
  (`$t('Signed by :name', { name })`) et pluriels (`$tc(':count key found|:count keys found', total)`) ;
- dates : `formatDateTime()` (`@/lib/i18n`), qui suit la langue affichée et non celle du navigateur.

Pour ajouter une langue : créez `lang/<code>.json` (et `lang/<code>/` pour les messages de Laravel), puis
ajoutez-la à `locales` dans `config/cryptor.php`. La suite de tests échoue si un texte de l'interface ou du
backend n'a pas de traduction française, si du français est écrit en dur dans le front, ou si une couleur
claire n'a pas de variante pour le thème sombre.

## Qualité

La CI mesure la **couverture des tests** (rapport dans le résumé du job et artefact `coverage`). Pour la rendre
bloquante, définissez la variable GitHub Actions `COVERAGE_MIN` (en %, par ex. `70`).

## Sécurité

- Authentification Fortify, vérification d'e-mail, **2FA (TOTP)**, limitation de débit sur la connexion
  et sur l'API publique.
- Clés privées chiffrées au repos ; export protégé par confirmation du mot de passe.
- En-têtes de sécurité (CSP avec nonce, HSTS, `X-Frame-Options`, etc.) via `SecurityHeaders`.
- Audit automatique des dépendances (Dependabot) et analyse statique du code (CodeQL, Semgrep).

Pour signaler une vulnérabilité, utilisez l'onglet **Security** du dépôt GitHub (signalement privé).

## Infrastructure de clés (PKI)

CRYPTOR embarque sa propre **autorité de certification** (ECDSA P-384). Elle se crée toute seule au premier
usage : rien à configurer. Elle signe le certificat X.509 de chaque clé générée.

| Adresse | Contenu |
|---|---|
| `/pki/ca.crt` | certificat public de l'autorité |
| `/pki/revocations.json` | certificats révoqués (numéros de série), liste signée par l'autorité |

Les signatures sont des **CMS détachés (RFC 5652)** produits par OpenSSL, avec le certificat du signataire et
celui de l'autorité. Un tiers peut donc valider **toute la chaîne** avec les outils standards :

```bash
curl -O https://votre-instance/pki/ca.crt
openssl cms -verify -inform DER -in document.p7s -content document.pdf -CAfile ca.crt -binary
```

Commandes : `php artisan cryptor:ca-init` (affiche l'empreinte de l'autorité) et
`php artisan cryptor:reissue-certificates` (ré-émet sous l'autorité les anciens certificats auto-signés,
avec la même clé ; `--dry-run` pour simuler). Nom, organisation et pays se règlent dans `.env`
(`CRYPTOR_CA_NAME`, `CRYPTOR_ORGANIZATION`, `CRYPTOR_COUNTRY`).

## Horodatage (optionnel)

Par défaut l'horodatage est **interne** : il prouve quand le serveur a vu la signature. Pour une preuve de date
attestée par un tiers, configurez une autorité d'horodatage **RFC 3161** dans `.env` :

```
CRYPTOR_TSA_URL=https://freetsa.org/tsr
CRYPTOR_TSA_CA_FILE=/chemin/vers/cacert.pem   # certificats de l'autorité à reconnaître
```

Le jeton est vérifié (signature, empreinte, nonce, usage du certificat) et son statut s'affiche à la
vérification. Si l'autorité est injoignable, la signature est quand même créée avec l'horodatage interne.

## Limites connues

- Une seule autorité, sans renouvellement automatique (valide 10 ans) ; pas de CRL X.509 binaire : la liste
  de révocation est un JSON signé.
- Le format « PDF » est un CMS détaché du fichier, pas une signature PAdES incorporée au PDF.
- Sans autorité d'horodatage configurée, l'horodatage est interne (heure du serveur).

## Mise en production : checklist

Dans le `.env` **du serveur** (jamais dans le dépôt) :

| Variable | Valeur | Pourquoi |
|---|---|---|
| `APP_ENV` | `production` | active la CSP stricte et les mots de passe renforcés |
| `APP_DEBUG` | `false` | sinon les erreurs affichent chemins, requêtes et variables |
| `APP_URL` | `https://votre-domaine` | **doit commencer par `https://`** : l'application force alors ses URLs en https. Sinon, derrière un proxy TLS, le navigateur bloque les ressources `http://` (contenu mixte, CSP) et la page reste blanche |
| `SESSION_SECURE_COOKIE` | `true` | cookie de session envoyé uniquement en HTTPS |
| `DB_CONNECTION` | `mysql` (+ `DB_*`) | testé en CI sur MySQL 8 |
| `MAIL_*` | un vrai SMTP | **indispensable** : sans lui, aucun nouveau compte ne peut confirmer son adresse |
| `CRYPTOR_CONTACT_EMAIL` | adresse de contact (facultatif) | affiche la section Contact de la page d'accueil |

Après toute modification du `.env` du serveur : `sudo -u www-data php artisan config:cache`.

**Derrière un proxy (Cloudflare, nginx…)** : `APP_URL=https://…` suffit pour les URLs. `TRUSTED_PROXIES` (adresses
séparées par des virgules, ou `*` si le serveur n'est joignable qu'à travers le proxy) permet à Laravel de lire l'IP
réelle du client (`X-Forwarded-For`). Si le proxy injecte des scripts (analytique Cloudflare…), soit vous les
désactivez côté proxy, soit vous les autorisez : `CRYPTOR_CSP_SCRIPT_SRC` et `CRYPTOR_CSP_CONNECT_SRC`.

Sauvegardez `.env` **et** `storage/app/private/` (documents, signatures, autorité de certification), et lancez
artisan avec l'utilisateur du serveur web (`sudo -u www-data php artisan ...`), jamais en root.

## Déploiement

`.github/workflows/deploy.yml` : tests (`ci.yml`) puis déploiement par un runner self-hosted
(rsync, `migrate --force`, mise en cache, rechargement php-fpm/nginx) à chaque push sur `main`.
Ne jamais ajouter de déclencheur `pull_request` à ce workflow.
