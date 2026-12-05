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

$sizeSurcharges = [
    'Small' => 0.00,
    'Medium' => 20.00,
    'Large' => 45.00,
    'Giant' => 70.00,
];

$coatSurcharges = [
    'Healthy' => 0.00,
    'Mild Tangling' => 25.00,
    'Severe Matting' => 55.00,
    'Sensitive Skin' => 35.00,
];

$pets = [];
$petsById = [];
$petStmt = $conn->prepare('SELECT PetID, PetName, AnimalType, PetWeight, CoatCondition FROM pets WHERE UserID = ? ORDER BY PetName ASC');
$petStmt->bind_param('i', $userId);
$petStmt->execute();
$petRes = $petStmt->get_result();
while ($row = $petRes->fetch_assoc()) {
    $wExtra = $sizeSurcharges[$row['PetWeight']] ?? 0.00;
    $cExtra = $coatSurcharges[$row['CoatCondition']] ?? 0.00;
    $row['PetExtra'] = $wExtra + $cExtra;
    $pets[] = $row;
    $petsById[(int)$row['PetID']] = $row;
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

$packages = [];
$packagesById = [];
$services = [];
$servicesById = [];
$preselectedPackageId = 0;

$basePackageNames = ['Bronze Essential', 'Silver Deluxe', 'Gold Royal'];

$svcRes = $conn->query('SELECT ServiceID, ServiceName, ServiceTier, BasePrice FROM services WHERE ActiveStatus = 1 ORDER BY ServiceID ASC');
if ($svcRes) {
    while ($row = $svcRes->fetch_assoc()) {
        $sId = (int)$row['ServiceID'];
        if (in_array($row['ServiceName'], $basePackageNames, true)) {
            $packages[] = $row;
            $packagesById[$sId] = $row;
            if ($calcPkg !== '' && (stripos($calcPkg, $row['ServiceTier']) !== false || stripos($row['ServiceName'], $calcPkg) !== false)) {
                $preselectedPackageId = $sId;
            }
        } else {
            $row['Category'] = getServiceCategory($row['ServiceName']);
            $services[] = $row;
            $servicesById[$sId] = $row;
            if ($preselectedServiceId === 0 && $calcPkg !== '' && stripos($row['ServiceName'], $calcPkg) !== false) {
                $preselectedServiceId = $sId;
            }
        }
    }
}

$addonsCatalog = [
    'Micro-Bubble Ozone Detox' => ['label' => '🫧 Wash Treatments: Micro-Bubble Ozone Detox', 'price' => 35.00],
    'Ultrasonic Dental Scaling' => ['label' => '🦷 Dental Care: Ultrasonic Dental Scaling', 'price' => 45.00],
    'Dead Sea Mineral Mud Mask' => ['label' => '🌿 Wash Treatments: Dead Sea Mineral Mud Mask', 'price' => 40.00],
    'Organic Shea Paw Balm' => ['label' => '🐾 Nail Clippings: Organic Shea Paw Balm', 'price' => 20.00],
    'Gentle Dematting Extension' => ['label' => '✂️ Hair Trims: Gentle Dematting Extension', 'price' => 30.00],
];

$groomers = [
    'Any Available Master Stylist',
    'Sofya Vance',
    'Christy Foo',
    'Angelina',
    'Benjamin Czes',
];

$timeSlots = [
    '09:30:00' => '09:30 AM (Morning Fresh Slot)',
    '11:30:00' => '11:30 AM (Midday Spa Slot)',
    '14:00:00' => '02:00 PM (Afternoon Calm Slot)',
    '16:30:00' => '04:30 PM (Evening Express Slot)',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $selectedPetIds = array_map('intval', $_POST['pet_ids'] ?? []);
    $selectedPackageId = (int)($_POST['package_id'] ?? 0);
    $selectedServiceIds = array_map('intval', $_POST['service_ids'] ?? []);
    $selectedAddons = $_POST['addons'] ?? [];
    $groomer = trim($_POST['groomer'] ?? '');
    $bookingDate = trim($_POST['booking_date'] ?? '');
    $bookingTime = trim($_POST['booking_time'] ?? '');

    $validPetIds = array_values(array_unique(array_filter($selectedPetIds, fn($id) => isset($petsById[$id]))));
    $hasPackage = $selectedPackageId > 0 && isset($packagesById[$selectedPackageId]);
    $validServiceIds = array_values(array_unique(array_filter($selectedServiceIds, fn($id) => isset($servicesById[$id]))));
    $addonsTotalPerPet = 0.00;
    $isGoldPkg = $hasPackage && ($packagesById[$selectedPackageId]['ServiceTier'] === 'Gold');
    if (!$isGoldPkg) {
        foreach ($selectedAddons as $addonName) {
            if (isset($addonsCatalog[$addonName])) {
                $addonsTotalPerPet += $addonsCatalog[$addonName]['price'];
            }
        }
    }

    if (empty($validPetIds)) {
        $errors[] = 'Please select at least one registered pet.';
    }
    if (!$hasPackage && empty($validServiceIds)) {
        $errors[] = 'Please choose a Base Grooming Package (Bronze/Silver/Gold) or at least one Specialized Service.';
    }
    // If no base package is selected, every selected pet species must have a matching specialized service
    if (!$hasPackage && !empty($validPetIds) && !empty($validServiceIds)) {
        $selectedSpecies = array_unique(array_map(fn($id) => $petsById[$id]['AnimalType'], $validPetIds));
        $serviceSpecies = array_unique(array_map(fn($id) => $servicesById[$id]['Category'], $validServiceIds));
        foreach ($selectedSpecies as $sp) {
            if (!in_array($sp, $serviceSpecies, true)) {
                $errors[] = "You selected a {$sp} without a Base Package, so please choose at least one {$sp} service.";
            }
        }
    }
    if (!in_array($groomer, $groomers, true)) {
        $errors[] = 'Please select a valid groomer.';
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
        $status = 'Pending';

        $stmt = $conn->prepare(
            'INSERT INTO appointments (PetID, ServiceID, ChosenGroomerName, BookingDate, BookingTime, TotalCalculatedPrice, BookingStatus) VALUES (?, ?, ?, ?, ?, ?, ?)'
        );

        foreach ($validPetIds as $pId) {
            $petType = $petsById[$pId]['AnimalType'];
            $extraForThisPet = (float)$petsById[$pId]['PetExtra'] + $addonsTotalPerPet;
            $matchingServices = array_values(array_filter($validServiceIds, fn($sId) => $servicesById[$sId]['Category'] === $petType));

            $surchargeApplied = false;

            if ($hasPackage) {
                $pkgBase = (float)$packagesById[$selectedPackageId]['BasePrice'];
                $rowSubtotal = $pkgBase + $extraForThisPet;
                $rowPrice = round($rowSubtotal * $discountMultiplier, 2);
                $stmt->bind_param('iisssds', $pId, $selectedPackageId, $groomer, $bookingDate, $bookingTime, $rowPrice, $status);
                if ($stmt->execute()) {
                    $createdCount++;
                    $surchargeApplied = true;
                }
            }

            foreach ($matchingServices as $sId) {
                $base = (float)$servicesById[$sId]['BasePrice'];
                $rowSubtotal = $base + (!$surchargeApplied ? $extraForThisPet : 0.0);
                $rowPrice = round($rowSubtotal * $discountMultiplier, 2);
                $stmt->bind_param('iisssds', $pId, $sId, $groomer, $bookingDate, $bookingTime, $rowPrice, $status);
                if ($stmt->execute()) {
                    $createdCount++;
                    $surchargeApplied = true;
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
$promoTip = '📅 Pick a Bronze/Silver/Gold Package and/or Specialized Services—2+ pets get 10% off!';
require_once __DIR__ . '/includes/header.php';
?>

  <section class="page-banner">
    <div class="container">
      <h1 class="text-drop-shadow">Book Your Pet's <span class="text-glow-neon" style="color:var(--accent-light);">Spa Appointment</span></h1>
      <p>Choose your pet(s), pick a Bronze/Silver/Gold package, and add any specialized treatments.</p>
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
                <label>1. Select Registered Pet(s) * <small style="color:var(--text-muted); font-weight:500;">(Each pet carries its saved Weight &amp; Coat fee; 2+ pets get 10% off)</small></label>
                <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(240px, 1fr)); gap:0.65rem; margin-top:0.35rem;">
                  <?php foreach ($pets as $idx => $pet): ?>
                    <label style="display:flex; align-items:flex-start; gap:0.55rem; padding:0.7rem 0.85rem; border:1px solid var(--border); border-radius:8px; background:#fff; cursor:pointer;">
                      <input type="checkbox"
                             name="pet_ids[]"
                             class="pet-checkbox"
                             data-pet-type="<?= htmlspecialchars($pet['AnimalType']) ?>"
                             data-pet-extra="<?= htmlspecialchars($pet['PetExtra']) ?>"
                             value="<?= (int)$pet['PetID'] ?>"
                             <?= $idx === 0 ? 'checked' : '' ?>
                             style="margin-top:0.2rem;" />
                      <span>
                        <strong><?= htmlspecialchars($pet['PetName']) ?> (<?= htmlspecialchars($pet['AnimalType']) ?>)</strong><br>
                        <small style="color:var(--text-muted);">
                          <?= htmlspecialchars($pet['PetWeight']) ?> · <?= htmlspecialchars($pet['CoatCondition']) ?>
                          (+RM <?= number_format((float)$pet['PetExtra'], 0) ?>)
                        </small>
                      </span>
                    </label>
                  <?php endforeach; ?>
                </div>
              </div>

              <!-- 2. Base Grooming Package (Bronze / Silver / Gold) -->
              <div class="form-group full">
                <label for="package_id">2. Choose Base Grooming Package (Bronze / Silver / Gold)</label>
                <select id="package_id" name="package_id" class="form-control">
                  <option value="0" data-price="0">-- None (Specialized Services Only) --</option>
                  <?php foreach ($packages as $pkg): ?>
                    <option value="<?= (int)$pkg['ServiceID'] ?>"
                            data-price="<?= htmlspecialchars($pkg['BasePrice']) ?>"
                            data-tier="<?= htmlspecialchars($pkg['ServiceTier']) ?>"
                            <?= $preselectedPackageId === (int)$pkg['ServiceID'] ? 'selected' : '' ?>>
                      <?= htmlspecialchars($pkg['ServiceName']) ?> (<?= htmlspecialchars($pkg['ServiceTier']) ?>) — RM <?= number_format((float)$pkg['BasePrice'], 2) ?>
                    </option>
                  <?php endforeach; ?>
                </select>
              </div>

              <!-- 3. Specialized Services (species-locked) -->
              <div class="form-group full">
                <label>3. Add Specialized Service(s) <small id="speciesFilterHint" style="color:var(--text-muted); font-weight:500;">(Filtered by your selected pet species)</small></label>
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

              <!-- 4. Customized Spa & Medical Add-On Treatments -->
              <div class="form-group full" id="addonsSection">
                <label>4. Customized Spa &amp; Medical Add-On Treatments <small style="color:var(--text-muted); font-weight:500;">(Optional — applied per selected pet)</small></label>
                <div id="goldIncludedNote" style="display:none; background:#fff3cd; color:#856404; padding:0.75rem 1rem; border-radius:8px; margin-top:0.35rem; font-weight:600;">
                  ✨ Gold Royal Package is our all-inclusive flagship tier — spa &amp; medical add-ons are already included!
                </div>
                <div id="addonsGrid" style="display:grid; grid-template-columns:repeat(auto-fill, minmax(250px, 1fr)); gap:0.65rem; margin-top:0.35rem;">
                  <?php foreach ($addonsCatalog as $addonKey => $addon): ?>
                    <?php $isAddonChecked = ($calcAddons !== '' && stripos($calcAddons, $addonKey) !== false); ?>
                    <label style="display:flex; align-items:center; justify-content:space-between; gap:0.5rem; padding:0.65rem 0.85rem; border:1px solid var(--border); border-radius:8px; background:#fff; cursor:pointer;">
                      <span style="display:flex; align-items:center; gap:0.5rem;">
                        <input type="checkbox" name="addons[]" class="addon-checkbox" data-price="<?= htmlspecialchars($addon['price']) ?>" value="<?= htmlspecialchars($addonKey) ?>" <?= $isAddonChecked ? 'checked' : '' ?> />
                        <span style="font-size:0.9rem; font-weight:600;"><?= htmlspecialchars($addon['label']) ?></span>
                      </span>
                      <strong style="color:var(--accent); font-size:0.88rem;">+RM <?= number_format($addon['price'], 0) ?></strong>
                    </label>
                  <?php endforeach; ?>
                </div>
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
      const pkgSelect = document.getElementById('package_id');
      const svcItems = document.querySelectorAll('.service-item');
      const svcChecks = document.querySelectorAll('.service-checkbox');
      const addonChecks = document.querySelectorAll('.addon-checkbox');
      const speciesHint = document.getElementById('speciesFilterHint');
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
            speciesHint.textContent = '(Showing ' + Array.from(selectedSpecies).join(' & ') + ' services)';
          }
        }

        const checkedPets = Array.from(petChecks).filter(c => c.checked);
        const petCount = checkedPets.length;
        const selectedPkgOpt = pkgSelect ? pkgSelect.selectedOptions[0] : null;
        const pkgPrice = selectedPkgOpt ? parseFloat(selectedPkgOpt.dataset.price || '0') : 0;
        const isGoldPkg = selectedPkgOpt ? (selectedPkgOpt.dataset.tier === 'Gold') : false;

        const addonsGrid = document.getElementById('addonsGrid');
        const goldNote = document.getElementById('goldIncludedNote');
        if (isGoldPkg) {
          if (addonsGrid) addonsGrid.style.display = 'none';
          if (goldNote) goldNote.style.display = 'block';
          addonChecks.forEach(a => { a.checked = false; });
        } else {
          if (addonsGrid) addonsGrid.style.display = 'grid';
          if (goldNote) goldNote.style.display = 'none';
        }

        let addonsPerPet = 0;
        if (!isGoldPkg) {
          addonChecks.forEach(a => {
            if (a.checked) addonsPerPet += parseFloat(a.dataset.price || '0');
          });
        }

        let total = 0;
        checkedPets.forEach(petCb => {
          const petType = petCb.dataset.petType;
          const petExtra = parseFloat(petCb.dataset.petExtra || '0');
          let petSvcSum = 0;
          svcChecks.forEach(svcCb => {
            if (svcCb.checked && svcCb.dataset.category === petType) {
              petSvcSum += parseFloat(svcCb.dataset.price || '0');
            }
          });
          total += petExtra + addonsPerPet + pkgPrice + petSvcSum;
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
      if (pkgSelect) pkgSelect.addEventListener('change', syncSpeciesAndTotal);
      svcChecks.forEach(c => c.addEventListener('change', syncSpeciesAndTotal));
      addonChecks.forEach(a => a.addEventListener('change', syncSpeciesAndTotal));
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
          const hasPkg = pkgSelect && parseInt(pkgSelect.value, 10) > 0;
          const anySvc = Array.from(svcChecks).some(c => c.checked);
          if (!hasPkg && !anySvc) {
            e.preventDefault();
            alert('Please choose a Base Grooming Package (Bronze/Silver/Gold) or at least one Specialized Service.');
            return;
          }
          if (!hasPkg) {
            for (const sp of selectedSpecies) {
              const hasSvc = Array.from(svcChecks).some(c => c.checked && c.dataset.category === sp);
              if (!hasSvc) {
                e.preventDefault();
                alert(`You selected a ${sp} without a Base Package, so please choose at least one ${sp} service.`);
                return;
              }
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
