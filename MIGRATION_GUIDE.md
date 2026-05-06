# Guide d'activation - Fonctionnalité Mots de passe temporaires

## Description
Cette mise à jour permet aux administrateurs de voir et gérer les mots de passe temporaires des membres à partir de la page de détail du membre.

## Fichiers modifiés
- `database.sql` - Ajout des colonnes `temp_password` et `temp_password_created_at`
- `pages/admin/membre_detail.php` - Interface améliorée pour afficher les mots de passe temporaires
- `migrations/001_add_temp_password.sql` - Script de migration pour les bases de données existantes

## Installation

### 1. Pour une nouvelle installation
Si vous installez CAM pour la première fois, exécutez simplement :
```sql
SOURCE database.sql;
```

### 2. Pour une installation existante
Si vous avez déjà une base de données, exécutez le script de migration :

```bash
mysql -u root -p cam_gestion < migrations/001_add_temp_password.sql
```

Ou dans phpMyAdmin :
1. Ouvrez votre base de données `cam_gestion`
2. Allez à l'onglet "Importer"
3. Sélectionnez le fichier `migrations/001_add_temp_password.sql`
4. Cliquez sur "Exécuter"

## Utilisation

### Interface administrateur
1. Accédez à la page de détail d'un membre via `pages/admin/membres.php`
2. Cliquez sur le bouton "Générer un mot de passe" dans la section "Accès au compte"
3. Un mot de passe temporaire est généré et affiché
4. Utilisez le bouton "Afficher/Masquer" <i class="fas fa-eye"></i> pour voir/cacher le mot de passe
5. Cliquez sur "Copier" pour copier le mot de passe dans le presse-papiers

### Fonctionnalités
- **Génération** : Créez un nouveau mot de passe temporaire à tout moment
- **Affichage** : Affichez et masquez le mot de passe avec le bouton œil
- **Copie** : Copiez rapidement le mot de passe pour le partager
- **Historique** : Voyez la date et l'heure de création du mot de passe
- **Sécurité** : Les mots de passe sont hachés en bcrypt, seul l'admin voit le clair

## Détails techniques

### Colonnes ajoutées
```sql
temp_password VARCHAR(255) DEFAULT NULL 
  -- Stocke le mot de passe en clair pour l'affichage admin
  
temp_password_created_at DATETIME DEFAULT NULL 
  -- Enregistre quand le mot de passe temporaire a été créé
```

### Sécurité
- Les mots de passe réels restent hachés avec bcrypt
- Seul l'administrateur peut voir les mots de passe temporaires
- Les mots de passe temporaires sont remplacés lors de chaque réinitialisation

## Support
Pour toute question ou problème, consultez la documentation ou contactez l'support.
