-- ESMA Photos : toutes les tables. Peut être relancé sans risque.

CREATE TABLE IF NOT EXISTS etablissements (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nom VARCHAR(120) NOT NULL,
    slug VARCHAR(140) NOT NULL UNIQUE,
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admins (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nom VARCHAR(120) NOT NULL,
    email VARCHAR(190) NOT NULL UNIQUE,
    mot_de_passe VARCHAR(255) NOT NULL,
    echecs_connexion TINYINT UNSIGNED NOT NULL DEFAULT 0,
    premier_echec_le DATETIME NULL,
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS evenements (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    etablissement_id INT UNSIGNED NOT NULL,
    titre VARCHAR(160) NOT NULL,
    slug VARCHAR(190) NOT NULL UNIQUE,
    date_evenement DATE NOT NULL,
    heure TIME NULL,
    description VARCHAR(600) NULL,
    couverture_photo_id INT UNSIGNED NULL,
    statut ENUM('brouillon','publie') NOT NULL DEFAULT 'brouillon',
    publie_le DATETIME NULL,
    dernier_numero INT UNSIGNED NOT NULL DEFAULT 0,
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY par_statut_date (statut, date_evenement),
    CONSTRAINT evenement_etablissement FOREIGN KEY (etablissement_id) REFERENCES etablissements (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pour les bases créées avant l'ajout des nouveautés.
ALTER TABLE evenements ADD COLUMN IF NOT EXISTS publie_le DATETIME NULL AFTER statut;
UPDATE evenements SET publie_le = cree_le WHERE statut = 'publie' AND publie_le IS NULL;

CREATE TABLE IF NOT EXISTS photos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    uuid CHAR(36) CHARACTER SET ascii NOT NULL UNIQUE,
    evenement_id INT UNSIGNED NOT NULL,
    numero INT UNSIGNED NOT NULL,
    nom_origine VARCHAR(255) NOT NULL,
    extension VARCHAR(4) NOT NULL,
    sha1 CHAR(40) CHARACTER SET ascii NOT NULL,
    poids INT UNSIGNED NOT NULL,
    largeur INT UNSIGNED NULL,
    hauteur INT UNSIGNED NULL,
    date_prise DATETIME NULL,
    couleur_attente CHAR(7) NULL,
    statut ENUM('en_attente','traitee','erreur','masquee') NOT NULL DEFAULT 'en_attente',
    message_erreur VARCHAR(255) NULL,
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY sha1_par_evenement (evenement_id, sha1),
    KEY par_evenement_statut (evenement_id, statut),
    CONSTRAINT photo_evenement FOREIGN KEY (evenement_id) REFERENCES evenements (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS taches (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    photo_id INT UNSIGNED NOT NULL,
    type VARCHAR(30) NOT NULL DEFAULT 'traiter',
    statut ENUM('a_faire','en_cours','faite','echouee') NOT NULL DEFAULT 'a_faire',
    tentatives TINYINT UNSIGNED NOT NULL DEFAULT 0,
    progression TINYINT UNSIGNED NOT NULL DEFAULT 0,
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    maj_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY type_par_photo (photo_id, type),
    KEY file_attente (statut, id),
    CONSTRAINT tache_photo FOREIGN KEY (photo_id) REFERENCES photos (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Fichiers en cours d'envoi : permet de reprendre après une coupure.
CREATE TABLE IF NOT EXISTS envois (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    evenement_id INT UNSIGNED NOT NULL,
    sha1 CHAR(40) CHARACTER SET ascii NOT NULL,
    nom VARCHAR(255) NOT NULL,
    taille INT UNSIGNED NOT NULL,
    morceaux_total SMALLINT UNSIGNED NOT NULL,
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY envoi_unique (evenement_id, sha1),
    CONSTRAINT envoi_evenement FOREIGN KEY (evenement_id) REFERENCES evenements (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS demandes_retrait (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    photo_id INT UNSIGNED NOT NULL,
    motif VARCHAR(600) NULL,
    contact VARCHAR(190) NULL,
    statut ENUM('a_traiter','acceptee','refusee') NOT NULL DEFAULT 'a_traiter',
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    traitee_le DATETIME NULL,
    KEY par_statut (statut, cree_le),
    CONSTRAINT demande_photo FOREIGN KEY (photo_id) REFERENCES photos (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
