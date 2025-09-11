<?php
session_start();

// Check if tradesperson is logged in
if (!isset($_SESSION['tradesperson_id']) || $_SESSION['user_type'] !== 'tradesperson') {
    header("Location: tradesperson-login.php?message=Please log in to browse tasks");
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

// Get tradesperson details for pre-filling the form
$tradesperson_details = null;
if (isset($_SESSION['tradesperson_id'])) {
    $stmt = $conn->prepare("SELECT name, phone FROM tradespeople WHERE id = ?");
    $stmt->bind_param("i", $_SESSION['tradesperson_id']);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows > 0) {
        $tradesperson_details = $result->fetch_assoc();
    }
    $stmt->close();
}

// Handle task application submission
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['apply_task'])) {
    $task_id = intval($_POST['task_id']);
    $proposal = trim($_POST['proposal']);
    $quoted_price = trim($_POST['quoted_price']);
    $estimated_duration = trim($_POST['estimated_duration']);

    if (!empty($proposal) && $task_id > 0) {
        // Check if already applied - use tradesperson_id from session
        $tradesperson_id = $_SESSION['tradesperson_id'];
        $check_stmt = $conn->prepare("SELECT id FROM task_applications WHERE task_id = ? AND tradesperson_id = ?");
        $check_stmt->bind_param("ii", $task_id, $tradesperson_id);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();

        if ($check_result->num_rows > 0) {
            $message = "You have already applied for this task.";
        } else {
            // Insert application - matching the actual table structure
            $stmt = $conn->prepare("INSERT INTO task_applications (task_id, tradesperson_id, proposal, quoted_price, estimated_duration, status) VALUES (?, ?, ?, ?, ?, 'pending')");
            $stmt->bind_param("iisss", $task_id, $tradesperson_id, $proposal, $quoted_price, $estimated_duration);

            if ($stmt->execute()) {
                $message = "Application submitted successfully! The client will review and contact you.";
            } else {
                $message = "Application failed. Please try again.";
            }
            $stmt->close();
        }
        $check_stmt->close();
    } else {
        $message = "Please fill in the required proposal field.";
    }
}

// Get filter parameters
$trade_filter = isset($_GET['trade']) ? $_GET['trade'] : '';
$location_filter = isset($_GET['location']) ? $_GET['location'] : '';
$budget_filter = isset($_GET['budget']) ? $_GET['budget'] : '';

// Build query with filters - JOIN with clients table to get client name
$query = "SELECT t.*, c.name as client_name FROM tasks t 
          LEFT JOIN clients c ON t.client_id = c.id 
          WHERE t.status = 'open'";
$params = [];
$types = "";

if (!empty($trade_filter)) {
    $query .= " AND t.category = ?";
    $params[] = $trade_filter;
    $types .= "s";
}

if (!empty($location_filter)) {
    $query .= " AND t.location = ?";
    $params[] = $location_filter;
    $types .= "s";
}

if (!empty($budget_filter)) {
    // Check if budget_range column exists before filtering
    $columnCheck = $conn->query("SHOW COLUMNS FROM tasks LIKE 'budget_range'");
    if ($columnCheck && $columnCheck->num_rows > 0) {
        $query .= " AND t.budget_range = ?";
        $params[] = $budget_filter;
        $types .= "s";
    }
}

$query .= " ORDER BY t.created_at DESC";

if (!empty($params)) {
    $stmt = $conn->prepare($query);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $tasks_result = $stmt->get_result();
} else {
    $tasks_result = $conn->query($query);
}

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

// Budget ranges
$budget_ranges = [
    "Under 25,000 FCFA", "25,000 - 50,000 FCFA", "50,000 - 100,000 FCFA",
    "100,000 - 200,000 FCFA", "Above 200,000 FCFA", "Need Quote"
];
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Browse Tasks - TradeLink</title>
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
        max-width: 1200px;
        margin: 0 auto;
    }

    .header {
        text-align: center;
        margin-bottom: 30px;
        background: rgba(255, 255, 255, 0.25);
        backdrop-filter: blur(12px);
        border-radius: 16px;
        padding: 30px;
        box-shadow: 0 8px 25px rgba(0,0,0,0.1);
    }

    h1 {
        color: #333;
        font-size: 2.2em;
        margin-bottom: 10px;
    }

    .subtitle {
        color: #666;
        font-size: 1.1em;
    }

    .filters {
        background: rgba(255, 255, 255, 0.25);
        backdrop-filter: blur(12px);
        border-radius: 16px;
        padding: 25px;
        margin-bottom: 30px;
        box-shadow: 0 8px 25px rgba(0,0,0,0.1);
    }

    .filter-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 15px;
        margin-bottom: 20px;
    }

    .filter-group {
        position: relative;
    }

    .filter-group select {
        width: 100%;
        padding: 12px;
        background: rgba(255, 255, 255, 0.8);
        border: none;
        border-radius: 10px;
        font-size: 14px;
        color: #333;
        outline: none;
    }

    .filter-buttons {
        display: flex;
        gap: 10px;
        justify-content: center;
    }

    .filter-btn {
        padding: 10px 20px;
        background: #00796b;
        color: white;
        border: none;
        border-radius: 8px;
        cursor: pointer;
        font-weight: 500;
        transition: background 0.3s ease;
    }

    .filter-btn:hover {
        background: #004d40;
    }

    .clear-btn {
        background: #666;
    }

    .clear-btn:hover {
        background: #444;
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

    .tasks-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(350px, 1fr));
        gap: 20px;
        margin-bottom: 30px;
    }

    .task-card {
        background: rgba(255, 255, 255, 0.25);
        backdrop-filter: blur(12px);
        border-radius: 16px;
        padding: 25px;
        box-shadow: 0 8px 25px rgba(0,0,0,0.1);
        transition: transform 0.3s ease;
    }

    .task-card:hover {
        transform: translateY(-5px);
    }

    .task-header {
        display: flex;
        justify-content: space-between;
        align-items: start;
        margin-bottom: 15px;
    }

    .task-title {
        font-size: 1.3em;
        font-weight: bold;
        color: #333;
        margin: 0;
    }

    .task-badge {
        background: #00796b;
        color: white;
        padding: 4px 10px;
        border-radius: 12px;
        font-size: 0.8em;
        font-weight: bold;
    }

    .task-info {
        margin-bottom: 15px;
    }

    .task-info div {
        margin-bottom: 8px;
        display: flex;
        align-items: center;
        color: #555;
        font-size: 0.95em;
    }

    .task-info i {
        width: 18px;
        margin-right: 8px;
        color: #00796b;
    }

    .task-description {
        background: rgba(255, 255, 255, 0.3);
        padding: 15px;
        border-radius: 8px;
        margin-bottom: 15px;
        color: #444;
        line-height: 1.5;
    }

    .apply-btn {
        width: 100%;
        padding: 12px;
        background: #00796b;
        color: white;
        border: none;
        border-radius: 8px;
        cursor: pointer;
        font-weight: bold;
        font-size: 14px;
        transition: background 0.3s ease;
    }

    .apply-btn:hover {
        background: #004d40;
    }

    .no-tasks {
        text-align: center;
        background: rgba(255, 255, 255, 0.25);
        backdrop-filter: blur(12px);
        border-radius: 16px;
        padding: 40px;
        color: #666;
    }

    .no-tasks i {
        font-size: 3em;
        margin-bottom: 20px;
        color: #ccc;
    }

    .back-link {
        text-align: center;
        margin-top: 30px;
    }

    .back-link a {
        color: #00796b;
        text-decoration: none;
        font-weight: 600;
        background: rgba(255, 255, 255, 0.25);
        backdrop-filter: blur(12px);
        padding: 12px 24px;
        border-radius: 8px;
        transition: background 0.3s ease;
    }

    .back-link a:hover {
        background: rgba(255, 255, 255, 0.4);
    }

    /* Modal Styles */
    .modal {
        display: none;
        position: fixed;
        z-index: 1000;
        left: 0;
        top: 0;
        width: 100%;
        height: 100%;
        background-color: rgba(0,0,0,0.5);
        backdrop-filter: blur(5px);
    }

    .modal-content {
        background: rgba(255, 255, 255, 0.95);
        backdrop-filter: blur(12px);
        margin: 5% auto;
        padding: 30px;
        border-radius: 16px;
        width: 90%;
        max-width: 600px;
        box-shadow: 0 8px 25px rgba(0,0,0,0.2);
    }

    .close {
        color: #aaa;
        float: right;
        font-size: 28px;
        font-weight: bold;
        cursor: pointer;
        line-height: 1;
    }

    .close:hover {
        color: #000;
    }

    .modal h2 {
        color: #333;
        margin-bottom: 20px;
    }

    .modal .form-group {
        margin-bottom: 20px;
        position: relative;
    }

    .modal label {
        position: absolute;
        top: 12px;
        left: 12px;
        font-size: 14px;
        color: #666;
        transition: all 0.3s ease;
        pointer-events: none;
        z-index: 1;
    }

    .modal input,
    .modal textarea {
        width: 100%;
        padding: 16px 12px 10px;
        background: rgba(255, 255, 255, 0.8);
        border: 1px solid #ddd;
        border-radius: 10px;
        font-size: 16px;
        color: #333;
        outline: none;
        font-family: inherit;
    }

    .modal input:focus + label,
    .modal input:not(:placeholder-shown) + label,
    .modal input.has-value + label,
    .modal textarea:focus + label,
    .modal textarea:not(:placeholder-shown) + label {
        top: -10px;
        left: 10px;
        font-size: 12px;
        color: #00796b;
        background: #fff;
        padding: 0 4px;
        border-radius: 4px;
    }

    .modal textarea {
        min-height: 100px;
        resize: vertical;
    }

    .modal button {
        width: 100%;
        padding: 16px;
        background: #00796b;
        color: white;
        border: none;
        border-radius: 12px;
        cursor: pointer;
        font-weight: bold;
        font-size: 16px;
        transition: background 0.3s ease;
    }

    .modal button:hover {
        background: #004d40;
    }

    .required {
        color: #d32f2f;
    }

    @media (max-width: 768px) {
        .tasks-grid {
            grid-template-columns: 1fr;
        }
        
        .filter-grid {
            grid-template-columns: 1fr;
        }
        
        .filter-buttons {
            flex-direction: column;
        }
    }
</style>
</head>
<body>

<div class="container">
    <div class="header">
        <h1><i class="fas fa-search"></i> Browse Available Tasks</h1>
        <p class="subtitle">Find tasks that match your skills and apply to win projects</p>
    </div>

    <!-- Filters Section -->
    <div class="filters">
        <form method="GET" class="filter-grid">
            <div class="filter-group">
                <select name="trade" id="trade-filter">
                    <option value="">All Trade Categories</option>
                    <?php foreach ($trade_categories as $trade): ?>
                        <option value="<?php echo $trade; ?>" <?php echo ($trade_filter === $trade) ? 'selected' : ''; ?>>
                            <?php echo $trade; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="filter-group">
                <select name="location" id="location-filter">
                    <option value="">All Locations</option>
                    <?php foreach ($neighborhoods as $neighborhood): ?>
                        <option value="<?php echo $neighborhood; ?>" <?php echo ($location_filter === $neighborhood) ? 'selected' : ''; ?>>
                            <?php echo $neighborhood; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="filter-group">
                <select name="budget" id="budget-filter">
                    <option value="">All Budget Ranges</option>
                    <?php foreach ($budget_ranges as $budget): ?>
                        <option value="<?php echo $budget; ?>" <?php echo ($budget_filter === $budget) ? 'selected' : ''; ?>>
                            <?php echo $budget; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </form>

        <div class="filter-buttons">
            <button type="button" class="filter-btn" onclick="applyFilters()">
                <i class="fas fa-filter"></i> Apply Filters
            </button>
            <button type="button" class="filter-btn clear-btn" onclick="clearFilters()">
                <i class="fas fa-times"></i> Clear Filters
            </button>
        </div>
    </div>

    <?php if ($message): ?>
        <div class="<?php echo strpos($message, 'successfully') !== false ? 'message' : 'error-message'; ?>">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>

    <!-- Tasks Grid -->
    <div class="tasks-grid">
        <?php if ($tasks_result && $tasks_result->num_rows > 0): ?>
            <?php while ($task = $tasks_result->fetch_assoc()): ?>
                <div class="task-card">
                    <div class="task-header">
                        <h3 class="task-title"><?php echo htmlspecialchars($task['title']); ?></h3>
                        <span class="task-badge"><?php echo htmlspecialchars($task['category']); ?></span>
                    </div>

                    <div class="task-info">
                        <div><i class="fas fa-user"></i> <?php echo htmlspecialchars($task['client_name']); ?></div>
                        <div><i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($task['location']); ?></div>
                        <div><i class="fas fa-calendar"></i> Deadline: <?php echo date('M d, Y', strtotime($task['deadline'])); ?></div>
                        <?php if (!empty($task['budget_range'])): ?>
                            <div><i class="fas fa-money-bill-wave"></i> Budget: <?php echo htmlspecialchars($task['budget_range']); ?></div>
                        <?php endif; ?>
                        <div><i class="fas fa-clock"></i> Posted: <?php echo date('M d, Y', strtotime($task['created_at'])); ?></div>
                    </div>

                    <div class="task-description">
                        <?php echo nl2br(htmlspecialchars($task['description'])); ?>
                    </div>

                    <button class="apply-btn" onclick="openApplyModal(<?php echo $task['id']; ?>, '<?php echo htmlspecialchars($task['title']); ?>')">
                        <i class="fas fa-hand-paper"></i> Apply for This Task
                    </button>
                </div>
            <?php endwhile; ?>
        <?php else: ?>
            <div class="no-tasks">
                <i class="fas fa-inbox"></i>
                <h3>No tasks available</h3>
                <p>No tasks match your current filters. Try adjusting your search criteria or check back later for new opportunities.</p>
            </div>
        <?php endif; ?>
    </div>

    <div class="back-link">
        <a href="tradesperson-dashboard.php"><i class="fas fa-arrow-left"></i> Back to Dashboard</a>
    </div>
</div>

<!-- Application Modal -->
<div id="applyModal" class="modal">
    <div class="modal-content">
        <span class="close">&times;</span>
        <h2><i class="fas fa-file-alt"></i> Apply for Task</h2>
        <form method="POST">
            <input type="hidden" id="modal-task-id" name="task_id" />
            
            <div class="form-group">
                <textarea id="proposal" name="proposal" placeholder=" " required></textarea>
                <label for="proposal">Your Proposal <span class="required">*</span></label>
            </div>

            <div class="form-group">
                <input type="text" id="quoted-price" name="quoted_price" placeholder=" " />
                <label for="quoted-price">Your Quoted Price (FCFA)</label>
            </div>

            <div class="form-group">
                <input type="text" id="estimated-duration" name="estimated_duration" placeholder=" " />
                <label for="estimated-duration">Estimated Duration (e.g., 2-3 hours, 1 day)</label>
            </div>

            <button type="submit" name="apply_task">
                <i class="fas fa-paper-plane"></i> Submit Application
            </button>
        </form>
    </div>
</div>

<script>
// Filter functions
function applyFilters() {
    const trade = document.getElementById('trade-filter').value;
    const location = document.getElementById('location-filter').value;
    const budget = document.getElementById('budget-filter').value;
    
    let url = window.location.pathname + '?';
    const params = [];
    
    if (trade) params.push('trade=' + encodeURIComponent(trade));
    if (location) params.push('location=' + encodeURIComponent(location));
    if (budget) params.push('budget=' + encodeURIComponent(budget));
    
    url += params.join('&');
    window.location.href = url;
}

function clearFilters() {
    window.location.href = window.location.pathname;
}

// Modal functions
const modal = document.getElementById('applyModal');
const closeBtn = document.querySelector('.close');

function openApplyModal(taskId, taskTitle) {
    document.getElementById('modal-task-id').value = taskId;
    modal.style.display = 'block';
    document.body.style.overflow = 'hidden';
}

closeBtn.onclick = function() {
    modal.style.display = 'none';
    document.body.style.overflow = 'auto';
}

window.onclick = function(event) {
    if (event.target === modal) {
        modal.style.display = 'none';
        document.body.style.overflow = 'auto';
    }
}

// Auto-adjust textarea height
document.getElementById('proposal').addEventListener('input', function() {
    this.style.height = 'auto';
    this.style.height = this.scrollHeight + 'px';
});

// Enter key navigation for filters
document.querySelectorAll('select').forEach(select => {
    select.addEventListener('keypress', function(e) {
        if (e.key === 'Enter') {
            applyFilters();
        }
    });
});
</script>

</body>
</html>