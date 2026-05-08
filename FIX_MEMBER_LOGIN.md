# FIX: Problème de connexion après création d'un nouveau membre

## 🔴 Problème identifié

Quand un administrateur crée un nouveau membre:
1. Un mot de passe est **affiché** à l'écran
2. Ce mot de passe est donné au nouveau membre
3. **MAIS** quand le membre essaie de se connecter, il reçoit: `"Identifiant ou mot de passe incorrect"`

### 🔍 Cause racine

Le mot de passe affiché à l'admin n'était **PAS** le même que celui stocké en base de données!

**Voici pourquoi:**

1. **Avant la correction**, le formulaire dépendait du JavaScript (AJAX) pour générer le mot de passe
   ```javascript
   // Au chargement de la page
   document.addEventListener('DOMContentLoaded', async function() {
       await regeneratePassword();  // Requête AJAX
   });
   ```

2. Si la requête AJAX **échouait silencieusement**, le champ restait vide
3. Quand le formulaire était soumis avec un champ vide:
   ```php
   if (empty($data['password'])) {
       $data['password'] = generate_random_password(12);  // ← NOUVEAU pwd généré!
   }
   ```
4. **Divergence:**
   - Admin voit et donne le 1er mot de passe (celui du JavaScript/AJAX)
   - Base de données a le 2e mot de passe (celui du fallback PHP)
   - Connexion = ÉCHOUÉE

## ✅ Solution implémentée

### Changement: Générer le mot de passe côté **serveur (PHP)** au lieu du JavaScript

**Avant:**
```php
// Aucune génération ici - dépend du JavaScript
$action = $_GET['action'] ?? 'liste';

// ...formulaire affichage...
```

```javascript
// Génération JavaScript qui peut échouer
document.addEventListener('DOMContentLoaded', async function() {
    await regeneratePassword();  // AJAX - peut échouer!
});
```

**Après:**
```php
// ✅ Génération côté serveur AVANT d'afficher le formulaire
$initial_password = generate_random_password(12);

// ...formulaire utilise cette valeur...
```

```html
<!-- ✅ Le champ est pré-rempli avec la vraie valeur -->
<input type="text" name="password" ... value="<?= htmlspecialchars($initial_password) ?>" readonly>
```

```javascript
// ✅ Pas de génération au chargement - le champ est déjà rempli
// Le bouton "Régénérer" utilise toujours l'AJAX optionnellement
```

### Fichier modifié

**[pages/admin/membres.php](pages/admin/membres.php)**

#### Change 1: Génération du mot de passe côté serveur
```php
// ── Génération du mot de passe INITIAL (côté serveur) ─────────────
// FIX: Générer le mot de passe côté serveur au lieu du JavaScript
// pour éviter les problèmes de synchronisation AJAX
$initial_password = generate_random_password(12);
```

#### Change 2: Pré-remplissage du formulaire
```html
<input type="text" name="password" ... value="<?= htmlspecialchars($initial_password) ?>" readonly>
```

#### Change 3: Trim du mot de passe pour éviter les espaces
```php
'password' => trim($_POST['password'] ?? ''),  // FIX: trim() en plus pour sécurité
```

#### Change 4: Suppression de la génération AJAX au chargement
```javascript
// FIX: Le mot de passe est maintenant généré côté serveur (PHP)
// Ne plus faire de requête AJAX au chargement - évite les race conditions
// Le champ est déjà pré-rempli avec <?= htmlspecialchars($initial_password) ?>
// Le bouton "Régénérer" permettra de générer un nouveau si nécessaire
```

## 🧪 Vérification

Un script de test a été créé: **[TEST_MEMBER_LOGIN_FIX.php](TEST_MEMBER_LOGIN_FIX.php)**

```bash
# Pour exécuter le test:
php TEST_MEMBER_LOGIN_FIX.php
```

Le test vérifie que:
1. ✅ Un mot de passe est généré côté serveur
2. ✅ Un membre est créé avec ce mot de passe
3. ✅ Le mot de passe hashé en base correspond au mot de passe généré
4. ✅ L'utilisateur peut se connecter avec ce mot de passe

## 🎯 Résultat

Désormais:
- ✅ Le mot de passe affiché = mot de passe stocké
- ✅ Les utilisateurs peuvent se connecter correctement
- ✅ Pas de dépendance sur AJAX au chargement de la page
- ✅ Sécurité renforcée (génération côté serveur, trim, logs)

---

**Date du fix:** 2026-05-08  
**Fichiers modifiés:** 
- `pages/admin/membres.php` (corrections de la génération et du formulaire)

**Tests:**
- `TEST_MEMBER_LOGIN_FIX.php` (nouveau test de vérification)
