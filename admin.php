<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

requireAdmin();

$activeTab = $_GET['tab'] ?? 'bookings';
if (!in_array($activeTab, ['bookings', 'services', 'customers'], true)) {
    $activeTab = 'bookings';
}

$message = '';
$error = '';

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'update_booking' && isset($_POST['appointment_id'], $_POST['new_status'])) {
        $appointmentId = (int)$_POST['appointment_id'];
        $newStatus = $_POST['new_status'];
        $allowedStatuses = ['Pending', 'Confirmed', 'Completed', 'Cancelled'];
        if (in_array($newStatus, $allowedStatuses, true)) {
            $stmt = $conn->prepare('UPDATE appointments SET BookingStatus = ? WHERE AppointmentID = ?');
            $stmt->bind_param('si', $newStatus, $appointmentId);
            if ($stmt->execute()) {
                $message = "Appointment #{$appointmentId} updated to {$newStatus}.";
            }
            $stmt->close();
        }
        $activeTab = 'bookings';
    } elseif ($action === 'toggle_service' && isset($_POST['service_id'], $_POST['new_active'])) {
        $serviceId = (int)$_POST['service_id'];
        $newActive = (int)$_POST['new_active'] === 1 ? 1 : 0;
        $stmt = $conn->prepare('UPDATE services SET ActiveStatus = ? WHERE ServiceID = ?');
        $stmt->bind_param('ii', $newActive, $serviceId);
        if ($stmt->execute()) {
            $message = "Service #{$serviceId} status updated.";
        }
        $stmt->close();
        $activeTab = 'services';
    } elseif ($action === 'add_service') {
        $svcName = trim($_POST['service_name'] ?? '');
        $svcTier = $_POST['service_tier'] ?? 'Bronze';
        $svcDesc = trim($_POST['full_description'] ?? '');
        $svcPrice = (float)($_POST['base_price'] ?? 0);

        if ($svcName === '' || $svcDesc === '' || $svcPrice <= 0 || !in_array($svcTier, ['Bronze', 'Silver', 'Gold'], true)) {
            $error = 'Please provide a valid service name, tier, description, and price.';
        } else {
            $stmt = $conn->prepare('INSERT INTO services (ServiceName, ServiceTier, FullDescription, BasePrice, ActiveStatus) VALUES (?, ?, ?, ?, 1)');
            $stmt->bind_param('sssd', $svcName, $svcTier, $svcDesc, $svcPrice);
            if ($stmt->execute()) {
                $message = "Service '{$svcName}' added successfully.";
            } else {
                $error = 'Could not add service.';
            }
            $stmt->close();
        }
        $activeTab = 'services';
    }
}

// Fetch bookings + stats (always needed for Bookings tab & overview)
$bookings = [];
$stats = [
    'total' => 0,
    'Pending' => 0,
    'Confirmed' => 0,
    'Completed' => 0,
    'Cancelled' => 0,
    'revenue' => 0.0,
];

$sql = "SELECT a.AppointmentID, u.FullName AS CustomerName, u.PhoneNumber, p.PetName, p.AnimalType,
               s.ServiceName, s.ServiceTier, a.ChosenGroomerName, a.BookingDate, a.BookingTime,
               a.TotalCalculatedPrice, a.BookingStatus
        FROM appointments a
        INNER JOIN pets p ON a.PetID = p.PetID
        INNER JOIN users u ON p.UserID = u.UserID
        INNER JOIN services s ON a.ServiceID = s.ServiceID
        ORDER BY a.BookingDate DESC, a.BookingTime DESC";
$res = $conn->query($sql);
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $bookings[] = $row;
        $stats['total']++;
        $st = $row['BookingStatus'];
        if (isset($stats[$st])) {
            $stats[$st]++;
        }
        if ($st !== 'Cancelled') {
            $stats['revenue'] += (float)$row['TotalCalculatedPrice'];
        }
    }
}

// Fetch services if on services tab
$servicesList = [];
if ($activeTab === 'services') {
    $svcRes = $conn->query('SELECT ServiceID, ServiceName, ServiceTier, FullDescription, BasePrice, ActiveStatus FROM services ORDER BY ServiceID ASC');
    if ($svcRes) {
        while ($row = $svcRes->fetch_assoc()) {
            $servicesList[] = $row;
        }
    }
}

// Fetch customers & pets if on customers tab
$customersList = [];
if ($activeTab === 'customers') {
    $custSql = "SELECT u.UserID, u.FullName, u.Email, u.PhoneNumber,
                       GROUP_CONCAT(CONCAT(p.PetName, ' (', p.AnimalType, ')') SEPARATOR ', ') AS PetsList,
                       COUNT(DISTINCT p.PetID) AS PetCount
                FROM users u
                LEFT JOIN pets p ON u.UserID = p.UserID
                WHERE u.SystemRole = 'Customer'
                GROUP BY u.UserID
                ORDER BY u.UserID DESC";
    $custRes = $conn->query($custSql);
    if ($custRes) {
        while ($row = $custRes->fetch_assoc()) {
            $customersList[] = $row;
        }
    }
}

$pageTitles = [
    'bookings' => 'Bookings Overview',
    'services' => 'Services Management',
    'customers' => 'Customers & Registered Pets',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?= htmlspecialchars($pageTitles[$activeTab]) ?> | Admin Portal</title>
  <style>
    :root {
      --admin-sidebar: #16382f;
      --admin-sidebar-hover: #1f4d41;
      --admin-accent: #e07a5f;
      --admin-bg: #f4f6f5;
      --admin-card: #ffffff;
      --admin-text: #1e293b;
      --admin-muted: #64748b;
      --admin-border: #e2e8f0;
    }
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body {
      font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
      background: var(--admin-bg);
      color: var(--admin-text);
      display: flex;
      min-height: 100vh;
    }
    .sidebar {
      width: 250px;
      background: var(--admin-sidebar);
      color: #fff;
      display: flex;
      flex-direction: column;
      padding: 1.5rem 1rem;
      flex-shrink: 0;
    }
    .sidebar-brand {
      display: flex;
      align-items: center;
      gap: 0.75rem;
      padding-bottom: 1.5rem;
      border-bottom: 1px solid rgba(255,255,255,0.12);
      margin-bottom: 1.5rem;
    }
    .sidebar-brand img {
      width: 38px;
      height: 38px;
      border-radius: 8px;
      background: #fff;
      padding: 2px;
      object-fit: contain;
    }
    .sidebar-brand h2 { font-size: 1.05rem; line-height: 1.2; }
    .sidebar-brand span { font-size: 0.75rem; color: #a7f3d0; font-weight: 600; text-transform: uppercase; letter-spacing: 0.05em; }
    .sidebar-nav { display: flex; flex-direction: column; gap: 0.4rem; flex: 1; }
    .sidebar-nav a {
      color: #e2e8f0;
      text-decoration: none;
      padding: 0.75rem 1rem;
      border-radius: 8px;
      font-weight: 500;
      font-size: 0.95rem;
      transition: background 0.15s;
    }
    .sidebar-nav a:hover, .sidebar-nav a.active {
      background: var(--admin-sidebar-hover);
      color: #fff;
    }
    .sidebar-nav a.active { border-left: 3px solid var(--admin-accent); }
    .sidebar-divider { border-top: 1px solid rgba(255,255,255,0.12); margin: 0.75rem 0; }
    .sidebar-footer {
      border-top: 1px solid rgba(255,255,255,0.12);
      padding-top: 1rem;
      font-size: 0.85rem;
      color: #cbd5e1;
    }
    .sidebar-footer a {
      display: block;
      margin-top: 0.75rem;
      text-align: center;
      padding: 0.6rem;
      background: rgba(224, 122, 95, 0.18);
      color: #fecaca;
      text-decoration: none;
      border-radius: 6px;
      font-weight: 600;
    }
    .sidebar-footer a:hover { background: var(--admin-accent); color: #fff; }

    .main-area { flex: 1; display: flex; flex-direction: column; min-width: 0; }
    .topbar {
      background: var(--admin-card);
      border-bottom: 1px solid var(--admin-border);
      padding: 1rem 2rem;
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 1rem;
    }
    .topbar h1 { font-size: 1.35rem; color: var(--admin-sidebar); }
    .admin-pill {
      background: #e6f4ef;
      color: var(--admin-sidebar);
      padding: 0.4rem 0.9rem;
      border-radius: 999px;
      font-size: 0.85rem;
      font-weight: 600;
    }

    .content { padding: 2rem; }
    .stats-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
      gap: 1.25rem;
      margin-bottom: 2rem;
    }
    .stat-card {
      background: var(--admin-card);
      padding: 1.25rem;
      border-radius: 12px;
      border: 1px solid var(--admin-border);
      box-shadow: 0 2px 6px rgba(0,0,0,0.03);
    }
    .stat-label { font-size: 0.8rem; color: var(--admin-muted); text-transform: uppercase; letter-spacing: 0.04em; font-weight: 700; }
    .stat-value { font-size: 1.75rem; font-weight: 800; color: var(--admin-sidebar); margin-top: 0.35rem; }

    .panel {
      background: var(--admin-card);
      border-radius: 12px;
      border: 1px solid var(--admin-border);
      padding: 1.5rem;
      box-shadow: 0 2px 8px rgba(0,0,0,0.03);
      margin-bottom: 1.5rem;
    }
    .panel-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      flex-wrap: wrap;
      gap: 1rem;
      margin-bottom: 1.25rem;
    }
    .filter-tabs { display: flex; gap: 0.5rem; flex-wrap: wrap; }
    .filter-tab {
      padding: 0.45rem 0.9rem;
      border: 1px solid var(--admin-border);
      background: #fff;
      border-radius: 6px;
      cursor: pointer;
      font-size: 0.85rem;
      font-weight: 600;
      color: var(--admin-muted);
    }
    .filter-tab.active, .filter-tab:hover {
      background: var(--admin-sidebar);
      color: #fff;
      border-color: var(--admin-sidebar);
    }

    .alert-success { background: #dcfce7; color: #166534; padding: 0.8rem 1rem; border-radius: 8px; margin-bottom: 1.25rem; font-weight: 500; }
    .alert-error { background: #fee2e2; color: #991b1b; padding: 0.8rem 1rem; border-radius: 8px; margin-bottom: 1.25rem; font-weight: 500; }

    .table-wrap { overflow-x: auto; }
    table { width: 100%; border-collapse: collapse; font-size: 0.92rem; }
    th, td { padding: 0.85rem 0.75rem; text-align: left; border-bottom: 1px solid var(--admin-border); vertical-align: middle; }
    th { background: #f8fafc; color: var(--admin-muted); font-size: 0.78rem; text-transform: uppercase; letter-spacing: 0.04em; }
    .badge { display: inline-block; padding: 0.25rem 0.65rem; border-radius: 999px; font-size: 0.78rem; font-weight: 700; }
    .badge-Pending { background: #fef3c7; color: #92400e; }
    .badge-Confirmed { background: #dbeafe; color: #1e40af; }
    .badge-Completed, .badge-Active { background: #dcfce7; color: #166534; }
    .badge-Cancelled, .badge-Inactive { background: #fee2e2; color: #991b1b; }

    .action-form { display: flex; gap: 0.4rem; align-items: center; }
    .action-form select, .form-input {
      padding: 0.45rem 0.6rem;
      border: 1px solid #cbd5e1;
      border-radius: 6px;
      font-size: 0.88rem;
      background: #fff;
    }
    .btn-update {
      padding: 0.45rem 0.85rem;
      background: var(--admin-sidebar);
      color: #fff;
      border: none;
      border-radius: 6px;
      font-size: 0.84rem;
      font-weight: 600;
      cursor: pointer;
    }
    .btn-update:hover { background: var(--admin-sidebar-hover); }

    .form-grid-admin {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
      gap: 1rem;
      margin-bottom: 1rem;
    }
    .form-field label { display: block; font-size: 0.82rem; font-weight: 600; color: var(--admin-muted); margin-bottom: 0.35rem; }
    .form-field input, .form-field select, .form-field textarea { width: 100%; padding: 0.55rem 0.7rem; border: 1px solid #cbd5e1; border-radius: 6px; font-family: inherit; }

    @media (max-width: 900px) {
      body { flex-direction: column; }
      .sidebar { width: 100%; }
      .sidebar-nav { flex-direction: row; flex-wrap: wrap; }
    }
  </style>
</head>
<body>

  <aside class="sidebar">
    <div class="sidebar-brand">
      <img src="assets/images/paws-whiskers-logo.png" alt="Logo">
      <div>
        <h2>Paws &amp; Whiskers</h2>
        <span>Admin Portal</span>
      </div>
    </div>

    <nav class="sidebar-nav">
      <a href="admin.php?tab=bookings" class="<?= $activeTab === 'bookings' ? 'active' : '' ?>">📋 Bookings Overview</a>
      <a href="admin.php?tab=services" class="<?= $activeTab === 'services' ? 'active' : '' ?>">🛁 Services Directory</a>
      <a href="admin.php?tab=customers" class="<?= $activeTab === 'customers' ? 'active' : '' ?>">👥 Customers &amp; Pets</a>
      <div class="sidebar-divider"></div>
      <a href="index.html" target="_blank">🌐 Public Website ↗</a>
    </nav>

    <div class="sidebar-footer">
      Signed in as:<br>
      <strong><?= htmlspecialchars($_SESSION['full_name']) ?></strong>
      <a href="logout.php">Logout</a>
    </div>
  </aside>

  <div class="main-area">
    <header class="topbar">
      <h1><?= htmlspecialchars($pageTitles[$activeTab]) ?></h1>
      <span class="admin-pill">🛡️ Role: System Admin</span>
    </header>

    <main class="content">
      <?php if ($message !== ''): ?>
        <div class="alert-success"><?= htmlspecialchars($message) ?></div>
      <?php endif; ?>
      <?php if ($error !== ''): ?>
        <div class="alert-error"><?= htmlspecialchars($error) ?></div>
      <?php endif; ?>

      <?php if ($activeTab === 'bookings'): ?>
        <section class="stats-grid">
          <div class="stat-card">
            <div class="stat-label">Total Bookings</div>
            <div class="stat-value"><?= $stats['total'] ?></div>
          </div>
          <div class="stat-card">
            <div class="stat-label">Pending Approval</div>
            <div class="stat-value" style="color:#b45309;"><?= $stats['Pending'] ?></div>
          </div>
          <div class="stat-card">
            <div class="stat-label">Confirmed</div>
            <div class="stat-value" style="color:#1d4ed8;"><?= $stats['Confirmed'] ?></div>
          </div>
          <div class="stat-card">
            <div class="stat-label">Completed</div>
            <div class="stat-value" style="color:#15803d;"><?= $stats['Completed'] ?></div>
          </div>
          <div class="stat-card">
            <div class="stat-label">Active Revenue</div>
            <div class="stat-value">RM <?= number_format($stats['revenue'], 2) ?></div>
          </div>
        </section>

        <section class="panel">
          <div class="panel-header">
            <h2>All Establishment Bookings</h2>
            <div class="filter-tabs">
              <button type="button" class="filter-tab active" data-status="All">All</button>
              <button type="button" class="filter-tab" data-status="Pending">Pending</button>
              <button type="button" class="filter-tab" data-status="Confirmed">Confirmed</button>
              <button type="button" class="filter-tab" data-status="Completed">Completed</button>
              <button type="button" class="filter-tab" data-status="Cancelled">Cancelled</button>
            </div>
          </div>

          <?php if (empty($bookings)): ?>
            <p style="color: var(--admin-muted);">No bookings found in the system.</p>
          <?php else: ?>
            <div class="table-wrap">
              <table>
                <thead>
                  <tr>
                    <th>ID</th>
                    <th>Customer</th>
                    <th>Pet</th>
                    <th>Service</th>
                    <th>Groomer</th>
                    <th>Date &amp; Time</th>
                    <th>Price</th>
                    <th>Status</th>
                    <th>Update Status</th>
                  </tr>
                </thead>
                <tbody id="adminBookingsBody">
                  <?php foreach ($bookings as $b): ?>
                    <tr data-status="<?= htmlspecialchars($b['BookingStatus']) ?>">
                      <td>#<?= (int)$b['AppointmentID'] ?></td>
                      <td>
                        <strong><?= htmlspecialchars($b['CustomerName']) ?></strong><br>
                        <small style="color:var(--admin-muted);"><?= htmlspecialchars($b['PhoneNumber']) ?></small>
                      </td>
                      <td><?= htmlspecialchars($b['PetName']) ?> <small>(<?= htmlspecialchars($b['AnimalType']) ?>)</small></td>
                      <td><?= htmlspecialchars($b['ServiceName']) ?></td>
                      <td><?= htmlspecialchars($b['ChosenGroomerName']) ?></td>
                      <td><?= htmlspecialchars($b['BookingDate']) ?><br><small><?= htmlspecialchars(substr($b['BookingTime'], 0, 5)) ?></small></td>
                      <td><strong>RM <?= number_format((float)$b['TotalCalculatedPrice'], 2) ?></strong></td>
                      <td><span class="badge badge-<?= htmlspecialchars($b['BookingStatus']) ?>"><?= htmlspecialchars($b['BookingStatus']) ?></span></td>
                      <td>
                        <form method="POST" action="admin.php?tab=bookings" class="action-form">
                          <input type="hidden" name="action" value="update_booking">
                          <input type="hidden" name="appointment_id" value="<?= (int)$b['AppointmentID'] ?>">
                          <select name="new_status">
                            <?php foreach (['Pending', 'Confirmed', 'Completed', 'Cancelled'] as $st): ?>
                              <option value="<?= $st ?>" <?= $b['BookingStatus'] === $st ? 'selected' : '' ?>><?= $st ?></option>
                            <?php endforeach; ?>
                          </select>
                          <button type="submit" class="btn-update">Update</button>
                        </form>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </section>

      <?php elseif ($activeTab === 'services'): ?>
        <section class="panel">
          <div class="panel-header">
            <h2>Add New Grooming Service</h2>
          </div>
          <form method="POST" action="admin.php?tab=services">
            <input type="hidden" name="action" value="add_service">
            <div class="form-grid-admin">
              <div class="form-field">
                <label for="service_name">Service Name *</label>
                <input type="text" id="service_name" name="service_name" placeholder="e.g., Dog Blueberry Spa" required>
              </div>
              <div class="form-field">
                <label for="service_tier">Service Tier *</label>
                <select id="service_tier" name="service_tier" required>
                  <option value="Bronze">Bronze</option>
                  <option value="Silver">Silver</option>
                  <option value="Gold">Gold</option>
                </select>
              </div>
              <div class="form-field">
                <label for="base_price">Base Price (RM) *</label>
                <input type="number" step="0.01" min="1" id="base_price" name="base_price" placeholder="85.00" required>
              </div>
            </div>
            <div class="form-field" style="margin-bottom:1rem;">
              <label for="full_description">Full Description *</label>
              <textarea id="full_description" name="full_description" rows="2" required></textarea>
            </div>
            <button type="submit" class="btn-update">+ Add Service</button>
          </form>
        </section>

        <section class="panel">
          <div class="panel-header">
            <h2>All Services (<?= count($servicesList) ?>)</h2>
          </div>
          <div class="table-wrap">
            <table>
              <thead>
                <tr>
                  <th>ID</th>
                  <th>Service Name</th>
                  <th>Tier</th>
                  <th>Description</th>
                  <th>Price</th>
                  <th>Status</th>
                  <th>Action</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($servicesList as $svc): ?>
                  <tr>
                    <td>#<?= (int)$svc['ServiceID'] ?></td>
                    <td><strong><?= htmlspecialchars($svc['ServiceName']) ?></strong></td>
                    <td><?= htmlspecialchars($svc['ServiceTier']) ?></td>
                    <td style="max-width:340px; color:var(--admin-muted);"><?= htmlspecialchars($svc['FullDescription']) ?></td>
                    <td><strong>RM <?= number_format((float)$svc['BasePrice'], 2) ?></strong></td>
                    <td>
                      <span class="badge <?= (int)$svc['ActiveStatus'] === 1 ? 'badge-Active' : 'badge-Inactive' ?>">
                        <?= (int)$svc['ActiveStatus'] === 1 ? 'Active' : 'Inactive' ?>
                      </span>
                    </td>
                    <td>
                      <form method="POST" action="admin.php?tab=services" style="display:inline-flex; gap:0.4rem;">
                        <input type="hidden" name="action" value="toggle_service">
                        <input type="hidden" name="service_id" value="<?= (int)$svc['ServiceID'] ?>">
                        <input type="hidden" name="new_active" value="<?= (int)$svc['ActiveStatus'] === 1 ? 0 : 1 ?>">
                        <button type="submit" class="btn-update">
                          <?= (int)$svc['ActiveStatus'] === 1 ? 'Disable' : 'Enable' ?>
                        </button>
                      </form>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </section>

      <?php elseif ($activeTab === 'customers'): ?>
        <section class="panel">
          <div class="panel-header">
            <h2>Registered Customers &amp; Pets (<?= count($customersList) ?>)</h2>
          </div>
          <?php if (empty($customersList)): ?>
            <p style="color:var(--admin-muted);">No customers registered yet.</p>
          <?php else: ?>
            <div class="table-wrap">
              <table>
                <thead>
                  <tr>
                    <th>User ID</th>
                    <th>Full Name</th>
                    <th>Email</th>
                    <th>Phone</th>
                    <th>Pet Count</th>
                    <th>Registered Pets</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($customersList as $cust): ?>
                    <tr>
                      <td>#<?= (int)$cust['UserID'] ?></td>
                      <td><strong><?= htmlspecialchars($cust['FullName']) ?></strong></td>
                      <td><?= htmlspecialchars($cust['Email']) ?></td>
                      <td><?= htmlspecialchars($cust['PhoneNumber']) ?></td>
                      <td><?= (int)$cust['PetCount'] ?></td>
                      <td><?= htmlspecialchars($cust['PetsList'] ?: 'None yet') ?></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </section>
      <?php endif; ?>
    </main>
  </div>

  <script>
    const tabs = document.querySelectorAll('.filter-tab');
    const rows = document.querySelectorAll('#adminBookingsBody tr');

    tabs.forEach(tab => {
      tab.addEventListener('click', () => {
        tabs.forEach(t => t.classList.remove('active'));
        tab.classList.add('active');
        const status = tab.getAttribute('data-status');
        rows.forEach(row => {
          row.style.display = (status === 'All' || row.getAttribute('data-status') === status) ? '' : 'none';
        });
      });
    });
  </script>
</body>
</html>
