-- ================================================================
-- CAM APPLICATION — SCHÉMA COMPLET DE BASE DE DONNÉES
-- MySQL 8.0+ | Encodage : utf8mb4
-- ================================================================

CREATE DATABASE IF NOT EXISTS cam_gestion
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE cam_gestion;

-- ---------------------------------------------------------------
-- TABLE : users
-- ---------------------------------------------------------------
CREATE TABLE users (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nom           VARCHAR(100) NOT NULL,
    post_nom      VARCHAR(100) NOT NULL,
    prenom        VARCHAR(100) NOT NULL,
    username      VARCHAR(100) NOT NULL UNIQUE COMMENT 'Généré automatiquement depuis prénom+nom',
    email         VARCHAR(150) NOT NULL UNIQUE,
    telephone     VARCHAR(25),
    adresse       VARCHAR(255),
    password_hash VARCHAR(255) NOT NULL COMMENT 'bcrypt via PHP uniquement',
    temp_password VARCHAR(255) DEFAULT NULL COMMENT 'Mot de passe temporaire en clair pour affichage admin',
    temp_password_created_at DATETIME DEFAULT NULL COMMENT 'Date de création du mot de passe temporaire',
    role          ENUM('admin','membre') NOT NULL DEFAULT 'membre',
    statut        ENUM('actif','inactif','suspendu') NOT NULL DEFAULT 'actif',
    parrain_id    INT UNSIGNED DEFAULT NULL,
    cycle_actuel  INT UNSIGNED NOT NULL DEFAULT 1,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at    DATETIME DEFAULT NULL,
    FOREIGN KEY (parrain_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_role_statut (role, statut),
    INDEX idx_parrain (parrain_id),
    INDEX idx_username (username)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------
-- TABLE : configurations
-- ---------------------------------------------------------------
CREATE TABLE configurations (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    cle         VARCHAR(100) NOT NULL UNIQUE,
    valeur      VARCHAR(255) NOT NULL,
    description VARCHAR(255),
    type        ENUM('string','integer','decimal','boolean') NOT NULL DEFAULT 'string',
    updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ---------------------------------------------------------------
-- TABLE : adhesions
-- ---------------------------------------------------------------
CREATE TABLE adhesions (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    membre_id           INT UNSIGNED NOT NULL,
    parrain_id          INT UNSIGNED DEFAULT NULL,
    cycle               INT UNSIGNED NOT NULL DEFAULT 1,
    montant_cotisation  DECIMAL(12,2) NOT NULL,
    statut_paiement     ENUM('en_attente','paye','annule') NOT NULL DEFAULT 'paye',
    date_adhesion       DATE NOT NULL,
    date_paiement       DATE DEFAULT NULL,
    notes               TEXT,
    created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (membre_id)  REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (parrain_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_parrain_cycle (parrain_id, cycle)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------
-- TABLE : parrainages
-- ---------------------------------------------------------------
CREATE TABLE parrainages (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    parrain_id       INT UNSIGNED NOT NULL,
    filleul_id       INT UNSIGNED NOT NULL,
    cycle            INT UNSIGNED NOT NULL,
    type             ENUM('avec_gain','sans_gain') NOT NULL DEFAULT 'avec_gain',
    statut           ENUM('actif','cycle_complete','invalide') NOT NULL DEFAULT 'actif',
    position         TINYINT UNSIGNED NOT NULL COMMENT '1 à 15',
    date_parrainage  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_filleul_cycle (filleul_id, cycle),
    FOREIGN KEY (parrain_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (filleul_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_parrain_cycle_statut (parrain_id, cycle, statut)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------
-- TABLE : gains
-- ---------------------------------------------------------------
CREATE TABLE gains (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    membre_id        INT UNSIGNED NOT NULL,
    adhesion_id      INT UNSIGNED DEFAULT NULL,
    parrainage_id    INT UNSIGNED DEFAULT NULL,
    montant          DECIMAL(12,2) NOT NULL,
    pourcentage      DECIMAL(5,2)  NOT NULL,
    cycle            INT UNSIGNED NOT NULL,
    statut           ENUM('en_attente','valide','paye','annule') NOT NULL DEFAULT 'en_attente',
    valide_par       INT UNSIGNED DEFAULT NULL,
    date_calcul      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    date_validation  DATETIME DEFAULT NULL,
    date_paiement    DATETIME DEFAULT NULL,
    notes_admin      TEXT,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (membre_id)    REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (adhesion_id)  REFERENCES adhesions(id) ON DELETE SET NULL,
    FOREIGN KEY (parrainage_id) REFERENCES parrainages(id) ON DELETE SET NULL,
    FOREIGN KEY (valide_par)   REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_membre_statut (membre_id, statut),
    INDEX idx_statut_cycle (statut, cycle)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------
-- TABLE : produits
-- ---------------------------------------------------------------
CREATE TABLE produits (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code          VARCHAR(30) NOT NULL UNIQUE,
    designation   VARCHAR(200) NOT NULL,
    unite         VARCHAR(30) NOT NULL DEFAULT 'pièce',
    prix_unitaire DECIMAL(12,2) NOT NULL,
    stock_actuel  INT NOT NULL DEFAULT 0,
    stock_minimum INT NOT NULL DEFAULT 10,
    actif         TINYINT(1) NOT NULL DEFAULT 1,
    description   TEXT,
    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at    DATETIME DEFAULT NULL,
    INDEX idx_actif_stock (actif, stock_actuel)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------
-- TABLE : mouvements_stock
-- ---------------------------------------------------------------
CREATE TABLE mouvements_stock (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    produit_id      INT UNSIGNED NOT NULL,
    type            ENUM('entree','sortie','ajustement') NOT NULL,
    quantite        INT NOT NULL,
    stock_avant     INT NOT NULL,
    stock_apres     INT NOT NULL,
    reference       VARCHAR(100),
    motif           VARCHAR(255),
    effectue_par    INT UNSIGNED NOT NULL,
    date_mouvement  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (produit_id)   REFERENCES produits(id) ON DELETE CASCADE,
    FOREIGN KEY (effectue_par) REFERENCES users(id),
    INDEX idx_produit_date (produit_id, date_mouvement)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------
-- TABLE : ventes
-- ---------------------------------------------------------------
CREATE TABLE ventes (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    numero       VARCHAR(50) NOT NULL UNIQUE,
    client_id    INT UNSIGNED DEFAULT NULL,
    client_nom   VARCHAR(150),
    montant_brut DECIMAL(12,2) NOT NULL,
    reduction    DECIMAL(12,2) NOT NULL DEFAULT 0,
    montant_net  DECIMAL(12,2) NOT NULL,
    statut       ENUM('confirmee','annulee') NOT NULL DEFAULT 'confirmee',
    vendu_par    INT UNSIGNED NOT NULL,
    date_vente   DATE NOT NULL,
    notes        TEXT,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (client_id)  REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY (vendu_par)  REFERENCES users(id),
    INDEX idx_statut_date (statut, date_vente)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------
-- TABLE : vente_lignes
-- ---------------------------------------------------------------
CREATE TABLE vente_lignes (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    vente_id       INT UNSIGNED NOT NULL,
    produit_id     INT UNSIGNED NOT NULL,
    quantite       INT NOT NULL,
    prix_unitaire  DECIMAL(12,2) NOT NULL,
    total_ligne    DECIMAL(12,2) NOT NULL,
    FOREIGN KEY (vente_id)   REFERENCES ventes(id) ON DELETE CASCADE,
    FOREIGN KEY (produit_id) REFERENCES produits(id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------
-- TABLE : credits
-- ---------------------------------------------------------------
CREATE TABLE credits (
    id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    beneficiaire_id    INT UNSIGNED NOT NULL,
    reference          VARCHAR(50) NOT NULL UNIQUE,
    montant_principal  DECIMAL(12,2) NOT NULL,
    taux_interet       DECIMAL(5,2)  NOT NULL,
    montant_total_du   DECIMAL(12,2) NOT NULL,
    montant_rembourse  DECIMAL(12,2) NOT NULL DEFAULT 0,
    date_debut         DATE NOT NULL,
    date_fin_prevue    DATE NOT NULL,
    date_fin_reelle    DATE DEFAULT NULL,
    hypotheque         VARCHAR(255),
    statut             ENUM('actif','rembourse','defaut','annule') NOT NULL DEFAULT 'actif',
    attribue_par       INT UNSIGNED NOT NULL,
    notes              TEXT,
    created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (beneficiaire_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (attribue_par)    REFERENCES users(id),
    INDEX idx_beneficiaire_statut (beneficiaire_id, statut)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------
-- TABLE : remboursements
-- ---------------------------------------------------------------
CREATE TABLE remboursements (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    credit_id           INT UNSIGNED NOT NULL,
    montant             DECIMAL(12,2) NOT NULL,
    date_remboursement  DATE NOT NULL,
    mode_paiement       VARCHAR(30) NOT NULL DEFAULT 'espèces',
    reference_paiement  VARCHAR(100),
    enregistre_par      INT UNSIGNED NOT NULL,
    notes               TEXT,
    created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (credit_id)       REFERENCES credits(id) ON DELETE CASCADE,
    FOREIGN KEY (enregistre_par)  REFERENCES users(id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------
-- TABLE : transactions (comptabilité générale)
-- ---------------------------------------------------------------
CREATE TABLE transactions (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    type                ENUM('entree','sortie') NOT NULL,
    categorie           ENUM('cotisation','gain_parrain','vente_tole','credit_octroi','remboursement','autre') NOT NULL,
    montant             DECIMAL(12,2) NOT NULL,
    description         VARCHAR(255) NOT NULL,
    reference_externe   VARCHAR(50),
    table_reference     VARCHAR(50),
    effectue_par        INT UNSIGNED DEFAULT NULL,
    date_transaction    DATE NOT NULL,
    created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (effectue_par) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_type_cat_date (type, categorie, date_transaction),
    INDEX idx_date (date_transaction)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------
-- TABLE : activity_logs
-- ---------------------------------------------------------------
CREATE TABLE activity_logs (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id          INT UNSIGNED DEFAULT NULL,
    action           VARCHAR(100) NOT NULL,
    table_concernee  VARCHAR(50),
    record_id        INT UNSIGNED,
    details          TEXT COMMENT 'JSON des données modifiées',
    ip_address       VARCHAR(45),
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_user_date (user_id, created_at)
) ENGINE=InnoDB;

-- ================================================================
-- DONNÉES INITIALES
-- ================================================================

-- Configurations système
INSERT INTO configurations (cle, valeur, description, type) VALUES
('cotisation_fixe',         '5000',  'Montant fixe de cotisation en FC',            'decimal'),
('pourcentage_gain_parrain','20.00', 'Pourcentage du gain du parrain sur cotisation',   'decimal'),
('max_filleuls_par_cycle',  '15',    'Nombre maximum de filleuls par cycle',            'integer'),
('nom_entreprise',          'CAM',   'Nom de l\'entreprise',                            'string');

-- Administrateur par défaut
-- Hash généré via PHP : password_hash('Admin@2024!', PASSWORD_BCRYPT, ['cost' => 12])
INSERT INTO users (nom, post_nom, prenom, username, email, password_hash, role, statut, cycle_actuel) VALUES
('Admin', 'Système', 'Principal', 'admin.systeme', 'admin@cam.com',
 '$2y$12$nNeUmoDxpQy1O77X24hvR.sWIZ5zK.HgPFQ1HAnz4Pee1OajB9In2',
 'admin', 'actif', 1);

-- Membre de test
-- Mot de passe : Membre@2024!
INSERT INTO users (nom, post_nom, prenom, username, email, password_hash, role, statut, cycle_actuel) VALUES
('Dupont', '', 'Jean', 'jean.dupont', 'jean.dupont@cam.com',
 '$2y$12$w61cdvngLMQk0aMdnBIIkuMfis2atVeXY9GeFbnfr.GnLTas.MZ/y',
 'membre', 'actif', 1);

-- Produits exemples
INSERT INTO produits (code, designation, unite, prix_unitaire, stock_actuel, stock_minimum) VALUES
('TG2M', 'Tôle galvanisée 2m',  'pièce', 15000, 142, 20),
('TG3M', 'Tôle galvanisée 3m',  'pièce', 20000,   8, 15),
('TO2M', 'Tôle ondulée 2m',     'pièce', 12000,  67, 20),
('TL2M', 'Tôle laquée 2m',      'pièce', 18000,  12, 15);
