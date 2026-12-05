<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

requireCustomer();

$userId = (int)$_SESSION['user_id'];
$petSuccess = '';
$petError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_pet'], $_POST['pet_id'])) {
    $delPetId = (int)$_POST['pet_id'];
    $delStmt = $conn->prepare('DELETE FROM pets WHERE PetID = ? AND UserID = ?');
    $delStmt->bind_param('ii', $delPetId, $userId);
    if ($delStmt->execute() && $delStmt->affected_rows > 0) {
        $petSuccess = 'Pet profile removed.';
    }
    $delStmt->close();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_pet'])) {
    $petName = trim($_POST['pet_name'] ?? '');
    $animalType = $_POST['animal_type'] ?? '';
    $breed = trim($_POST['breed'] ?? '');
    $age = trim($_POST['age'] ?? '');
    $notes = trim($_POST['medical_notes'] ?? '');

    $allowedTypes = ['Dog', 'Cat', 'Rabbit'];
    if ($petName === '' || !in_array($animalType, $allowedTypes, true) || $breed === '' || $age === '') {
        $petError = 'Please fill in all required pet details.';
    } else {
        $stmt = $conn->prepare(
            'INSERT INTO pets (UserID, PetName, AnimalType, Breed, Age, SpecialMedicalNotes) VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->bind_param('isssss', $userId, $petName, $animalType, $breed, $age, $notes);
        if ($stmt->execute()) {
            $petSuccess = 'Pet profile added successfully!';
        } else {
            $petError = 'Could not add pet profile.';
        }
        $stmt->close();
    }
}

$pets = [];
$petStmt = $conn->prepare('SELECT PetID, PetName, AnimalType, Breed, Age, SpecialMedicalNotes FROM pets WHERE UserID = ? ORDER BY PetID DESC');
$petStmt->bind_param('i', $userId);
$petStmt->execute();
$petResult = $petStmt->get_result();
while ($row = $petResult->fetch_assoc()) {
    $pets[] = $row;
}
$petStmt->close();

$bookings = [];
$bookStmt = $conn->prepare(
    'SELECT a.AppointmentID, p.PetName, s.ServiceName, s.ServiceTier, a.ChosenGroomerName, a.BookingDate, a.BookingTime, a.TotalCalculatedPrice, a.BookingStatus
     FROM appointments a
     INNER JOIN pets p ON a.PetID = p.PetID
     INNER JOIN services s ON a.ServiceID = s.ServiceID
     WHERE p.UserID = ?
     ORDER BY a.BookingDate DESC, a.BookingTime DESC'
);
$bookStmt->bind_param('i', $userId);
$bookStmt->execute();
$bookResult = $bookStmt->get_result();
while ($row = $bookResult->fetch_assoc()) {
    $bookings[] = $row;
}
$bookStmt->close();

$pageTitle = 'Customer Dashboard';
$activePage = 'dashboard';
$promoTip = '🐾 Manage your registered pets and track real-time grooming appointment statuses!';
require_once __DIR__ . '/includes/header.php';
?>

  <section class="page-banner">
    <div class="container">
      <h1 class="text-drop-shadow">Welcome, <span class="text-glow-neon" style="color:var(--accent-light);"><?= htmlspecialchars($_SESSION['full_name']) ?></span></h1>
      <p>Manage your furry companions and view your chronological appointment booking history.</p>
    </div>
  </section>

  <main class="section">
    <div class="container">
      <div class="grid-2" style="gap: 2rem; margin-bottom: 2.5rem;">
        <div class="calc-panel">
          <h2 style="color: var(--primary-dark); margin-bottom: 1rem;">🐾 Add New Pet</h2>
          <?php if ($petSuccess): ?>
            <div style="background:#d4edda; color:#155724; padding:0.75rem 1rem; border-radius:8px; margin-bottom:1rem;"><?= htmlspecialchars($petSuccess) ?></div>
          <?php endif; ?>
          <?php if ($petError): ?>
            <div style="background:#f8d7da; color:#721c24; padding:0.75rem 1rem; border-radius:8px; margin-bottom:1rem;"><?= htmlspecialchars($petError) ?></div>
          <?php endif; ?>

          <form method="POST" action="dashboard.php">
            <input type="hidden" name="add_pet" value="1">
            <div class="form-group" style="margin-bottom:0.85rem;">
              <label for="pet_name">Pet Name *</label>
              <input type="text" id="pet_name" name="pet_name" class="form-control" required />
            </div>
            <div class="form-group" style="margin-bottom:0.85rem;">
              <label for="animal_type">Animal Type *</label>
              <select id="animal_type" name="animal_type" class="form-control" required>
                <option value="Dog">🐶 Dog</option>
                <option value="Cat">🐱 Cat</option>
                <option value="Rabbit">🐰 Rabbit</option>
              </select>
            </div>
            <div class="form-group" style="margin-bottom:0.85rem;">
              <label for="breed">Breed *</label>
              <input type="text" id="breed" name="breed" class="form-control" required />
            </div>
            <div class="form-group" style="margin-bottom:0.85rem;">
              <label for="age">Age (e.g., 2 years, 6 months) *</label>
              <input type="text" id="age" name="age" class="form-control" required />
            </div>
            <div class="form-group" style="margin-bottom:1rem;">
              <label for="medical_notes">Special Medical Notes / Allergies</label>
              <textarea id="medical_notes" name="medical_notes" class="form-control" rows="2"></textarea>
            </div>
            <button type="submit" class="btn btn-primary" style="width:100%;">Save Pet Profile</button>
          </form>
        </div>

        <div class="calc-panel">
          <h2 style="color: var(--primary-dark); margin-bottom: 1rem;">🐶 My Registered Pets</h2>
          <?php if (empty($pets)): ?>
            <p style="color:var(--text-muted);">No pets registered yet. Add your first pet on the left!</p>
          <?php else: ?>
            <div style="overflow-x:auto;">
              <table class="comparison-table" style="width:100%;">
                <thead>
                  <tr>
                    <th>Name</th>
                    <th>Type</th>
                    <th>Breed</th>
                    <th>Age</th>
                    <th>Action</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($pets as $pet): ?>
                    <tr>
                      <td><strong><?= htmlspecialchars($pet['PetName']) ?></strong></td>
                      <td><?= htmlspecialchars($pet['AnimalType']) ?></td>
                      <td><?= htmlspecialchars($pet['Breed']) ?></td>
                      <td><?= htmlspecialchars($pet['Age']) ?></td>
                      <td>
                        <form method="POST" action="dashboard.php" onsubmit="return confirm('Remove this pet profile?');" style="display:inline;">
                          <input type="hidden" name="delete_pet" value="1">
                          <input type="hidden" name="pet_id" value="<?= (int)$pet['PetID'] ?>">
                          <button type="submit" style="padding:0.25rem 0.6rem; border:none; border-radius:6px; background:#fee2e2; color:#991b1b; font-size:0.8rem; font-weight:600; cursor:pointer;">Remove</button>
                        </form>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </div>
      </div>

      <div class="calc-panel">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:1rem; margin-bottom:1rem;">
          <h2 style="color: var(--primary-dark); margin:0;">📅 Appointment Booking History</h2>
          <a href="booking.php" class="btn btn-primary">+ New Booking</a>
        </div>

        <?php if (empty($bookings)): ?>
          <p style="color:var(--text-muted);">You have no appointments yet. <a href="booking.php">Book a grooming session</a>.</p>
        <?php else: ?>
          <div style="overflow-x:auto;">
            <table class="comparison-table" style="width:100%;">
              <thead>
                <tr>
                  <th>ID</th>
                  <th>Pet</th>
                  <th>Service Package</th>
                  <th>Groomer</th>
                  <th>Date &amp; Time</th>
                  <th>Price</th>
                  <th>Status</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($bookings as $b): ?>
                  <tr>
                    <td>#<?= (int)$b['AppointmentID'] ?></td>
                    <td><?= htmlspecialchars($b['PetName']) ?></td>
                    <td><?= htmlspecialchars($b['ServiceName']) ?> (<?= htmlspecialchars($b['ServiceTier']) ?>)</td>
                    <td><?= htmlspecialchars($b['ChosenGroomerName']) ?></td>
                    <td><?= htmlspecialchars($b['BookingDate']) ?> at <?= htmlspecialchars(substr($b['BookingTime'], 0, 5)) ?></td>
                    <td><strong>RM <?= number_format((float)$b['TotalCalculatedPrice'], 2) ?></strong></td>
                    <td>
                      <span class="badge <?= $b['BookingStatus'] === 'Completed' ? 'badge-dog' : ($b['BookingStatus'] === 'Confirmed' ? 'badge-cat' : 'badge-gold') ?>">
                        <?= htmlspecialchars($b['BookingStatus']) ?>
                      </span>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
