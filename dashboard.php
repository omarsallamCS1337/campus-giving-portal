<?php

require __DIR__ . "/config.php";

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'super_admin' && $_SESSION['role'] !== 'dept_admin')) {
    header("Location: index.php");
    exit;
}

$isSuper = ($_SESSION['role'] === 'super_admin');
$dept    = $_SESSION['department'] ?? '';
$adminId = intval($_SESSION['user_id']);
$notice  = "";
$error   = "";
$deptAdmins = null;

// 1. Create New Campaign (Rejects deadlines before today)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_campaign'])) {
    $title      = trim($_POST['title'] ?? '');
    $desc       = trim($_POST['description'] ?? '');
    $goal       = floatval($_POST['goal_amount'] ?? 0);
    $deadline   = trim($_POST['deadline'] ?? '');
    $targetDept = $isSuper ? trim($_POST['department'] ?? '') : $dept;
    $today      = date('Y-m-d');

    if (!$title || !$desc || $goal <= 0 || !$deadline || !$targetDept) {
        $error = "Please fill out all campaign fields with a valid goal amount.";
    } elseif ($deadline < $today) {
        $error = "Campaign deadline cannot be in the past. Please choose today ($today) or a future date.";
    } else {
        $stmt = $conn->prepare("INSERT INTO campaigns(title, department, description, goal_amount, deadline, is_hidden, created_by) VALUES(?, ?, ?, ?, ?, 0, ?)");
        $stmt->bind_param("sssdsi", $title, $targetDept, $desc, $goal, $deadline, $adminId);
        $stmt->execute();
        $stmt->close();
        $notice = "New $targetDept campaign created!";
    }
}

// 2. Super Admin Only: Delegate Department Admin
if ($isSuper && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_dept_admin'])) {
    $adminName  = trim($_POST['admin_name'] ?? '');
    $adminEmail = trim($_POST['admin_email'] ?? '');
    $adminPass  = $_POST['admin_password'] ?? '';
    $adminDept  = trim($_POST['admin_department'] ?? '');

    if (!$adminName || !filter_var($adminEmail, FILTER_VALIDATE_EMAIL) || strlen($adminPass) < 6 || !$adminDept) {
        $error = "Please provide a valid name, email, department, and password (min 6 characters).";
    } else {
        $check = $conn->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
        $check->bind_param("s", $adminEmail);
        $check->execute();
        $check->store_result();

        if ($check->num_rows > 0) {
            $check->close();
            $hash = password_hash($adminPass, PASSWORD_DEFAULT);
            $upd = $conn->prepare("UPDATE users SET full_name=?, password_hash=?, role='dept_admin', department=? WHERE email=?");
            $upd->bind_param("ssss", $adminName, $hash, $adminDept, $adminEmail);
            $upd->execute();
            $upd->close();
            $notice = "Updated existing user $adminEmail to $adminDept Department Admin!";
        } else {
            $check->close();
            $hash = password_hash($adminPass, PASSWORD_DEFAULT);
            $ins = $conn->prepare("INSERT INTO users (full_name, email, password_hash, role, department) VALUES (?, ?, ?, 'dept_admin', ?)");
            $ins->bind_param("ssss", $adminName, $adminEmail, $hash, $adminDept);
            $ins->execute();
            $ins->close();
            $notice = "Created $adminDept Department Admin ($adminEmail)!";
        }
    }
}

// 2b. Super Admin Only: Revoke Department Admin (Reassigns campaigns & events first so nothing is lost)
if ($isSuper && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['revoke_admin_id'])) {
    $revokeId = intval($_POST['revoke_admin_id']);
    if ($revokeId > 0 && $revokeId !== $adminId) {
        $stmt1 = $conn->prepare("UPDATE campaigns SET created_by = ? WHERE created_by = ?");
        $stmt1->bind_param("ii", $adminId, $revokeId);
        $stmt1->execute();
        $stmt1->close();

        $stmt2 = $conn->prepare("UPDATE events SET created_by = ? WHERE created_by = ?");
        $stmt2->bind_param("ii", $adminId, $revokeId);
        $stmt2->execute();
        $stmt2->close();

        $del = $conn->prepare("DELETE FROM users WHERE id = ? AND role = 'dept_admin'");
        $del->bind_param("i", $revokeId);
        $del->execute();
        $del->close();

        $notice = "Department Admin access revoked (all their campaigns and events were preserved).";
    }
}

// 3. Toggle Campaign Visibility
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_id'])) {
    $cid = intval($_POST['toggle_id']);
    if ($isSuper) {
        $stmt = $conn->prepare("UPDATE campaigns SET is_hidden = 1 - is_hidden WHERE id=?");
        $stmt->bind_param("i", $cid);
    } else {
        $stmt = $conn->prepare("UPDATE campaigns SET is_hidden = 1 - is_hidden WHERE id=? AND department=?");
        $stmt->bind_param("is", $cid, $dept);
    }
    $stmt->execute();
    $stmt->close();
    $notice = "Campaign visibility updated.";
}

if ($isSuper) {
    $campaigns = $conn->query("SELECT c.*, COALESCE(SUM(d.amount), 0) AS raised
                               FROM campaigns c
                               LEFT JOIN donations d ON c.id = d.campaign_id
                               GROUP BY c.id ORDER BY c.department ASC, c.id DESC");
    $deptAdmins = $conn->query("SELECT id, full_name, email, department FROM users WHERE role = 'dept_admin' ORDER BY department ASC");
} else {
    $cStmt = $conn->prepare("SELECT c.*, COALESCE(SUM(d.amount), 0) AS raised
                             FROM campaigns c
                             LEFT JOIN donations d ON c.id = d.campaign_id
                             WHERE c.department = ?
                             GROUP BY c.id ORDER BY c.id DESC");
    $cStmt->bind_param("s", $dept);
    $cStmt->execute();
    $campaigns = $cStmt->get_result();
}

if ($isSuper) {
    $donations = $conn->query("SELECT d.transaction_ref, d.amount, d.card_last4, d.is_anonymous, d.message, d.created_at,
                                      u.full_name, u.email, c.title AS campaign_title, c.department
                               FROM donations d
                               JOIN users u ON d.user_id = u.id
                               JOIN campaigns c ON d.campaign_id = c.id
                               ORDER BY d.created_at DESC");
} else {
    $dStmt = $conn->prepare("SELECT d.transaction_ref, d.amount, d.card_last4, d.is_anonymous, d.message, d.created_at,
                                    u.full_name, u.email, c.title AS campaign_title, c.department
                             FROM donations d
                             JOIN users u ON d.user_id = u.id
                             JOIN campaigns c ON d.campaign_id = c.id
                             WHERE c.department = ?
                             ORDER BY d.created_at DESC");
    $dStmt->bind_param("s", $dept);
    $dStmt->execute();
    $donations = $dStmt->get_result();
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - ISU BengalGiving</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="navbar">
        <a href="index.php" class="brand">ISU BengalGiving</a>
        <a href="index.php">View Public Site</a>
        <a href="events.php">Events</a>
        <a href="logout.php">Logout (<?= htmlspecialchars($_SESSION['full_name']) ?>)</a>
    </div>

    <div class="container">
        <div class="banner">
            <h1><?= $isSuper ? 'ISU All-Access Super Admin Dashboard' : htmlspecialchars($dept) . ' Department Dashboard' ?></h1>
            <p>Welcome, <?= htmlspecialchars($_SESSION['full_name']) ?>. <?= $isSuper ? 'You have full visibility over all university departments, campaigns, and exact donation audit records.' : 'You can manage campaigns and view donations strictly for ' . htmlspecialchars($dept) . '.' ?></p>
        </div>

        <?php if ($notice) echo "<p style='color:green; font-weight:bold;'>$notice</p>"; ?>
        <?php if ($error) echo "<p style='color:red; font-weight:bold;'>$error</p>"; ?>

        <div class="card">
            <h3>Create New Campaign</h3>
            <form method="post">
                <input type="hidden" name="add_campaign" value="1">
                <?php if ($isSuper): ?>
                    <label>Department <input type="text" name="department" placeholder="e.g., History, Athletics, Computer Science" required></label><br>
                <?php else: ?>
                    <label>Department (Locked to Role) <input type="text" value="<?= htmlspecialchars($dept) ?>" disabled></label><br>
                <?php endif; ?>
                <label>Title <input type="text" name="title" required></label><br>
                <label>Description <textarea name="description" required></textarea></label><br>
                <label>Goal Amount ($) <input type="number" step="0.01" name="goal_amount" required></label><br>
                <label>Deadline <input type="date" name="deadline" min="<?= date('Y-m-d') ?>"
    oninvalid="this.setCustomValidity('Campaign deadline cannot be in the past. Please choose today or a future date.')"
    oninput="this.setCustomValidity('')" required></label><br>
                <button type="submit" class="btn">Create Campaign</button>
            </form>
        </div>

        <?php if ($isSuper): ?>
        <div class="card">
            <h3>Delegate Department Admin (Super Admin Only)</h3>
            <form method="post">
                <input type="hidden" name="add_dept_admin" value="1">
                <label>Admin Full Name <input type="text" name="admin_name" placeholder="e.g., History Dept Admin" required></label><br>
                <label>University Email <input type="email" name="admin_email" placeholder="history.admin@university.edu" required></label><br>
                <label>Assigned Department <input type="text" name="admin_department" placeholder="e.g., History" required></label><br>
                <label>Temporary Password <input type="text" name="admin_password" value="Password123!" required></label><br>
                <button type="submit" class="btn btn-dark">Assign Department Admin</button>
            </form>

            <?php if ($deptAdmins && $deptAdmins->num_rows > 0): ?>
                <h4 style="margin-top:16px;">Active Department Admins</h4>
                <table>
                    <tr>
                        <th>Department</th>
                        <th>Admin Name</th>
                        <th>Email</th>
                        <th>Action</th>
                    </tr>
                    <?php while ($da = $deptAdmins->fetch_assoc()): ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($da['department']) ?></strong></td>
                            <td><?= htmlspecialchars($da['full_name']) ?></td>
                            <td><code><?= htmlspecialchars($da['email']) ?></code></td>
                            <td>
                                <form method="post" style="margin:0;">
                                    <input type="hidden" name="revoke_admin_id" value="<?= $da['id'] ?>">
                                    <button type="submit" class="btn btn-dark" style="background:#dc2626; padding:5px 10px; font-size:12px;">Revoke Access</button>
                                </form>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                </table>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <h3><?= $isSuper ? 'All University Campaigns' : htmlspecialchars($dept) . ' Campaigns' ?></h3>
        <table>
            <tr>
                <th>Department</th>
                <th>Title</th>
                <th>Verified Raised</th>
                <th>Goal</th>
                <th>Status</th>
                <th>Action</th>
            </tr>
            <?php while ($c = $campaigns->fetch_assoc()): ?>
                <tr>
                    <td><?= htmlspecialchars($c['department']) ?></td>
                    <td><?= htmlspecialchars($c['title']) ?></td>
                    <td><strong>$<?= number_format($c['raised'], 2) ?></strong></td>
                    <td>$<?= number_format($c['goal_amount'], 2) ?></td>
                    <td><?= $c['is_hidden'] ? 'Hidden' : 'Visible' ?></td>
                    <td>
                        <form method="post" style="margin:0;">
                            <input type="hidden" name="toggle_id" value="<?= $c['id'] ?>">
                            <button type="submit" class="btn btn-dark"><?= $c['is_hidden'] ? 'Unhide' : 'Hide' ?></button>
                        </form>
                    </td>
                </tr>
            <?php endwhile; ?>
        </table>

        <h3>Exact Verified Donation Audit Log</h3>
        <table>
            <tr>
                <th>Receipt #</th>
                <th>Donor Name & Email</th>
                <th>Department / Campaign</th>
                <th>Exact Amount</th>
                <th>Card</th>
                <th>Publicly Anonymous?</th>
                <th>Date</th>
            </tr>
            <?php if ($donations->num_rows === 0): ?>
                <tr><td colspan="7">No verified donations recorded yet.</td></tr>
            <?php endif; ?>
            <?php while ($d = $donations->fetch_assoc()): ?>
                <tr>
                    <td><code><?= htmlspecialchars($d['transaction_ref']) ?></code></td>
                    <td><?= htmlspecialchars($d['full_name']) ?><br><small><?= htmlspecialchars($d['email']) ?></small></td>
                    <td><strong><?= htmlspecialchars($d['department']) ?></strong>: <?= htmlspecialchars($d['campaign_title']) ?></td>
                    <td><strong style="color:#16a34a;">$<?= number_format($d['amount'], 2) ?></strong></td>
                    <td>**** <?= htmlspecialchars($d['card_last4']) ?></td>
                    <td><?= $d['is_anonymous'] ? 'Yes (Hidden on Wall)' : 'No' ?></td>
                    <td><?= htmlspecialchars($d['created_at']) ?></td>
                </tr>
            <?php endwhile; ?>
        </table>
    </div>
</body>
</html>