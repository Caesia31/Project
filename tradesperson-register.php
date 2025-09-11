<?php
session_start(); // Add this line at the very top

// Handle logout request
if (isset($_GET['logout'])) {
    session_destroy();
    session_start();
    header("Location: tradesperson-register.php");
    exit();
}

$message = '';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
  $conn = new mysqli("localhost", "root", "", "project1");

  if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
  }

  $name = trim($_POST['trade_name']);
  $email = trim($_POST['trade_email']);
  $phone = trim($_POST['trade_phone']);
  $password = trim($_POST['trade_password']);
  $trade = $_POST['trade_type'] === 'Other' ? trim($_POST['other_trade']) : $_POST['trade_type'];

  if (!empty($name) && !empty($email) && !empty($phone) && !empty($password) && !empty($trade)) {
    // Check if email already exists
    $check = $conn->prepare("SELECT id FROM tradespeople WHERE email = ?");
    $check->bind_param("s", $email);
    $check->execute();
    $check->store_result();

    if ($check->num_rows > 0) {
      $message = "Email already registered!";
    } else {
      // Hash password for security
      $hashed_password = password_hash($password, PASSWORD_DEFAULT);
      
      $stmt = $conn->prepare("INSERT INTO tradespeople (name, email, phone, password, trade) VALUES (?, ?, ?, ?, ?)");
      $stmt->bind_param("sssss", $name, $email, $phone, $hashed_password, $trade);

      if ($stmt->execute()) {
        // Get the ID of the newly registered tradesperson
        $new_tradesperson_id = $conn->insert_id;
        
        // Set session with the new tradesperson's ID
        $_SESSION['tradesperson_id'] = $new_tradesperson_id;
        $_SESSION['tradesperson_name'] = $name;
        $_SESSION['user_type'] = 'tradesperson';
        
        // Redirect to tradesperson dashboard on success
        header("Location: tradesperson-dashboard.php");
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
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Tradesperson Registration - TradeLink</title>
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

    .container {
      background: rgba(255, 255, 255, 0.25);
      backdrop-filter: blur(12px);
      border-radius: 16px;
      padding: 40px;
      max-width: 800px;
      width: 100%;
      box-shadow: 0 8px 20px rgba(0, 0, 0, 0.1);
      color: #333;
    }

    h2 {
      text-align: center;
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
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 20px;
    }

    .form-group {
      position: relative;
    }

    .form-group.full {
      grid-column: span 2;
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

    input,
    select {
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

    input:focus + label,
    input:not(:placeholder-shown) + label,
    select:focus + label,
    select:valid + label {
      top: -10px;
      left: 10px;
      font-size: 12px;
      color: #00796b;
      background: #fff;
      padding: 0 4px;
      border-radius: 4px;
    }

    #other-trade-group {
      display: none;
    }

    button {
      grid-column: span 2;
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

    .login-link {
      text-align: center;
      margin-top: 20px;
    }

    .login-link a {
      color: #00796b;
      text-decoration: none;
      font-weight: 600;
    }

    .login-link a:hover {
      text-decoration: underline;
    }

    @media (max-width: 600px) {
      form {
        grid-template-columns: 1fr;
      }

      button {
        grid-column: span 1;
      }
    }
  </style>
</head>
<body>

  <div class="container">
    <h2>Tradesperson Registration</h2>

    <?php if ($message): ?>
      <div class="error-message"><?php echo htmlspecialchars($message); ?></div>
    <?php endif; ?>

    <form method="post">
      <div class="form-group">
        <input type="text" id="trade-name" name="trade_name" placeholder=" " required />
        <label for="trade-name">Full Name</label>
      </div>

      <div class="form-group">
        <input type="email" id="trade-email" name="trade_email" placeholder=" " required />
        <label for="trade-email">Email Address</label>
      </div>

      <div class="form-group">
        <input type="tel" id="trade-phone" name="trade_phone" placeholder=" " required />
        <label for="trade-phone">Phone Number</label>
      </div>

      <div class="form-group">
        <input type="password" id="trade-password" name="trade_password" placeholder=" " required />
        <label for="trade-password">Password</label>
      </div>

      <div class="form-group full">
        <select id="trade-type" name="trade_type" required>
          <option value="" disabled selected hidden></option>
          <option value="Plumber">Plumber</option>
          <option value="Electrician">Electrician</option>
          <option value="Carpenter">Carpenter</option>
          <option value="Mason">Mason</option>
          <option value="Painter">Painter</option>
          <option value="Tiler">Tiler</option>
          <option value="Welder">Welder</option>
          <option value="Mechanic">Mechanic</option>
          <option value="Roofer">Roofer</option>
          <option value="HVAC Technician">HVAC Technician</option>
          <option value="Other">Other</option>
        </select>
        <label for="trade-type">Select Your Trade</label>
      </div>

      <div class="form-group full" id="other-trade-group">
        <input type="text" id="other-trade" name="other_trade" placeholder=" " />
        <label for="other-trade">Specify Your Trade</label>
      </div>

      <button type="submit">Register</button>
    </form>

    <div class="login-link">
      Already have an account? <a href="tradeperson-login.php?logout=1">Login</a>
    </div>
  </div>

  <script>
    const tradeType = document.getElementById('trade-type');
    const otherGroup = document.getElementById('other-trade-group');

    tradeType.addEventListener('change', function () {
      if (this.value === 'Other') {
        otherGroup.style.display = 'block';
        document.getElementById('other-trade').required = true;
      } else {
        otherGroup.style.display = 'none';
        document.getElementById('other-trade').required = false;
        document.getElementById('other-trade').value = '';
      }
    });
  </script>

</body>
</html>