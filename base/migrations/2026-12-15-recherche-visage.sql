-- Recherche par visage : tables propres à cette fonction. Peut être relancé sans risque.
-- Aucune image de selfie n'est jamais stockée : seulement des empreintes (512 nombres) calculées sur les photos.
-- « modele » dit quel réseau a calculé l'empreinte : changer de modèle relance l'analyse au lieu de mélanger.

-- Réglages du site modifiables depuis l'admin (ex. « recherche_visage » = 1 ou 0).
CREATE TABLE IF NOT EXISTS reglages (
    cle VARCHAR(60) CHARACTER SET ascii NOT NULL PRIMARY KEY,
    valeur VARCHAR(255) NOT NULL,
    maj_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- File d'analyse des visages, séparée de « taches » : une photo y entre dès qu'elle est traitée.
CREATE TABLE IF NOT EXISTS analyses_visages (
    photo_id INT UNSIGNED NOT NULL PRIMARY KEY,
    statut ENUM('a_faire','en_cours','faite','echouee') NOT NULL DEFAULT 'a_faire',
    tentatives TINYINT UNSIGNED NOT NULL DEFAULT 0,
    nb_visages SMALLINT UNSIGNED NULL,
    modele VARCHAR(30) CHARACTER SET ascii NULL,
    maj_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY file_attente (statut, photo_id),
    CONSTRAINT analyse_photo FOREIGN KEY (photo_id) REFERENCES photos (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Un visage trouvé sur une photo : sa place (en fraction de l'image) et son empreinte (float32 normalisés).
CREATE TABLE IF NOT EXISTS visages (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    photo_id INT UNSIGNED NOT NULL,
    x FLOAT NOT NULL,
    y FLOAT NOT NULL,
    l FLOAT NOT NULL,
    h FLOAT NOT NULL,
    score FLOAT NOT NULL,
    modele VARCHAR(30) CHARACTER SET ascii NOT NULL,
    empreinte VARBINARY(2048) NOT NULL,
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY par_photo (photo_id),
    KEY par_modele (modele, id),
    CONSTRAINT visage_photo FOREIGN KEY (photo_id) REFERENCES photos (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- « Ne plus apparaître dans la recherche » : empreinte gardée avec l'accord de la personne,
-- pour que ses visages ne soient plus enregistrés sur les photos suivantes.
CREATE TABLE IF NOT EXISTS visages_bloques (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    modele VARCHAR(30) CHARACTER SET ascii NOT NULL,
    empreinte VARBINARY(2048) NOT NULL,
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Limite des recherches : seulement des empreintes (hash) du navigateur et de l'adresse IP, jamais l'image.
CREATE TABLE IF NOT EXISTS recherches_visage (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    navigateur CHAR(64) CHARACTER SET ascii NOT NULL,
    ip CHAR(64) CHARACTER SET ascii NOT NULL,
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY par_navigateur (navigateur, cree_le),
    KEY par_ip (ip, cree_le),
    KEY par_date (cree_le)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
