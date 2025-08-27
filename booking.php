<?php
// Database connection
$host = "localhost";
$user = "root";
$password = "";
$dbname = "project1";

$conn = new mysqli($host, $user, $password, $dbname);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$message = '';
$tradesperson_id = isset($_GET['tradesperson_id']) ? intval($_GET['tradesperson_id']) : 0;

// Fetch tradesperson details
$tradesperson = null;
if ($tradesperson_id > 0) {
    $stmt = $conn->prepare("SELECT name, trade, phone FROM tradespeople WHERE id = ?");
    $stmt->bind_param("i", $tradesperson_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
        $tradesperson = $result->fetch_assoc();
    }
    $stmt->close();
}

// Handle booking submission
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['submit_booking'])) {
    $client_name = trim($_POST['client_name']);
    $client_phone = trim($_POST['client_phone']);
    $service_type = trim($_POST['service_type']);
    $description = trim($_POST['description']);
    $location = trim($_POST['location']);
    $preferred_date = $_POST['preferred_date'];
    $preferred_time = $_POST['preferred_time'];
    $budget_range = $_POST['budget_range'];

    if (!empty($client_name) && !empty($client_phone) && !empty($service_type) && !empty($description) && !empty($location) && !empty($preferred_date)) {
        $stmt = $conn->prepare("INSERT INTO bookings (tradesperson_id, client_name, client_phone, service_type, description, location, preferred_date, preferred_time, budget_range, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')");
        $stmt->bind_param("issssssss", $tradesperson_id, $client_name, $client_phone, $service_type, $description, $location, $preferred_date, $preferred_time, $budget_range);

        if ($stmt->execute()) {
            $message = "Booking request sent successfully! The tradesperson will contact you soon.";
        } else {
            $message = "Booking failed. Please try again.";
        }
        $stmt->close();
    } else {
        $message = "Please fill in all required fields.";
    }
}

$conn->close();

// Yaoundé neighborhoods list
$neighborhoods = [
    "Bastos", "Mvan", "Ngousso", "Omnisport", "Carrefour", "Biyem-Assi", 
    "Ekoudou", "Essos", "Elig-Edzoa", "Tsinga", "Nlongkak", "Mokolo", 
    "Briqueterie", "Mvog-Ada", "Emombo", "Nkoldongo", "Mvog-Mbi", 
    "Awae", "Ahala", "Nkolbisson", "Simbock", "Efoulan"
];
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Book Service - TradeLink</title>
<link href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

<style>
    body {
        margin: 0;
        font-family: 'Roboto', sans-serif;
        background: linear-gradient(to right, #a8edea, #fed6e3);
        padding: 20px;
        min-height: 100vh;
    }

    .container {
        max-width: 800px;
        margin: 0 auto;
        background: rgba(255, 255, 255, 0.25);
        backdrop-filter: blur(12px);
        border-radius: 16px;
        padding: 40px;
        box-shadow: 0 8px 25px rgba(0,0,0,0.1);
    }

    .header {
        text-align: center;
        margin-bottom: 30px;
    }

    h1 {
        color: #333;
        font-size: 2.2em;
        margin-bottom: 10px;
    }

    .tradesperson-info {
        background: rgba(255, 255, 255, 0.4);
        padding: 20px;
        border-radius: 12px;
        margin-bottom: 30px;
        text-align: center;
    }

    .tradesperson-info h3 {
        margin: 0 0 10px 0;
        color: #00796b;
        font-size: 1.5em;
    }

    .trade-badge {
        background: #00796b;
        color: white;
        padding: 6px 15px;
        border-radius: 20px;
        font-size: 0.9em;
        font-weight: bold;
        display: inline-block;
    }

    .message {
        background: rgba(76, 175, 80, 0.1);
        border: 1px solid #4CAF50;
        color: #2E7D32;
        padding: 15px;
        border-radius: 8px;
        margin-bottom: 20px;
        text-align: center;
        font-weight: 500;
    }

    .error-message {
        background: rgba(244, 67, 54, 0.1);
        border: 1px solid #f44336;
        color: #d32f2f;
        padding: 15px;
        border-radius: 8px;
        margin-bottom: 20px;
        text-align: center;
        font-weight: 500;
    }

    .form-grid {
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
        z-index: 1;
    }

    input,
    select,
    textarea {
        width: 100%;
        padding: 16px 12px 10px;
        background: rgba(255, 255, 255, 0.8);
        border: none;
        border-radius: 10px;
        font-size: 16px;
        color: #333;
        outline: none;
        font-family: inherit;
    }

    input::placeholder,
    textarea::placeholder {
        color: transparent;
    }

    input:focus + label,
    input:not(:placeholder-shown) + label,
    select:focus + label,
    select:valid + label,
    textarea:focus + label,
    textarea:not(:placeholder-shown) + label {
        top: -10px;
        left: 10px;
        font-size: 12px;
        color: #00796b;
        background: #fff;
        padding: 0 4px;
        border-radius: 4px;
    }

    textarea {
        resize: vertical;
        min-height: 100px;
    }

    .time-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 15px;
    }

    button {
        grid-column: span 2;
        padding: 16px;
        background: #00796b;
        color: white;
        border: none;
        border-radius: 12px;
        cursor: pointer;
        font-weight: bold;
        font-size: 16px;
        transition: background 0.3s ease;
        margin-top: 20px;
    }

    button:hover {
        background: #004d40;
    }

    .back-link {
        text-align: center;
        margin-top: 20px;
    }

    .back-link a {
        color: #00796b;
        text-decoration: none;
        font-weight: 600;
    }

    .back-link a:hover {
        text-decoration: underline;
    }

    .required {
        color: #d32f2f;
    }

    @media (max-width: 768px) {
        .form-grid {
            grid-template-columns: 1fr;
        }

        .form-group.full {
            grid-column: span 1;
        }

        button {
            grid-column: span 1;
        }

        .time-grid {
            grid-template-columns: 1fr;
        }
    }
</style>
</head>
<body>

<div class="container">
    <div class="header">
        <h1><i class="fas fa-calendar-plus"></i> Book a Service</h1>
    </div>

    <?php if ($tradesperson): ?>
        <div class="tradesperson-info">
            <h3><?php echo htmlspecialchars($tradesperson['name']); ?></h3>
            <span class="trade-badge"><?php echo htmlspecialchars($tradesperson['trade']); ?></span>
        </div>
    <?php else: ?>
        <div class="error-message">
            <i class="fas fa-exclamation-triangle"></i> 
            Invalid tradesperson selected. Please go back to the dashboard and select a tradesperson.
        </div>
        <div class="back-link">
            <a href="clidashboard.php"><i class="fas fa-arrow-left"></i> Back to Dashboard</a>
        </div>
        </div>
        </body>
        </html>
        <?php exit; ?>
    <?php endif; ?>

    <?php if ($message): ?>
        <div class="<?php echo strpos($message, 'successfully') !== false ? 'message' : 'error-message'; ?>">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>

    <?php if ($tradesperson): ?>
    <form method="POST" class="form-grid">
        <div class="form-group">
            <input type="text" id="client-name" name="client_name" placeholder=" " required />
            <label for="client-name">Your Full Name <span class="required">*</span></label>
        </div>

        <div class="form-group">
            <input type="tel" id="client-phone" name="client_phone" placeholder=" " required />
            <label for="client-phone">Your Phone Number <span class="required">*</span></label>
        </div>

        <div class="form-group">
            <select id="service-type" name="service_type" required>
                <option value="" disabled selected hidden></option>
                <option value="Installation">Installation</option>
                <option value="Repair">Repair</option>
                <option value="Maintenance">Maintenance</option>
                <option value="Consultation">Consultation</option>
                <option value="Emergency">Emergency</option>
                <option value="Other">Other</option>
            </select>
            <label for="service-type">Service Type <span class="required">*</span></label>
        </div>

        <div class="form-group">
            <select id="location" name="location" required>
                <option value="" disabled selected hidden></option>
                <?php foreach ($neighborhoods as $neighborhood): ?>
                    <option value="<?php echo $neighborhood; ?>"><?php echo $neighborhood; ?></option>
                <?php endforeach; ?>
            </select>
            <label for="location">Location <span class="required">*</span></label>
        </div>

        <div class="form-group full">
            <textarea id="description" name="description" placeholder=" " required></textarea>
            <label for="description">Describe Your Service Needs <span class="required">*</span></label>
        </div>

        <div class="form-group">
            <input type="date" id="preferred-date" name="preferred_date" required min="<?php echo date('Y-m-d'); ?>" />
            <label for="preferred-date">Preferred Date <span class="required">*</span></label>
        </div>

        <div class="form-group">
            <select id="preferred-time" name="preferred_time">
                <option value="" disabled selected hidden></option>
                <option value="Morning (8AM - 12PM)">Morning (8AM - 12PM)</option>
                <option value="Afternoon (12PM - 6PM)">Afternoon (12PM - 6PM)</option>
                <option value="Evening (6PM - 8PM)">Evening (6PM - 8PM)</option>
                <option value="Flexible">Flexible</option>
            </select>
            <label for="preferred-time">Preferred Time</label>
        </div>

        <div class="form-group full">
            <select id="budget-range" name="budget_range">
                <option value="" disabled selected hidden></option>
                <option value="Under 25,000 FCFA">Under 25,000 FCFA</option>
                <option value="25,000 - 50,000 FCFA">25,000 - 50,000 FCFA</option>
                <option value="50,000 - 100,000 FCFA">50,000 - 100,000 FCFA</option>
                <option value="100,000 - 200,000 FCFA">100,000 - 200,000 FCFA</option>
                <option value="Above 200,000 FCFA">Above 200,000 FCFA</option>
                <option value="Need Quote">Need Quote</option>
            </select>
            <label for="budget-range">Budget Range (Optional)</label>
        </div>

        <button type="submit" name="submit_booking">
            <i class="fas fa-paper-plane"></i> Send Booking Request
        </button>
    </form>
    <?php endif; ?>

    <div class="back-link">
        <a href="clidashboard.php"><i class="fas fa-arrow-left"></i> Back to Dashboard</a>
    </div>
</div>

<script>
// Auto-adjust textarea height
document.getElementById('description').addEventListener('input', function() {
    this.style.height = 'auto';
    this.style.height = this.scrollHeight + 'px';
});

// Set minimum date to today
document.getElementById('preferred-date').min = new Date().toISOString().split('T')[0];
</script>

</body>
</html>