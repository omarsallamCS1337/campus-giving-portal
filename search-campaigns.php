<?php

require __DIR__ . "/config.php";

$search = trim($_GET['search'] ?? '');
$dept   = trim($_GET['department'] ?? '');
$like   = "%" . $search . "%";

if ($dept !== '') {
    $stmt = $conn->prepare("SELECT c.id, c.title, c.department, c.description, c.goal_amount, c.deadline,
                                   COALESCE(SUM(d.amount), 0) AS raised
                            FROM campaigns c
                            LEFT JOIN donations d ON c.id = d.campaign_id
                            WHERE c.is_hidden = 0 AND c.department = ? AND (c.title LIKE ? OR c.description LIKE ? OR c.department LIKE ?)
                            GROUP BY c.id ORDER BY c.deadline ASC");
    $stmt->bind_param("ssss", $dept, $like, $like, $like);
} else {
    $stmt = $conn->prepare("SELECT c.id, c.title, c.department, c.description, c.goal_amount, c.deadline,
                                   COALESCE(SUM(d.amount), 0) AS raised
                            FROM campaigns c
                            LEFT JOIN donations d ON c.id = d.campaign_id
                            WHERE c.is_hidden = 0 AND (c.title LIKE ? OR c.description LIKE ? OR c.department LIKE ?)
                            GROUP BY c.id ORDER BY c.deadline ASC");
    $stmt->bind_param("sss", $like, $like, $like);
}

$stmt->execute();
$campaigns = $stmt->get_result();

if ($campaigns->num_rows === 0) {
    echo "<p>No matching campaigns found.</p>";
    exit;
}

while ($c = $campaigns->fetch_assoc()):
    $percent = ($c['goal_amount'] > 0) ? min(100, round(($c['raised'] / $c['goal_amount']) * 100)) : 0;
?>
    <div class="card">
        <span class="tag"><?= htmlspecialchars($c['department']) ?></span>
        <h2><?= htmlspecialchars($c['title']) ?></h2>
        <p><?= htmlspecialchars($c['description']) ?></p>

        <p><strong>$<?= number_format($c['raised'], 2) ?></strong> raised of $<?= number_format($c['goal_amount'], 2) ?> goal (<?= $percent ?>%)</p>
        <div class="progress-bar">
            <div class="progress-fill" style="width: <?= $percent ?>%;"></div>
        </div>
        <p style="font-size: 13px; color: #555;">Deadline: <?= htmlspecialchars($c['deadline']) ?></p>

        <a href="donate.php?campaign_id=<?= $c['id'] ?>" class="btn">Give Now & View Donors</a>
    </div>
<?php endwhile; ?>