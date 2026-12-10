<?php

require __DIR__ . "/config.php";

$isSuper = (isset($_SESSION['role']) && $_SESSION['role'] === 'super_admin');

// 1. Handle inline Hide / Unhide button directly from homepage (Super Admin only)
if ($isSuper && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_campaign_id'])) {
    $cid = intval($_POST['toggle_campaign_id']);
    $stmt = $conn->prepare("UPDATE campaigns SET is_hidden = 1 - is_hidden WHERE id = ?");
    $stmt->bind_param("i", $cid);
    $stmt->execute();
    $stmt->close();
    header("Location: index.php");
    exit;
}

$statRes = $conn->query("SELECT COALESCE(SUM(amount), 0) AS total_raised, COUNT(*) AS gift_count FROM donations");
$stats   = $statRes->fetch_assoc();

// Super Admin sees all campaigns (visible + hidden); regular visitors see only visible ones
$whereClause = $isSuper ? "1=1" : "c.is_hidden = 0";

$campaigns = $conn->query("SELECT c.id, c.title, c.department, c.description, c.goal_amount, c.deadline, c.is_hidden, c.created_at,
                                  COALESCE(SUM(d.amount), 0) AS raised
                           FROM campaigns c
                           LEFT JOIN donations d ON c.id = d.campaign_id
                           WHERE $whereClause
                           GROUP BY c.id ORDER BY c.is_hidden ASC, c.deadline ASC") or die("Error fetching campaigns: " . $conn->error);

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ISU BengalGiving Portal</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="navbar">
        <a href="index.php" class="brand">ISU BengalGiving</a>
        <a href="index.php">Campaigns</a>
        <a href="events.php">Events</a>
        <?php if (isset($_SESSION['user_id'])): ?>
            <?php if ($isSuper): ?>
                <a href="dashboard.php">All-Access Admin</a>
            <?php elseif ($_SESSION['role'] === 'dept_admin'): ?>
                <a href="dashboard.php"><?= htmlspecialchars($_SESSION['department']) ?> Admin</a>
            <?php endif; ?>
            <a href="logout.php">Logout (<?= htmlspecialchars($_SESSION['full_name']) ?>)</a>
        <?php else: ?>
            <a href="login.php">Login</a>
            <a href="register.php">Register</a>
        <?php endif; ?>
    </div>

    <div class="container">
        <div class="banner">
            <h1>Idaho State University Giving Portal</h1>
            <p>Support Bengal students, faculty, and athletics. Total Raised: <strong>$<?= number_format($stats['total_raised'], 2) ?></strong> across <strong><?= $stats['gift_count'] ?></strong> verified gifts.</p>
        </div>

        <div style="display:flex; gap:10px; margin-bottom:20px;">
            <input type="text" id="searchInput" placeholder="Search campaigns..." style="margin:0;">
            <select id="deptSelect" style="width:200px; margin:0;">
                <option value="">All Departments</option>
                <?php
                $deptRes = $conn->query("SELECT DISTINCT c.department FROM campaigns c WHERE $whereClause ORDER BY c.department ASC");
                while ($d = $deptRes->fetch_assoc()):
                ?>
                    <option value="<?= htmlspecialchars($d['department']) ?>"><?= htmlspecialchars($d['department']) ?></option>
                <?php endwhile; ?>
            </select>
        </div>

        <div id="campaignList">
            <?php if ($campaigns->num_rows === 0): ?>
                <div class="card">
                    <h3>No Active Campaigns Yet</h3>
                    <p>Log in with an authorized administrator account to launch the first ISU giving campaign.</p>
                </div>
            <?php endif; ?>

            <?php
            $today = new DateTime(date("Y-m-d"));
            while ($c = $campaigns->fetch_assoc()):
                $percent   = ($c['goal_amount'] > 0) ? min(100, round(($c['raised'] / $c['goal_amount']) * 100)) : 0;
                $remaining = max(0, $c['goal_amount'] - $c['raised']);

                // Calculate campaign duration and days left until expiration
                $createdDate  = new DateTime(date("Y-m-d", strtotime($c['created_at'])));
                $deadlineDate = new DateTime($c['deadline']);
                $totalDays    = $createdDate->diff($deadlineDate)->days;
                $daysOnline   = $createdDate->diff($today)->days;

                if ($today > $deadlineDate) {
                    $statusText = "Expired (" . $today->diff($deadlineDate)->days . " days ago)";
                } else {
                    $daysLeft   = $today->diff($deadlineDate)->days;
                    $statusText = $daysLeft . " days remaining (of " . $totalDays . "-day run)";
                }
            ?>
                <div class="card" style="<?= $c['is_hidden'] ? 'opacity: 0.72; border: 2px dashed #dc2626;' : '' ?>">
                    <div style="display:flex; justify-content:space-between; align-items:center;">
                        <div>
                            <span class="tag"><?= htmlspecialchars($c['department']) ?></span>
                            <?php if ($c['is_hidden']): ?>
                                <span class="tag" style="background:#dc2626; color:#fff;">HIDDEN FROM PUBLIC</span>
                            <?php endif; ?>
                        </div>

                        <?php if ($isSuper): ?>
                            <form method="post" style="margin:0;">
                                <input type="hidden" name="toggle_campaign_id" value="<?= $c['id'] ?>">
                                <button type="submit" class="btn btn-dark" style="padding:6px 12px; font-size:13px;">
                                    <?= $c['is_hidden'] ? 'Unhide Campaign' : 'Hide Campaign' ?>
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>

                    <h2><?= htmlspecialchars($c['title']) ?></h2>
                    <p><?= htmlspecialchars($c['description']) ?></p>

                    <p><strong>$<?= number_format($c['raised'], 2) ?></strong> raised of <strong>$<?= number_format($c['goal_amount'], 2) ?></strong> requested (<?= $percent ?>%)</p>
                    <div class="progress-bar">
                        <div class="progress-fill" style="width: <?= $percent ?>%;"></div>
                    </div>

                    <div style="background:#f8fafc; border:1px solid #e2e8f0; padding:10px; border-radius:4px; margin:12px 0; font-size:13px; color:#334155;">
                        <strong>Campaign Settings & Schedule:</strong><br>
                        &bull; <strong>Requested Goal:</strong> $<?= number_format($c['goal_amount'], 2) ?> ($<?= number_format($remaining, 2) ?> still needed)<br>
                        &bull; <strong>Online Status:</strong> Live for <?= $daysOnline ?> day(s) &mdash; <strong><?= $statusText ?></strong><br>
                        &bull; <strong>Expiration Date:</strong> <?= htmlspecialchars($c['deadline']) ?>
                    </div>

                    <a href="donate.php?campaign_id=<?= $c['id'] ?>" class="btn">Give Now & View Donors</a>
                </div>
            <?php endwhile; ?>
        </div>
    </div>

    <script>
    document.addEventListener("DOMContentLoaded", function () {
        const searchInput = document.getElementById("searchInput");
        const deptSelect = document.getElementById("deptSelect");
        const campaignList = document.getElementById("campaignList");

        async function filterCampaigns() {
            const q = encodeURIComponent(searchInput.value.trim());
            const d = encodeURIComponent(deptSelect.value);

            try {
                const response = await fetch(`search_campaigns.php?search=${q}&department=${d}`);
                if (!response.ok) {
                    throw new Error("Server responded with an error code.");
                }
                const data = await response.text();
                campaignList.innerHTML = data;
            } catch (error) {
                campaignList.innerHTML = "<p style='color:red;'>Could not load campaigns.</p>";
            }
        }

        searchInput.addEventListener("input", filterCampaigns);
        deptSelect.addEventListener("change", filterCampaigns);
    });
    </script>
</body>
</html>