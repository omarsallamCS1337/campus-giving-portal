<?php

require __DIR__ . "/config.php";

$msg = "";
$err = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['event_id'])) {
    if (!isset($_SESSION['user_id'])) {
        header("Location: login.php?need_login=1");
        exit;
    }

    $event_id = intval($_POST['event_id']);
    $user_id  = $_SESSION['user_id'];

    $ev_title = '';
    $audience = '';
    $max_cap  = 0;
    $taken    = 0;

    $stmt = $conn->prepare("SELECT title, audience, max_capacity,
                                   (SELECT COUNT(*) FROM event_registrations WHERE event_id = e.id) AS taken
                            FROM events e WHERE id=? LIMIT 1");
    $stmt->bind_param("i", $event_id);
    $stmt->execute();
    $stmt->bind_result($ev_title, $audience, $max_cap, $taken);
    $stmt->fetch();
    $stmt->close();

    if ($audience === 'alumni_only' && $_SESSION['role'] !== 'alumni' && $_SESSION['role'] !== 'dept_admin') {
        $err = "This event is restricted to ISU Alumni.";
    } elseif ($taken >= $max_cap) {
        $err = "Sorry, max capacity has been reached for this event.";
    } else {
        $chk = $conn->prepare("SELECT COUNT(*) FROM event_registrations WHERE event_id=? AND user_id=?");
        $chk->bind_param("ii", $event_id, $user_id);
        $chk->execute();
        $chk->bind_result($already);
        $chk->fetch();
        $chk->close();

        if ($already > 0) {
            $err = "You already RSVP'd for this event.";
        } else {
            $ins = $conn->prepare("INSERT INTO event_registrations(event_id, user_id) VALUES(?, ?)");
            $ins->bind_param("ii", $event_id, $user_id);
            $ins->execute();
            $ins->close();
            $msg = "RSVP confirmed for " . htmlspecialchars($ev_title) . "!";
        }
    }
}

$events = $conn->query("SELECT e.*, (SELECT COUNT(*) FROM event_registrations WHERE event_id = e.id) AS taken FROM events e ORDER BY e.event_date ASC");

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Events - ISU BengalGiving</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="navbar">
        <a href="index.php" class="brand">ISU BengalGiving</a>
        <a href="index.php">Campaigns</a>
        <a href="events.php">Events</a>
        <?php if (isset($_SESSION['user_id'])): ?>
            <a href="logout.php">Logout (<?= htmlspecialchars($_SESSION['full_name']) ?>)</a>
        <?php else: ?>
            <a href="login.php">Login</a>
        <?php endif; ?>
    </div>

    <div class="container">
        <div class="banner">
            <h1>ISU Alumni & Campus Events</h1>
            <p>RSVP for department galas and sporting events. Spots are capped by venue capacity.</p>
        </div>

        <?php
        if ($msg) echo "<p style='color:green; font-weight:bold;'>$msg</p>";
        if ($err) echo "<p style='color:red; font-weight:bold;'>$err</p>";
        ?>

        <?php while ($ev = $events->fetch_assoc()): ?>
            <div class="card">
                <span class="tag"><?= htmlspecialchars($ev['department']) ?></span>
                <?php if ($ev['audience'] === 'alumni_only'): ?>
                    <span class="tag" style="background:#111; color:#F47920;">Alumni Only</span>
                <?php endif; ?>
                <h2><?= htmlspecialchars($ev['title']) ?></h2>
                <p><?= htmlspecialchars($ev['description']) ?></p>
                <p><strong>Date:</strong> <?= htmlspecialchars($ev['event_date']) ?> | <strong>Location:</strong> <?= htmlspecialchars($ev['location']) ?></p>
                <p><strong>Capacity:</strong> <?= $ev['taken'] ?> / <?= $ev['max_capacity'] ?> spots taken</p>

                <?php if ($ev['taken'] >= $ev['max_capacity']): ?>
                    <button class="btn btn-dark" disabled>Event Full</button>
                <?php else: ?>
                    <form method="post">
                        <input type="hidden" name="event_id" value="<?= $ev['id'] ?>">
                        <button type="submit" class="btn">RSVP Now</button>
                    </form>
                <?php endif; ?>
            </div>
        <?php endwhile; ?>
    </div>
</body>
</html>