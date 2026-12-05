<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

$adminMsg = '';
$adminErr = '';

// Handle inline Admin actions on services.php
if (isAdmin() && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['admin_action'] ?? '';

    if ($action === 'add_service') {
        $name = trim($_POST['service_name'] ?? '');
        $tier = $_POST['service_tier'] ?? 'Bronze';
        $price = (float)($_POST['base_price'] ?? 0);
        $desc = trim($_POST['full_description'] ?? '');

        if ($name === '' || $desc === '' || $price <= 0 || !in_array($tier, ['Bronze', 'Silver', 'Gold'], true)) {
            $adminErr = 'Please enter a valid service name, tier, price, and description.';
        } else {
            $stmt = $conn->prepare('INSERT INTO services (ServiceName, ServiceTier, FullDescription, BasePrice, ActiveStatus) VALUES (?, ?, ?, ?, 1)');
            $stmt->bind_param('sssd', $name, $tier, $desc, $price);
            if ($stmt->execute()) {
                $adminMsg = "Added service '{$name}' successfully.";
            } else {
                $adminErr = 'Could not add service.';
            }
            $stmt->close();
        }
    } elseif ($action === 'edit_service') {
        $id = (int)($_POST['service_id'] ?? 0);
        $name = trim($_POST['service_name'] ?? '');
        $tier = $_POST['service_tier'] ?? 'Bronze';
        $price = (float)($_POST['base_price'] ?? 0);
        $desc = trim($_POST['full_description'] ?? '');

        if ($id <= 0 || $name === '' || $desc === '' || $price <= 0 || !in_array($tier, ['Bronze', 'Silver', 'Gold'], true)) {
            $adminErr = 'Please provide valid fields when editing a service.';
        } else {
            $stmt = $conn->prepare('UPDATE services SET ServiceName = ?, ServiceTier = ?, FullDescription = ?, BasePrice = ? WHERE ServiceID = ?');
            $stmt->bind_param('sssdi', $name, $tier, $desc, $price, $id);
            if ($stmt->execute()) {
                $adminMsg = "Updated service #{$id} successfully.";
            } else {
                $adminErr = 'Could not update service.';
            }
            $stmt->close();
        }
    } elseif ($action === 'delete_service') {
        $id = (int)($_POST['service_id'] ?? 0);
        if ($id > 0) {
            // Check if any appointments reference this service
            $chk = $conn->prepare('SELECT COUNT(*) AS cnt FROM appointments WHERE ServiceID = ?');
            $chk->bind_param('i', $id);
            $chk->execute();
            $cnt = (int)$chk->get_result()->fetch_assoc()['cnt'];
            $chk->close();

            if ($cnt > 0) {
                // Preserve referential integrity by deactivating instead of hard-deleting
                $stmt = $conn->prepare('UPDATE services SET ActiveStatus = 0 WHERE ServiceID = ?');
                $stmt->bind_param('i', $id);
                $stmt->execute();
                $stmt->close();
                $adminMsg = "Service #{$id} has existing bookings, so it was hidden (deactivated) from the directory.";
            } else {
                $stmt = $conn->prepare('DELETE FROM services WHERE ServiceID = ?');
                $stmt->bind_param('i', $id);
                $stmt->execute();
                $stmt->close();
                $adminMsg = "Service #{$id} deleted permanently.";
            }
        }
    }
}

// Map original frontend categories & images to each service
$serviceMeta = [
    'Full Breed-Standard Scissor Styling' => [
        'category' => 'Dog',
        'image' => 'https://images.unsplash.com/photo-1516734212186-a967f81ad0d7?auto=format&fit=crop&w=700&q=80',
    ],
    'Feline Calm Hydro-Bath & Blowout' => [
        'category' => 'Cat',
        'image' => 'https://images.unsplash.com/photo-1573865526739-10659fec78a5?auto=format&fit=crop&w=700&q=80',
    ],
    'Gentle Bunny Brush, Scent-Gland & Nail Care' => [
        'category' => 'Rabbit',
        'image' => 'https://images.unsplash.com/photo-1585110396000-c9ffd4e4b308?auto=format&fit=crop&w=700&q=80',
    ],
    'Holland Lop Herbal Lavender Dry-Spa' => [
        'category' => 'Rabbit',
        'image' => 'assets/images/holland-lop-rabbit.jpg',
    ],
    'Persian & Maine Coon Lion/Teddy Clip' => [
        'category' => 'Cat',
        'image' => 'https://images.unsplash.com/photo-1533738363-b7f9aef128ce?auto=format&fit=crop&w=700&q=80',
    ],
    'Angora & Lionhead Detangling Spa' => [
        'category' => 'Rabbit',
        'image' => 'https://images.unsplash.com/photo-1535241749838-299277b6305f?auto=format&fit=crop&w=700&q=80',
    ],
    'Ultrasonic Emmi-Pet Dental Hygiene' => [
        'category' => 'Dog',
        'image' => 'https://images.unsplash.com/photo-1587300003388-59208cc962cb?auto=format&fit=crop&w=700&q=80',
    ],
    'Double-Coat De-Shedding Mud Treatment' => [
        'category' => 'Dog',
        'image' => 'https://images.unsplash.com/photo-1552053831-71594a27632d?auto=format&fit=crop&w=700&q=80',
    ],
    'Feline Claw Spa & Soft Paws Application' => [
        'category' => 'Cat',
        'image' => 'https://images.unsplash.com/photo-1495360010541-f48722b34f7d?auto=format&fit=crop&w=700&q=80',
    ],
];

$fallbackImages = [
    'Dog' => [
        'https://images.unsplash.com/photo-1516734212186-a967f81ad0d7?auto=format&fit=crop&w=700&q=80',
        'https://images.unsplash.com/photo-1587300003388-59208cc962cb?auto=format&fit=crop&w=700&q=80',
        'https://images.unsplash.com/photo-1552053831-71594a27632d?auto=format&fit=crop&w=700&q=80',
    ],
    'Cat' => [
        'https://images.unsplash.com/photo-1573865526739-10659fec78a5?auto=format&fit=crop&w=700&q=80',
        'https://images.unsplash.com/photo-1533738363-b7f9aef128ce?auto=format&fit=crop&w=700&q=80',
        'https://images.unsplash.com/photo-1495360010541-f48722b34f7d?auto=format&fit=crop&w=700&q=80',
    ],
    'Rabbit' => [
        'https://images.unsplash.com/photo-1585110396000-c9ffd4e4b308?auto=format&fit=crop&w=700&q=80',
        'assets/images/holland-lop-rabbit.jpg',
        'https://images.unsplash.com/photo-1535241749838-299277b6305f?auto=format&fit=crop&w=700&q=80',
    ],
];
$speciesCounters = ['Dog' => 0, 'Cat' => 0, 'Rabbit' => 0];

$services = [];
$result = $conn->query("SELECT ServiceID, ServiceName, ServiceTier, FullDescription, BasePrice FROM services WHERE ActiveStatus = 1 AND ServiceName NOT IN ('Bronze Essential', 'Silver Deluxe', 'Gold Royal') ORDER BY ServiceID ASC");
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $name = $row['ServiceName'];
        if (isset($serviceMeta[$name])) {
            $row['Category'] = $serviceMeta[$name]['category'];
            $row['Image'] = $serviceMeta[$name]['image'];
        } else {
            $nameLower = strtolower($name);
            if (str_contains($nameLower, 'cat') || str_contains($nameLower, 'feline')) {
                $cat = 'Cat';
            } elseif (str_contains($nameLower, 'rabbit') || str_contains($nameLower, 'bunny')) {
                $cat = 'Rabbit';
            } else {
                $cat = 'Dog';
            }
            $row['Category'] = $cat;
            $idx = $speciesCounters[$cat] % count($fallbackImages[$cat]);
            $row['Image'] = $fallbackImages[$cat][$idx];
            $speciesCounters[$cat]++;
        }

        $row['BadgeClass'] = $row['Category'] === 'Dog'
            ? 'badge-dog'
            : ($row['Category'] === 'Cat' ? 'badge-cat' : 'badge-rabbit');

        $services[] = $row;
    }
}

$pageTitle = 'Our Services';
$activePage = 'services';
$promoTip = '💡 Filter our specialized services by Dog, Cat, or Rabbit below!';
require_once __DIR__ . '/includes/header.php';
?>

  <section class="page-banner">
    <div class="container">
      <h1 class="text-drop-shadow">Our Specialized <span class="text-glow-neon" style="color:var(--accent-light);">Pet Care Services</span></h1>
      <p>Browse our tailored grooming, dermatology, and hygiene treatments for Dogs, Cats, and Rabbits—priced transparently in Malaysian Ringgit (RM).</p>
    </div>
  </section>

  <main class="section">
    <div class="container">

      <?php if (isAdmin()): ?>
        <div class="calc-panel" style="margin-bottom: 2rem; border-left: 4px solid var(--accent);">
          <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:1rem;">
            <div>
              <span class="badge badge-gold">🛡️ Admin Edit Mode Active</span>
              <h3 style="margin: 0.35rem 0 0; color: var(--primary-dark);">Manage Services Directly on Site</h3>
            </div>
            <button type="button" class="btn btn-primary" onclick="document.getElementById('adminAddServiceBox').style.display = document.getElementById('adminAddServiceBox').style.display === 'none' ? 'block' : 'none';">
              + Add New Service
            </button>
          </div>

          <?php if ($adminMsg !== ''): ?>
            <div style="background:#dcfce7; color:#166534; padding:0.75rem 1rem; border-radius:8px; margin-top:1rem;"><?= htmlspecialchars($adminMsg) ?></div>
          <?php endif; ?>
          <?php if ($adminErr !== ''): ?>
            <div style="background:#fee2e2; color:#991b1b; padding:0.75rem 1rem; border-radius:8px; margin-top:1rem;"><?= htmlspecialchars($adminErr) ?></div>
          <?php endif; ?>

          <form id="adminAddServiceBox" method="POST" action="services.php" style="display:none; margin-top:1.25rem; padding-top:1.25rem; border-top:1px solid var(--border);">
            <input type="hidden" name="admin_action" value="add_service">
            <div class="form-grid">
              <div class="form-group">
                <label>Service Name (include Dog / Cat / Rabbit) *</label>
                <input type="text" name="service_name" class="form-control" placeholder="e.g., Dog Blueberry Facial Spa" required />
              </div>
              <div class="form-group">
                <label>Tier *</label>
                <select name="service_tier" class="form-control" required>
                  <option value="Bronze">Bronze</option>
                  <option value="Silver">Silver</option>
                  <option value="Gold">Gold</option>
                </select>
              </div>
              <div class="form-group">
                <label>Price (RM) *</label>
                <input type="number" step="0.01" min="1" name="base_price" class="form-control" placeholder="90.00" required />
              </div>
              <div class="form-group full">
                <label>Description *</label>
                <textarea name="full_description" class="form-control" rows="2" required></textarea>
              </div>
            </div>
            <button type="submit" class="btn btn-primary" style="margin-top:0.75rem;">Save New Service</button>
          </form>
        </div>
      <?php endif; ?>

      <div class="filter-bar" role="region" aria-label="Service Category Filter">
        <div class="filter-buttons">
          <button type="button" class="filter-btn active" data-category="All">🐾 All Pets</button>
          <button type="button" class="filter-btn" data-category="Dog">🐶 Dog Services</button>
          <button type="button" class="filter-btn" data-category="Cat">🐱 Cat Services</button>
          <button type="button" class="filter-btn" data-category="Rabbit">🐰 Rabbit Services</button>
        </div>
        <span id="phpServiceCountLabel" style="font-weight: 600; color: var(--text-muted);">
          Showing all <?= count($services) ?> services
        </span>
      </div>

      <div id="phpServicesGrid" class="grid-3">
        <?php foreach ($services as $idx => $service): ?>
          <article class="card reveal" data-category="<?= htmlspecialchars($service['Category']) ?>" style="transition-delay: <?= ($idx % 3) * 0.1 ?>s;">
            <img src="<?= htmlspecialchars($service['Image']) ?>" alt="<?= htmlspecialchars($service['ServiceName']) ?>" class="card-img" loading="lazy" />
            <div class="card-body">
              <div class="card-meta">
                <span class="badge <?= htmlspecialchars($service['BadgeClass']) ?> text-bouncy">
                  <?= htmlspecialchars($service['Category']) ?>
                </span>
                <span class="price-tag text-drop-shadow">RM <?= number_format((float)$service['BasePrice'], 0) ?></span>
              </div>
              <h3 class="card-title"><?= htmlspecialchars($service['ServiceName']) ?></h3>
              <p class="card-desc"><?= htmlspecialchars($service['FullDescription']) ?></p>

              <?php if (isAdmin()): ?>
                <div style="display:flex; gap:0.5rem; margin-top:0.75rem;">
                  <button type="button" class="btn btn-outline" style="flex:1; padding:0.5rem;" onclick="toggleEditCard(<?= (int)$service['ServiceID'] ?>)">✏️ Edit</button>
                  <form method="POST" action="services.php" onsubmit="return confirm('Delete this service?');" style="flex:1;">
                    <input type="hidden" name="admin_action" value="delete_service">
                    <input type="hidden" name="service_id" value="<?= (int)$service['ServiceID'] ?>">
                    <button type="submit" class="btn" style="width:100%; padding:0.5rem; background:#fee2e2; color:#991b1b; border:none;">🗑️ Delete</button>
                  </form>
                </div>

                <form id="edit-form-<?= (int)$service['ServiceID'] ?>" method="POST" action="services.php" style="display:none; margin-top:1rem; padding-top:1rem; border-top:1px solid var(--border);">
                  <input type="hidden" name="admin_action" value="edit_service">
                  <input type="hidden" name="service_id" value="<?= (int)$service['ServiceID'] ?>">
                  <div class="form-group" style="margin-bottom:0.5rem;">
                    <input type="text" name="service_name" class="form-control" value="<?= htmlspecialchars($service['ServiceName']) ?>" required />
                  </div>
                  <div style="display:flex; gap:0.5rem; margin-bottom:0.5rem;">
                    <select name="service_tier" class="form-control">
                      <?php foreach (['Bronze', 'Silver', 'Gold'] as $t): ?>
                        <option value="<?= $t ?>" <?= $service['ServiceTier'] === $t ? 'selected' : '' ?>><?= $t ?></option>
                      <?php endforeach; ?>
                    </select>
                    <input type="number" step="0.01" min="1" name="base_price" class="form-control" value="<?= htmlspecialchars($service['BasePrice']) ?>" required />
                  </div>
                  <div class="form-group" style="margin-bottom:0.5rem;">
                    <textarea name="full_description" class="form-control" rows="2" required><?= htmlspecialchars($service['FullDescription']) ?></textarea>
                  </div>
                  <button type="submit" class="btn btn-primary" style="width:100%; padding:0.5rem;">Save Changes</button>
                </form>
              <?php else: ?>
                <a href="booking.php?service_id=<?= (int)$service['ServiceID'] ?>" class="btn btn-outline">Select Service</a>
              <?php endif; ?>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    </div>
  </main>

  <script>
    function toggleEditCard(id) {
      const form = document.getElementById('edit-form-' + id);
      if (form) {
        form.style.display = form.style.display === 'none' ? 'block' : 'none';
      }
    }

    const filterButtons = document.querySelectorAll('.filter-btn');
    const serviceCards = document.querySelectorAll('#phpServicesGrid .card');
    const countLabel = document.getElementById('phpServiceCountLabel');
    const totalCount = serviceCards.length;

    filterButtons.forEach(btn => {
      btn.addEventListener('click', () => {
        filterButtons.forEach(b => b.classList.remove('active'));
        btn.classList.add('active');

        const selected = btn.getAttribute('data-category');
        let visibleCount = 0;

        serviceCards.forEach(card => {
          const match = selected === 'All' || card.getAttribute('data-category') === selected;
          card.style.display = match ? '' : 'none';
          if (match) visibleCount++;
        });

        if (countLabel) {
          countLabel.textContent = selected === 'All'
            ? `Showing all ${totalCount} services`
            : `Showing ${visibleCount} of ${totalCount} services (${selected}s)`;
        }
      });
    });
  </script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
