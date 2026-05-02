<?php
function layout_admin_header(string $title = 'Dashboard', string $pageTitle = ''): void {
    $user    = current_user();
    $initials = $user ? strtoupper(mb_substr($user['prenom'],0,1).mb_substr($user['nom'],0,1)) : 'AD';
    $flash   = get_flash();
    $pendingGains = (int)(db()->query("SELECT COUNT(*) FROM gains WHERE statut = 'en_attente'")->fetchColumn());
    $alertStock   = (int)(db()->query("SELECT COUNT(*) FROM produits WHERE actif = 1 AND stock_actuel <= stock_minimum AND deleted_at IS NULL")->fetchColumn());
    $pageTitle = $pageTitle ?: $title;
    $base = APP_URL;
    $self = $_SERVER['PHP_SELF'];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<meta name="csrf-token" content="<?= htmlspecialchars(csrf_token()) ?>">
<title>CAM — <?= htmlspecialchars($title) ?></title>
<link href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.2/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
<style>
:root{--sw:240px;--th:56px;--sbg:#1a2236;}
body{background:#f3f4f6;font-size:14px;}
#sidebar{position:fixed;top:0;left:0;width:var(--sw);height:100vh;background:var(--sbg);overflow-y:auto;z-index:100;display:flex;flex-direction:column;}
.sb-logo{padding:20px;border-bottom:1px solid rgba(255,255,255,.08);}
.sb-logo .brand{font-size:22px;font-weight:800;color:#fff;letter-spacing:1px;}
.sb-logo .sub{font-size:11px;color:rgba(255,255,255,.35);margin-top:2px;}
.nav-lbl{font-size:10px;font-weight:700;color:rgba(255,255,255,.3);padding:14px 18px 6px;letter-spacing:1.2px;text-transform:uppercase;}
.sb-link{display:flex;align-items:center;gap:10px;padding:9px 18px;font-size:13px;color:rgba(255,255,255,.6);text-decoration:none;border-left:3px solid transparent;transition:all .15s;}
.sb-link:hover{color:rgba(255,255,255,.9);background:rgba(255,255,255,.06);}
.sb-link.active{color:#fff;background:rgba(37,99,235,.2);border-left-color:#2563eb;}
.sb-link i{width:16px;text-align:center;font-size:13px;}
.sb-footer{margin-top:auto;padding:14px 18px;border-top:1px solid rgba(255,255,255,.08);}
#main{margin-left:var(--sw);min-height:100vh;display:flex;flex-direction:column;}
#topbar{position:sticky;top:0;z-index:50;height:var(--th);background:#fff;border-bottom:1px solid #e5e7eb;display:flex;align-items:center;justify-content:space-between;padding:0 24px;box-shadow:0 1px 3px rgba(0,0,0,.06);}
#topbar h1{font-size:16px;font-weight:600;margin:0;}
.content{padding:24px;flex:1;}
.stat-card{border:1px solid #e5e7eb;border-radius:12px;background:#fff;padding:18px 20px;}
.stat-label{font-size:11px;color:#6b7280;font-weight:600;text-transform:uppercase;letter-spacing:.5px;}
.stat-value{font-size:26px;font-weight:800;line-height:1.2;margin-top:4px;}
.table thead th{font-size:11px;font-weight:700;color:#6b7280;text-transform:uppercase;letter-spacing:.5px;background:#f9fafb;border-bottom:2px solid #e5e7eb;}
.table tbody td{font-size:13px;vertical-align:middle;}
.bdg{font-size:11px;font-weight:600;padding:3px 9px;border-radius:20px;display:inline-flex;align-items:center;gap:3px;}
.bdg-green{background:#dcfce7;color:#16a34a;}
.bdg-blue{background:#dbeafe;color:#2563eb;}
.bdg-orange{background:#fef3c7;color:#d97706;}
.bdg-red{background:#fee2e2;color:#dc2626;}
.bdg-gray{background:#f3f4f6;color:#6b7280;}
.uname{background:#f3f4f6;border:1px solid #e5e7eb;padding:2px 8px;border-radius:5px;font-family:monospace;font-size:12px;color:#2563eb;font-weight:600;letter-spacing:.3px;}
.av{width:32px;height:32px;border-radius:50%;background:#dbeafe;display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:700;color:#2563eb;flex-shrink:0;}
.modal-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:1050;align-items:center;justify-content:center;}
.modal-overlay.open{display:flex;}
.modal-box{background:#fff;border-radius:14px;padding:28px;width:100%;max-width:500px;margin:16px;}
@media(max-width:768px){#sidebar{width:0;}#main{margin-left:0;}}
</style>
</head>
<body>
<aside id="sidebar">
  <div class="sb-logo"><div class="brand">CAM</div><div class="sub">Gestion d'entreprise</div></div>
  <nav style="flex:1">
    <div class="nav-lbl">Principal</div>
    <a href="<?= $base ?>/pages/admin/dashboard.php" class="sb-link <?= strpos($self,'dashboard')!==false?'active':'' ?>"><i class="fas fa-th-large"></i> Tableau de bord</a>
    <a href="<?= $base ?>/pages/admin/membres.php"   class="sb-link <?= strpos($self,'membres')!==false?'active':'' ?>"><i class="fas fa-users"></i> Membres</a>
    <div class="nav-lbl">Finance</div>
    <a href="<?= $base ?>/pages/admin/gains.php" class="sb-link <?= strpos($self,'gains')!==false?'active':'' ?>">
      <i class="fas fa-hand-holding-dollar"></i> Gains
      <?php if($pendingGains>0): ?><span class="badge bg-danger ms-auto" style="font-size:10px"><?= $pendingGains ?></span><?php endif; ?>
    </a>
    <a href="<?= $base ?>/pages/admin/stock.php" class="sb-link <?= strpos($self,'stock')!==false?'active':'' ?>">
      <i class="fas fa-boxes-stacked"></i> Stock
      <?php if($alertStock>0): ?><span class="badge bg-warning ms-auto text-dark" style="font-size:10px"><?= $alertStock ?></span><?php endif; ?>
    </a>
    <a href="<?= $base ?>/pages/admin/credits.php"  class="sb-link <?= strpos($self,'credits')!==false?'active':'' ?>"><i class="fas fa-credit-card"></i> Crédits</a>
    <div class="nav-lbl">Rapports et Configuration</div>
    <a href="<?= $base ?>/pages/admin/rapports.php" class="sb-link <?= strpos($self,'rapports')!==false?'active':'' ?>"><i class="fas fa-file-chart-column"></i> Rapports</a>
    <a href="<?= $base ?>/pages/admin/parametres.php" class="sb-link <?= strpos($self,'parametres')!==false?'active':'' ?>"><i class="fas fa-cog"></i> Paramètres</a>
  </nav>
  <div class="sb-footer">
    <div class="d-flex align-items-center gap-2 mb-2">
      <div class="av"><?= htmlspecialchars($initials) ?></div>
      <div>
        <div style="font-size:12px;color:rgba(255,255,255,.8);font-weight:500"><?= htmlspecialchars(($user['prenom']??'').' '.($user['nom']??'')) ?></div>
        <div style="font-size:10px;color:rgba(255,255,255,.35)">Administrateur</div>
      </div>
    </div>
    <a href="<?= $base ?>/logout.php" style="font-size:12px;color:rgba(255,255,255,.4);text-decoration:none"><i class="fas fa-sign-out-alt"></i> Déconnexion</a>
  </div>
</aside>
<div id="main">
  <header id="topbar">
    <h1><?= htmlspecialchars($pageTitle) ?></h1>
    <div class="d-flex align-items-center gap-3">
      <span style="font-size:12px;color:#6b7280"><?= date('d/m/Y') ?></span>
      <div class="av"><?= htmlspecialchars($initials) ?></div>
    </div>
  </header>
  <main class="content">
<?php foreach($flash as $type=>$msg): ?>
  <div class="alert alert-<?= $type==='success'?'success':($type==='error'?'danger':'warning') ?> alert-dismissible fade show">
    <i class="fas fa-<?= $type==='success'?'check-circle':'exclamation-circle' ?>"></i> <?= htmlspecialchars($msg) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
  </div>
<?php endforeach; ?>
<?php
}

function layout_admin_footer(): void { ?>
  </main>
</div>
<script src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.2/js/bootstrap.bundle.min.js"></script>
</body></html>
<?php }
