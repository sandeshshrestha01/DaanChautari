<?php
require_once "../database/config.php";
require_once "../database/db.php";

// Auth Guard - Ensure user is logged in
if (!isset($_SESSION['user_id'])) {
    set_flash_message('error', 'Please log in to browse and request donations.');
    header("Location: " . BASE_URL . "auth/login.php");
    exit;
}

$user_id   = $_SESSION['user_id'];
$user_role = $_SESSION['user_role'] ?? 'recipient';

// Resolve recipient_id from `recipients` table (same as recipient dashboard)
$recipient_id   = $user_id;
$recipient_info = null;
$user_town      = $_SESSION['town'] ?? '';

if ($user_role === 'recipient') {
    try {
        $stmt_rec = $pdo->prepare("SELECT recipient_id, reason, town, address FROM recipients WHERE user_id = :u_id");
        $stmt_rec->execute(['u_id' => $user_id]);
        $recipient_info = $stmt_rec->fetch();

        if ($recipient_info) {
            $recipient_id = $recipient_info['recipient_id'];
        } else {
            $ins_rec = $pdo->prepare("INSERT INTO recipients (user_id, town, address) VALUES (:u_id, :town, :address)");
            $ins_rec->execute([
                'u_id'    => $user_id,
                'town'    => !empty($user_town) ? $user_town : 'Kathmandu',
                'address' => $_SESSION['address'] ?? ''
            ]);
            $recipient_id = $pdo->lastInsertId();
            $recipient_info = [
                'recipient_id' => $recipient_id,
                'reason'       => null,
                'town'         => !empty($user_town) ? $user_town : 'Kathmandu',
                'address'      => $_SESSION['address'] ?? ''
            ];
        }
    } catch (PDOException $e) {
        $recipient_id   = $user_id;
        $recipient_info = null;
    }
}

// Handle POST: Submit Item Request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'request_item') {
    if ($user_role !== 'recipient') {
        set_flash_message('error', 'Only recipient accounts can request items.');
        header("Location: browse_donations.php");
        exit;
    }

    $donation_id = (int)($_POST['donation_id'] ?? 0);
    $quantity    = max(1, (int)($_POST['quantity'] ?? 1));
    $reason      = trim($_POST['reason'] ?? '');
    $town        = trim($_POST['town'] ?? '');
    $address     = trim($_POST['address'] ?? '');
    $message     = trim($_POST['message'] ?? '');

    if ($donation_id > 0) {
        try {
            $stmt_d = $pdo->prepare("SELECT quantity FROM donations WHERE donation_id = :d_id");
            $stmt_d->execute(['d_id' => $donation_id]);
            $don_item = $stmt_d->fetch();
            $available_qty = $don_item ? (int)$don_item['quantity'] : 1;

            if ($quantity > $available_qty) {
                set_flash_message('error', "Requested quantity ($quantity) cannot exceed available quantity ($available_qty).");
            } else {
                $check = $pdo->prepare("SELECT request_id FROM donation_requests WHERE donation_id = :d_id AND recipient_id = :r_id");
                $check->execute(['d_id' => $donation_id, 'r_id' => $recipient_id]);
                if ($check->fetch()) {
                    set_flash_message('warning', 'You have already requested this item.');
                } else {
                    if ($recipient_info && isset($recipient_info['recipient_id'])) {
                        $upd_rec = $pdo->prepare("
                            UPDATE recipients
                            SET reason = :reason, town = :town, address = :address, updated_at = NOW()
                            WHERE recipient_id = :r_id
                        ");
                        $upd_rec->execute([
                            'reason'  => $reason,
                            'town'    => !empty($town) ? $town : ($recipient_info['town'] ?? 'Kathmandu'),
                            'address' => $address,
                            'r_id'    => $recipient_id
                        ]);
                    }

                    $request_message = !empty($message) ? $message : ($reason ? "Reason: " . $reason : '');

                    $stmt = $pdo->prepare("
                        INSERT INTO donation_requests (donation_id, recipient_id, message, quantity, status, requested_at)
                        VALUES (:d_id, :r_id, :msg, :qty, 'pending', NOW())
                    ");
                    $stmt->execute([
                        'd_id' => $donation_id,
                        'r_id' => $recipient_id,
                        'msg'  => $request_message,
                        'qty'  => $quantity
                    ]);
                    set_flash_message('success', 'Your request has been submitted successfully!');
                }
            }
        } catch (PDOException $e) {
            set_flash_message('error', 'Could not submit request. Please try again.');
        }
    }
    header("Location: browse_donations.php");
    exit;
}

$extra_css  = ['dashboard.css', 'recipient_dashboard.css'];
$page_title = 'Browse Available Donations';
include_once "../includes/header.php";

// Fetch Filter Inputs
$filter_category = trim($_GET['category'] ?? '');
$filter_town     = trim($_GET['town'] ?? '');
$search_query    = trim($_GET['search'] ?? '');

// Fetch Dynamic Categories from Database
$default_cats = ['Food', 'Clothing', 'Education', 'Essential Needs'];
try {
    $db_cats = $pdo->query("SELECT DISTINCT category FROM donations WHERE category IS NOT NULL AND category != ''")->fetchAll(PDO::FETCH_COLUMN);
    $categories = array_values(array_unique(array_merge($default_cats, $db_cats)));
} catch (PDOException $e) {
    $categories = $default_cats;
}

// Fetch Towns for Filter Options
try {
    $towns = $pdo->query("SELECT DISTINCT town FROM donations WHERE status = 'available' AND town IS NOT NULL AND town != '' ORDER BY town ASC")->fetchAll(PDO::FETCH_COLUMN);
} catch (PDOException $e) {
    $towns = [];
}

// Fetch Available Donations with Filters

// Fetch Available Donations with Filters
try {
    $sql = "
        SELECT
            d.*,
            u.full_name AS donor_name
        FROM donations d
        JOIN users u ON d.donor_id = u.user_id
        WHERE d.status = 'available'
          AND d.quantity > 0
    ";

    $params = [];

    // Category filter
    if ($filter_category !== '') {
        $sql .= " AND d.category = :category";
        $params[':category'] = $filter_category;
    }

    // Town / City filter
    if ($filter_town !== '') {
        $sql .= " AND d.town LIKE :town";
        $params[':town'] = '%' . $filter_town . '%';
    }

    // Keyword search
    if ($search_query !== '') {
        $sql .= "
            AND (
                d.title LIKE :search_title
                OR d.description LIKE :search_description
                OR d.category LIKE :search_category
                OR d.town LIKE :search_town
            )
        ";

        $keyword = '%' . $search_query . '%';

        $params[':search_title']       = $keyword;
        $params[':search_description'] = $keyword;
        $params[':search_category']    = $keyword;
        $params[':search_town']        = $keyword;
    }

    // Latest donations first
    $sql .= " ORDER BY d.donated_at DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $all_donations = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log("Browse Donations Search Error: " . $e->getMessage());
    $all_donations = [];
}


// Track IDs user has already requested
$requested_ids = [];
if ($user_role === 'recipient') {
    try {
        $req_stmt = $pdo->prepare("SELECT donation_id FROM donation_requests WHERE recipient_id = :r_id");
        $req_stmt->execute(['r_id' => $recipient_id]);
        $requested_ids = $req_stmt->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException $e) {
        $requested_ids = [];
    }
}
?>

<div class="dashboard-wrapper recipient-page-wrap">

    <!-- Top Header Banner -->
    <div class="db-header-banner" style="margin-bottom: 25px;">
        <div class="db-header-text">
            <h2>Browse Available Donations</h2>
            <p>Find essential items donated by generous community members near your area.</p>
        </div>
        <?php if ($user_role === 'recipient'): ?>
            <a href="recipient_dashboard.php" class="btn-primary-db recipient-header-badge-btn">
                ← Recipient Dashboard
            </a>
        <?php else: ?>
            <a href="donor_dashboard.php" class="btn-primary-db recipient-header-badge-btn">
                ← Donor Dashboard
            </a>
        <?php endif; ?>
    </div>

    <!-- Main Grid Layout (Filters + Grid) -->
    <div class="recipient-grid-layout">

        <!-- Main Items Grid -->
        <div class="db-panel recipient-main-panel">
            <div class="recipient-panel-title-bar">
                <h3 class="recipient-panel-title-text">
                    <?php if (!empty($search_query) || !empty($filter_category) || !empty($filter_town)): ?>
                        Search Results
                    <?php else: ?>
                        All Available Donations
                    <?php endif; ?>
                </h3>
                <span class="recipient-count-subtitle"><?php echo count($all_donations); ?> items found</span>
            </div>

            <?php if (empty($all_donations)): ?>
                <div class="db-panel recipient-empty-card">
                    <div class="recipient-empty-icon"><i class="fa-solid fa-box"></i></div>
                    <p class="recipient-empty-msg">No available donations match your search criteria.</p>
                    <a href="browse_donations.php" style="display:inline-block; margin-top:12px; font-size:13px; color:var(--accent-green); font-weight:600;">View All Donations</a>
                </div>
            <?php else: ?>
                <div class="recipient-items-grid">
                    <?php foreach ($all_donations as $item): ?>
                        <?php
                            $is_donor = (int)$item['donor_id'] === (int)$user_id;
                            $is_already_requested = in_array((int)$item['donation_id'], array_map('intval', $requested_ids), true);
                            $rem_qty = (int)($item['quantity'] ?? 1);
                        ?>
                        <div class="recipient-item-card">
                            <!-- Image Container -->
                            <div class="recipient-item-img-wrap">
                                <?php $img = $item['img_url'] ?? ($item['photo'] ?? ''); ?>
                                <?php if (!empty($img)): ?>
                                    <img src="<?php echo BASE_URL . htmlspecialchars($img); ?>" alt="<?php echo htmlspecialchars($item['title']); ?>">
                                <?php else: ?>
                                    <div class="recipient-item-placeholder">
                                        <?php echo cat_emoji($item['category']); ?>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <!-- Body Details -->
                            <div class="recipient-item-body">
                                <div>
                                    <h4 class="recipient-item-title">
                                        <?php echo htmlspecialchars($item['title']); ?>
                                    </h4>
                                    <div class="recipient-item-info">
                                        <i class="fa-solid fa-box"></i> Qty <?php echo (int)($item['quantity'] ?? 1); ?> · <?php echo htmlspecialchars($item['category']); ?>
                                    </div>
                                    <div class="recipient-item-info" style="margin-bottom: 8px;">
                                        <i class="fa-solid fa-location-pin"></i> <?php echo htmlspecialchars($item['town']); ?>
                                    </div>
                                    <?php if (!empty($item['description'])): ?>
                                        <p style="font-size: 12px; color: #666; margin-bottom: 14px; line-height: 1.4;">
                                            <?php echo htmlspecialchars(mb_strimwidth($item['description'], 0, 80, '…')); ?>
                                        </p>
                                    <?php endif; ?>
                                </div>

                                <?php if ($user_role === 'recipient'): ?>
                                    <?php if ($is_donor): ?>
                                        <button type="button" class="btn-primary-db recipient-item-btn" style="background: #78909c; cursor: not-allowed; opacity: 0.9;" disabled title="You donated this item. Only other recipients can request it.">
                                            Your Donation
                                        </button>
                                    <?php elseif ($is_already_requested): ?>
                                        <button type="button" class="btn-primary-db recipient-item-btn" style="background: #9e9e9e; cursor: not-allowed; opacity: 0.85;" disabled title="You have already requested this item">
                                            ✓ Requested
                                        </button>
                                    <?php else: ?>
                                        <button type="button" class="btn-primary-db recipient-item-btn" onclick='openRequestModal(<?php echo (int)$item['donation_id']; ?>, <?php echo json_encode($item['title'], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP); ?>, <?php echo json_encode($item['category'], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP); ?>, <?php echo $rem_qty; ?>)'>
                                            Request
                                        </button>
                                    <?php endif; ?>
                                <?php elseif ($is_donor): ?>
                                    <button type="button" class="btn-primary-db recipient-item-btn" style="background: #78909c; cursor: not-allowed; opacity: 0.9;" disabled title="You donated this item.">
                                        Your Donation
                                    </button>
                                <?php else: ?>
                                    <span style="font-size:12px; color:#888; text-align:center; display:block;">Donor View Only</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Right Search & Filter Sidebar -->
        <div class="recipient-sidebar">
            <div class="recipient-filter-panel">
                <div class="recipient-filter-title">
                    <i class="fa-solid fa-magnifying-glass"></i>Search & Filter
                </div>
                <form method="GET" action="browse_donations.php">
                    <!-- Text Search -->
                    <div class="form-group recipient-form-group-cat">
    <label class="recipient-form-lbl">Keywords</label>

    <input
        type="search"
        name="search"
        class="form-control recipient-form-control-input"
        placeholder="Search item title, clothes, blankets..."
        value="<?php echo htmlspecialchars($search_query, ENT_QUOTES, 'UTF-8'); ?>"
        autocomplete="off"
    >
</div>

                    <!-- Category Select -->
                    <div class="form-group recipient-form-group-cat">
                        <label class="recipient-form-lbl">Category</label>
                        <select name="category" class="form-control recipient-form-control-select">
                            <option value="">All Categories</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?php echo htmlspecialchars($cat); ?>" <?php echo $filter_category === $cat ? 'selected' : ''; ?>>
                                    <?php echo cat_emoji($cat) . ' ' . htmlspecialchars($cat); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Town Select / Input -->
                    <div class="form-group recipient-form-group-town">
                        <label class="recipient-form-lbl">Town / City</label>
                        <input type="text" name="town" class="form-control recipient-form-control-input" placeholder="e.g. Kathmandu, Pokhara" value="<?php echo htmlspecialchars($filter_town); ?>">
                    </div>

                    <button type="submit" class="btn-primary-db recipient-filter-submit-btn">
                        Apply Filters
                    </button>

                    <?php if (!empty($filter_category) || !empty($filter_town) || !empty($search_query)): ?>
                        <a href="browse_donations.php" class="recipient-clear-link">Reset Filters</a>
                    <?php endif; ?>
                </form>
            </div>

            
        </div>

    </div>

</div>

<?php if ($user_role === 'recipient'): ?>
<!-- Modal Popup Screen for Requesting Donation -->
<div id="requestModal" style="display: none; position: fixed; z-index: 9999; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.5); backdrop-filter: blur(4px); align-items: center; justify-content: center;">
    <div style="background-color: #ffffff; width: 90%; max-width: 520px; max-height: 90vh; overflow-y: auto; border-radius: 16px; padding: 25px 30px; box-shadow: 0 20px 40px rgba(0,0,0,0.2); position: relative;">
        <button type="button" onclick="closeRequestModal()" style="position: absolute; right: 20px; top: 20px; background: none; border: none; font-size: 24px; cursor: pointer; color: #888;">&times;</button>
        <h3 style="margin-top: 0; color: #1b5e20; font-size: 20px; border-bottom: 2px solid #e8f5e9; padding-bottom: 12px;"><i class="fa-solid fa-gift"></i> Request Donation Item</h3>
        <p id="modalItemSubtitle" style="font-size: 13px; color: #555; margin-bottom: 20px;"></p>

        <form method="POST" action="browse_donations.php">
            <input type="hidden" name="action" value="request_item">
            <input type="hidden" id="modal_donation_id" name="donation_id" value="">

            <div class="form-group" style="margin-bottom: 15px;">
                <label style="display: block; font-size: 13px; font-weight: 600; color: #333; margin-bottom: 5px;">Quantity Needed <span style="color: #e63946;">*</span> <small id="modalMaxQtyText" style="color:#666; font-weight:normal;"></small></label>
                <input type="number" id="modal_quantity" name="quantity" class="form-control" min="1" value="1" required style="width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 8px;">
            </div>

            <div class="form-group" style="margin-bottom: 15px;">
                <label style="display: block; font-size: 13px; font-weight: 600; color: #333; margin-bottom: 5px;">Your Town / City <span style="color: #e63946;">*</span></label>
                <input type="text" name="town" class="form-control" placeholder="e.g. Kathmandu, Lalitpur" value="<?php echo htmlspecialchars($recipient_info['town'] ?? $user_town); ?>" required style="width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 8px;">
            </div>

            <div class="form-group" style="margin-bottom: 15px;">
                <label style="display: block; font-size: 13px; font-weight: 600; color: #333; margin-bottom: 5px;">Your Full Address <span style="color: #e63946;">*</span></label>
                <input type="text" name="address" class="form-control" placeholder="e.g. New Road, House #45" value="<?php echo htmlspecialchars($recipient_info['address'] ?? ''); ?>" required style="width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 8px;">
            </div>

            <div class="form-group" style="margin-bottom: 15px;">
                <label style="display: block; font-size: 13px; font-weight: 600; color: #333; margin-bottom: 5px;">Reason For Request <span style="color: #e63946;">*</span></label>
                <textarea name="reason" class="form-control" rows="3" placeholder="Explain why you need this item..." required style="width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 8px; resize: vertical;"><?php echo htmlspecialchars($recipient_info['reason'] ?? ''); ?></textarea>
            </div>

            <div class="form-group" style="margin-bottom: 20px;">
                <label style="display: block; font-size: 13px; font-weight: 600; color: #333; margin-bottom: 5px;">Additional Note / Message to Donor (Optional)</label>
                <input type="text" name="message" class="form-control" placeholder="Any special note or preferred delivery time..." style="width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 8px;">
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 12px;">
                <button type="button" onclick="closeRequestModal()" style="padding: 10px 18px; background: #e0e0e0; border: none; border-radius: 8px; font-weight: 600; cursor: pointer; color: #444;">Cancel</button>
                <button type="submit" class="btn-primary-db" style="padding: 10px 24px; background: #2e7d32; color: #fff; border: none; border-radius: 8px; font-weight: 600; cursor: pointer;">Request</button>
            </div>
        </form>
    </div>
</div>

<script>
function openRequestModal(donationId, itemTitle, category, maxQty) {
    document.getElementById('modal_donation_id').value = donationId;
    document.getElementById('modalItemSubtitle').innerText = 'Item: ' + itemTitle + ' (' + category + ')';

    var qtyInput = document.getElementById('modal_quantity');
    var maxQtyText = document.getElementById('modalMaxQtyText');
    qtyInput.value = 1;
    if (maxQty) {
        qtyInput.max = maxQty;
        maxQtyText.innerText = '(Max available: ' + maxQty + ')';
    } else {
        qtyInput.removeAttribute('max');
        maxQtyText.innerText = '';
    }

    document.getElementById('requestModal').style.display = 'flex';
}

function closeRequestModal() {
    document.getElementById('requestModal').style.display = 'none';
}

window.addEventListener('click', function (event) {
    var modal = document.getElementById('requestModal');
    if (modal && event.target === modal) {
        closeRequestModal();
    }
});
</script>
<?php endif; ?>

