<?php

require __DIR__ . "/config.php";

$msg      = "";
$err      = "";
$isLogged = isset($_SESSION['user_id']);
$role     = $_SESSION['role'] ?? '';
$isSuper  = ($role === 'super_admin');
$isDept   = ($role === 'dept_admin');
$isAdmin  = ($isSuper || $isDept);

// 1. Handle Admin Event Creation (Allows past dates for archival/demo showcases)
if ($isAdmin && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_event'])) {
    $evTitle    = trim($_POST['title'] ?? '');
    $evDept     = $isSuper ? trim($_POST['department'] ?? '') : ($_SESSION['department'] ?? '');
    $evAudience = ($_POST['audience'] ?? 'all') === 'alumni_only' ? 'alumni_only' : 'all';
    $evDateRaw  = trim($_POST['event_date'] ?? '');
    $evLocation = trim($_POST['location'] ?? '');
    $evDesc     = trim($_POST['description'] ?? '');
    $evCap      = intval($_POST['max_capacity'] ?? 0);
    $creatorId  = intval($_SESSION['user_id']);

    $evDate = str_replace("T", " ", $evDateRaw);
    if (strlen($evDate) === 16) {
        $evDate .= ":00";
    }

    if ($evTitle === '' || $evDept === '' || $evDate === '' || $evLocation === '' || $evDesc === '' || $evCap <= 0) {
        $err = "Please fill out all event fields with a valid capacity.";
    } else {
        $insEv = $conn->prepare("INSERT INTO events(title, department, audience, event_date, location, description, max_capacity, created_by) VALUES(?, ?, ?, ?, ?, ?, ?, ?)");
        $insEv->bind_param("ssssssii", $evTitle, $evDept, $evAudience, $evDate, $evLocation, $evDesc, $evCap, $creatorId);
        $insEv->execute();
        $insEv->close();
        $msg = "Event '" . htmlspecialchars($evTitle) . "' published successfully!";
    }
}

// 1b. Handle Super Admin Event Edit
if ($isSuper && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_event_id'])) {
    $editId     = intval($_POST['edit_event_id']);
    $evTitle    = trim($_POST['title'] ?? '');
    $evDept     = trim($_POST['department'] ?? '');
    $evAudience = ($_POST['audience'] ?? 'all') === 'alumni_only' ? 'alumni_only' : 'all';
    $evDateRaw  = trim($_POST['event_date'] ?? '');
    $evLocation = trim($_POST['location'] ?? '');
    $evDesc     = trim($_POST['description'] ?? '');
    $evCap      = intval($_POST['max_capacity'] ?? 0);

    $evDate = str_replace("T", " ", $evDateRaw);
    if (strlen($evDate) === 16) {
        $evDate .= ":00";
    }

    if ($editId <= 0 || $evTitle === '' || $evDept === '' || $evDate === '' || $evLocation === '' || $evDesc === '' || $evCap <= 0) {
        $err = "Please fill out all fields with a valid capacity when editing an event.";
    } else {
        $updEv = $conn->prepare("UPDATE events SET title=?, department=?, audience=?, event_date=?, location=?, description=?, max_capacity=? WHERE id=?");
        $updEv->bind_param("ssssssii", $evTitle, $evDept, $evAudience, $evDate, $evLocation, $evDesc, $evCap, $editId);
        $updEv->execute();
        $updEv->close();
        $msg = "Event '" . htmlspecialchars($evTitle) . "' updated successfully!";
    }
}

// 2. Handle Event RSVP (Logged-in users only, blocks past events)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['event_id'])) {
    if (!$isLogged) {
        header("Location: login.php?need_login=1");
        exit;
    }

    $event_id = intval($_POST['event_id']);
    $user_id  = intval($_SESSION['user_id']);

    $ev_title = '';
    $audience = '';
    $ev_date  = '';
    $max_cap  = 0;
    $taken    = 0;

    $stmt = $conn->prepare("SELECT title, audience, event_date, max_capacity,
                                   (SELECT COUNT(*) FROM event_registrations WHERE event_id = e.id) AS taken
                            FROM events e WHERE id=? LIMIT 1");
    $stmt->bind_param("i", $event_id);
    $stmt->execute();
    $stmt->bind_result($ev_title, $audience, $ev_date, $max_cap, $taken);
    $stmt->fetch();
    $stmt->close();

    if ($ev_title === '') {
        $err = "Event not found.";
    } elseif (strtotime($ev_date) < time()) {
        $err = "RSVPs are closed because this event has already passed.";
    } elseif ($audience === 'alumni_only' && !in_array($role, ['alumni', 'dept_admin', 'super_admin'], true)) {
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
            $err = "You have already RSVP'd for this event.";
        } else {
            $ins = $conn->prepare("INSERT INTO event_registrations(event_id, user_id) VALUES(?, ?)");
            $ins->bind_param("ii", $event_id, $user_id);
            $ins->execute();
            $ins->close();
            $msg = "RSVP confirmed for " . htmlspecialchars($ev_title) . "!";
        }
    }
}

$events = $conn->query("SELECT e.*, (SELECT COUNT(*) FROM event_registrations WHERE event_id = e.id) AS taken FROM events e ORDER BY e.event_date DESC");

$myRsvps = [];
if ($isLogged) {
    $uid = intval($_SESSION['user_id']);
    $rRes = $conn->query("SELECT event_id FROM event_registrations WHERE user_id = $uid");
    while ($r = $rRes->fetch_assoc()) {
        $myRsvps[] = intval($r['event_id']);
    }
}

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
        <?php if ($isLogged): ?>
            <?php if ($isSuper): ?>
                <a href="dashboard.php">All-Access Admin</a>
            <?php elseif ($isDept): ?>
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
            <h1>ISU Alumni & Campus Events</h1>
            <p>RSVP for department galas, lectures, and sporting events. Spots are capped by venue capacity.</p>
        </div>

        <?php
        if ($msg) echo "<p style='color:green; font-weight:bold;'>$msg</p>";
        if ($err) echo "<p style='color:red; font-weight:bold;'>$err</p>";
        ?>

        <?php if ($isAdmin): ?>
            <div class="card" style="border-left: 4px solid #F47920;">
                <h2>Create New Campus Event</h2>
                <form method="post">
                    <input type="hidden" name="create_event" value="1">
                    <label>Event Title</label>
                    <input type="text" name="title" placeholder="e.g., Annual Bengal Alumni Gala" required>

                    <label>Department</label>
                    <?php if ($isSuper): ?>
                        <input type="text" name="department" placeholder="e.g., History, Computer Science, Athletics" required>
                    <?php else: ?>
                        <input type="text" value="<?= htmlspecialchars($_SESSION['department']) ?>" disabled>
                    <?php endif; ?>

                    <label>Audience Access</label>
                    <select name="audience">
                        <option value="all">Open to All ISU Community (Students, Alumni & Donors)</option>
                        <option value="alumni_only">ISU Alumni Only</option>
                    </select>

                    <label>Date & Time (Past dates allowed for archived/past events)</label>
                    <input type="datetime-local" name="event_date" required>

                    <label>Venue / Location</label>
                    <input type="text" name="location" placeholder="e.g., Pond Student Union Ballroom" required>

                    <label>Max Venue Capacity</label>
                    <input type="number" name="max_capacity" min="1" value="100" required>

                    <label>Event Description</label>
                    <textarea name="description" rows="3" placeholder="Details about speakers, schedule, and dress code..." required></textarea>

                    <button type="submit" class="btn">Publish Event</button>
                </form>
            </div>
        <?php endif; ?>

        <?php if ($events->num_rows === 0): ?>
            <div class="card">
                <h3>No Events Yet</h3>
                <p>No campus or alumni events are listed right now. Authorized department administrators can publish new events above.</p>
            </div>
        <?php endif; ?>

        <?php while ($ev = $events->fetch_assoc()):
            $evId         = intval($ev['id']);
            $alreadyGoing = in_array($evId, $myRsvps, true);
            $isPast       = (strtotime($ev['event_date']) < time());
            $dtLocalValue = date("Y-m-d\TH:i", strtotime($ev['event_date']));
        ?>
            <div class="card" style="<?= $isPast ? 'opacity:0.88;' : '' ?>">
                <span class="tag"><?= htmlspecialchars($ev['department']) ?></span>
                <?php if ($ev['audience'] === 'alumni_only'): ?>
                    <span class="tag" style="background:#111; color:#F47920;">Alumni Only</span>
                <?php endif; ?>
                <?php if ($isPast): ?>
                    <span class="tag" style="background:#6b7280; color:#fff;">Past Event</span>
                <?php endif; ?>

                <h2><?= htmlspecialchars($ev['title']) ?></h2>
                <p><?= htmlspecialchars($ev['description']) ?></p>
                <p><strong>Date:</strong> <?= htmlspecialchars(date("M j, Y g:i A", strtotime($ev['event_date']))) ?> | <strong>Location:</strong> <?= htmlspecialchars($ev['location']) ?></p>
                <p><strong>Capacity:</strong> <?= $ev['taken'] ?> / <?= $ev['max_capacity'] ?> spots taken</p>

                <div style="display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
                    <?php if ($isPast): ?>
                        <button class="btn btn-dark" disabled>Event Passed (RSVPs Closed)</button>
                    <?php elseif ($alreadyGoing): ?>
                        <button class="btn" style="background:#15803d;" disabled>RSVP Confirmed &#10003;</button>
                    <?php elseif ($ev['taken'] >= $ev['max_capacity']): ?>
                        <button class="btn btn-dark" disabled>Event Full</button>
                    <?php elseif (!$isLogged): ?>
                        <a href="login.php?need_login=1" class="btn">Log In to RSVP</a>
                    <?php else: ?>
                        <form method="post" style="margin:0;">
                            <input type="hidden" name="event_id" value="<?= $evId ?>">
                            <button type="submit" class="btn">RSVP Now</button>
                        </form>
                    <?php endif; ?>

                    <?php if ($isSuper): ?>
                        <button type="button" class="btn btn-dark" onclick="document.getElementById('edit-ev-<?= $evId ?>').style.display = (document.getElementById('edit-ev-<?= $evId ?>').style.display === 'none' ? 'block' : 'none');">Edit Event</button>
                    <?php endif; ?>
                </div>

                <?php if ($isSuper): ?>
                    <div id="edit-ev-<?= $evId ?>" style="display:none; margin-top:16px; padding-top:14px; border-top:1px solid #e5e7eb;">
                        <h4>Edit Event (Super Admin)</h4>
                        <form method="post">
                            <input type="hidden" name="edit_event_id" value="<?= $evId ?>">
                            <label>Event Title</label>
                            <input type="text" name="title" value="<?= htmlspecialchars($ev['title']) ?>" required>

                            <label>Department</label>
                            <input type="text" name="department" value="<?= htmlspecialchars($ev['department']) ?>" required>

                            <label>Audience Access</label>
                            <select name="audience">
                                <option value="all" <?= $ev['audience'] === 'all' ? 'selected' : '' ?>>Open to All ISU Community</option>
                                <option value="alumni_only" <?= $ev['audience'] === 'alumni_only' ? 'selected' : '' ?>>ISU Alumni Only</option>
                            </select>

                            <label>Date & Time</label>
                            <input type="datetime-local" name="event_date" value="<?= $dtLocalValue ?>" required>

                            <label>Venue / Location</label>
                            <input type="text" name="location" value="<?= htmlspecialchars($ev['location']) ?>" required>

                            <label>Max Venue Capacity</label>
                            <input type="number" name="max_capacity" min="1" value="<?= intval($ev['max_capacity']) ?>" required>

                            <label>Event Description</label>
                            <textarea name="description" rows="3" required><?= htmlspecialchars($ev['description']) ?></textarea>

                            <button type="submit" class="btn">Save Event Changes</button>
                        </form>
                    </div>
                <?php endif; ?>
            </div>
        <?php endwhile; ?>
    </div>
</body>
</html>