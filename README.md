# CAM — Application de Gestion d'Entreprise
### PHP Natif + Bootstrap 5 + MySQL — Sans framework

---

## ✨ Fonctionnalité clé : Génération automatique du username

Lors de l'enregistrement d'un membre, le système génère automatiquement
son **nom d'utilisateur** à partir du prénom, nom et post-nom.

### Règle de génération

```
username = prenom.nom
```

**Exemples :**

| Prénom      | Nom       | Post-nom | Username généré        |
|-------------|-----------|----------|------------------------|
| Jean-Pierre | MBUYAMBA  | KAPANGA  | `jeanpierre.mbuyamba`  |
| Aminata     | KONÉ      | DIALLO   | `aminata.kone`         |
| Évariste    | TRÉFOUËL  | DUPONT   | `evariste.trefouel`    |

**Gestion des collisions :**
1. `jean.dupont` — pris ?
2. → Essai `jean.dupont.martin` (avec post-nom)
3. → Encore pris ? → `jean.dupont2`, `jean.dupont3`…

### Prévisualisation en temps réel

Dans le formulaire de création, dès que les 3 champs (nom, post-nom, prénom)
sont remplis, le username est **prévisualisé instantanément** via AJAX.

### Connexion flexible

Les utilisateurs peuvent se connecter avec :
- Leur **email** : `aminata.kone@exemple.com`
- Leur **username** : `aminata.kone`

---

## 🚀 Installation rapide

### 1. Prérequis

- PHP 8.1+ avec extensions : `pdo_mysql`, `mbstring`, `intl` (recommandé)
- MySQL 8.0+
- Serveur web : Apache (recommandé) ou Nginx

### 2. Importer la base de données

```bash
mysql -u root -p < database.sql
```

Ou via phpMyAdmin : importer le fichier `database.sql`.

### 3. Configurer la connexion

Éditer `config/config.php` :

```php
define('DB_HOST', 'localhost');
define('DB_NAME', 'cam_gestion');
define('DB_USER', 'root');
define('DB_PASS', 'votre_mot_de_passe');
define('APP_URL', 'http://localhost/cam-native');  // ← adapter selon votre config
```

### 4. Configurer Apache (si nécessaire)

Placer le dossier dans `htdocs/` (XAMPP) ou `www/` (WAMP) :

```
C:/xampp/htdocs/cam-native/
```

Ou créer un VirtualHost :

```apache
<VirtualHost *:80>
    ServerName cam.local
    DocumentRoot /var/www/cam-native
    <Directory /var/www/cam-native>
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```

### 5. Accéder à l'application

```
http://localhost/cam-native/
```

---

## 🔐 Compte administrateur par défaut

| Champ    | Valeur           |
|----------|------------------|
| Email    | `admin@cam.com`  |
| Username | `admin.systeme`  |
| Mot de passe | `Admin@2024!` |

> ⚠️ **Changez ce mot de passe après la première connexion !**

---

## 📁 Structure du projet

```
cam-native/
│
├── index.php                          ← Page de connexion
├── logout.php                         ← Déconnexion
├── database.sql                       ← Schéma BDD + données initiales
├── README.md
│
├── config/
│   └── config.php                     ← Config BDD, helpers, auth, pagination
│
├── includes/
│   ├── layout_admin.php               ← Layout sidebar + topbar admin (Bootstrap)
│   ├── username_generator.php         ← ⭐ Génération automatique du username
│   └── parrainage_service.php         ← Logique métier parrainage & gains
│
└── pages/
    ├── admin/
    │   ├── dashboard.php              ← Tableau de bord admin
    │   ├── membres.php                ← Liste + création membre (avec preview username AJAX)
    │   ├── membre_detail.php          ← Fiche détaillée d'un membre
    │   ├── membre_action.php          ← Actions POST (toggle statut…)
    │   ├── gains.php                  ← Gestion gains (valider / payer en lot)
    │   ├── stock.php                  ← Stock tôles (produits, entrées, ventes)
    │   ├── credits.php                ← Crédits (octroi + remboursements)
    │   └── rapports.php               ← Rapports par période (imprimables)
    │
    └── membre/
        └── dashboard.php              ← Tableau de bord membre
```

---

## 🗄️ Base de données (13 tables)

```
users                ← Membres & admins (avec champ username)
  ├── parrainages    ← Liens parrain ↔ filleul par cycle
  ├── adhesions      ← Cotisations d'adhésion
  ├── gains          ← Gains calculés pour les parrains
  └── credits
        └── remboursements

produits
  ├── mouvements_stock
  └── vente_lignes
        └── ventes

transactions         ← Comptabilité générale (entrées/sorties)
configurations       ← Paramètres système modifiables
activity_logs        ← Journal des actions
```

---

## ⚙️ Paramètres système (table `configurations`)

| Clé                        | Défaut   | Description                                  |
|----------------------------|----------|----------------------------------------------|
| `cotisation_fixe`          | `5000`   | Montant FC à payer à l'adhésion            |
| `pourcentage_gain_parrain` | `20.00`  | % du gain du parrain sur chaque cotisation   |
| `max_filleuls_par_cycle`   | `15`     | Nombre maximum de filleuls par cycle         |
| `nom_entreprise`           | `CAM`    | Nom affiché dans l'application               |

Ces valeurs sont lues dynamiquement via `config_val('cle')`.

---

## 🔁 Logique du parrainage

```
1. Admin remplit le formulaire (nom, post-nom, prénom → username généré)
2. Sélection optionnelle d'un parrain
3. Si parrain sélectionné :
   a. Vérification cycle non complet (< 15 filleuls avec gain)
   b. Création lien parrainage
   c. Calcul automatique du gain = cotisation × pourcentage
   d. Si 15 filleuls atteints → clôture cycle + démarrage cycle N+1
4. Cotisation enregistrée en transaction comptable
5. Admin valide puis paie les gains manuellement
```

---

## 🛡️ Sécurité

- ✅ Mots de passe hashés avec `password_hash()` PHP (`BCRYPT`, coût 12)
- ✅ **Jamais de hash dans SQL** — traitement 100% PHP
- ✅ Protection CSRF sur tous les formulaires POST (`csrf_field()`)
- ✅ Contrôle d'accès par rôle (`require_admin()` / `require_membre()`)
- ✅ Transactions PDO sur les opérations critiques (`beginTransaction`)
- ✅ `FOR UPDATE` sur le stock (évite les ventes en double)
- ✅ Échappement systématique via `h()` (wrapper `htmlspecialchars`)
- ✅ Requêtes préparées PDO (protection injection SQL)
- ✅ Journal d'activité (`activity_logs`) sur toutes les actions
- ✅ Comptes suspendus bloqués à la connexion

---

## 📋 Pages disponibles

### Admin (`/pages/admin/`)

| Page             | Description                                      |
|------------------|--------------------------------------------------|
| `dashboard.php`  | Vue d'ensemble : stats, alertes, résumés         |
| `membres.php`    | Liste + création (username en temps réel)        |
| `membre_detail.php` | Fiche : filleuls, gains, crédits, cycle       |
| `gains.php`      | Valider / payer des gains en lot                 |
| `stock.php`      | Produits, entrées stock, ventes multi-lignes     |
| `credits.php`    | Octroi + remboursement des crédits               |
| `rapports.php`   | Rapports période : parrainage, compta, stock, crédits |

### Membre (`/pages/membre/`)

| Page             | Description                                      |
|------------------|--------------------------------------------------|
| `dashboard.php`  | Cycle, filleuls directs, historique gains        |

---

## 🔧 Fonctions utilitaires clés (`config/config.php`)

```php
db()                    // Connexion PDO singleton
h($val)                 // htmlspecialchars — toujours utiliser pour l'affichage
csrf_field()            // <input hidden> CSRF
csrf_verify()           // Vérifie le token CSRF (die si invalide)
redirect($url)          // Redirection + exit
fmt_money($n)           // "1 500 000 FC"
fmt_date($str)          // "25/12/2024"
fmt_datetime($str)      // "25/12/2024 14:30"
config_val($cle)        // Lire une configuration depuis la BDD
flash($type, $msg)      // Ajouter un message flash en session
get_flash()             // Récupérer et vider les messages flash
paginate($sql, $params, $page, $perPage)  // Pagination universelle
pagination_links(...)   // HTML Bootstrap pour les liens de page
log_action(...)         // Écrire dans activity_logs
nb_filleuls_cycle($id, $cycle)  // Compte les filleuls d'un cycle
cycle_est_complet($id, $cycle)  // Boolean : cycle plein ?
gains_en_attente($id)   // Somme des gains non payés
gains_payes($id)        // Somme des gains payés
```

---

## 💡 Extension & personnalisation

Pour ajouter un nouveau module :

1. Créer `pages/admin/nouveau_module.php`
2. Inclure `config/config.php` en haut
3. Appeler `require_admin()` pour sécuriser
4. Appeler `layout_admin_header('Titre')` et `layout_admin_footer()` pour le layout
5. Ajouter le lien dans `includes/layout_admin.php`

---

## 📞 Support

Application développée pour **CAM** — 100% PHP natif, sans framework,
déployable sur n'importe quel hébergement avec PHP 8.1+ et MySQL.
