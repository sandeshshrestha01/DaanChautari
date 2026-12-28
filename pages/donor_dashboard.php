<?php


//--------------- Bootstrap: load config + DB before any HTML output ----------------
require_once "../database/config.php";
require_once "../database/db.php";
require_once __DIR__ . '/../includes/validation/DonationValidator.php';

//--------------- Auth Guard (before header.php so redirects still work)----------------
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'donor') {
    set_flash_message('error', 'Please log in as a Donor to access this page.');
    header("Location: " . BASE_URL . "auth/login.php");
    exit;
}

$donor_id   = $_SESSION['user_id'];
$donor_name = $_SESSION['user_name'];
$town       = $_SESSION['town'] ?? '';

// Keep the stored donation status synchronized with approved recipient quantities.
// This makes increased stock appear as Available again on the donor dashboard.
try {
    $pdo->prepare("
        UPDATE donations d
        SET d.status = CASE
            WHEN d.quantity > COALESCE((
                SELECT SUM(dr.quantity)
                FROM donation_requests dr
                WHERE dr.donation_id = d.donation_id
                  AND dr.status = 'approved'
            ), 0) THEN 'available'
            ELSE 'not_available'
        END
        WHERE d.donor_id = :donor_id
    
    ")->execute(['donor_id' => $donor_id]);
} catch (PDOException $e) {
    // The dashboard can still render using the calculated stock in its listing query.
}


//--------------- Detect AJAX (fetch) request ----------------─
$is_ajax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) &&
           strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

//--------------- Helper: AJAX JSON response OR flash + redirect ----------------─────
function ajax_respond(bool $ok, string $msg, bool $is_ajax): void {
    if ($is_ajax) {
        header('Content-Type: application/json');
        echo json_encode(['ok' => $ok, 'message' => $msg]);
        exit;
    }
    set_flash_message($ok ? 'success' : 'error', $msg);
    header('Location: donor_dashboard.php');
    exit;
}

//--------------- Handle POST: Add New Donation ---------------------------─
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_donation') {
    $title       = trim($_POST['title']    ?? '');
    $category    = trim($_POST['category'] ?? '');
    $category    = DonationValidator::resolveCategory($category, $_POST['custom_category'] ?? '');
    $quantity    = DonationValidator::parseQuantity($_POST['quantity'] ?? 1);
    $description = DonationValidator::cleanDescription($_POST['description'] ?? '');
    $town        = trim($_POST['town']     ?? '');

    if (DonationValidator::isValid($title, $category, $quantity, $town)) {

        //--------------- Image Upload ---------------──
        $photo_path = null;
        if (!empty($_FILES['image']['name'])) {
            $file       = $_FILES['image'];
            $img_types  = ['image/jpeg','image/png','image/webp','image/gif'];
            $max_size   = 3 * 1024 * 1024; // 3 MB
            $upload_dir = __DIR__ . '/../assets/images/donations/';

            if (!in_array($file['type'], $img_types)) {
                ajax_respond(false, 'Invalid image type. Allowed: JPG, PNG, WEBP, GIF.', $is_ajax);
            }
            if ($file['size'] > $max_size) {
                ajax_respond(false, 'Image is too large. Maximum size is 3 MB.', $is_ajax);
            }

            $ext      = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            $filename = 'donation_' . uniqid() . '.' . $ext;
            $dest     = $upload_dir . $filename;

            if (!move_uploaded_file($file['tmp_name'], $dest)) {
                ajax_respond(false, 'Image upload failed. Please try again.', $is_ajax);
            }
            $photo_path = 'assets/images/donations/' . $filename;
        }

        try {
            $stmt = $pdo->prepare("
                INSERT INTO donations (donor_id, title, category, quantity, description, town, img_url, status)
                VALUES (:donor_id, :title, :category, :quantity, :description, :town, :img_url, 'available')
            ");
            $stmt->execute([
                'donor_id'    => $donor_id,
                'title'       => $title,
                'category'    => $category,
                'quantity'    => $quantity,
                'description' => $description,
                'town'        => $town,
                'img_url'     => $photo_path,
            ]);
            ajax_respond(true, "Your donation \"$title\" has been listed successfully!", $is_ajax);
        } catch (PDOException $e) {
            ajax_respond(false, 'Failed to add donation. Please try again.', $is_ajax);
        }
    } else {
        ajax_respond(false, 'Please fill in all required fields correctly.', $is_ajax);
    }
}

//--------------- Handle POST: Delete Donation ----------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_donation') {
    $del_id = (int)($_POST['donation_id'] ?? 0);

    if ($del_id > 0) {
        try {
            // Confirm that this donation belongs to the logged-in donor.
            $stmt = $pdo->prepare("SELECT img_url FROM donations WHERE donation_id = :id AND donor_id = :donor_id");
            $stmt->execute(['id' => $del_id, 'donor_id' => $donor_id]);
            $item_to_delete = $stmt->fetch();

            if (!$item_to_delete) {
                set_flash_message('error', 'Donation not found or you do not have permission to delete it.');
            } else {
                // Delete related requests first so the donation can also be deleted
                // when the database foreign key does not use ON DELETE CASCADE.
                $pdo->beginTransaction();
                $stmt = $pdo->prepare("DELETE FROM donation_requests WHERE donation_id = :id");
                $stmt->execute(['id' => $del_id]);

                $stmt = $pdo->prepare("DELETE FROM donations WHERE donation_id = :id AND donor_id = :donor_id");
                $stmt->execute(['id' => $del_id, 'donor_id' => $donor_id]);
                $pdo->commit();

                // Remove the image only after the database deletion succeeds.
                if (!empty($item_to_delete['img_url'])) {
                    $photo_filename = basename($item_to_delete['img_url']);
                    $target_image_path = __DIR__ . '/../assets/images/donations/' . $photo_filename;
                    if (is_file($target_image_path)) {
                        @unlink($target_image_path);
                    }
                }

                set_flash_message('success', 'Donation and its related requests were deleted successfully.');
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            set_flash_message('error', 'Could not delete the donation. Please try again.');
        }
    }

    header("Location: donor_dashboard.php");
    exit;
}

//--------------- Now that all POSTs are handled, output HTML ---------------─
$extra_css  = ['dashboard.css'];
$page_title = 'Donor Dashboard';
include_once "../includes/header.php";

//--------------- Fetch Stats ----------------------------───
try {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM donations WHERE donor_id = :id");
    $stmt->execute(['id' => $donor_id]);
    $total_donations = $stmt->fetchColumn();

    // Count only donations that still have stock after approved requests.
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM donations d
        WHERE d.donor_id = :id
          AND d.status = 'available'
          AND d.quantity > COALESCE((
              SELECT SUM(dr.quantity)
              FROM donation_requests dr
              WHERE dr.donation_id = d.donation_id
                AND dr.status = 'approved'
          ), 0)
    ");
    $stmt->execute(['id' => $donor_id]);
    $available_count = $stmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM donation_requests dr
        JOIN donations d ON dr.donation_id = d.donation_id
        WHERE d.donor_id = :id AND dr.status = 'approved'");
    $stmt->execute(['id' => $donor_id]);
    $approved_count = $stmt->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM donation_requests dr
        JOIN donations d ON dr.donation_id = d.donation_id
        WHERE d.donor_id = :id AND dr.status = 'pending'
    ");
    $stmt->execute(['id' => $donor_id]);
    $pending_requests = $stmt->fetchColumn();

} catch (PDOException $e) {
    $total_donations  = $available_count = $approved_count = $pending_requests = 0;
}

//--------------- Fetch My Donations ---------------───
try {
    $stmt = $pdo->prepare("
        SELECT
            d.donation_id,
            d.title,
            d.category,
            d.quantity AS quantity,
            d.town,
            CASE
                WHEN d.quantity - COALESCE((
                    SELECT SUM(dr.quantity)
                    FROM donation_requests dr
                    WHERE dr.donation_id = d.donation_id
                      AND dr.status = 'approved'
                ), 0) <= 0 THEN 'not_available'
                ELSE d.status
            END AS status,
            d.donated_at,
            d.description,
            d.img_url
        FROM donations d
        WHERE d.donor_id = :id
        ORDER BY d.donated_at DESC
        LIMIT 20
    ");
    $stmt->execute(['id' => $donor_id]);
    $my_donations = $stmt->fetchAll();
} catch (PDOException $e) {
    $my_donations = [];
}

//--------------- Fetch Incoming Requests on My Donations ----
try {
$stmt = $pdo->prepare("
    SELECT
        dr.request_id,
        dr.quantity AS requested_quantity,
        d.title AS donation_title,
        d.category,
        u.full_name AS recipient_name,
        COALESCE(r.town, u.town) AS recipient_town,
        dr.message,
        dr.status,
        dr.requested_at
    FROM donation_requests dr
    INNER JOIN donations d
        ON dr.donation_id = d.donation_id
    LEFT JOIN recipients r
        ON dr.recipient_id = r.recipient_id
    LEFT JOIN users u
        ON u.user_id = COALESCE(r.user_id, dr.recipient_id)
    WHERE d.donor_id = :id
      AND LOWER(TRIM(dr.status)) IN ('pending', 'approved')
    ORDER BY dr.requested_at DESC, dr.request_id DESC
");

$stmt->execute(['id' => $donor_id]);
$incoming_requests = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log("Incoming requests error: " . $e->getMessage());
    $incoming_requests = [];
}

// Helper: status badge CSS class
function badge_class(string $status): string {
    return match($status) {
        'available'     => 'badge-info',
        'not_available' => 'badge-danger',
        'approved'      => 'badge-success',
        'requested' => 'badge-pending',
        'rejected'  => 'badge-danger',
        'pending'   => 'badge-pending',
        default     => 'badge-info',
    };
}

//--------------- Fetch Dynamic Categories from Database ----------------------------
$default_cats = ['Food', 'Clothing', 'Education', 'Essential Needs'];
try {
    $db_cats = $pdo->query("SELECT DISTINCT category FROM donations WHERE category IS NOT NULL AND category != ''")->fetchAll(PDO::FETCH_COLUMN);
    $categories = array_values(array_unique(array_merge($default_cats, $db_cats)));
} catch (PDOException $e) {
    $categories = $default_cats;
}
?>

<div class="dashboard-wrapper" style="padding-top: 100px;">

    <!-- ══ HEADER BANNER ----------------------------══ -->
    <div class="db-header-banner">
        <div class="db-header-text">
            <h2>Welcome back, <?php echo htmlspecialchars($donor_name);?>!</h2>
            <p>Manage your donations and see who is requesting your help from the community.</p>
        </div>
        <div style="display:flex; gap:12px; flex-wrap:wrap; align-items:center;">
            <span class="db-header-badge">Donor Account</span>
            <a href="#add-donation-form" class="btn-primary-db" style="border-radius:30px;">+ Post a Donation</a>
        </div>
    </div>

    <!-- ══ STAT CARDS ---------------------- -->
    <div class="db-metrics-grid">
        <div class="db-stat-card">
            <div class="db-stat-number"><?php echo $total_donations; ?></div>
            <div class="db-stat-label">Total Donations</div>
        </div>
        <div class="db-stat-card yellow-border">
            <div class="db-stat-number"><?php echo $available_count; ?></div>
            <div class="db-stat-label">Currently Available</div>
        </div>
        <div class="db-stat-card blue-border">
            <div class="db-stat-number"><?php echo $approved_count; ?></div>
            <div class="db-stat-label">Items Approved</div>
        </div>
        <div class="db-stat-card purple-border">
            <div class="db-stat-number"><?php echo $pending_requests; ?></div>
            <div class="db-stat-label">Pending Requests</div>
        </div>
    </div>

    <!-- ══ MAIN 2-COLUMN GRID ----------------------══ -->
    <div class="db-content-grid">

        <!-- LEFT: My Donations Table -->
        <div>
            <div class="db-panel">
                <div class="db-panel-title">
                    <span>My Donations</span>
                    <span style="font-size:13px; color:#999; font-weight:400;">Latest 20</span>
                </div>

                <?php if (empty($my_donations)): ?>
                    <div style="text-align:center; padding:40px 20px; color:#999;">
                        <div style="font-size:48px; margin-bottom:12px;">📭</div>
                        <p style="font-size:15px;">You haven't posted any donations yet.</p>
                        <a href="#add-donation-form" class="btn-primary-db" style="margin-top:15px; display:inline-block; border-radius:30px;">Post Your First Donation</a>
                    </div>
                <?php else: ?>
                    <div class="db-table-wrapper">
                        <table class="db-table">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Item</th>
                                    <th>Category</th>
                                    <th>Qty</th>
                                    <th>Town</th>
                                    <th>Status</th>
                                    <th>Posted</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($my_donations as $i => $d): ?>
                                <tr>
                                    <td style="color:#aaa; font-size:12px;"><?php echo $i + 1; ?></td>
                                    <td><strong><?php echo htmlspecialchars($d['title']); ?></strong></td>
                                    <td><?php echo htmlspecialchars($d['category']); ?></td>
                                    <td><?php echo $d['quantity']; ?></td>
                                    <td><?php echo htmlspecialchars($d['town']); ?></td>
                                    <td>
                                        <span class="badge <?php echo badge_class($d['status']); ?>">
                                            <?php echo $d['status'] === 'not_available' ? 'Unavailable' : ucfirst($d['status']); ?>
                                        </span>
                                    </td>
                                    <td style="font-size:12px; color:#999;">
                                        <?php echo date('d M Y', strtotime($d['donated_at'])); ?>
                                    </td>
                                    <td>
                                        <div style="display:flex; gap:6px; align-items:center; flex-wrap:wrap;">
                                            <a href="donation_edit.php?id=<?php echo (int)$d['donation_id']; ?>"
                                               style="background:#e8f5e9; color:#2e7d32; text-decoration:none; padding:5px 10px; border-radius:6px; font-size:12px; cursor:pointer; font-weight:600; display:inline-block;">
                                                <i class="fa-solid fa-pen"></i> Edit
                                            </a>
                                            <form method="POST" action="donor_dashboard.php" onsubmit="return confirm('Remove this donation listing? This may also remove its related requests.');" style="display:inline; margin:0;">
                                                <input type="hidden" name="action" value="delete_donation">
                                                <input type="hidden" name="donation_id" value="<?php echo (int)$d['donation_id']; ?>">
                                                <button type="submit" style="background:#ffebee; color:#c62828; border:none; padding:5px 10px; border-radius:6px; font-size:12px; cursor:pointer; font-weight:600;">
                                                    <i class="fa-solid fa-trash"></i> Delete
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Incoming Requests on my donations -->
            <div class="db-panel">
                <div class="db-panel-title">
                    <span><i class="fa-solid fa-bell"></i>Requests on My Donations</span>
                    <span style="font-size:13px; color:#999; font-weight:400;"><?php echo count($incoming_requests); ?> total</span>
                </div>

                <?php if (empty($incoming_requests)): ?>
                    <div style="text-align:center; padding:30px 20px; color:#aaa;">
                        <div style="margin-bottom:12px;">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 576 512"
                                 width="48" height="48" fill="#cccccc">
                                <path d="M466.8 186.5l42.5-42.5 34.7 0c17.7 0 32-14.3 32-32l0-64c0-17.7-14.3-32-32-32L223.6 16c-29 0-57.3 9.3-80.7 26.5L16.3 135.8c-17.8 13.1-21.6 38.1-8.5 55.9s38.1 21.6 55.9 8.5L183.4 112 296 112c13.3 0 24 10.7 24 24s-10.7 24-24 24l-72 0c-17.7 0-32 14.3-32 32s14.3 32 32 32l152.2 0c33.9 0 66.5-13.5 90.5-37.5zm-357.5 139L66.7 368 32 368c-17.7 0-32 14.3-32 32l0 64c0 17.7 14.3 32 32 32l320.5 0c29 0 57.3-9.3 80.7-26.5l126.6-93.3c17.8-13.1 21.6-38.1 8.5-55.9s-38.1-21.6-55.9-8.5L392.6 400 280 400c-13.3 0-24-10.7-24-24s10.7-24 24-24l72 0c17.7 0 32-14.3 32-32s-14.3-32-32-32l-152.2 0c-33.9 0-66.5 13.5-90.5 37.5z"/>
                            </svg>
                        </div>
                        <p style="font-size:14px;">No one has requested your donations yet.</p>
                    </div>
                <?php else: ?>
                    <div class="db-table-wrapper">
                        <table class="db-table">
                            <thead>
    <tr>
        <th>Item Requested</th>
        <th>Recipient</th>
        <th>Town</th>
        <th>Qty</th>
        <th>Message</th>
        <th>Status</th>
        <th>Requested</th>
    </tr>
</thead>
                            <tbody>
                                <?php foreach ($incoming_requests as $r): ?>
                                <tr>
                                    <td>
                                        <strong><?php echo htmlspecialchars($r['donation_title']); ?></strong>
                                        <br><span style="font-size:11px; color:#aaa;"><?php echo htmlspecialchars($r['category']); ?></span>
                                    </td>
                                    <td><?php echo htmlspecialchars($r['recipient_name']); ?></td>
                                    <td><?php echo htmlspecialchars($r['recipient_town']); ?></td>
                                    <td>
                                        <?php echo (int)$r['requested_quantity']; ?>
                                    </td>
                                    <td style="max-width:180px; font-size:12px; color:#777;">
                                        <?php echo $r['message'] ? htmlspecialchars(mb_strimwidth($r['message'], 0, 80, '…')) : '<em style="color:#ccc;">No message</em>'; ?>
                                    </td>
                                    <td>
                                        <span class="badge <?php echo badge_class($r['status']); ?>">
                                            <?php echo ucfirst($r['status']); ?>
                                        </span>
                                    </td>
                                    <td style="font-size:12px; color:#999;">
                                        <?php echo date('d M Y', strtotime($r['requested_at'])); ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- RIGHT SIDEBAR: Add donation form + quick tips -->
        <div>
            <!-- Add Donation Form -->
            <div class="db-panel" id="add-donation-form">
                <div class="db-panel-title">Post a New Donation</div>

                <form id="quick-donate-form" method="POST" action="donor_dashboard.php" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="add_donation">

                    <div class="form-group">
                        <label for="dd_title">Item Name <span style="color:#c62828;">*</span></label>
                        <input type="text" id="dd_title" name="title" class="form-control"
                               placeholder="e.g. Winter Blankets" required maxlength="150">
                    </div>

                    <div class="form-group">
                        <label for="dd_category">Category <span style="color:#c62828;">*</span></label>
                        <select id="dd_category" name="category" class="form-control" required onchange="toggleCustomCategory(this, 'dd_custom_cat_wrap')">
                            <option value="">— Select Category —</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?php echo htmlspecialchars($cat); ?>"><?php echo cat_emoji($cat) . ' ' . htmlspecialchars($cat); ?></option>
                            <?php endforeach; ?>
                            <option value="Other">Other</option>
                        </select>
                    </div>

                    <div class="form-group" id="dd_custom_cat_wrap" style="display:none; margin-top: -10px; margin-bottom: 15px;">
                        <label for="dd_custom_category" style="font-size:13px; font-weight:600; color:#2e7d32;">Specify Custom Category <span style="color:#c62828;">*</span></label>
                        <input type="text" id="dd_custom_category" name="custom_category" class="form-control"
                               placeholder="e.g. Furniture, Sports equipment..." maxlength="50" style="border-color:#a5d6a7; background:#f1f8e9;">
                    </div>
                    <div class="form-group">
                        <label for="dd_image">Item Image <span style="color:#aaa; font-size:11px;">(optional · JPG/PNG/WEBP · max 3MB)</span></label>
                        <input type="file" id="dd_image" name="image" class="form-control"
                               accept="image/jpeg,image/png,image/webp,image/gif"
                               style="padding:6px; cursor:pointer;"
                               onchange="previewDonationImage(this)">
                        <div id="dd_image_preview" style="display:none; margin-top:10px; text-align:center;">
                            <img id="dd_image_thumb" src="" alt="Preview"
                                 style="max-width:100%; max-height:160px; border-radius:8px; border:2px solid #c8e6c9; object-fit:cover;">
                            <button type="button" onclick="clearDonationImage()"
                                    style="display:block; margin:6px auto 0; background:#ffebee; color:#c62828; border:none; padding:4px 12px; border-radius:6px; font-size:12px; cursor:pointer; font-weight:600;">
                                ✕ Remove image
                            </button>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="dd_quantity">Quantity <span style="color:#c62828;">*</span></label>
                        <input type="number" id="dd_quantity" name="quantity" class="form-control"
                               min="1" value="1" required>
                    </div>

                    <div class="form-group">
                        <label for="dd_town">Your Town / City <span style="color:#c62828;">*</span></label>
                        <input type="text" id="dd_town" name="town" class="form-control" value="<?php echo htmlspecialchars($town); ?>"
                               placeholder="e.g. Kathmandu" required maxlength="100">
                    </div>

                    <div class="form-group">
                        <label for="dd_desc">Description <span style="color:#aaa; font-size:11px;">(optional)</span></label>
                        <textarea id="dd_desc" name="description" class="form-control"
                                  rows="3" placeholder="Condition, size, quantity details…" style="resize:vertical;"></textarea>
                    </div>

                    <button type="submit" id="dd-submit-btn" class="btn-primary-db" style="width:100%; border-radius:8px; padding:12px; font-size:15px; position:relative;">
                        List Donation
                    </button>
                </form>
            </div>

            <!-- Quick Tips Card -->
            <div class="db-panel" style="background: linear-gradient(135deg,#e8f5e9,#f1f8e9); border-color:#c8e6c9;">
                <div class="db-panel-title" style="color:#255027;">💡 Donor Tips</div>
                <ul style="list-style:none; padding:0; font-size:13px; color:#343e2e; line-height:2;">
                    <li>✅ Add a clear description to get faster requests</li>
                    <li><i class="fa-solid fa-location-pin"></i> List your correct town so nearby recipients find you</li>
                    <li><i class="fa-solid fa-bell"></i>Requests are reviewed and approved by our admin team</li>
                    <li>🗑 You can remove listings that are still "Available"</li>
                    <li><i class="fa-solid fa-gift"></i> Every donation makes a real difference — thank you!</li>
                </ul>
            </div>

        
        </div>
    </div>



</div>

</body>

<script>
function toggleCustomCategory(selectEl, wrapId) {
    const wrap  = document.getElementById(wrapId);
    const input = wrap ? wrap.querySelector('input') : null;
    if (selectEl.value === 'Other') {
        if (wrap) wrap.style.display = 'block';
        if (input) {
            input.required = true;
            input.focus();
        }
    } else {
        if (wrap) wrap.style.display = 'none';
        if (input) {
            input.required = false;
            input.value = '';
        }
    }
}

function previewDonationImage(input) {
    const preview = document.getElementById('dd_image_preview');
    const thumb   = document.getElementById('dd_image_thumb');
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = function (e) {
            thumb.src = e.target.result;
            preview.style.display = 'block';
        };
        reader.readAsDataURL(input.files[0]);
    }
}

function clearDonationImage() {
    document.getElementById('dd_image').value = '';
    document.getElementById('dd_image_thumb').src = '';
    document.getElementById('dd_image_preview').style.display = 'none';
}

//--------------- AJAX donation form submission ---------------------------─
document.getElementById('quick-donate-form').addEventListener('submit', function (e) {
    e.preventDefault();

    const form   = this;
    const btn    = document.getElementById('dd-submit-btn');
    const origTxt = btn.innerHTML;

    // Show loading state
    btn.disabled  = true;
    btn.innerHTML = '<span style="display:inline-flex;align-items:center;gap:8px;">'
                  + '<svg width="18" height="18" viewBox="0 0 38 38" xmlns="http://www.w3.org/2000/svg" stroke="#fff">'
                  + '<g fill="none" fill-rule="evenodd"><g transform="translate(1 1)" stroke-width="2">'
                  + '<circle stroke-opacity=".4" cx="18" cy="18" r="18"/>'
                  + '<path d="M36 18c0-9.94-8.06-18-18-18"><animateTransform attributeName="transform" type="rotate" from="0 18 18" to="360 18 18" dur="0.8s" repeatCount="indefinite"/></path>'
                  + '</g></g></svg> Posting…</span>';

    const data = new FormData(form);

    fetch('donor_dashboard.php', {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: data
    })
    .then(res => res.json())
    .then(json => {
        if (json.ok) {
            // Show success toast, then reload to refresh table + stats
            Swal.fire({
                icon: 'success',
                title: 'Posted!',
                text: json.message,
                timer: 2200,
                timerProgressBar: true,
                showConfirmButton: false,
                toast: true,
                position: 'top-end'
            }).then(() => {
                window.location.reload();
            });
        } else {
            Swal.fire({
                icon: 'error',
                title: 'Oops…',
                text: json.message,
                confirmButtonColor: '#c62828'
            });
            btn.disabled  = false;
            btn.innerHTML = origTxt;
        }
    })
    .catch(() => {
        Swal.fire({
            icon: 'error',
            title: 'Network error',
            text: 'Could not reach the server. Please try again.',
            confirmButtonColor: '#c62828'
        });
        btn.disabled  = false;
        btn.innerHTML = origTxt;
    });
});
</script>

</html>