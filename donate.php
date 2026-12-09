<?php

require __DIR__ . "/config.php";

// Require login so every donation is verified and tied to a real user account
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php?need_login=1");
    exit;
}

$campaign_id = intval($_GET['campaign_id'] ?? 0);

$id = 0;
$title = '';
$department = '';
$description = '';
$goal_amount = 0;

$stmt = $conn->prepare("SELECT id, title, department, description, goal_amount FROM campaigns WHERE id=? AND is_hidden=0 LIMIT 1");
$stmt->bind_param("i", $campaign_id);
$stmt->execute();
$stmt->bind_result($id, $title, $department, $description, $goal_amount);

if (!$stmt->fetch()) {
    die("Campaign not found.");
}
$stmt->close();

// Checks if card digits pass standard card format validation (Luhn algorithm)
function isValidCardNumber($number) {
    $digits = preg_replace('/\D/', '', $number);
    if (strlen($digits) < 13 || strlen($digits) > 19) {
        return false;
    }
    $sum = 0;
    $alt = false;
    for ($i = strlen($digits) - 1; $i >= 0; $i--) {
        $n = intval($digits[$i]);
        if ($alt) {
            $n *= 2;
            if ($n > 9) {
                $n -= 9;
            }
        }
        $sum += $n;
        $alt = !$alt;
    }
    return ($sum % 10 === 0);
}

$errors = [];
$success = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $amount       = floatval($_POST['amount'] ?? 0);
    $card         = preg_replace('/\D/', '', $_POST['card_number'] ?? '');
    $exp_date     = trim($_POST['exp_date'] ?? '');
    $cvv          = trim($_POST['cvv'] ?? '');
    $is_anonymous = isset($_POST['is_anonymous']) ? 1 : 0;
    $message      = trim($_POST['message'] ?? '');

    if ($amount < 1) {
        $errors[] = "Donation amount must be at least $1.00.";
    }

    if (!isValidCardNumber($card)) {
        $errors[] = "Invalid card number. Please enter a valid 13-19 digit card.";
    }

    if (!preg_match('/^(0[1-9]|1[0-2])\/(\d{2})$/', $exp_date, $matches)) {
        $errors[] = "Expiration date must be in MM/YY format.";
    } else {
        $expMonth = intval($matches[1]);
        $expYear  = 2000 + intval($matches[2]);
        $curYear  = intval(date("Y"));
        $curMonth = intval(date("n"));

        if ($expYear < $curYear || ($expYear === $curYear && $expMonth < $curMonth)) {
            $errors[] = "Card is expired ($exp_date). Please use a non-expired card.";
        }
    }

    if (!preg_match('/^\d{3,4}$/', $cvv)) {
        $errors[] = "Please enter a valid 3 or 4 digit CVV.";
    }

    if (!$errors) {
        $cardBalances = [
            "4000000000000002" => 0.00,          // Empty $0 card
            "4532015112830366" => 1000000000.00  // $1 Billion card
        ];

        $availableBalance = $cardBalances[$card] ?? 5000.00;

        if ($amount > $availableBalance) {
            $errors[] = "Card declined: Insufficient funds (Available balance: $" . number_format($availableBalance, 2) . ").";
        }
    }

    if (!$errors) {
        $last4     = substr($card, -4);
        $txn_ref   = "ISU-" . rand(100000, 999999);
        $user_id   = $_SESSION['user_id'];
        $remaining = $availableBalance - $amount;

        $ins = $conn->prepare("INSERT INTO donations(campaign_id, user_id, amount, card_last4, transaction_ref, is_anonymous, message) VALUES(?, ?, ?, ?, ?, ?, ?)");
        $ins->bind_param("iidssis", $campaign_id, $user_id, $amount, $last4, $txn_ref, $is_anonymous, $message);
        $ins->execute();
        $ins->close();

        $success = "Verified Receipt #$txn_ref for " . htmlspecialchars($_SESSION['full_name']) . ": $" . number_format($amount, 2) . " donated! Remaining card balance: $" . number_format($remaining, 2);
    }
}

$dStmt = $conn->prepare("SELECT d.amount, d.is_anonymous, d.message, u.full_name
                         FROM donations d
                         JOIN users u ON d.user_id = u.id
                         WHERE d.campaign_id = ?
                         ORDER BY d.created_at DESC");
$dStmt->bind_param("i", $campaign_id);
$dStmt->execute();
$donors = $dStmt->get_result();

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Donate - ISU BengalGiving</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="navbar">
        <a href="index.php" class="brand">ISU BengalGiving</a>
        <a href="index.php">Campaigns</a>
        <a href="events.php">Events</a>
        <?php if ($_SESSION['role'] === 'super_admin'): ?>
            <a href="dashboard.php">All-Access Admin</a>
        <?php elseif ($_SESSION['role'] === 'dept_admin'): ?>
            <a href="dashboard.php"><?= htmlspecialchars($_SESSION['department']) ?> Admin</a>
        <?php endif; ?>
        <a href="logout.php">Logout (<?= htmlspecialchars($_SESSION['full_name']) ?>)</a>
    </div>

    <div class="container">
        <div class="card">
            <span class="tag"><?= htmlspecialchars($department) ?></span>
            <h2><?= htmlspecialchars($title) ?></h2>
            <p><?= htmlspecialchars($description) ?></p>
            <p style="font-size: 13px; color: #555;">
                Verified Donor Account: <strong><?= htmlspecialchars($_SESSION['full_name']) ?></strong>
            </p>

            <?php
            if ($success) {
                echo "<p style='color:green; font-weight:bold; background:#e8f8ee; padding:10px; border-radius:4px;'>$success</p>";
            }
            foreach ($errors as $e) {
                echo "<p style='color:red; font-weight:bold;'>$e</p>";
            }
            ?>

            <p><strong>Quick Gift Amounts:</strong>
                <a href="donate.php?campaign_id=<?= $campaign_id ?>&amt=25" class="btn btn-dark">$25</a>
                <a href="donate.php?campaign_id=<?= $campaign_id ?>&amt=50" class="btn btn-dark">$50</a>
                <a href="donate.php?campaign_id=<?= $campaign_id ?>&amt=100" class="btn btn-dark">$100</a>
                <a href="donate.php?campaign_id=<?= $campaign_id ?>&amt=250" class="btn btn-dark">$250</a>
            </p>

            <form method="post" novalidate>
                <label>Amount ($) <input type="number" step="0.01" name="amount" placeholder="Enter donation amount" value="<?= htmlspecialchars($_GET['amt'] ?? '') ?>"></label>
                <label>Card Number <input type="text" name="card_number" placeholder="Enter 16-digit card number"></label>
                <div style="display:flex; gap:15px;">
                    <div style="flex:1;">
                        <label>Expiration Date (MM/YY) <input type="text" name="exp_date" placeholder="09/28"></label>
                    </div>
                    <div style="flex:1;">
                        <label>CVV <input type="text" name="cvv" placeholder="123"></label>
                    </div>
                </div>
                <label>Message for Donor Wall (Optional) <input type="text" name="message" placeholder="Go Bengals!"></label>
                <label><input type="checkbox" name="is_anonymous" style="width:auto;"> Make my gift anonymous on public wall</label><br><br>
                <button type="submit" class="btn">Submit Verified Donation</button>
            </form>

            <div style="background:#f9f9f9; border:1px solid #ddd; padding:10px; margin-top:15px; font-size:13px; border-radius:4px;">
                <strong>Simulated Payment Verification Cards:</strong><br>
                &bull; <strong>$0.00 Balance Card (Declines):</strong> <code>4000000000000002</code><br>
                &bull; <strong>$1,000,000,000.00 Balance Card (Approves):</strong> <code>4532015112830366</code><br>
                &bull; <em>Expiration Check: Dates before the current month/year (e.g., <code>04/24</code>) are rejected.</em>
            </div>
        </div>

        <div class="card">
            <h3>Verified Donor Wall</h3>
            <?php if ($donors->num_rows === 0): ?>
                <p style="color:#666;">No donations yet. Be the first Bengal to support this campaign!</p>
            <?php endif; ?>
            <?php while ($d = $donors->fetch_assoc()): ?>
                <p style="border-bottom: 1px solid #eee; padding-bottom: 8px;">
                    <strong><?= $d['is_anonymous'] ? 'Anonymous Bengal' : htmlspecialchars($d['full_name']) ?></strong>
                    donated <strong style="color:#d96412;">$<?= number_format($d['amount'], 2) ?></strong>
                    <?php if (!empty($d['message'])): ?>
                        <br><em>"<?= htmlspecialchars($d['message']) ?>"</em>
                    <?php endif; ?>
                </p>
            <?php endwhile; ?>
        </div>
    </div>
</body>
</html>