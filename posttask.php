<?php
// Check if client is logged in
session_start();

if (!isset($_SESSION['client_id']) || $_SESSION['user_type'] !== 'client') {
    // Redirect to login with a message
    header("Location: client-login.php?message=Please log in to post a task");
    exit();
}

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

// Handle task posting submission
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['submit_task'])) {
    // Get client info from session (since client should be logged in)
    $client_id = $_SESSION['client_id'] ?? 0;

    if ($client_id == 0) {
        $message = "Please log in to post a task.";
    } else {
        $title = trim($_POST['title']);
        $description = trim($_POST['description']);
        $trade_category = trim($_POST['trade_category']);
        $location = trim($_POST['location']);
        $deadline = $_POST['deadline'];
        $budget_range = $_POST['budget_range'];

        if (!empty($title) && !empty($description) && !empty($trade_category) && !empty($location) && !empty($deadline)) {
            // Use correct column names: client_id, category (not trade_category)
            $stmt = $conn->prepare("INSERT INTO tasks (client_id, title, description, category, location, deadline, status, created_at) VALUES (?, ?, ?, ?, ?, ?, 'open', NOW())");
            $stmt->bind_param("isssss", $client_id, $title, $description, $trade_category, $location, $deadline);

            if ($stmt->execute()) {
                $message = "Task posted successfully! Tradespeople will start applying soon.";
            } else {
                $message = "Failed to post task. Please try again.";
            }
            $stmt->close();
        } else {
            $message = "Please fill in all required fields.";
        }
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

// Trade categories
$trade_categories = [
    "Electrician", "Plumber", "Carpenter", "Mechanic", "Painter", 
    "Welder", "Mason", "Tailor", "Barber", "Cleaner", "Gardner", 
    "Cook", "Driver", "Security Guard", "Other"
];
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Post a Task - TradeLink</title>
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

    .subtitle {
        color: #666;
        font-size: 1.1em;
        margin-bottom: 20px;
    }

    .info-box {
        background: rgba(255, 255, 255, 0.4);
        padding: 20px;
        border-radius: 12px;
        margin-bottom: 30px;
        text-align: center;
    }

    .info-box h3 {
        margin: 0 0 10px 0;
        color: #00796b;
        font-size: 1.3em;
    }

    .info-box p {
        margin: 0;
        color: #555;
        font-size: 0.95em;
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
        min-height: 120px;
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

    .budget-info {
        background: rgba(255, 193, 7, 0.1);
        border: 1px solid #FFC107;
        color: #F57C00;
        padding: 12px;
        border-radius: 8px;
        margin-top: 10px;
        font-size: 0.9em;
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
    }
</style>
</head>
<body>

<div class="container">
    <div class="header">
        <h1><i class="fas fa-clipboard-list"></i> Post a Task</h1>
        <p class="subtitle">Post your task and let skilled tradespeople apply to help you</p>
    </div>

    <div class="info-box">
        <h3><i class="fas fa-info-circle"></i> How it works</h3>
        <p>Describe your task, set your budget, and receive applications from qualified tradespeople. Review their profiles and choose the best fit for your project.</p>
    </div>

    <?php if ($message): ?>
        <div class="<?php echo strpos($message, 'successfully') !== false ? 'message' : 'error-message'; ?>">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>

    <form method="POST" class="form-grid">
        <div class="form-group full">
            <input type="text" id="title" name="title" placeholder=" " required />
            <label for="title">Task Title <span class="required">*</span></label>
        </div>

        <div class="form-group">
            <select id="trade-category" name="trade_category" required>
                <option value="" disabled selected hidden></option>
                <?php foreach ($trade_categories as $trade): ?>
                    <option value="<?php echo $trade; ?>"><?php echo $trade; ?></option>
                <?php endforeach; ?>
            </select>
            <label for="trade-category">Trade Category <span class="required">*</span></label>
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
            <label for="description">Detailed Task Description <span class="required">*</span></label>
        </div>

        <div class="form-group">
            <input type="date" id="deadline" name="deadline" required min="<?php echo date('Y-m-d'); ?>" />
            <label for="deadline">Project Deadline <span class="required">*</span></label>
        </div>

        <div class="form-group">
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

        <div class="budget-info full">
            <i class="fas fa-lightbulb"></i> Tip: Setting a realistic budget helps attract qualified tradespeople and speeds up the application process.
        </div>

        <button type="submit" name="submit_task">
            <i class="fas fa-upload"></i> Post Task
        </button>
    </form>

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
document.getElementById('deadline').min = new Date().toISOString().split('T')[0];

// Form validation
document.querySelector('form').addEventListener('submit', function(e) {
    const title = document.getElementById('title').value.trim();
    const description = document.getElementById('description').value.trim();

    if (title.length < 10) {
        e.preventDefault();
        alert('Task title should be at least 10 characters long for better clarity.');
        return;
    }

    if (description.length < 20) {
        e.preventDefault();
        alert('Please provide a more detailed description (at least 20 characters).');
        return;
    }
});

// Character counter for description
document.getElementById('description').addEventListener('input', function() {
    const maxLength = 500;
    const currentLength = this.value.length;
    
    // Remove existing counter
    const existingCounter = this.parentNode.querySelector('.char-counter');
    if (existingCounter) {
        existingCounter.remove();
    }
    
    // Add new counter
    if (currentLength > 0) {
        const counter = document.createElement('div');
        counter.className = 'char-counter';
        counter.style.cssText = 'position: absolute; right: 12px; bottom: 8px; font-size: 12px; color: #666;';
        counter.textContent = currentLength + '/' + maxLength;
        
        if (currentLength > maxLength * 0.9) {
            counter.style.color = '#d32f2f';
        }
        
        this.parentNode.appendChild(counter);
    }
});
</script>

<style>
.word-counter {
    position: absolute;
    right: 12px;
    bottom: 8px;
    font-size: 12px;
    color: #666;
    pointer-events: none;
}
</style>

</body>
</html>