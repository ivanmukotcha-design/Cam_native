-- ================================================================
-- MIGRATION : Ajouter les colonnes de gestion des mots de passe temporaires
-- Date : <?= date('Y-m-d') ?>
-- ================================================================

-- Ajouter les colonnes temp_password et temp_password_created_at à la table users
ALTER TABLE users 
ADD COLUMN temp_password VARCHAR(255) DEFAULT NULL COMMENT 'Mot de passe temporaire en clair pour affichage admin' AFTER password_hash,
ADD COLUMN temp_password_created_at DATETIME DEFAULT NULL COMMENT 'Date de création du mot de passe temporaire' AFTER temp_password;

-- Vérification
SELECT 'Migration completed successfully!' AS status;
