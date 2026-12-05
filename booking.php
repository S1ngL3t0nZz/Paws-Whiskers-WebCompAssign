<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

requireCustomer();

$userId = (int)$_SESSION['user_id'];
$preselectedServiceId = (int)($_GET['service_id'] ?? 0);
$errors = [];
$success = '';

$pets = [];
$petStmt = $conn->prepare('SELECT PetID, PetName, AnimalType FROM pets WHERE UserID = ? ORDER BY PetName ASC');
$petStmt->bind_param('i', $userId);
$petStmt->execute();
$petRes = $petStmt->get_result();
while ($row = $petRes->fetch_assoc()) {
    $pets[] = $row;
}
$petStmt->close();

$services = [];
$svcRes = $conn->query('SELECT ServiceID, ServiceName, ServiceTier, BasePrice FROM services WHERE ActiveStatus = 1 ORDER BY ServiceID ASC');
if ($svcRes) {
    while ($row = $svcRes->fetch_assoc()) {
        $services[] = $row;
    }
}

$groomers = ['Aiman Hakim', 'Mei Ling', 'Priya Nair', 'Daniel Tan'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $petId = (int)($_POST['pet_id'] ?? 0);
    $serviceId = (int)($_POST['service_id'] ?? 0);
    $groomer = trim($_POST['groomer'] ?? '');
    $bookingDate = trim($_POST['booking_date'] ?? '');
    $bookingTime = trim($_POST['booking_time'] ?? '');

    $validPet = false;
    foreach ($pets as $p) {
        if ((int)$p['PetID'] === $petId) {
            $validPet = true;
            break;
        }
    }

    $servicePrice = null;
    foreach ($services as $s) {
        if ((int)$s['ServiceID'] === $serviceId) {
            $servicePrice = (float)$s['BasePrice'];
            break;
        }
    }

    if (!$validPet) {
        $errors[] = 'Please select a valid registered pet.';
    }
    if ($servicePrice === null) {
        $errors[] = 'Please select a valid grooming service.';
    }
    if (!in_array($groomer, $groomers, true)) {
        $errors[] = 'Please select a valid groomer.';
    }
    if ($bookingDate === '' || $bookingDate < date('Y-m-d')) {
        $errors[] = 'Booking date must be today or in the future.';
    }
    if ($bookingTime === '') {
        $errors[] = 'Please select a booking time.';
    }

    if (empty($errors)) {
        $status = 'Pending';
        $stmt = $conn->prepare(
            'INSERT INTO appointments (PetID, ServiceID, ChosenGroomerName, BookingDate, BookingTime, TotalCalculatedPrice, BookingStatus) VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->bind_param('iisssds', $petId, $serviceId, $groomer, $bookingDate, $bookingTime, $servicePrice, $status);
        if ($stmt->execute()) {
            $success = 'Appointment booked successfully! Status: Pending.';
        } else {
            $errors[] = 'Failed to save appointment. Please try again.';
        }
        $stmt->close();
    }
}

$pageTitle = 'Book an Appointment';
$activePage = 'booking';
$promoTip = '📅 Select your registered pet, service package, and preferred groomer below!';
require_once __DIR__ . '/includes/header.php';
?>

  <section class="page-banner">
    <div class="container">
      <h1 class="text-drop-shadow">Book Your Pet's <span class="text-glow-neon" style="color:var(--accent-light);">Spa Appointment</span></h1>
      <p>Schedule your visit in under 60 seconds using our database-connected scheduling dashboard.</p>
    </div>
  </section>

  <main class="section">
    <div class="container" style="max-width: 820px;">
      <div class="calc-panel">
        <h2 style="color: var(--primary-dark); margin-bottom: 1.25rem;">🐾 Appointment Scheduling Dashboard</h2>

        <?php if ($success): ?>
          <div style="background:#d4edda; color:#155724; padding:0.85rem 1rem; border-radius:8px; margin-bottom:1rem;">
            <?= htmlspecialchars($success) ?> <a href="dashboard.php" style="font-weight:700;">View in Dashboard →</a>
          </div>
        <?php endif; ?>

        <?php if (!empty($errors)): ?>
          <div style="background:#f8d7da; color:#721c24; padding:0.85rem 1rem; border-radius:8px; margin-bottom:1rem;">
            <ul style="margin:0; padding-left:1.2rem;">
              <?php foreach ($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?>
            </ul>
          </div>
        <?php endif; ?>

        <?php if (empty($pets)): ?>
          <p>You need to register a pet before booking. <a href="dashboard.php" class="btn btn-primary" style="margin-left:0.5rem;">Add a Pet in Dashboard</a></p>
        <?php else: ?>
          <form method="POST" action="booking.php" id="phpBookingForm">
            <div class="form-grid">
              <div class="form-group">
                <label for="pet_id">Select Registered Pet *</label>
                <select id="pet_id" name="pet_id" class="form-control" required>
                  <option value="">-- Choose your pet --</option>
                  <?php foreach ($pets as $pet): ?>
                    <option value="<?= (int)$pet['PetID'] ?>">
                      <?= htmlspecialchars($pet['PetName']) ?> (<?= htmlspecialchars($pet['AnimalType']) ?>)
                    </option>
                  <?php endforeach; ?>
                </select>
              </div>

              <div class="form-group">
                <label for="groomer">Select Groomer *</label>
                <select id="groomer" name="groomer" class="form-control" required>
                  <option value="">-- Choose a groomer --</option>
                  <?php foreach ($groomers as $g): ?>
                    <option value="<?= htmlspecialchars($g) ?>"><?= htmlspecialchars($g) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>

              <div class="form-group full">
                <label for="service_id">Select Grooming Service *</label>
                <select id="service_id" name="service_id" class="form-control" required>
                  <option value="">-- Choose a service --</option>
                  <?php foreach ($services as $svc): ?>
                    <option value="<?= (int)$svc['ServiceID'] ?>" <?= $preselectedServiceId === (int)$svc['ServiceID'] ? 'selected' : '' ?>>
                      <?= htmlspecialchars($svc['ServiceName']) ?> (<?= htmlspecialchars($svc['ServiceTier']) ?>) — RM <?= number_format((float)$svc['BasePrice'], 2) ?>
                    </option>
                  <?php endforeach; ?>
                </select>
              </div>

              <div class="form-group">
                <label for="booking_date">Preferred Date *</label>
                <input type="date" id="booking_date" name="booking_date" class="form-control" min="<?= date('Y-m-d') ?>" required />
              </div>

              <div class="form-group">
                <label for="booking_time">Preferred Time *</label>
                <input type="time" id="booking_time" name="booking_time" class="form-control" required />
              </div>
            </div>

            <button type="submit" class="btn btn-primary" style="width:100%; margin-top:1.25rem;">Confirm Booking</button>
          </form>
        <?php endif; ?>
      </div>
    </div>
  </main>

  <script>
    const form = document.getElementById('phpBookingForm');
    if (form) {
      form.addEventListener('submit', function (e) {
        const dateVal = document.getElementById('booking_date').value;
        const today = new Date().toISOString().split('T')[0];
        if (dateVal < today) {
          e.preventDefault();
          alert('Please select today or a future date.');
        }
      });
    }
  </script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
