<?php

require __DIR__ . "/config.php";

$check = $conn->query("SELECT id FROM users WHERE email = 'superadmin@university.edu' LIMIT 1");
if ($check && $check->num_rows === 0) {
    $h = password_hash('Password123!', PASSWORD_DEFAULT);
    $conn->query("INSERT INTO users (full_name, email, password_hash, role, department) VALUES ('ISU Super Admin', 'superadmin@university.edu', '$h', 'super_admin', NULL)");
}
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    $id = null;
    $full_name = '';
    $hash = '';
    $role = '';
    $department = null;

    $stmt = $conn->prepare("SELECT id, full_name, password_hash, role, department FROM users WHERE email=? LIMIT 1");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $stmt->bind_result($id, $full_name, $hash, $role, $department);

    if ($stmt->fetch() && password_verify($password, $hash)) {
        $stmt->close();
        session_regenerate_id(true);
        $_SESSION['user_id']    = $id;
        $_SESSION['full_name']  = $full_name;
        $_SESSION['role']       = $role;
        $_SESSION['department'] = $department;

        if ($role === 'super_admin' || $role === 'dept_admin') {
            header("Location: dashboard.php");
        } else {
            header("Location: index.php");
        }
        exit;
    } else {
        $errors[] = "Could not authenticate user.";
    }
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - ISU BengalGiving</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="navbar">
        <a href="index.php" class="brand">ISU BengalGiving</a>
        <a href="index.php">Campaigns</a>
        <a href="events.php">Events</a>
        <a href="register.php">Register</a>
    </div>

    <div class="container" style="max-width: 480px;">
        <div class="card">
            <h2>Login</h2>

            <?php
            if (isset($_GET['registered'])) {
                echo "<p style='color:green;'>User registered, please login</p>";
            }
            if (isset($_GET['need_login'])) {
                echo "<p style='color:red;'>Please login first to donate or RSVP.</p>";
            }
            foreach ($errors as $e) {
                echo "<p style='color:red;'>$e</p>";
            }
            ?>

            <form method="post" novalidate>
                <label>Email <input type="email" name="email"></label><br>
                <label>Password <input type="password" name="password"></label><br>
                <button type="submit" class="btn">Login</button>
            </form>

            <p style="font-size: 13px; color: #555; margin-top: 15px;">
                <strong>Sample Accounts (Password: Password123!):</strong><br>
                All-Access Super Admin: superadmin@university.edu<br>
                History Admin: history.admin@university.edu<br>
                Athletics Admin: athletics.admin@university.edu<br>
                Regular Alumni Donor: omar@university.edu
            </p>
        </div>
    </div>
</body>
</html>