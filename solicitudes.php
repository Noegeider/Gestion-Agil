<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/config/config.php';

$pdo = db();
$admin = current_admin();
if (!$admin) { die("No hay administrador en sesión o no existe un admin ACTIVE."); }

/* ========== ACCIONES POST ========== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  // APROBAR
  if (isset($_POST['action']) && $_POST['action'] === 'approve') {
    $loan_id = (int)($_POST['loan_id'] ?? 0);
    $alt_id  = strlen(trim($_POST['alt_equipment_id'] ?? '')) ? (int)$_POST['alt_equipment_id'] : null;
    $note    = trim($_POST['admin_comment'] ?? '');

    $pdo->beginTransaction();
    try {
      $st = $pdo->prepare("SELECT * FROM loan_requests WHERE id=? FOR UPDATE");
      $st->execute([$loan_id]);
      $lr = $st->fetch();
      if (!$lr || $lr['status'] !== 'PENDING') throw new Exception("Solicitud inválida");

      // 3.2 validación de disponibilidad del equipo efectivo
      $target = $alt_id ?: $lr['equipment_id'];
      $conf = $pdo->prepare("
        SELECT 1 FROM loan_requests
        WHERE status='APPROVED'
          AND COALESCE(alt_equipment_id,equipment_id)=?
          AND NOT (requested_to <= ? OR requested_from >= ?)
        LIMIT 1
      ");
      $conf->execute([$target, $lr['requested_from'], $lr['requested_to']]);
      if ($conf->fetch()) throw new Exception("Equipo no disponible en el rango");

      // 3.1 aprobar + 3.3 registrar admin/fecha
      $upd = $pdo->prepare("
        UPDATE loan_requests
          SET status='APPROVED',
              decided_by_admin_id=?,
              decided_at=NOW(),
              alt_equipment_id=?,
              admin_comment=?
        WHERE id=?");
      $upd->execute([$admin['id'], $alt_id, $note, $loan_id]);

      // Bitácora (3.3)
      $log = $pdo->prepare("
        INSERT INTO loan_request_actions (loan_request_id, admin_id, action, details)
        VALUES (?,?, 'APPROVE', ?)");
      $log->execute([$loan_id, $admin['id'], $alt_id ? "Aprobado con alterno #$target" : "Aprobado"]);

      $pdo->commit();
      $_SESSION['ok'] = "Solicitud #$loan_id aprobada";
    } catch (Throwable $e) {
      $pdo->rollBack();
      $_SESSION['err'] = $e->getMessage();
    }
    header("Location: ".$_SERVER['PHP_SELF']); exit;
  }

  // RECHAZAR
  if (isset($_POST['action']) && $_POST['action'] === 'reject') {
    $loan_id = (int)($_POST['loan_id'] ?? 0);
    $note    = trim($_POST['admin_comment'] ?? '');

    $pdo->beginTransaction();
    try {
      $st = $pdo->prepare("SELECT * FROM loan_requests WHERE id=? FOR UPDATE");
      $st->execute([$loan_id]);
      $lr = $st->fetch();
      if (!$lr || $lr['status'] !== 'PENDING') throw new Exception("Solicitud inválida");

      $upd = $pdo->prepare("
        UPDATE loan_requests
          SET status='REJECTED',
              decided_by_admin_id=?,
              decided_at=NOW(),
              admin_comment=?
        WHERE id=?");
      $upd->execute([$admin['id'], $note, $loan_id]);

      $log = $pdo->prepare("
        INSERT INTO loan_request_actions (loan_request_id, admin_id, action, details)
        VALUES (?,?, 'REJECT', ?)");
      $log->execute([$loan_id, $admin['id'], $note ?: "Rechazado"]);

      $pdo->commit();
      $_SESSION['ok'] = "Solicitud #$loan_id rechazada";
    } catch (Throwable $e) {
      $pdo->rollBack();
      $_SESSION['err'] = $e->getMessage();
    }
    header("Location: ".$_SERVER['PHP_SELF']); exit;
  }
}

/* ========== DATA PARA VISTA ========== */
$pending = $pdo->query("
  SELECT lr.*, e.name AS equipment_name, e.code, u.name AS user_name
  FROM loan_requests lr
  JOIN equipment e ON e.id=lr.equipment_id
  JOIN users u ON u.id=lr.user_id
  WHERE lr.status='PENDING'
  ORDER BY lr.created_at ASC
")->fetchAll();

$equipment = $pdo->query("SELECT id, code, name FROM equipment ORDER BY code")->fetchAll();
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <title>Solicitudes </title>
  <link rel="stylesheet" href="/prestamos/styles.css">
</head>
<body>
<?php
// Sidebar robusto: busca en varias rutas comunes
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
  <header class="topbar"><h1>Solicitudes</h1></header>
  <div class="container">
    <?php if ($m=flash('ok')): ?><div class="card alert ok"><?=$m?></div><?php endif; ?>
    <?php if ($m=flash('err')): ?><div class="card alert err"><?=$m?></div><?php endif; ?>

    <section class="card">
      <h3>Aprobar / Rechazar</h3>
      <table class="table">
        <thead><tr>
          <th>#</th><th>Usuario</th><th>Equipo solicitado</th><th>Rango</th>
          <th>Alterno (ID)</th><th>Comentario</th><th>Acciones</th>
        </tr></thead>
        <tbody>
        <?php foreach ($pending as $r): ?>
          <tr>
            <td><?=$r['id']?></td>
            <td><?=htmlspecialchars($r['user_name'])?></td>
            <td><?=htmlspecialchars($r['equipment_name'])?> <small>(<?=$r['code']?>)</small></td>
            <td><small><?=$r['requested_from']?> → <?=$r['requested_to']?></small></td>
            <td>
              <form method="post" action="">
                <input type="hidden" name="loan_id" value="<?=$r['id']?>">
                <input type="text" name="alt_equipment_id" placeholder="opcional">
            </td>
            <td><input type="text" name="admin_comment" placeholder="comentario"></td>
            <td class="nowrap">
                <button class="btn primary" type="submit" name="action" value="approve">Aprobar</button>
              </form>
              <form method="post" action="" style="display:inline">
                <input type="hidden" name="loan_id" value="<?=$r['id']?>">
                <button class="btn danger" type="submit" name="action" value="reject">Rechazar</button>
              </form>
            </td>
          </tr>
        <?php endforeach; if (empty($pending)): ?>
          <tr><td colspan="7"><em>No hay solicitudes pendientes.</em></td></tr>
        <?php endif; ?>
        </tbody>
      </table>

      <details style="margin-top:12px">
        <summary>Equipos (IDs para alterno)</summary>
        <ul class="list-plain">
          <?php foreach ($equipment as $e): ?>
            <li>#<?=$e['id']?> — <?=htmlspecialchars($e['code'])?> · <?=htmlspecialchars($e['name'])?></li>
          <?php endforeach; ?>
        </ul>
      </details>
    </section>
  </div>
</main>
</body>
</html>
