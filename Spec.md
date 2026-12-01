Voici le markdown des spécifications fonctionnelles et techniques :

```markdown
# Singularité — Spécifications Fonctionnelles & Techniques

## 1. Vue d'ensemble
**Singularité** est une application web statique permettant de publier **une image par jour maximum** par utilisateur. Les images sont présentées en grille masonry inversée chronologiquement (jour J en haut), classées par popularité au sein de chaque ligne.

- **Style** : Suisse épuré, typographie fine, dark mode (fond noir) / light mode (fond blanc)
- **Contrainte** : JavaScript minimal, pages statiques générées (SSG)

---

## 2. Modèle de données

### 2.1 Utilisateur
| Champ | Description |
|-------|-------------|
| `email` | Identifiant unique, non conservé en clair (hashé pour le pseudo par défaut) |
| `pseudo` | Unique, max 25 caractères, sans espace ni emoji. Changement illimité, libération après 48h |
| `pseudo_defaut` | Généré via hash de l'email si non défini |
| `charte_validee` | Booléen (validation par lien email + case cochée) |
| `visibilite` | `public` (tous), `restreint` (comptes ayant au moins une image publiée) ou `prive` (propriétaire et abonnés réciproques) |
| `code_temp` | Code de connexion PWA (expire 10 min, max 3 tentatives) |

### 2.2 Image
| Champ | Description |
|-------|-------------|
| `id` | Identifiant unique (URL : `/photo/{id}`) |
| `auteur_id` | Référence utilisateur |
| `fichier_original` | JPEG uniquement, max 5 Mo |
| `formats` | WebP générés (HD + miniature) |
| `titre` | Sujet de l'email ou champ PWA, max 140 caractères |
| `date_publication` | Date de mise en ligne effective |
| `date_creation` | Date de soumission (pour la file FIFO) |
| `likes` | Compteur |
| `vues` | Compteur (chargement page individuelle, sans doublon) |
| `statut` | `en_attente` (file FIFO), `publiee`, `supprimee`, `moderee` |
| `visibilite` | Hérite du compte ou définie individuellement |

### 2.3 File d'attente (FIFO)
- Maximum 1 image publiée par jour et par utilisateur
- Les images supplémentaires sont stockées en file d'attente FIFO
- Dépilement automatique jour après jour
- **Suppression** : laisse un "vide" le jour concerné (pas de remplacement immédiat)
- **Rattrapage** : à l'envoi, l'utilisateur peut occuper un jour passé libre (sélecteur replié « Publier à une autre date », « aujourd'hui » par défaut) ; publication immédiate à cette date ; jamais dans le futur

---

## 3. Flux de publication

### 3.1 Via Email (SMTP personnel)
1. L'utilisateur envoie un email à une adresse dédiée
2. **Vérification** : domaine et format email vérifiés
3. **Extraction** :
   - Image en pièce jointe OU dans le corps du mail
   - Sujet = titre de la photo
4. **Validation** : si compte non inscrit, envoi lien de validation charte + code. Première photo soumise à modération admin avant publication

### 3.2 Via PWA
1. Authentification : email + code envoyé par email (expire 10 min, 3 tentatives max)
2. Upload direct de l'image (JPEG, 5 Mo max)
3. **Mode hors ligne** : file d'attente locale, synchronisation automatique au retour en ligne
4. Installable (manifest PWA), cache des dernières images vues
5. **Rattrapage** : « Publier à une autre date » — le jour choisi (passé et libre, depuis l'arrivée du compte) accompagne l'envoi, y compris hors ligne

---

## 4. Interface & Navigation

### 4.1 Page d'accueil (Home)
- **Structure** : Une ligne horizontale par jour, du plus récent (ligne 1) au plus ancien
- **Contenu** : Miniatures de toutes les images publiées ce jour-là, tous utilisateurs confondus
- **Tri** : Par nombre de likes décroissant ; en cas d'égalité, par heure de publication croissante
- **Interaction** : Scroll horizontal libre, lazy-loading des images au défilement

### 4.2 Fil "Abonnements" (connecté uniquement)
- Toggle permettant de filtrer la home pour n'afficher que les utilisateurs suivis
- Même mode de présentation (lignes par jour)

### 4.3 Vue Photo individuelle (`/photo/{id}`)
- Image en pleine largeur (HD)
- Métadonnées sous l'image : titre, date de publication, pseudo de l'auteur
- action : suivre l'auteur/autrice, liker la photo, unliker la photo
- Navigation : flèches gauche/droite pour passer à la photo suivante/précédente (selon l'ordre de la home)
- Compteur de vues incrémenté au chargement (sans doublon par session/IP)
- compteur de likes

### 4.4 Gestion du compte
- Changement de pseudo (vérification unicité + délai 48h)
- Choix de visibilité des images : `public` (tout le monde), `restreint` (comptes ayant au moins une image publiée) ou `prive` (propriétaire et abonnés réciproques uniquement)
- Suppression d'une photo publiée (effet différé au lendemain)

### 4.5 Page profil (`/@PSEUDO`)
- galerie masonry multi ligne, pas de dépassement, retour à la ligne
- contenu : toutes les images de l'auteur/autrice
- compteur total de like et de vue (en mode badge)

---

## 5. Charte & Modération

### 5.1 Charte d'inscription
Texte de référence : `templates/charte.php`. Principe : les images publiées doivent réenchanter notre vision du monde et ouvrir les imaginaires. L'utilisateur s'engage à :
- publier uniquement de vraies photos, prises par lui-même ;
- se limiter au recadrage et aux réglages d'ensemble (couleurs, luminosité, contraste…) : pas d'image générée ou modifiée par IA, pas de montage, pas de texte ajouté sur l'image ;
- ne publier aucun contenu commercial ou publicitaire ;
- ne publier aucune image de violence infligée, de cruauté, de haine ou de domination, ni à caractère sexuel ;
- ne rendre personne reconnaissable (visage, plaque, adresse, document) ;
- respecter le vivant (ne pas déranger la faune ni abîmer la flore, ne pas révéler l'emplacement d'espèces fragiles).

- **Validation** : lien envoyé par email, case à cocher obligatoire, validation permanente
- **Inscription implicite** : possible de poster sans compte préalable (via email), mais la première photo n'est publiée qu'après validation de la charte via le lien reçu

### 5.2 Modération
- **Première photo de chaque compte** : modération manuelle par admin
  - Email envoyé à l'admin avec l'image en pièce jointe + 2 liens : `accepter` / `bannir`
- **Signalement** : tout utilisateur peut signaler une image → email à l'admin avec liens `accepter` / `bannir`

---

## 6. Architecture technique

### 6.1 Génération statique (SSG)
- Chaque nouvelle image génère sa page individuelle statique
- La home est régénérée par batch toutes les 15 minutes **uniquement si changement détecté**
- JavaScript minimal (progressive enhancement)

### 6.2 Stockage
- **Images** : stockage local serveur (pas de CDN, pas de backup pour le moment)
- **Données** : base de données légère (SQLite ou équivalent) pour les métadonnées
- **Emails** : non conservés (conformité RGPD)

### 6.3 Conformité & Données
- **Droit à l'oubli** : suppression du compte = suppression définitive des images et données personnelles
- **Visibilité restreinte** : les images `restreint` ne sont accessibles qu'aux utilisateurs connectés ayant au moins une image publiée
- **Visibilité privée** : les images `prive` ne sont accessibles qu'au propriétaire et à ses abonnés réciproques (suivi mutuel)

---

## 7. Contraintes techniques récapitulatives
- Format source : **JPEG uniquement**, 5 Mo max
- Conversion : WebP pour l'affichage (HD + miniatures)
- Authentification PWA : code email temporaire (10 min, 3 essais)
- Pseudo : 25 caractères max, alphanumérique + tirets/underscores uniquement
- Titre : 140 caractères max
```