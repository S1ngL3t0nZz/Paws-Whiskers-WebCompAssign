<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

requireCustomer();

$userId = (int)$_SESSION['user_id'];
$preselectedServiceId = (int)($_GET['service_id'] ?? 0);
$calcPkg = trim($_GET['pkg'] ?? '');
$calcEst = trim($_GET['est'] ?? '');
$calcSize = trim($_GET['size'] ?? '');
$calcCount = (int)($_GET['count'] ?? 0);
$calcAddons = trim($_GET['addons'] ?? '');
$calcGroomer = trim($_GET['groomer'] ?? '');

$errors = [];
$success = '';
$createdCount = 0;

$pets = [];
$petStmt = $conn->prepare('SELECT PetID, PetName, AnimalType FROM pets WHERE UserID = ? ORDER BY PetName ASC');
$petStmt->bind_param('i', $userId);
$petStmt->execute();
$petRes = $petStmt->get_result();
while ($row = $petRes->fetch_assoc()) {
    $pets[] = $row;
}
$petStmt->close();

function getServiceCategory(string $name): string
{
    $lower = strtolower($name);
    if (str_contains($lower, 'cat') || str_contains($lower, 'feline')) {
        return 'Cat';
    }
    if (str_contains($lower, 'rabbit') || str_contains($lower, 'bunny') || str_contains($lower, 'lop') || str_contains($lower, 'angora')) {
        return 'Rabbit';
    }
    return 'Dog';
}

$services = [];
$servicesById = [];
$svcRes = $conn->query('SELECT ServiceID, ServiceName, ServiceTier, BasePrice FROM services WHERE ActiveStatus = 1 ORDER BY ServiceID ASC');
if ($svcRes) {
    while ($row = $svcRes->fetch_assoc()) {
        $row['Category'] = getServiceCategory($row['ServiceName']);
        $services[] = $row;
        $servicesById[(int)$row['ServiceID']] = $row;
        if ($preselectedServiceId === 0 && $calcPkg !== '' && stripos($row['ServiceName'], $calcPkg) !== false) {
            $preselectedServiceId = (int)$row['ServiceID'];
        }
    }
}

$groomers = [
    'Any Available Master Stylist',
    'Sofya Vance',
    'Christy Foo',
    'Angelina',
    'Benjamin Czes',
];

$sizeOptions = [
    'Small' => ['label' => 'Small (Under 5 kg)', 'surcharge' => 0.00],
    'Medium' => ['label' => 'Medium (5 – 15 kg)', 'surcharge' => 20.00],
    'Large' => ['label' => 'Large (15 – 30 kg)', 'surcharge' => 45.00],
    'Giant' => ['label' => 'Giant (Over 30 kg)', 'surcharge' => 70.00],
];

$coatOptions = [
    'Healthy' => ['label' => 'Healthy & Well-Maintained', 'surcharge' => 0.00],
    'Mild Tangling' => ['label' => 'Mild Tangling / Heavy Shedding', 'surcharge' => 25.00],
    'Severe Matting' => ['label' => 'Severe Matting / Intensive Dematting', 'surcharge' => 55.00],
    'Sensitive Skin' => ['label' => 'Sensitive Skin / Medicated Care', 'surcharge' => 35.00],
];

$timeSlots = [
    '09:30:00' => '09:30 AM (Morning Fresh Slot)',
    '11:30:00' => '11:30 AM (Midday Spa Slot)',
    '14:00:00' => '02:00 PM (Afternoon Calm Slot)',
    '16:30:00' => '04:30 PM (Evening Express Slot)',
];

$defaultSize = 'Small';
foreach ($sizeOptions as $k => $v) {
    if ($calcSize !== '' && stripos($calcSize, $k) !== false) {
        $defaultSize = $k;
        break;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $selectedPetIds = array_map('intval', $_POST['pet_ids'] ?? []);
    $selectedServiceIds = array_map('intval', $_POST['service_ids'] ?? []);
    $groomer = trim($_POST['groomer'] ?? '');
    $bookingDate = trim($_POST['booking_date'] ?? '');
    $bookingTime = trim($_POST['booking_time'] ?? '');
    $petSize = $_POST['pet_size'] ?? 'Small';
    $coatCondition = $_POST['coat_condition'] ?? 'Healthy';

    $petsById = [];
    foreach ($pets as $p) {
        $petsById[(int)$p['PetID']] = $p;
    }
    $validPetIds = array_values(array_unique(array_filter($selectedPetIds, fn($id) => isset($petsById[$id]))));
    $validServiceIds = array_values(array_unique(array_filter($selectedServiceIds, fn($id) => isset($servicesById[$id]))));

    if (empty($validPetIds)) {
        $errors[] = 'Please select at least one registered pet.';
    }
    if (empty($validServiceIds)) {
        $errors[] = 'Please select at least one grooming service.';
    }
    if (!empty($validPetIds) && !empty($validServiceIds)) {
        $selectedSpecies = array_unique(array_map(fn($id) => $petsById[$id]['AnimalType'], $validPetIds));
        $serviceSpecies = array_unique(array_map(fn($id) => $servicesById[$id]['Category'], $validServiceIds));
        foreach ($selectedSpecies as $sp) {
            if (!in_array($sp, $serviceSpecies, true)) {
                $errors[] = "You selected a {$sp}, so please choose at least one {$sp} service.";
            }
        }
    }
    if (!in_array($groomer, $groomers, true)) {
        $errors[] = 'Please select a valid groomer.';
    }
    if (!isset($sizeOptions[$petSize])) {
        $petSize = 'Small';
    }
    if (!isset($coatOptions[$coatCondition])) {
        $coatCondition = 'Healthy';
    }
    if ($bookingDate === '' || $bookingDate < date('Y-m-d')) {
        $errors[] = 'Booking date must be today or in the future.';
    }
    if (!isset($timeSlots[$bookingTime])) {
        $errors[] = 'Please select a valid time slot.';
    }

    if (empty($errors)) {
        $petCount = count($validPetIds);
        $discountMultiplier = $petCount >= 2 ? 0.90 : 1.00;
        $sizeExtra = $sizeOptions[$petSize]['surcharge'];
        $coatExtra = $coatOptions[$coatCondition]['surcharge'];
        $extraPerPet = $sizeExtra + $coatExtra;
        $serviceCount = count($validServiceIds);

        $status = 'Pending';
        $stmt = $conn->prepare(
            'INSERT INTO appointments (PetID, ServiceID, ChosenGroomerName, BookingDate, BookingTime, TotalCalculatedPrice, BookingStatus) VALUES (?, ?, ?, ?, ?, ?, ?)'
        );

        foreach ($validPetIds as $pId) {
            $petType = $petsById[$pId]['AnimalType'];
            $matchingServices = array_values(array_filter($validServiceIds, fn($sId) => $servicesById[$sId]['Category'] === $petType));
            foreach ($matchingServices as $idx => $sId) {
                $base = (float)$servicesById[$sId]['BasePrice'];
                // Apply size/coat surcharge once per pet (on its first matching service)
                $rowSubtotal = $base + ($idx === 0 ? $extraPerPet : 0.0);
                $rowPrice = round($rowSubtotal * $discountMultiplier, 2);

                $stmt->bind_param('iisssds', $pId, $sId, $groomer, $bookingDate, $bookingTime, $rowPrice, $status);
                if ($stmt->execute()) {
                    $createdCount++;
                }
            }
        }
        $stmt->close();

        if ($createdCount > 0) {
            $success = "{$createdCount} appointment record(s) booked successfully! Status: Pending.";
        } else {
            $errors[] = 'Failed to save appointment(s). Please try again.';
        }
    }
}

$pageTitle = 'Book an Appointment';
$activePage = 'booking';
$promoTip = '📅 Book for multiple pets & services at once—2+ pets receive an automatic 10% Multi-Pet Discount!';
require_once __DIR__ . '/includes/header.php';
?>

  <section class="page-banner">
    <div class="container">
      <h1 class="text-drop-shadow">Book Your Pet's <span class="text-glow-neon" style="color:var(--accent-light);">Spa Appointment</span></h1>
      <p>Select one or more pets, customize services, weight &amp; coat care, and schedule your session.</p>
    </div>
  </section>

  <main class="section">
    <div class="container" style="max-width: 880px;">
      <div class="calc-panel">
        <h2 style="color: var(--primary-dark); margin-bottom: 1.25rem;">🐾 Multi-Pet Appointment Scheduling Dashboard</h2>

        <?php if ($calcPkg !== '' || $calcEst !== ''): ?>
          <div class="calc-estimate-banner" style="margin-bottom: 1.5rem;">
            <div class="estimate-banner-header">
              <div>
                <span class="badge badge-gold">🧾 Calculator Details Carried Over</span>
                <h3 style="margin: 0.35rem 0 0.15rem; color: var(--primary-dark); font-size: 1.12rem;">
                  <?= htmlspecialchars($calcPkg ?: 'Custom Grooming Combo') ?>
                  <?= $calcCount > 0 ? " ({$calcCount} Pet(s))" : '' ?>
                </h3>
                <p style="font-size: 0.88rem; color: var(--text-muted); margin: 0;">
                  <?= $calcSize ? 'Size: ' . htmlspecialchars($calcSize) . ' · ' : '' ?>
                  <?= $calcAddons ? 'Add-ons: ' . htmlspecialchars($calcAddons) : 'Standard package inclusions' ?>
                </p>
              </div>
              <?php if ($calcEst !== ''): ?>
                <div class="estimate-total-pill">
                  <span style="font-size: 0.72rem; text-transform: uppercase; letter-spacing: 0.06em; color: var(--text-muted); font-weight: 700; display: block;">Calculator Estimate</span>
                  <span style="font-size: 1.4rem; font-weight: 800; color: var(--accent);">RM <?= number_format((float)$calcEst, 2) ?></span>
                </div>
              <?php endif; ?>
            </div>
          </div>
        <?php endif; ?>

        <?php if ($success): ?>
          <div style="background:#d4edda; color:#155724; padding:0.9rem 1rem; border-radius:8px; margin-bottom:1.25rem;">
            <?= htmlspecialchars($success) ?> <a href="dashboard.php" style="font-weight:700;">View in Dashboard →</a>
          </div>
        <?php endif; ?>

        <?php if (!empty($errors)): ?>
          <div style="background:#f8d7da; color:#721c24; padding:0.9rem 1rem; border-radius:8px; margin-bottom:1.25rem;">
            <ul style="margin:0; padding-left:1.2rem;">
              <?php foreach ($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?>
            </ul>
          </div>
        <?php endif; ?>

        <?php if (empty($pets)): ?>
          <p>You need to register a pet before booking. <a href="dashboard.php" class="btn btn-primary" style="margin-left:0.5rem;">Add a Pet in Dashboard</a></p>
        <?php else: ?>
          <form method="POST" action="booking.php<?= $_SERVER['QUERY_STRING'] ? '?' . htmlspecialchars($_SERVER['QUERY_STRING']) : '' ?>" id="phpBookingForm">
            <div class="form-grid">
              <!-- 1. Multi-Pet Checkboxes -->
              <div class="form-group full">
                <label>1. Select Registered Pet(s) * <small style="color:var(--text-muted); font-weight:500;">(Select 2+ for automatic 10% Multi-Pet Discount)</small></label>
                <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(210px, 1fr)); gap:0.65rem; margin-top:0.35rem;">
                  <?php foreach ($pets as $idx => $pet): ?>
                    <label style="display:flex; align-items:center; gap:0.5rem; padding:0.65rem 0.85rem; border:1px solid var(--border); border-radius:8px; background:#fff; cursor:pointer; font-weight:600;">
                      <input type="checkbox" name="pet_ids[]" class="pet-checkbox" data-pet-type="<?= htmlspecialchars($pet['AnimalType']) ?>" value="<?= (int)$pet['PetID'] ?>" <?= $idx === 0 ? 'checked' : '' ?> />
                      <span><?= htmlspecialchars($pet['PetName']) ?> (<?= htmlspecialchars($pet['AnimalType']) ?>)</span>
                    </label>
                  <?php endforeach; ?>
                </div>
              </div>

              <!-- 2. Multi-Service Checkboxes -->
              <div class="form-group full">
                <label>2. Select Grooming Service(s) * <small id="speciesFilterHint" style="color:var(--text-muted); font-weight:500;">(Filtered by your selected pet species)</small></label>
                <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(250px, 1fr)); gap:0.65rem; margin-top:0.35rem;" id="serviceListGrid">
                  <?php foreach ($services as $svc): ?>
                    <?php $isChecked = ($preselectedServiceId === (int)$svc['ServiceID']); ?>
                    <label class="service-item" data-category="<?= htmlspecialchars($svc['Category']) ?>" style="display:flex; align-items:flex-start; gap:0.55rem; padding:0.7rem 0.85rem; border:1px solid var(--border); border-radius:8px; background:#fff; cursor:pointer;">
                      <input type="checkbox" name="service_ids[]" class="service-checkbox" data-category="<?= htmlspecialchars($svc['Category']) ?>" data-price="<?= htmlspecialchars($svc['BasePrice']) ?>" value="<?= (int)$svc['ServiceID'] ?>" <?= $isChecked ? 'checked' : '' ?> style="margin-top:0.2rem;" />
                      <span>
                        <strong><?= htmlspecialchars($svc['ServiceName']) ?></strong><br>
                        <small style="color:var(--text-muted);"><?= htmlspecialchars($svc['Category']) ?> · <?= htmlspecialchars($svc['ServiceTier']) ?> · RM <?= number_format((float)$svc['BasePrice'], 2) ?></small>
                      </span>
                    </label>
                  <?php endforeach; ?>
                </div>
              </div>

              <!-- 3. Weight / Size -->
              <div class="form-group">
                <label for="pet_size">3. Pet Weight / Size *</label>
                <select id="pet_size" name="pet_size" class="form-control">
                  <?php foreach ($sizeOptions as $key => $opt): ?>
                    <option value="<?= htmlspecialchars($key) ?>" data-surcharge="<?= $opt['surcharge'] ?>" <?= $defaultSize === $key ? 'selected' : '' ?>>
                      <?= htmlspecialchars($opt['label']) ?> (+RM <?= number_format($opt['surcharge'], 0) ?>)
                    </option>
                  <?php endforeach; ?>
                </select>
              </div>

              <!-- 4. Coat Health Condition -->
              <div class="form-group">
                <label for="coat_condition">4. Coat Health Condition *</label>
                <select id="coat_condition" name="coat_condition" class="form-control">
                  <?php foreach ($coatOptions as $key => $opt): ?>
                    <option value="<?= htmlspecialchars($key) ?>" data-surcharge="<?= $opt['surcharge'] ?>">
                      <?= htmlspecialchars($opt['label']) ?> (+RM <?= number_format($opt['surcharge'], 0) ?>)
                    </option>
                  <?php endforeach; ?>
                </select>
              </div>

              <!-- 5. Groomer -->
              <div class="form-group full">
                <label for="groomer">5. Preferred Certified Groomer *</label>
                <select id="groomer" name="groomer" class="form-control" required>
                  <?php foreach ($groomers as $g): ?>
                    <option value="<?= htmlspecialchars($g) ?>" <?= ($calcGroomer !== '' && stripos($g, $calcGroomer) !== false) ? 'selected' : '' ?>>
                      <?= htmlspecialchars($g) ?>
                    </option>
                  <?php endforeach; ?>
                </select>
              </div>

              <!-- 6. Date & Time Slot -->
              <div class="form-group">
                <label for="booking_date">6. Appointment Date *</label>
                <input type="date" id="booking_date" name="booking_date" class="form-control" min="<?= date('Y-m-d') ?>" required />
              </div>

              <div class="form-group">
                <label for="booking_time">7. Preferred Time Slot *</label>
                <select id="booking_time" name="booking_time" class="form-control" required>
                  <?php foreach ($timeSlots as $val => $label): ?>
                    <option value="<?= htmlspecialchars($val) ?>"><?= htmlspecialchars($label) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
            </div>

            <!-- Live Fee Tally Card -->
            <div class="live-fee-card" style="margin-top: 1.25rem;">
              <div>
                <span style="font-size: 0.9rem; font-weight: 700; color: var(--primary-dark);">Live Estimated Total:</span>
                <small id="liveDiscountNote" style="display:block; color:var(--text-muted);"></small>
              </div>
              <span id="phpLiveFeeAmount" style="font-size: 1.35rem; font-weight: 800; color: var(--accent);">RM 0.00</span>
            </div>

            <button type="submit" class="btn btn-primary" style="width:100%; margin-top:1.25rem;">Confirm Booking</button>
          </form>
        <?php endif; ?>
      </div>
    </div>
  </main>

  <script>
    (function () {
      const petChecks = document.querySelectorAll('.pet-checkbox');
      const svcItems = document.querySelectorAll('.service-item');
      const svcChecks = document.querySelectorAll('.service-checkbox');
      const speciesHint = document.getElementById('speciesFilterHint');
      const sizeSel = document.getElementById('pet_size');
      const coatSel = document.getElementById('coat_condition');
      const feeDisplay = document.getElementById('phpLiveFeeAmount');
      const discountNote = document.getElementById('liveDiscountNote');

      function getSelectedSpecies() {
        const set = new Set();
        petChecks.forEach(c => {
          if (c.checked && c.dataset.petType) set.add(c.dataset.petType);
        });
        return set;
      }

      function syncSpeciesAndTotal() {
        const selectedSpecies = getSelectedSpecies();

        // Lock visible services strictly to selected pet species
        svcItems.forEach(item => {
          const cat = item.dataset.category;
          const cb = item.querySelector('.service-checkbox');
          const allowed = selectedSpecies.size > 0 && selectedSpecies.has(cat);
          item.style.display = allowed ? 'flex' : 'none';
          if (!allowed && cb) cb.checked = false;
        });

        if (speciesHint) {
          if (selectedSpecies.size === 0) {
            speciesHint.textContent = '(Select at least one pet above to see matching services)';
          } else {
            speciesHint.textContent = '(Showing ' + Array.from(selectedSpecies).join(' & ') + ' services — choose at least one per species)';
          }
        }

        const checkedPets = Array.from(petChecks).filter(c => c.checked);
        const petCount = checkedPets.length;
        const sizeExtra = sizeSel ? parseFloat(sizeSel.selectedOptions[0]?.dataset.surcharge || '0') : 0;
        const coatExtra = coatSel ? parseFloat(coatSel.selectedOptions[0]?.dataset.surcharge || '0') : 0;

        let total = 0;
        checkedPets.forEach(petCb => {
          const petType = petCb.dataset.petType;
          let petSvcSum = 0;
          svcChecks.forEach(svcCb => {
            if (svcCb.checked && svcCb.dataset.category === petType) {
              petSvcSum += parseFloat(svcCb.dataset.price || '0');
            }
          });
          if (petSvcSum > 0) {
            total += petSvcSum + sizeExtra + coatExtra;
          }
        });

        if (petCount >= 2 && total > 0) {
          total *= 0.90;
          if (discountNote) discountNote.textContent = `${petCount} pets selected — 10% Multi-Pet Discount applied!`;
        } else {
          if (discountNote) discountNote.textContent = `${petCount} pet(s) selected`;
        }
        if (feeDisplay) feeDisplay.textContent = 'RM ' + total.toFixed(2);
      }

      petChecks.forEach(c => c.addEventListener('change', syncSpeciesAndTotal));
      svcChecks.forEach(c => c.addEventListener('change', syncSpeciesAndTotal));
      if (sizeSel) sizeSel.addEventListener('change', syncSpeciesAndTotal);
      if (coatSel) coatSel.addEventListener('change', syncSpeciesAndTotal);
      syncSpeciesAndTotal();

      const form = document.getElementById('phpBookingForm');
      if (form) {
        form.addEventListener('submit', function (e) {
          const selectedSpecies = getSelectedSpecies();
          if (selectedSpecies.size === 0) {
            e.preventDefault();
            alert('Please select at least one pet.');
            return;
          }
          for (const sp of selectedSpecies) {
            const hasSvc = Array.from(svcChecks).some(c => c.checked && c.dataset.category === sp);
            if (!hasSvc) {
              e.preventDefault();
              alert(`You selected a ${sp}, so please choose at least one ${sp} service.`);
              return;
            }
          }
          const dateVal = document.getElementById('booking_date').value;
          const today = new Date().toISOString().split('T')[0];
          if (dateVal < today) {
            e.preventDefault();
            alert('Please select today or a future date.');
          }
        });
      }
    })();
  </script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
