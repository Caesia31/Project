<?php
session_start();

// Handle logout request
if (isset($_GET['logout'])) {
    session_destroy();
    session_start();
    header("Location: client-register.php");
    exit();
}

$message = '';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
  $conn = new mysqli("localhost", "root", "", "project1");

  if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
  }

  $name = trim($_POST['name']);
  $email = trim($_POST['email']);
  $phone = trim($_POST['phone']);
  $password = trim($_POST['password']);

  if (!empty($name) && !empty($email) && !empty($phone) && !empty($password)) {
    // Check if email already exists
    $check = $conn->prepare("SELECT id FROM clients WHERE email = ?");
    $check->bind_param("s", $email);
    $check->execute();
    $check->store_result();

    if ($check->num_rows > 0) {
      $message = "Email already registered!";
    } else {
      // Hash password for security
      $hashed_password = password_hash($password, PASSWORD_DEFAULT);
      
      $stmt = $conn->prepare("INSERT INTO clients (name, email, phone, password) VALUES (?, ?, ?, ?)");
      $stmt->bind_param("ssss", $name, $email, $phone, $hashed_password);

      if ($stmt->execute()) {
        // Get the new client ID and set up session
        $client_id = $conn->insert_id;
        $_SESSION['client_id'] = $client_id;
        $_SESSION['client_name'] = $name;
        $_SESSION['user_type'] = 'client';
        
        // Redirect to CLIENT dashboard on successful registration
        header("Location: clidashboard.php");
        exit();
      } else {
        $message = "Registration failed. Try again.";
      }
      $stmt->close();
    }

    $check->close();
  } else {
    $message = "Please fill in all fields.";
  }

  $conn->close();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Client Registration - TradeLink</title>
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap" rel="stylesheet">
  <style>
    * { box-sizing: border-box; font-family: 'Poppins', sans-serif; }

    body {
      background: linear-gradient(to right, #a8edea, #fed6e3);
      display: flex;
      justify-content: center;
      align-items: center;
      min-height: 100vh;
      padding: 20px;
    }

    .form-container {
      background: rgba(255, 255, 255, 0.25);
      backdrop-filter: blur(12px);
      border-radius: 16px;
      padding: 40px;
      max-width: 600px;
      width: 100%;
      box-shadow: 0 8px 20px rgba(0, 0, 0, 0.1);
    }

    h1 {
      text-align: center;
      color: #333;
      margin-bottom: 30px;
      font-size: 26px;
    }

    .error-message {
      background: rgba(244, 67, 54, 0.1);
      border: 1px solid #f44336;
      color: #d32f2f;
      padding: 12px;
      border-radius: 8px;
      margin-bottom: 20px;
      text-align: center;
      font-weight: 500;
    }

    form {
      display: flex;
      flex-direction: column;
      gap: 20px;
    }

    .form-group {
      position: relative;
    }

    input {
      width: 100%;
      padding: 16px 12px 10px;
      background: rgba(255, 255, 255, 0.8);
      border: none;
      border-radius: 10px;
      font-size: 16px;
      color: #333;
      outline: none;
    }

    label {
      position: absolute;
      top: 12px;
      left: 12px;
      font-size: 14px;
      color: #666;
      transition: all 0.3s ease;
      pointer-events: none;
    }

    input:focus + label,
    input:not(:placeholder-shown) + label {
      top: -10px;
      left: 10px;
      font-size: 12px;
      color: #00796b;
      background: #fff;
      padding: 0 4px;
      border-radius: 4px;
    }

    button {
      padding: 14px;
      background-color: #00796b;
      color: #fff;
      font-weight: bold;
      font-size: 16px;
      border: none;
      border-radius: 12px;
      cursor: pointer;
      transition: background 0.3s ease;
    }

    button:hover {
      background-color: #004d40;
    }

    .link {
      text-align: center;
      margin-top: 15px;
    }

    .link a {
      color: #00796b;
      text-decoration: none;
      font-weight: 600;
    }

    .link a:hover {
      text-decoration: underline;
    }
  </style>
</head>
<body>
  <div class="form-container">
    <h1>Register as a Client</h1>
    
    <?php if($message): ?>
      <div class="error-message"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>
    
    <form action="client-register.php" method="POST">
      <div class="form-group">
        <input type="text" id="name" name="name" placeholder=" " required />
        <label for="name">Full Name</label>
      </div>

      <div class="form-group">
        <input type="email" id="email" name="email" placeholder=" " required />
        <label for="email">Email</label>
      </div>

      <div class="form-group">
        <input type="tel" id="phone" name="phone" placeholder=" " required />
        <label for="phone">Phone Number</label>
      </div>

      <div class="form-group">
        <input type="password" id="password" name="password" placeholder=" " required />
        <label for="password">Password</label>
      </div>

      <button type="submit">Register</button>
    </form>

    <div class="link">
      <a href="client-login.php?logout=1">Already have an account? Login</a>
    </div>
  </div>
</body>
</html>