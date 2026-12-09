<?php

require __DIR__ . "/config.php";

$isSuper     = (isset($_SESSION['role']) && $_SESSION['role'] === 'super_admin');
$whereClause = $isSuper ? "1=1" : "c.is_hidden = 0";

$search = trim($_GET['search'] ?? '');
$dept   = trim($_GET['department'] ?? '');
$like   = "%" . $search . "%";

if ($dept !== '') {
    $stmt = $conn->prepare("SELECT c.id, c.title, c.department, c.description, c.goal_amount, c.deadline, c.is_hidden, c.created_at,
                                   COALESCE(SUM(d.amount), 0) AS raised
                            FROM campaigns c
                            LEFT JOIN donations d ON c.id = d.campaign_id
                            WHERE $whereClause AND c.department = ? AND (c.title LIKE ? OR c.description LIKE ? OR c.department LIKE ?)
                            GROUP BY c.id ORDER BY c.is_hidden ASC, c.deadline ASC");
    $stmt->bind_param("ssss", $dept, $like, $like, $like);
} else {
    $stmt = $conn->prepare("SELECT c.id, c.title, c.department, c.description, c.goal_amount, c.deadline, c.is_hidden, c.created_at,
                                   COALESCE(SUM(d.amount), 0) AS raised
                            FROM campaigns c
                            LEFT JOIN donations d ON c.id = d.campaign_id
                            WHERE $whereClause AND (c.title LIKE ? OR c.description LIKE ? OR c.department LIKE ?)
                            GROUP BY c.id ORDER BY c.is_hidden ASC, c.deadline ASC");
    $stmt->bind_param("sss", $like, $like, $like);
}

$id          = 0;
$title       = '';
$department  = '';
$description = '';
$goal_amount = 0.0;
$deadline    = '';
$is_hidden   = 0;
$created_at  = '';
$raised      = 0.0;

$stmt->execute();
$stmt->bind_result($id, $title, $department, $description, $goal_amount, $deadline, $is_hidden, $created_at, $raised);

$found = false;
$today = new DateTime(date("Y-m-d"));

while ($stmt->fetch()):
    $found     = true;
    $percent   = ($goal_amount > 0) ? min(100, round(($raised / $goal_amount) * 100)) : 0;
    $remaining = max(0, $goal_amount - $raised);

    $createdDate  = new DateTime(date("Y-m-d", strtotime((string)$created_at)));
    $deadlineDate = new DateTime((string)$deadline);
    $totalDays    = $createdDate->diff($deadlineDate)->days;
    $daysOnline   = $createdDate->diff($today)->days;

    if ($today > $deadlineDate) {
        $statusText = "Expired (" . $today->diff($deadlineDate)->days . " days ago)";
    } else {
        $daysLeft   = $today->diff($deadlineDate)->days;
        $statusText = $daysLeft . " days remaining (of " . $totalDays . "-day run)";
    }
?>
    <div class="card" style="<?= $is_hidden ? 'opacity: 0.72; border: 2px dashed #dc2626;' : '' ?>">
        <div style="display:flex; justify-content:space-between; align-items:center;">
            <div>
                <span class="tag"><?= htmlspecialchars((string)$department) ?></span>
                <?php if ($is_hidden): ?>
                    <span class="tag" style="background:#dc2626; color:#fff;">HIDDEN FROM PUBLIC</span>
                <?php endif; ?>
            </div>

            <?php if ($isSuper): ?>
                <form method="post" action="index.php" style="margin:0;">
                    <input type="hidden" name="toggle_campaign_id" value="<?= $id ?>">
                    <button type="submit" class="btn btn-dark" style="padding:6px 12px; font-size:13px;">
                        <?= $is_hidden ? 'Unhide Campaign' : 'Hide Campaign' ?>
                    </button>
                </form>
            <?php endif; ?>
        </div>

        <h2><?= htmlspecialchars((string)$title) ?></h2>
        <p><?= htmlspecialchars((string)$description) ?></p>

        <p><strong>$<?= number_format((float)$raised, 2) ?></strong> raised of <strong>$<?= number_format((float)$goal_amount, 2) ?></strong> requested (<?= $percent ?>%)</p>
        <div class="progress-bar">
            <div class="progress-fill" style="width: <?= $percent ?>%;"></div>
        </div>

        <div style="background:#f8fafc; border:1px solid #e2e8f0; padding:10px; border-radius:4px; margin:12px 0; font-size:13px; color:#334155;">
            <strong>Campaign Settings & Schedule:</strong><br>
            &bull; <strong>Requested Goal:</strong> $<?= number_format((float)$goal_amount, 2) ?> ($<?= number_format($remaining, 2) ?> still needed)<br>
            &bull; <strong>Online Status:</strong> Live for <?= $daysOnline ?> day(s) &mdash; <strong><?= $statusText ?></strong><br>
            &bull; <strong>Expiration Date:</strong> <?= htmlspecialchars((string)$deadline) ?>
        </div>

        <a href="donate.php?campaign_id=<?= $id ?>" class="btn">Give Now & View Donors</a>
    </div>
<?php
endwhile;
$stmt->close();

if (!$found) {
    echo "<p>No matching campaigns found.</p>";
}
?>