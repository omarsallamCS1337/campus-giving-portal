<?php

require __DIR__ . "/config.php";

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $full_name = trim($_POST['full_name'] ?? '');
    $email     = trim($_POST['email'] ?? '');
    $allowed_roles = ['student', 'alumni', 'donor'];
    $role          = in_array($_POST['role'] ?? '', $allowed_roles) ? $_POST['role'] : 'donor';
    $password  = $_POST['password'] ?? '';
    $confirm   = $_POST['confirm'] ?? '';

    if (strlen($full_name) < 2) {
        $errors[] = "Please enter your full name";
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Please provide a valid email address";
    }

    if (strlen($password) < 6) {
        $errors[] = "Password must be at least 6 characters long";
    }

    if ($confirm !== $password) {
        $errors[] = "Passwords did not match";
    }

    if (!$errors) {
        $stmt = $conn->prepare("SELECT COUNT(*) FROM users WHERE email=?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $stmt->bind_result($count);
        $stmt->fetch();
        $stmt->close();

        if ($count > 0) {
            $errors[] = "Email already exists in the database";
        }

        if (!$errors) {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt1 = $conn->prepare("INSERT INTO users(full_name, email, password_hash, role) VALUES(?, ?, ?, ?)");
            $stmt1->bind_param("ssss", $full_name, $email, $hash, $role);
            $stmt1->execute();
            $stmt1->close();

            header("Location: login.php?registered=1");
            exit;
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register - ISU BengalGiving</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="navbar">
        <a href="index.php" class="brand">ISU BengalGiving</a>
        <a href="index.php">Campaigns</a>
        <a href="events.php">Events</a>
        <a href="login.php">Login</a>
    </div>

    <div class="container" style="max-width: 480px;">
        <div class="card">
            <h2>User Registration</h2>

            <?php
            foreach ($errors as $e) {
                echo "<p style='color:red;'>$e</p>";
            }
            ?>

            <form method="post" novalidate>
                <label>Full Name <input type="text" name="full_name"></label><br>
                <label>Email <input type="email" name="email"></label><br>
                <label>Account Type
                    <select name="role">
                        <option value="student">Student</option>
                        <option value="alumni">Alumni</option>
                        <option value="donor">Donor</option>
                    </select>
                </label><br>
                <label>Password <input type="password" name="password"></label><br>
                <label>Confirm <input type="password" name="confirm"></label><br>
                <button type="submit" class="btn">Register</button>
            </form>
        </div>
    </div>
</body>
</html>