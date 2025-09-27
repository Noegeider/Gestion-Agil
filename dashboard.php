<?php
// C:\xampp\htdocs\prestamos\dashboard.php
require_once __DIR__ . '/config/config.php';

$pdo = db();
$admin = current_admin();
if (!$admin) { die("No hay administrador en sesión."); }

// Resúmenes rápidos
$tot_pending = (int)$pdo->query("SELECT COUNT(*) c FROM loan_requests WHERE status='PENDING'")->fetch()['c'];
$tot_admins  = (int)$pdo->query("SELECT COUNT(*) c FROM admins WHERE status='ACTIVE'")->fetch()['c'];
$tot_equip   = (int)$pdo->query("SELECT COUNT(*) c FROM equipment")->fetch()['c'];

// Próximos préstamos aprobados (siguientes 5)
$upcoming = $pdo->query("
  SELECT lr.id, u.name AS user_name,
         COALESCE(lr.alt_equipment_id, lr.equipment_id) AS equipment_id,
         lr.requested_from, lr.requested_to
  FROM loan_requests lr
  JOIN users u ON u.id=lr.user_id
  WHERE lr.status='APPROVED' AND lr.requested_to >= NOW()
  ORDER BY lr.requested_from ASC
  LIMIT 5
")->fetchAll();

// Últimas acciones (bitácora)
$log = $pdo->query("
  SELECT a.name AS admin_name, lra.action, lra.details, lra.created_at, lra.loan_request_id
  FROM loan_request_actions lra
  JOIN admins a ON a.id=lra.admin_id
  ORDER BY lra.created_at DESC
  LIMIT 6
")->fetchAll();
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <title>Dashboard</title>
  <!-- Si accedes como http://localhost/prestamos/dashboard.php usa la ruta con /prestamos/ -->
  <link rel="stylesheet" href="/prestamos/styles.css">
</head>
<body>
<?php include __DIR__ . '/partials/sidebar.php'; ?>

<main class="main">
  <header class="topbar"><h1>Dashboard</h1></header>

  <div class="container">
    <?php if ($m=flash('ok')): ?><div class="card alert ok"><?=$m?></div><?php endif; ?>
    <?php if ($m=flash('err')): ?><div class="card alert err"><?=$m?></div><?php endif; ?>

    <!-- Tarjetas de resumen -->
    <section class="card">
      <h3>Resumen</h3>
      <div class="row">
        <div class="col">
          <div class="card" style="padding:16px">
            <h4 style="margin:0 0 6px">Solicitudes pendientes</h4>
            <div style="font-size:28px;font-weight:700"><?=$tot_pending?></div>
            <div class="muted" style="margin-top:6px">
              <a href="/prestamos/solicitudes.php">Ir a solicitudes</a>
            </div>
          </div>
        </div>
        <div class="col">
          <div class="card" style="padding:16px">
            <h4 style="margin:0 0 6px">Administradores activos</h4>
            <div style="font-size:28px;font-weight:700"><?=$tot_admins?></div>
            <div class="muted" style="margin-top:6px">
              <a href="/prestamos/administradores.php">Gestionar administradores</a>
            </div>
          </div>
        </div>
        <div class="col">
          <div class="card" style="padding:16px">
            <h4 style="margin:0 0 6px">Equipos registrados</h4>
            <div style="font-size:28px;font-weight:700"><?=$tot_equip?></div>
            <div class="muted" style="margin-top:6px">
              <a href="/prestamos/reportes.php">Ver reportes</a>
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- Próximos préstamos aprobados -->
    <section class="card">
      <h3>Próximos préstamos aprobados</h3>
      <table class="table">
        <thead>
          <tr><th>#</th><th>Usuario</th><th>Equipo (ID efectivo)</th><th>Desde</th><th>Hasta</th></tr>
        </thead>
        <tbody>
        <?php foreach($upcoming as $r): ?>
          <tr>
            <td><?=$r['id']?></td>
            <td><?=htmlspecialchars($r['user_name'])?></td>
            <td><?=$r['equipment_id']?></td>
            <td><?=$r['requested_from']?></td>
            <td><?=$r['requested_to']?></td>
          </tr>
        <?php endforeach; if (empty($upcoming)): ?>
          <tr><td colspan="5"><em>No hay préstamos próximos.</em></td></tr>
        <?php endif; ?>
        </tbody>
      </table>
      <div class="muted">Para más detalle, usa el módulo de <a href="/prestamos/reportes.php">Reportes</a>.</div>
    </section>

    <!-- Últimas acciones -->
    <section class="card">
      <h3>Actividad reciente</h3>
      <table class="table">
        <thead>
          <tr><th>Fecha</th><th>Acción</th><th>Admin</th><th>Solicitud</th><th>Detalle</th></tr>
        </thead>
        <tbody>
        <?php foreach($log as $row): ?>
          <tr>
            <td><?=$row['created_at']?></td>
            <td><span class="badge"><?=$row['action']?></span></td>
            <td><?=htmlspecialchars($row['admin_name'])?></td>
            <td>#<?=$row['loan_request_id']?></td>
            <td><?=htmlspecialchars($row['details'] ?? '-')?></td>
          </tr>
        <?php endforeach; if (empty($log)): ?>
          <tr><td colspan="5"><em>No hay actividad registrada.</em></td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </section>
  </div>
</main>
</body>
</html>
