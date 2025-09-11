<?php
session_start();

// Handle logout request
if (isset($_GET['logout'])) {
    session_destroy();
    session_start();
    header("Location: tradeperson-login.php");
    exit();
}

// If tradesperson is already logged in and not explicitly logging out, redirect to dashboard
if (isset($_SESSION['tradesperson_id']) && !isset($_GET['logout'])) {
    header("Location: tradesperson-dashboard.php");
    exit();
}

$message = '';

// Check for message in URL
if (isset($_GET['message'])) {
    $message = htmlspecialchars($_GET['message']);
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $conn = new mysqli("localhost", "root", "", "project1");

    if ($conn->connect_error) {
        die("Connection failed: " . $conn->connect_error);
    }

    $email = trim($_POST['email']);
    $password = trim($_POST['password']);

    if (!empty($email) && !empty($password)) {
        // Get tradesperson data
        $stmt = $conn->prepare("SELECT id, name, password FROM tradespeople WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $tradesperson = $result->fetch_assoc();
            $stored_password = $tradesperson['password'];
            
            // Check if password is hashed (hashed passwords start with $2y$)
            $password_valid = false;
            
            if (substr($stored_password, 0, 4) === '$2y$') {
                // Password is hashed, use password_verify
                $password_valid = password_verify($password, $stored_password);
            } else {
                // Password is plain text, compare directly
                $password_valid = ($password === $stored_password);
            }
            
            if ($password_valid) {
                // Set session
                $_SESSION['tradesperson_id'] = $tradesperson['id'];
                $_SESSION['tradesperson_name'] = $tradesperson['name'];
                $_SESSION['user_type'] = 'tradesperson';
                
                // Redirect to dashboard
                header("Location: tradesperson-dashboard.php");
                exit();
            } else {
                $message = "Invalid email or password!";
            }
        } else {
            $message = "Invalid email or password!";
        }
        $stmt->close();
    } else {
        $message = "Please fill in all fields.";
    }

    $conn->close();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Tradesperson Login - TradeLink</title>
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap" rel="stylesheet" />
  <style>
    * {
      box-sizing: border-box;
      font-family: 'Poppins', sans-serif;
    }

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
      max-width: 500px;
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

    /* Debug info styling */
    .debug-info {
      background: rgba(33, 150, 243, 0.1);
      border: 1px solid #2196f3;
      color: #1976d2;
      padding: 12px;
      border-radius: 8px;
      margin-bottom: 20px;
      font-size: 12px;
      font-family: monospace;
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

    input::placeholder {
      color: transparent;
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

    .debug-toggle {
      text-align: center;
      margin-top: 10px;
    }

    .debug-toggle button {
      background: #666;
      padding: 5px 10px;
      font-size: 12px;
    }
  </style>
</head>
<body>

  <div class="form-container">
    <h1>Tradesperson Login</h1>
    
    <?php if ($message): ?>
      <div class="error-message"><?php echo htmlspecialchars($message); ?></div>
    <?php endif; ?>

    <!-- Debug section to help diagnose the issue -->
    <?php if (isset($_POST['email']) && !empty($_POST['email'])): ?>
      <div class="debug-info" id="debugInfo" style="display: none;">
        <strong>Debug Information:</strong><br>
        Email entered: <?= htmlspecialchars($_POST['email']) ?><br>
        <?php
        $conn = new mysqli("localhost", "root", "", "project1");
        if (!$conn->connect_error) {
            $email = trim($_POST['email']);
            $checkStmt = $conn->prepare("SELECT id, name, email, password FROM tradespeople WHERE email = ?");
            $checkStmt->bind_param("s", $email);
            $checkStmt->execute();
            $checkResult = $checkStmt->get_result();
            
            if ($checkResult->num_rows > 0) {
                $user = $checkResult->fetch_assoc();
                echo "User found: " . htmlspecialchars($user['name']) . "<br>";
                echo "Email in DB: " . htmlspecialchars($user['email']) . "<br>";
                echo "Password starts with: " . substr($user['password'], 0, 10) . "...<br>";
                echo "Password length: " . strlen($user['password']) . "<br>";
                echo "Is hashed? " . (substr($user['password'], 0, 4) === '$2y$' ? 'Yes' : 'No') . "<br>";
            } else {
                echo "No user found with this email<br>";
            }
            $checkStmt->close();
            $conn->close();
        }
        ?>
      </div>
      <div class="debug-toggle">
        <button type="button" onclick="toggleDebug()">Show Debug Info</button>
      </div>
    <?php endif; ?>
    
    <form method="POST">
      <div class="form-group">
        <input type="email" id="email" name="email" placeholder=" " required />
        <label for="email">Email</label>
      </div>

      <div class="form-group">
        <input type="password" id="password" name="password" placeholder=" " required />
        <label for="password">Password</label>
      </div>

      <button type="submit">Login</button>
    </form>

    <div class="link">
      <a href="tradesperson-register.php">Don't have an account? Register</a>
    </div>
  </div>

  <script>
    function toggleDebug() {
      const debugInfo = document.getElementById('debugInfo');
      if (debugInfo.style.display === 'none') {
        debugInfo.style.display = 'block';
      } else {
        debugInfo.style.display = 'none';
      }
    }

    // Prevent back button after login
    if (window.history.replaceState) {
        window.history.replaceState(null, null, window.location.href);
    }

    window.addEventListener('load', function() {
        window.addEventListener('pageshow', function(event) {
            if (event.persisted) {
                window.location.reload();
            }
        });
    });

    // Disable back button functionality
    window.addEventListener('popstate', function(event) {
        window.history.pushState(null, null, window.location.href);
    });
  </script>

</body>
</html>