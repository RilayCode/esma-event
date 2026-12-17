-- Notifications push : les appareils abonnés et la file des messages à envoyer. Peut être relancé sans risque.
-- Un abonnement ne dit rien de la personne : c'est l'adresse d'envoi donnée par son navigateur, et deux clés de chiffrement.

CREATE TABLE IF NOT EXISTS abonnements_push (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    empreinte CHAR(64) CHARACTER SET ascii NOT NULL,
    adresse VARCHAR(1000) NOT NULL,
    cle_p256dh VARCHAR(200) CHARACTER SET ascii NOT NULL,
    cle_auth VARCHAR(100) CHARACTER SET ascii NOT NULL,
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY abonnement_unique (empreinte)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Un message pour tous les abonnés. Le travailleur Python le prend (envoye_le), l'envoie, puis note le bilan.
CREATE TABLE IF NOT EXISTS envois_push (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    evenement_id INT UNSIGNED NULL,
    titre VARCHAR(120) NOT NULL,
    texte VARCHAR(240) NOT NULL,
    lien VARCHAR(500) NOT NULL,
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    envoye_le DATETIME NULL,
    nb_recus INT UNSIGNED NOT NULL DEFAULT 0,
    nb_echecs INT UNSIGNED NOT NULL DEFAULT 0,
    KEY a_envoyer (envoye_le, id),
    UNIQUE KEY un_par_evenement (evenement_id),
    CONSTRAINT envoi_push_evenement FOREIGN KEY (evenement_id) REFERENCES evenements (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
