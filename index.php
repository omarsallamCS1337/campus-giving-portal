<?php

require __DIR__ . "/config.php";

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'super_admin' && $_SESSION['role'] !== 'dept_admin')) {
    header("Location: index.php");
    exit;
}

$isSuper = ($_SESSION['role'] === 'super_admin');
$dept    = $_SESSION['department'] ?? '';
$adminId = $_SESSION['user_id'];
$notice  = "";

// 1. Create a new campaign
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_campaign'])) {
    $title      = trim($_POST['title'] ?? '');
    $desc       = trim($_POST['description'] ?? '');
    $goal       = floatval($_POST['goal_amount'] ?? 0);
    $deadline   = $_POST['deadline'] ?? '';
    $targetDept = $isSuper ? trim($_POST['department'] ?? '') : $dept;

    if ($title && $desc && $goal > 0 && $deadline && $targetDept) {
        $stmt = $conn->prepare("INSERT INTO campaigns(title, department, description, goal_amount, deadline, created_by) VALUES(?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("sssdsi", $title, $targetDept, $desc, $goal, $deadline, $adminId);
        $stmt->execute();
        $stmt->close();
        $notice = "New $targetDept campaign created!";
    }
}

// 2. Delegate Department Admin Access (Super Admin Only)
if ($isSuper && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_dept_admin'])) {
    $admin_name  = trim($_POST['admin_name'] ?? '');
    $admin_email = trim($_POST['admin_email'] ?? '');
    $admin_dept  = trim($_POST['admin_dept'] ?? '');
    $admin_pass  = $_POST['admin_pass'] ?? '';

    if ($admin_name && filter_var($admin_email, FILTER_VALIDATE_EMAIL) && $admin_dept && strlen($admin_pass) >= 6) {
        $chk = $conn->prepare("SELECT COUNT(*) FROM users WHERE email=?");
        $chk->bind_param("s", $admin_email);
        $chk->execute();
        $chk->bind_result($exists);
        $chk->fetch();
        $chk->close();

        if ($exists > 0) {
            $notice = "Error: That email is already registered.";
        } else {
            $hash = password_hash($admin_pass, PASSWORD_DEFAULT);
            $role = 'dept_admin';
            $stmt = $conn->prepare("INSERT INTO users(full_name, email, password_hash, role, department) VALUES(?, ?, ?, ?, ?)");
            $stmt->bind_param("sssss", $admin_name, $admin_email, $hash, $role, $admin_dept);
            $stmt->execute();
            $stmt->close();
            $notice = "Delegated $admin_dept Admin access to $admin_name ($admin_email)!";
        }
    } else {
        $notice = "Error: Please enter a valid name, email, department, and password (min 6 characters).";
    }
}

// 3. Hide / Unhide campaign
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

// 4. Fetch campaigns
if ($isSuper) {
    $campaigns = $conn->query("SELECT c.*, COALESCE(SUM(d.amount), 0) AS raised
                               FROM campaigns c
                               LEFT JOIN donations d ON c.id = d.campaign_id
                               GROUP BY c.id ORDER BY c.department ASC, c.id DESC");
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

// 5. Fetch exact donation ledger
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

        <div class="card">
            <h3>Create New Campaign</h3>
            <form method="post">
                <input type="hidden" name="add_campaign" value="1">
                <?php if ($isSuper): ?>
                    <label>Department <input type="text" name="department" placeholder="e.g., History, Athletics, Computer Science" required></label><br>
                <?php endif; ?>
                <label>Title <input type="text" name="title" required></label><br>
                <label>Description <textarea name="description" required></textarea></label><br>
                <label>Goal Amount ($) <input type="number" step="0.01" name="goal_amount" required></label><br>
                <label>Deadline <input type="date" name="deadline" required></label><br>
                <button type="submit" class="btn">Create Campaign</button>
            </form>
        </div>

        <?php if ($isSuper): ?>
        <div class="card">
            <h3>Delegate Department Admin Access</h3>
            <form method="post">
                <input type="hidden" name="add_dept_admin" value="1">
                <label>Admin Full Name <input type="text" name="admin_name" placeholder="e.g., Dr. Sarah Jenkins" required></label><br>
                <label>University Email <input type="email" name="admin_email" placeholder="sarah.jenkins@university.edu" required></label><br>
                <label>Assigned Department <input type="text" name="admin_dept" placeholder="e.g., Computer Science" required></label><br>
                <label>Temporary Password <input type="password" name="admin_pass" placeholder="Min 6 characters" required></label><br>
                <button type="submit" class="btn btn-dark">Assign Department Admin</button>
            </form>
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
            <?php if ($campaigns->num_rows === 0): ?>
                <tr><td colspan="6">No campaigns created yet. Use the form above to launch one!</td></tr>
            <?php endif; ?>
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