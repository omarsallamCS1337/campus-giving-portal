<?php

require __DIR__ . "/config.php";

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php?need_login=1");
    exit;
}

$campaign_id = intval($_GET['campaign_id'] ?? 0);

$id = 0;
$title = '';
$department = '';
$description = '';
$goal_amount = 0.0;

$stmt = $conn->prepare("SELECT id, title, department, description, goal_amount FROM campaigns WHERE id=? AND is_hidden=0 LIMIT 1");
$stmt->bind_param("i", $campaign_id);
$stmt->execute();
$stmt->bind_result($id, $title, $department, $description, $goal_amount);

if (!$stmt->fetch()) {
    die("Campaign not found or is currently hidden.");
}
$stmt->close();

function isValidLuhn(string $number): bool {
    $sum = 0;
    $alt = false;
    for ($i = strlen($number) - 1; $i >= 0; $i--) {
        $n = intval($number[$i]);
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
    $cvv          = preg_replace('/\D/', '', $_POST['cvv'] ?? '');
    $is_anonymous = isset($_POST['is_anonymous']) ? 1 : 0;
    $message      = trim($_POST['message'] ?? '');

    if ($amount < 1) {
        $errors[] = "Donation amount must be at least $1.00.";
    }

    // 1. Validate Card Format & Luhn Checksum
    if (strlen($card) < 13 || strlen($card) > 19 || !isValidLuhn($card)) {
        $errors[] = "Invalid card number. Please enter a valid Visa/Mastercard number.";
    }

    // 2. Validate Expiration Date (MM/YY)
    if (!preg_match('/^(0[1-9]|1[0-2])\/(\d{2})$/', $exp_date, $matches)) {
        $errors[] = "Expiration date must be in MM/YY format.";
    } else {
        $expMonth  = intval($matches[1]);
        $expYear   = 2000 + intval($matches[2]);
        $currYear  = intval(date('Y'));
        $currMonth = intval(date('n'));

        if ($expYear < $currYear || ($expYear === $currYear && $expMonth < $currMonth)) {
            $errors[] = "Card is expired ($exp_date). Please use a non-expired card.";
        }
    }

    // 3. Validate CVV
    if (strlen($cvv) < 3 || strlen($cvv) > 4) {
        $errors[] = "Please enter a valid 3 or 4 digit security code (CVV).";
    }

    // 4. Simulated Gateway Balance Verification
    $availableBalance = 0.00;
    if (!$errors) {
        if ($card === '4000000000000002') {
            $availableBalance = 0.00;
        } elseif ($card === '4532015112830366') {
            $availableBalance = 1000000000.00;
        } else {
            $availableBalance = 5000.00; // Default simulated balance for any other Luhn-valid test card
        }

        if ($amount > $availableBalance) {
            $errors[] = "Card declined: Insufficient funds (Available balance: $" . number_format($availableBalance, 2) . ").";
        }
    }

    // 5. Record Verified Gift
    if (!$errors) {
        $last4      = substr($card, -4);
        $txn_ref    = "ISU-" . rand(100000, 999999);
        $user_id    = $_SESSION['user_id'];
        $newBalance = $availableBalance - $amount;

        $ins = $conn->prepare("INSERT INTO donations(campaign_id, user_id, amount, card_last4, transaction_ref, is_anonymous, message) VALUES(?, ?, ?, ?, ?, ?, ?)");
        $ins->bind_param("iidssis", $campaign_id, $user_id, $amount, $last4, $txn_ref, $is_anonymous, $message);
        $ins->execute();
        $ins->close();

        $success = "Thank you! Verified Receipt #$txn_ref for $" . number_format($amount, 2)
                 . " (Card ending in $last4 | Remaining card balance: $" . number_format($newBalance, 2) . ").";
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

            <?php
            if ($success) {
                echo "<div style='background:#dcfce7; border:1px solid #16a34a; color:#166534; padding:12px; border-radius:4px; margin-bottom:15px; font-weight:bold;'>$success</div>";
            }
            foreach ($errors as $e) {
                echo "<p style='color:#dc2626; font-weight:bold;'>$e</p>";
            }
            ?>

            <p><strong>Quick Gift Amounts:</strong>
                <a href="donate.php?campaign_id=<?= $campaign_id ?>&amt=25" class="btn btn-dark quick-amt" data-amt="25">$25</a>
                <a href="donate.php?campaign_id=<?= $campaign_id ?>&amt=50" class="btn btn-dark quick-amt" data-amt="50">$50</a>
                <a href="donate.php?campaign_id=<?= $campaign_id ?>&amt=100" class="btn btn-dark quick-amt" data-amt="100">$100</a>
                <a href="donate.php?campaign_id=<?= $campaign_id ?>&amt=250" class="btn btn-dark quick-amt" data-amt="250">$250</a>
            </p>

            <div style="background:#f8fafc; border:1px solid #cbd5e1; padding:10px; border-radius:4px; margin-bottom:15px; font-size:13px; color:#334155;">
                <strong>Demo Test Cards:</strong><br>
                &bull; <strong>$1,000,000,000.00 Balance (Approved):</strong> <code>4532015112830366</code><br>
                &bull; <strong>$0.00 Balance (Declined):</strong> <code>4000000000000002</code>
            </div>

            <form method="post" novalidate>
                <label>Amount ($) <input type="number" step="0.01" name="amount" value="<?= htmlspecialchars($_GET['amt'] ?? '50') ?>" required></label><br>
                <label>Card Number <input type="text" name="card_number" placeholder="4532015112830366" required></label><br>
                <div style="display:flex; gap:10px;">
                    <label style="flex:1;">Expiration (MM/YY) <input type="text" name="exp_date" placeholder="09/28" maxlength="5" required></label>
                    <label style="flex:1;">CVV <input type="text" name="cvv" placeholder="123" maxlength="4" required></label>
                </div><br>
                <label>Message for Donor Wall (Optional) <input type="text" name="message" placeholder="Go Bengals!"></label><br>
                <label><input type="checkbox" name="is_anonymous" style="width:auto;"> Make my gift anonymous on public wall</label><br><br>
                <button type="submit" class="btn">Submit Verified Donation</button>
            </form>
        </div>

        <div class="card">
            <h3>Donor Wall</h3>
            <?php if ($donors->num_rows === 0): ?>
                <p>No gifts recorded for this campaign yet. Be the first Bengal to contribute!</p>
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

    <script>
    document.addEventListener("DOMContentLoaded", function () {
        const amountInput = document.querySelector('input[name="amount"]');
        const expInput = document.querySelector('input[name="exp_date"]');

        document.querySelectorAll('.quick-amt').forEach(function (btn) {
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                amountInput.value = this.getAttribute('data-amt');
            });
        });

        expInput.addEventListener('input', function () {
            let val = this.value.replace(/\D/g, '');
            if (val.length >= 3) {
                this.value = val.slice(0, 2) + '/' + val.slice(2, 4);
            } else {
                this.value = val;
            }
        });
    });
    </script>
</body>
</html>