<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/db.php';
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/view.php';

if (is_admin_logged_in()) {
    header('Location: admin.php');
    exit;
}

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if (attempt_admin_login($username, $password)) {
        header('Location: admin.php');
        exit;
    }

    // Always the same message. Never hints at lockouts or remaining attempts.
    $error = 'Invalid username or password.';
}

render_head('Admin login');
?>
<main>
  <header>
    <h1>Admin login</h1>
  </header>

  <?php if ($error): ?>
    <div class="error-box"><?= e($error) ?></div>
  <?php endif; ?>

  <section>
    <form method="post">
      <div class="field">
        <label for="username">Username</label>
        <input type="text" id="username" name="username" autocomplete="username" required>
      </div>
      <div class="field">
        <label for="password">Password</label>
        <input type="password" id="password" name="password" autocomplete="current-password" required>
      </div>
      <button type="submit" class="btn btn-primary">Log in</button>
    </form>
  </section>
</main>
<?php render_foot(); ?>
