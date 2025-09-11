<?php
session_start();

$host = "localhost";
$user = "root";
$password = "";
$dbname = "project1";

$conn = new mysqli($host, $user, $password, $dbname);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $email = trim($_POST['email']);
    $password_input = trim($_POST['password']);

    // Fetch tradesperson from database
    $sql = "SELECT id, password FROM tradespeople WHERE email = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 1) {
        $row = $result->fetch_assoc();

        // Check password (assuming hashed passwords in DB)
        if (password_verify($password_input, $row['password'])) {
            $_SESSION['tradesperson_id'] = $row['id'];
            $_SESSION['user_type'] = 'tradesperson';
            header("Location: tradesperson-dashboard.php");
            exit();
        } else {
            echo "Invalid password.";
        }
    } else {
        echo "No account found with that email.";
    }

    $stmt->close();
}

$conn->close();
?>
