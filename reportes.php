<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/config/config.php';

$pdo = db();
$admin = current_admin();
if (!$admin) { die("No hay administrador en sesión o no existe un admin ACTIVE."); }

/* ========== FILTROS (POST -> sesión) ========== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'run_report') {
  $_SESSION['report_filters'] = [
    'from' => $_POST['from'] ?? '',
    'to' => $_POST['to'] ?? '',
    'user_id' => $_POST['user_id'] ?? '',
    'equipment_id' => $_POST['equipment_id'] ?? '',
    'status' => $_POST['status'] ?? '',
  ];
  header("Location: ".$_SERVER['PHP_SELF']); exit;
}

$filters = $_SESSION['report_filters'] ?? ['from'=>'','to'=>'','user_id'=>'','equipment_id'=>'','status'=>''];

/* ========== CONSULTA CON FILTROS ========== */
$sql = "SELECT lr.id, u.name AS user_name, COALESCE(lr.alt_equipment_id, lr.equipment_id) AS equipment_id,
               lr.status, lr.requested_from, lr.requested_to, a.name AS decided_by, lr.decided_at
        FROM loan_requests lr
        LEFT JOIN admins a ON a.id=lr.decided_by_admin_id
        JOIN users u ON u.id=lr.user_id
        WHERE 1=1";
$params = [];
if ($filters['from']) { $sql .= " AND lr.requested_from >= ?"; $params[] = $filters['from']; }
if ($filters['to'])   { $sql .= " AND lr.requested_to   <= ?"; $params[] = $filters['to']; }
if ($filters['user_id']) { $sql .= " AND lr.user_id = ?"; $params[] = (int)$filters['user_id']; }
if ($filters['equipment_id']) { $sql .= " AND COALESCE(lr.alt_equipment_id, lr.equipment_id)=?"; $params[] = (int)$filters['equipment_id']; }
if ($filters['status']) { $sql .= " AND lr.status = ?"; $params[] = $filters['status']; }
$sql .= " ORDER BY lr.requested_from DESC";

$st = $pdo->prepare($sql);
$st->execute($params);
$rows = $st->fetchAll();
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <title>Reportes</title>
  <link rel="stylesheet" href="/prestamos/styles.css">
</head>
<body>
<?php
$sidebarCandidates = [
  __DIR__ . '/partials/sidebar.php',
  __DIR__ . '/sidebar.php',
  __DIR__ . '/views/sidebar.php',
];
$included = false; foreach ($sidebarCandidates as $p) { if (file_exists($p)) { include $p; $included = true; break; } }
if (!$included) {
  echo '<div class="container"><div class="card alert err">No se encontró <code>sidebar.php</code>. Colócalo en <code>/prestamos/partials/sidebar.php</code> o en la raíz.</div></div>';
}
?>
<main class="main">
  <header class="topbar"><h1>Reportes</h1></header>
  <div class="container">

    <section class="card">
      <h3>Filtros</h3>
      <form method="post" action="" class="row">
        <input type="hidden" name="action" value="run_report">
        <div class="col">
          <label>Desde</label>
          <input type="datetime-local" name="from" value="<?=htmlspecialchars($filters['from'])?>">
        </div>
        <div class="col">
          <label>Hasta</label>
          <input type="datetime-local" name="to" value="<?=htmlspecialchars($filters['to'])?>">
        </div>
        <div class="col">
          <label>Usuario (ID)</label>
          <input type="text" name="user_id" value="<?=htmlspecialchars($filters['user_id'])?>">
        </div>
        <div class="col">
          <label>Equipo (ID efectivo)</label>
          <input type="text" name="equipment_id" value="<?=htmlspecialchars($filters['equipment_id'])?>">
        </div>
        <div class="col">
          <label>Estado</label>
          <select name="status">
            <option value="" <?= $filters['status']==''?'selected':''?>>(todos)</option>
            <option <?= $filters['status']=='PENDING'?'selected':''?>>PENDING</option>
            <option <?= $filters['status']=='APPROVED'?'selected':''?>>APPROVED</option>
            <option <?= $filters['status']=='REJECTED'?'selected':''?>>REJECTED</option>
            <option <?= $filters['status']=='CANCELLED'?'selected':''?>>CANCELLED</option>
          </select>
        </div>
        <div class="col" style="align-self:end"><button class="btn primary">Generar</button></div>
      </form>
    </section>

    <section class="card">
      <h3>Resultados</h3>
      <table class="table">
        <thead><tr><th>#</th><th>Usuario</th><th>Equipo (efectivo)</th><th>Estado</th><th>Desde</th><th>Hasta</th><th>Decidido por</th><th>Decidido en</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
          <tr>
            <td><?=$r['id']?></td>
            <td><?=htmlspecialchars($r['user_name'])?></td>
            <td><?=$r['equipment_id']?></td>
            <td><span class="badge"><?=$r['status']?></span></td>
            <td><?=$r['requested_from']?></td>
            <td><?=$r['requested_to']?></td>
            <td><?=htmlspecialchars($r['decided_by'] ?? '-')?></td>
            <td><?=$r['decided_at'] ?? '-'?></td>
          </tr>
        <?php endforeach; if (empty($rows)): ?>
          <tr><td colspan="8"><em>Sin resultados para los filtros actuales.</em></td></tr>
        <?php endif; ?>
        </tbody>
      </table>
      <div><strong>Total:</strong> <?=count($rows)?> registros</div>
    </section>
  </div>
</main>
</body>
</html>
