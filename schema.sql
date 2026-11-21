PRAGMA foreign_keys = ON;

CREATE TABLE IF NOT EXISTS users (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    email_hash      TEXT NOT NULL UNIQUE,          -- HMAC-SHA256(secret, email normalisé) : email jamais stocké en clair
    pseudo          TEXT,                          -- NULL => pseudo par défaut
    pseudo_defaut   TEXT NOT NULL UNIQUE,
    pseudo_lc       TEXT NOT NULL UNIQUE,          -- pseudo effectif en minuscules (unicité insensible à la casse)
    charte_validee  INTEGER NOT NULL DEFAULT 0,
    charte_token    TEXT,                          -- hash du jeton du lien de validation
    charte_token_exp INTEGER,
    approuve        INTEGER NOT NULL DEFAULT 0,    -- 1 = première photo acceptée par l'admin
    banni           INTEGER NOT NULL DEFAULT 0,
    visibilite      TEXT NOT NULL DEFAULT 'public' CHECK (visibilite IN ('public','restreint','prive')),
    code_hash       TEXT,                          -- code de connexion temporaire (hashé)
    code_exp        INTEGER,
    code_essais     INTEGER NOT NULL DEFAULT 0,
    profile_dirty   INTEGER NOT NULL DEFAULT 1,
    created_at      INTEGER NOT NULL
);

-- Pseudos libérés : réservés 48h à l'ancien titulaire
CREATE TABLE IF NOT EXISTS pseudo_history (
    pseudo_lc   TEXT NOT NULL,
    user_id     INTEGER NOT NULL,
    released_at INTEGER NOT NULL,
    PRIMARY KEY (pseudo_lc, user_id)
);

CREATE TABLE IF NOT EXISTS images (
    id               TEXT PRIMARY KEY,             -- identifiant aléatoire (URL /photo/{id})
    auteur_id        INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    titre            TEXT NOT NULL DEFAULT '',
    width            INTEGER, height INTEGER,      -- dimensions HD
    tw               INTEGER, th INTEGER,          -- dimensions miniature
    date_creation    INTEGER NOT NULL,             -- soumission (FIFO)
    date_prevue      TEXT NOT NULL,                -- jour (Y-m-d) attribué dans la file
    date_publication INTEGER,                      -- timestamp de mise en ligne effective
    jour_publication TEXT,                         -- Y-m-d (fuseau du site)
    likes            INTEGER NOT NULL DEFAULT 0,
    vues             INTEGER NOT NULL DEFAULT 0,
    statut           TEXT NOT NULL DEFAULT 'en_attente'
                     CHECK (statut IN ('en_attente','publiee','supprimee','moderee')),
    visibilite       TEXT CHECK (visibilite IN ('public','restreint','prive')),  -- NULL = hérite du compte
    supprimer_le     INTEGER,                      -- suppression différée (timestamp)
    a_moderer        INTEGER NOT NULL DEFAULT 0,   -- 1 = première photo en attente de modération
    dirty            INTEGER NOT NULL DEFAULT 1
);
CREATE INDEX IF NOT EXISTS idx_images_jour   ON images(statut, jour_publication);
CREATE INDEX IF NOT EXISTS idx_images_auteur ON images(auteur_id, statut);
CREATE UNIQUE INDEX IF NOT EXISTS idx_images_slot ON images(auteur_id, date_prevue);

CREATE TABLE IF NOT EXISTS likes (
    user_id  INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    image_id TEXT    NOT NULL REFERENCES images(id) ON DELETE CASCADE,
    created_at INTEGER NOT NULL,
    PRIMARY KEY (user_id, image_id)
);

CREATE TABLE IF NOT EXISTS follows (
    follower_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    followee_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    created_at  INTEGER NOT NULL,
    PRIMARY KEY (follower_id, followee_id)
);

-- Déduplication des vues (hash IP+UA ou utilisateur, jamais l'IP en clair)
CREATE TABLE IF NOT EXISTS views (
    image_id    TEXT NOT NULL REFERENCES images(id) ON DELETE CASCADE,
    viewer_hash TEXT NOT NULL,
    PRIMARY KEY (image_id, viewer_hash)
);

CREATE TABLE IF NOT EXISTS sessions (
    token_hash TEXT PRIMARY KEY,
    user_id    INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    csrf       TEXT NOT NULL,
    expires_at INTEGER NOT NULL
);

-- Emails bannis (hash uniquement)
CREATE TABLE IF NOT EXISTS bans (
    email_hash TEXT PRIMARY KEY,
    created_at INTEGER NOT NULL
);

-- Limitation de débit simple (signalements, demandes de code…)
CREATE TABLE IF NOT EXISTS rate (
    k  TEXT NOT NULL,
    t  INTEGER NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_rate ON rate(k, t);

CREATE TABLE IF NOT EXISTS meta (
    k TEXT PRIMARY KEY,
    v TEXT
);
INSERT OR IGNORE INTO meta(k, v) VALUES ('home_dirty', '1');
