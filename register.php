<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

redirectIfLoggedIn();

$errors = [];
$fullName = '';
$email = '';
$phone = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullName = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if ($fullName === '') {
        $errors[] = 'Full name is required.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }
    if ($phone === '') {
        $errors[] = 'Phone number is required.';
    }
    if (strlen($password) < 6) {
        $errors[] = 'Password must be at least 6 characters.';
    }
    if ($password !== $confirmPassword) {
        $errors[] = 'Passwords do not match.';
    }

    if (empty($errors)) {
        $checkStmt = $conn->prepare('SELECT UserID FROM users WHERE Email = ?');
        $checkStmt->bind_param('s', $email);
        $checkStmt->execute();
        $checkStmt->store_result();

        if ($checkStmt->num_rows > 0) {
            $errors[] = 'An account with this email already exists.';
        } else {
            $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
            $role = 'Customer';

            $insertStmt = $conn->prepare(
                'INSERT INTO users (FullName, Email, HashedPassword, PhoneNumber, SystemRole) VALUES (?, ?, ?, ?, ?)'
            );
            $insertStmt->bind_param('sssss', $fullName, $email, $hashedPassword, $phone, $role);

            if ($insertStmt->execute()) {
                $_SESSION['user_id'] = $insertStmt->insert_id;
                $_SESSION['full_name'] = $fullName;
                $_SESSION['system_role'] = $role;
                $target = $_SESSION['redirect_after_login'] ?? 'dashboard.php';
                unset($_SESSION['redirect_after_login']);
                header('Location: ' . $target);
                exit;
            } else {
                $errors[] = 'Registration failed. Please try again.';
            }
            $insertStmt->close();
        }
        $checkStmt->close();
    }
}

$pageTitle = 'Register';
$activePage = 'register';
require_once __DIR__ . '/includes/header.php';
?>

  <section class="page-banner">
    <div class="container">
      <h1 class="text-drop-shadow">Create Your <span class="text-glow-neon" style="color:var(--accent-light);">Customer Account</span></h1>
      <p>Register once to save your pet profiles and book boutique grooming sessions in seconds.</p>
    </div>
  </section>

  <main class="section">
    <div class="container" style="max-width: 560px;">
      <div class="calc-panel">
        <h2 style="color: var(--primary-dark); margin-bottom: 1.25rem;">🐾 New Customer Registration</h2>

        <?php if (!empty($errors)): ?>
          <div style="background:#f8d7da; color:#721c24; padding:0.85rem 1rem; border-radius:8px; margin-bottom:1rem;">
            <ul style="margin:0; padding-left:1.2rem;">
              <?php foreach ($errors as $error): ?>
                <li><?= htmlspecialchars($error) ?></li>
              <?php endforeach; ?>
            </ul>
          </div>
        <?php endif; ?>

        <form method="POST" action="register.php" id="registerForm">
          <div class="form-group" style="margin-bottom: 1rem;">
            <label for="full_name">Full Name *</label>
            <input type="text" id="full_name" name="full_name" class="form-control" value="<?= htmlspecialchars($fullName) ?>" required />
          </div>
          <div class="form-group" style="margin-bottom: 1rem;">
            <label for="email">Email Address *</label>
            <input type="email" id="email" name="email" class="form-control" value="<?= htmlspecialchars($email) ?>" required />
          </div>
          <div class="form-group" style="margin-bottom: 1rem;">
            <label for="phone">Phone Number *</label>
            <input type="tel" id="phone" name="phone" class="form-control" placeholder="e.g., 012-345 6789" value="<?= htmlspecialchars($phone) ?>" required />
          </div>
          <div class="form-group" style="margin-bottom: 1rem;">
            <label for="password">Password (min 6 characters) *</label>
            <input type="password" id="password" name="password" class="form-control" minlength="6" required />
          </div>
          <div class="form-group" style="margin-bottom: 1.25rem;">
            <label for="confirm_password">Confirm Password *</label>
            <input type="password" id="confirm_password" name="confirm_password" class="form-control" minlength="6" required />
          </div>
          <button type="submit" class="btn btn-primary" style="width: 100%;">Create Account</button>
        </form>

        <p style="text-align:center; margin-top:1.25rem; color:var(--text-muted);">
          Already have an account? <a href="login.php" style="font-weight:600;">Login here</a>
        </p>
      </div>
    </div>
  </main>

  <script>
    document.getElementById('registerForm').addEventListener('submit', function (e) {
      const pw = document.getElementById('password').value;
      const cpw = document.getElementById('confirm_password').value;
      if (pw !== cpw) {
        e.preventDefault();
        alert('Passwords do not match.');
      }
    });
  </script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
