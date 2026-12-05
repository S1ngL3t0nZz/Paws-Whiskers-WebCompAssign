<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

redirectIfLoggedIn();

$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        $error = 'Please enter a valid email and password.';
    } else {
        $stmt = $conn->prepare('SELECT UserID, FullName, HashedPassword, SystemRole FROM users WHERE Email = ?');
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($user = $result->fetch_assoc()) {
            if (password_verify($password, $user['HashedPassword'])) {
                session_regenerate_id(true);
                $_SESSION['user_id'] = $user['UserID'];
                $_SESSION['full_name'] = $user['FullName'];
                $_SESSION['system_role'] = $user['SystemRole'];

                if ($user['SystemRole'] === 'Admin') {
                    unset($_SESSION['redirect_after_login']);
                    header('Location: admin.php');
                } else {
                    $target = $_SESSION['redirect_after_login'] ?? 'dashboard.php';
                    unset($_SESSION['redirect_after_login']);
                    header('Location: ' . $target);
                }
                exit;
            }
        }
        $error = 'Invalid email or password.';
        $stmt->close();
    }
}

$pageTitle = 'Login';
$activePage = 'login';
require_once __DIR__ . '/includes/header.php';
?>

  <section class="page-banner">
    <div class="container">
      <h1 class="text-drop-shadow">Welcome Back, <span class="text-glow-neon" style="color:var(--accent-light);">Pet Parent</span></h1>
      <p>Sign in to manage your pets, book grooming sessions, and track appointment statuses.</p>
    </div>
  </section>

  <main class="section">
    <div class="container" style="max-width: 520px;">
      <div class="calc-panel">
        <h2 style="color: var(--primary-dark); margin-bottom: 1.25rem;">🔐 Account Login</h2>

        <?php if ($error !== ''): ?>
          <div style="background:#f8d7da; color:#721c24; padding:0.85rem 1rem; border-radius:8px; margin-bottom:1rem;">
            <?= htmlspecialchars($error) ?>
          </div>
        <?php endif; ?>

        <form method="POST" action="login.php">
          <div class="form-group" style="margin-bottom: 1rem;">
            <label for="email">Email Address *</label>
            <input type="email" id="email" name="email" class="form-control" value="<?= htmlspecialchars($email) ?>" required />
          </div>
          <div class="form-group" style="margin-bottom: 1.25rem;">
            <label for="password">Password *</label>
            <input type="password" id="password" name="password" class="form-control" required />
          </div>
          <button type="submit" class="btn btn-primary" style="width: 100%;">Login</button>
        </form>

        <p style="text-align:center; margin-top:1.25rem; color:var(--text-muted);">
          Don't have an account? <a href="register.php" style="font-weight:600;">Register here</a>
        </p>
      </div>
    </div>
  </main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
