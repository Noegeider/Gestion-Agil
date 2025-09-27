<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/config/config.php';

$pdo = db();
$admin = current_admin();
if (!$admin) { die("No hay administrador en sesión o no existe un admin ACTIVE."); }

/* ========== ACCIONES POST ========== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  // Crear
  if (isset($_POST['action']) && $_POST['action'] === 'admin_create') {
    try {
      $name = trim($_POST['name']);
      $email = trim($_POST['email']);
      $role = $_POST['role'] ?? 'ADMIN';
      $pass = password_hash($_POST['password'], PASSWORD_BCRYPT);
      $st = $pdo->prepare("INSERT INTO admins (name,email,password_hash,role) VALUES (?,?,?,?)");
      $st->execute([$name, $email, $pass, $role]);
      $_SESSION['ok'] = "Administrador creado";
    } catch (Throwable $e) { $_SESSION['err'] = $e->getMessage(); }
    header("Location: ".$_SERVER['PHP_SELF']); exit;
  }

  // Actualizar
  if (isset($_POST['action']) && $_POST['action'] === 'admin_update') {
    try {
      $id = (int)$_POST['id'];
      $name = trim($_POST['name']);
      $email = trim($_POST['email']);
      $role = $_POST['role'] ?? 'ADMIN';
      if (!empty($_POST['password'])) {
        $pass = password_hash($_POST['password'], PASSWORD_BCRYPT);
        $st = $pdo->prepare("UPDATE admins SET name=?, email=?, role=?, password_hash=? WHERE id=?");
        $st->execute([$name, $email, $role, $pass, $id]);
      } else {
        $st = $pdo->prepare("UPDATE admins SET name=?, email=?, role=? WHERE id=?");
        $st->execute([$name, $email, $role, $id]);
      }
      $_SESSION['ok'] = "Administrador actualizado";
    } catch (Throwable $e) { $_SESSION['err'] = $e->getMessage(); }
    header("Location: ".$_SERVER['PHP_SELF']); exit;
  }

  // Activar / Desactivar
  if (isset($_POST['action']) && $_POST['action'] === 'admin_toggle') {
    try {
      $id = (int)$_POST['id'];
      $pdo->prepare("UPDATE admins SET status=IF(status='ACTIVE','DISABLED','ACTIVE') WHERE id=?")->execute([$id]);
      $_SESSION['ok'] = "Estatus cambiado";
    } catch (Throwable $e) { $_SESSION['err'] = $e->getMessage(); }
    header("Location: ".$_SERVER['PHP_SELF']); exit;
  }
}

/* ========== DATA ========== */
$admins = $pdo->query("SELECT * FROM admins ORDER BY created_at DESC")->fetchAll();
?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <title>Administradores</title>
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
  <header class="topbar"><h1>Administradores</h1></header>
  <div class="container">
    <?php if ($m=flash('ok')): ?><div class="card alert ok"><?=$m?></div><?php endif; ?>
    <?php if ($m=flash('err')): ?><div class="card alert err"><?=$m?></div><?php endif; ?>

    <section class="card">
      <h3>Crear administrador</h3>
      <form method="post" action="">
        <input type="hidden" name="action" value="admin_create">
        <div class="row">
          <div class="col"><label>Nombre</label><input name="name" required></div>
          <div class="col"><label>Email</label><input type="email" name="email" required></div>
          <div class="col">
            <label>Rol</label>
            <select name="role"><option>ADMIN</option><option>SUPER</option></select>
          </div>
          <div class="col"><label>Password</label><input type="password" name="password" required></div>
        </div>
        <div style="margin-top:10px"><button class="btn primary">Guardar</button></div>
      </form>
    </section>

    <section class="card">
      <h3>Listado y edición</h3>
      <table class="table">
        <thead><tr><th>#</th><th>Nombre</th><th>Email</th><th>Rol</th><th>Estatus</th><th>Editar</th><th>Toggle</th></tr></thead>
        <tbody>
        <?php foreach ($admins as $a): ?>
          <tr>
            <td><?=$a['id']?></td>
            <td><?=htmlspecialchars($a['name'])?></td>
            <td><?=htmlspecialchars($a['email'])?></td>
            <td><?=$a['role']?></td>
            <td><span class="badge <?=$a['status']=='ACTIVE'?'ok':'off'?>"><?=$a['status']?></span></td>
            <td>
              <form method="post" action="" class="inline-form">
                <input type="hidden" name="action" value="admin_update">
                <input type="hidden" name="id" value="<?=$a['id']?>">
                <input type="text" name="name" value="<?=htmlspecialchars($a['name'])?>" placeholder="nombre">
                <input type="email" name="email" value="<?=htmlspecialchars($a['email'])?>" placeholder="email">
                <select name="role">
                  <option <?=$a['role']=='ADMIN'?'selected':''?>>ADMIN</option>
                  <option <?=$a['role']=='SUPER'?'selected':''?>>SUPER</option>
                </select>
                <input type="password" name="password" placeholder="nuevo pass (opcional)">
                <button class="btn light">Actualizar</button>
              </form>
            </td>
            <td>
              <form method="post" action="">
                <input type="hidden" name="action" value="admin_toggle">
                <input type="hidden" name="id" value="<?=$a['id']?>">
                <button class="btn warn"><?=$a['status']=='ACTIVE'?'Desactivar':'Activar'?></button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </section>
  </div>
</main>
</body>
</html>
