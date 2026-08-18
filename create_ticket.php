<?php
session_start();
include 'db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $subject = $_POST['subject'];
    $description = $_POST['description'];
    $user_id = $_SESSION['user_id'];

    $stmt = $conn->prepare("INSERT INTO tickets (user_id, subject, description) VALUES (?, ?, ?)");
    $stmt->bind_param("iss", $user_id, $subject, $description);

    if ($stmt->execute()) {
        $success = "Ticket created successfully!";
    } else {
        $error = "Error creating ticket.";
    }
}
?>

<form method="POST" action="">
    <input type="text" name="subject" placeholder="Ticket Subject" required><br>
    <textarea name="description" placeholder="Describe your issue" required></textarea><br>
    <button type="submit">Submit Ticket</button>
</form>

<?php if (isset($success)) echo "<p style='color:green'>$success</p>"; ?>
<?php if (isset($error)) echo "<p style='color:red'>$error</p>"; ?>
