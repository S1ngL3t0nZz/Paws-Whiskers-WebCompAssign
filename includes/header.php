<?php
/**
 * Shared site header matching the original Paws & Whiskers frontend shell.
 * Auth links live cleanly in the green promo-bar; main navbar stays single-line.
 */
$pageTitle = $pageTitle ?? 'Paws & Whiskers Pet Care';
$activePage = $activePage ?? '';
$promoTip = $promoTip ?? '🐾 Welcome to Paws & Whiskers Boutique Pet Care & Grooming Centre!';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?= htmlspecialchars($pageTitle) ?> | Paws &amp; Whiskers</title>
  <link rel="stylesheet" href="style.css" />
  <style>
    .calc-panel, .card { position: relative; z-index: 2; }
  </style>
</head>
<body>

  <div class="promo-bar">
    <div class="container promo-bar-inner">
      <span id="timeGreeting" class="greeting-badge">☀️ Welcome, Pet Parent!</span>
      <div class="tip-rotator">
        <span id="rotatingTip"><?= htmlspecialchars($promoTip) ?></span>
      </div>
      <div class="promo-auth-links">
        <?php if (isAdmin()): ?>
          <a href="admin.php">Admin Dashboard</a>
          <a href="logout.php" class="promo-signup">Logout</a>
        <?php elseif (isLoggedIn()): ?>
          <a href="dashboard.php">My Dashboard</a>
          <a href="logout.php" class="promo-signup">Logout</a>
        <?php else: ?>
          <a href="login.php">Login</a>
          <a href="register.php" class="promo-signup">Sign Up</a>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <header class="site-header">
    <div class="container nav-wrapper">
      <a href="index.html" class="brand-logo" aria-label="Paws and Whiskers Home">
        <img src="assets/images/paws-whiskers-logo.png" alt="Paws &amp; Whiskers Logo" class="brand-logo-img">
        <div>
          Paws &amp; Whiskers
          <span class="brand-subtitle">Pet Care &amp; Grooming Centre</span>
        </div>
      </a>

      <button class="mobile-menu-btn" id="mobileMenuBtn" aria-label="Toggle Menu">☰</button>

      <ul class="nav-links" id="navLinks">
        <li><a href="index.html" class="<?= $activePage === 'home' ? 'active' : '' ?>">Home</a></li>
        <li><a href="services.php" class="<?= $activePage === 'services' ? 'active' : '' ?>">Our Services</a></li>
        <li><a href="packages.html" class="<?= $activePage === 'packages' ? 'active' : '' ?>">Packages &amp; Calculator</a></li>
        <li><a href="groomers.html" class="<?= $activePage === 'groomers' ? 'active' : '' ?>">Meet Our Groomers</a></li>
        <li><a href="contact.html" class="<?= $activePage === 'contact' ? 'active' : '' ?>">Contact Us</a></li>
        <li><a href="booking.php" class="btn-nav <?= $activePage === 'booking' ? 'active' : '' ?>">Book Appointment</a></li>
      </ul>
    </div>
  </header>
