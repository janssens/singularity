# Singularité

Une image par jour maximum et par personne. Les photos s'affichent en lignes par jour, triées par popularité. Conçu pour un **hébergement mutualisé o2switch** (cPanel) : PHP 8.1+, SQLite, GD, cron. Aucune dépendance, pas de Composer, pas de build.

## Architecture

```
singularite/
├── config.php            ← à créer depuis config.example.php (hors web)
├── schema.sql
├── src/                  ← logique PHP (hors web)
├── templates/            ← gabarits HTML (hors web)
├── bin/
│   ├── install.php       ← vérification + initialisation
│   ├── cron.php          ← toutes les 15 min : file FIFO, suppressions différées, régénération statique
│   └── mail-in.php       ← réception des photos par email (pipe cPanel)
├── storage/              ← base SQLite, originaux JPEG, WebP privés, logs (hors web)
└── public/               ← RACINE DU DOMAINE
    ├── .htaccess         ← routage statique / dynamique
    ├── app.php           ← contrôleur frontal (pages dynamiques, API)
    ├── index.html, jours/N.html, photo/{id}.html, @{pseudo}.html   ← générés
    ├── media/            ← WebP publics (HD + miniatures), générés
    ├── assets/, pwa/, sw.js, manifest.webmanifest
```

**Statique d'abord.** Les visiteurs anonymes reçoivent des fichiers HTML générés à l'avance par Apache, sans PHP. Une page photo est générée dès sa publication. La home est régénérée par le cron toutes les 15 minutes, et seulement si quelque chose a changé. Dès qu'un cookie de session est présent, `.htaccess` envoie la requête vers `app.php`, qui rend les mêmes gabarits avec l'état de la personne connectée : like, abonnement, images restreintes, fil « Abonnements ».

**JavaScript minimal.** Tout fonctionne sans JS : formulaires classiques, `loading="lazy"` natif, compteur de vues par pixel. Le JS ajoute seulement :
- le like et l'abonnement sans rechargement ;
- les flèches du clavier ;
- le choix du thème ;
- la PWA : cache des images, file d'envoi hors ligne en IndexedDB avec synchronisation automatique.

**Visibilité.** Elle se règle par compte et peut être modifiée image par image :

| Niveau | Qui voit |
|---|---|
| `public` | Tout le monde, y compris les visiteurs anonymes |
| `restreint` | Les comptes ayant au moins une image publiée |
| `prive` | L'auteur et ses abonnés réciproques (chacun suit l'autre) |

L'auteur voit toujours ses propres images. Seules les images publiques ont des pages statiques et des WebP dans `public/media/`, servis directement par Apache. Les autres, comme les images en attente, sont rangées dans `storage/private/` et `app.php` ne les sert qu'après contrôle d'accès.

**RGPD.**
- L'adresse email n'est jamais stockée : seul un HMAC-SHA256 l'est, avec le secret du site. Le pseudo par défaut est dérivé de ce hash.
- Les emails entrants ne sont pas conservés.
- Les vues sont dédoublonnées à partir d'un hash IP + navigateur, jamais l'IP en clair.
- Supprimer son compte efface immédiatement les images, les fichiers et les données.

## Installation sur o2switch

1. **Domaine ou sous-domaine.** Dans cPanel > Domaines, créez-le et réglez sa *racine du document* sur `singularite/public`. Activez le certificat SSL (AutoSSL).
2. **Fichiers.** Envoyez le dossier dans `~/singularite` par Git, SFTP ou le gestionnaire de fichiers. Il ne doit **pas** aller dans `public_html`.
3. **PHP.** Dans cPanel > *Sélecteur PHP*, choisissez PHP 8.1 ou plus récent. Les extensions `gd`, `pdo_sqlite`, `mbstring`, `iconv` et `exif` doivent être cochées (c'est le cas par défaut).
4. **Configuration.**
   ```sh
   cd ~/singularite
   cp config.example.php config.php
   php -r 'echo bin2hex(random_bytes(32)), "\n";'   # à coller dans 'secret'
   nano config.php                                    # base_url, emails…
   php bin/install.php
   ```
   Ne changez **jamais** le `secret` une fois le site en production : les comptes ne seraient plus reconnus.
5. **Cron.** Dans cPanel > *Tâches Cron*, ajoutez :
   ```
   */15 * * * * /usr/local/bin/php $HOME/singularite/bin/cron.php >/dev/null 2>&1
   ```
6. **Emails.**
   - Dans cPanel > *Comptes de messagerie*, créez l'expéditeur (`noreply@…`, utilisé dans `mail_from`).
   - Dans cPanel > *Redirecteurs* > *Ajouter un redirecteur*, réglez l'adresse sur `photo@votre-domaine` (la valeur de `inbox_address`) et l'action sur *Diriger vers un programme* : `singularite/bin/mail-in.php`.
   - Vérifiez que `bin/mail-in.php` est exécutable (`chmod 755 bin/*.php`).
   - Dans cPanel > *Délivrabilité des emails*, vérifiez que SPF et DKIM sont valides.

   Si `mail()` pose problème, activez le bloc `smtp` de `config.php`.

## Fonctionnement

| Élément | Règle |
|---|---|
| File FIFO | Chaque nouvelle image reçoit le prochain jour libre de son auteur. Au plus 1 publication par jour et par personne. Supprimer une image en attente libère son jour, qui reste vide. |
| Rattrapage | Sur « Publier », l'accordéon « Publier à une autre date » propose les jours passés sans photo de vous, depuis votre arrivée sur le site (« aujourd'hui » par défaut). La photo paraît immédiatement à la date choisie — sans consommer le créneau du jour — et jamais dans le futur. |
| Suppression d'une photo publiée | Différée au lendemain (exécutée par le cron), annulable d'ici là. |
| Première photo | Il faut une charte validée (lien email + case à cocher), puis la modération de l'admin. L'admin reçoit l'image en pièce jointe et deux liens signés, *accepter* et *bannir*. Ces liens mènent à une page de confirmation (POST), pour que les antivirus qui ouvrent les liens ne déclenchent rien. |
| Signalement | Ouvert à tous, avec limitation de débit. Il envoie le même email à l'admin. |
| Bannissement | Images retirées, sessions fermées. Le hash de l'email est mis en liste noire : la personne ne peut plus publier. |
| Pseudo | 25 caractères maximum, `[A-Za-z0-9_-]`, unique sans tenir compte de la casse. L'ancien pseudo reste réservé 48 h. Les pseudos par défaut, dérivés du hash, restent réservés à leur titulaire. |
| Connexion | Code à 6 chiffres envoyé par email, valable 10 minutes, 3 essais. Session de 90 jours (cookie `HttpOnly`, `Secure`, `SameSite=Lax`). |
| Ordre de la home | Jour décroissant, puis likes décroissants, puis heure de publication croissante. Les flèches ← → de la page photo suivent cet ordre. |
| Email entrant | Toute image JPEG est prise, qu'elle soit en pièce jointe, intégrée au corps ou en `data:` URI. Les fichiers de moins de 10 Ko (logos de signature) sont ignorés, et 5 images au maximum sont prises par message. Le sujet devient le titre. Les messages dont SPF, DKIM ou DMARC échoue sont ignorés, comme les réponses automatiques. |

## Commandes utiles

```sh
php bin/cron.php -v      # exécution manuelle avec résumé
php bin/cron.php --all   # régénère toutes les pages statiques (après modification d'un gabarit)
tail storage/logs/app.log
```

## Développement local (Docker)

```sh
docker compose up -d --build        # ou docker-compose
```

| Service | Rôle | URL |
|---|---|---|
| `app` | Apache + mod_php 8.3 sur Alpine, racine `public/` | http://localhost:8090 |
| `mailhog` | Capture tous les emails envoyés (codes, liens de charte, modération) | http://localhost:8026 |
| `cron` | Joue `bin/cron.php` en boucle, toutes les 60 s (`CRON_INTERVAL`) | — |

- Les ports se changent avec `APP_PORT` et `MAILHOG_PORT`, dans `.env` ou dans l'environnement.
- La configuration utilisée est [docker/config.docker.php](docker/config.docker.php) ; votre `config.php` n'est pas lu. La vérification MX est désactivée, donc des adresses en `@exemple.test` passent.
- Le HTTPS du `.htaccess` est simulé par l'en-tête `X-Forwarded-Proto`.
- Les fichiers générés appartiennent à votre utilisateur (UID/GID 1000 par défaut ; sinon `UID=$(id -u) GID=$(id -g) docker compose build`).

Simuler une photo reçue par email :

```sh
docker/send-photo.sh alice@exemple.test ~/photo.jpg "Titre de la photo"
```

Ensuite, dans MailHog, ouvrez le lien de charte reçu par alice, puis le lien « accepter » reçu par `admin@singularite.test`.

Autres commandes :

```sh
docker compose exec -u app app php bin/seed.php --reset  # données de démo : 9 comptes, 20 photos sur 5 jours
docker compose exec -u app app php bin/cron.php --all    # tout régénérer
docker compose logs -f app cron
docker compose down && rm storage/singularite.sqlite*    # repartir de zéro
```

Sans Docker : mettez `'mail_debug' => true` dans `config.php`, les emails sont alors écrits dans `storage/logs/mail-debug.log`.

## Licence

Distribué sous licence MIT. Voir [LICENSE](LICENSE).
