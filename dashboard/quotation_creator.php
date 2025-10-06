<?php
require_once '../includes/functions.php';

requireLogin();

// Get parameters to determine view mode
$action = $_GET['action'] ?? '';
$request_id = (int)($_GET['request_id'] ?? 0);
$edit_id = (int)($_GET['edit_id'] ?? 0);

// Requestors bypass choice screen and go directly to simplified form
if ($_SESSION['role'] === 'requestor') {
    $action = 'requestor';
    $showChoice = false;
    $showRequestorForm = true;
} elseif (empty($action)) {
    // Admins see choice page
    $showChoice = true;
    $showRequestorForm = false;
} else {
    $showChoice = false;
    $showRequestorForm = false;
}

// Determine if this is standalone (direct) or service request based quotation
$isStandalone = ($action === 'standalone');
$isEditMode = ($action === 'edit' && $edit_id > 0);

// If editing existing quotation
if ($isEditMode) {
    // Only admin can edit quotations
    if ($_SESSION['role'] !== 'admin') {
        header('Location: quotation_manager.php?error=access_denied');
        exit;
    }

    // Fetch existing quotation data
    $existingQuotation = $db->fetch(
        "SELECT q.*, u.full_name as requestor_name, u.email as requestor_email
         FROM quotations_new q
         JOIN users_new u ON q.created_by = u.id
         WHERE q.id = ? AND q.organization_id = ?",
        [$edit_id, $_SESSION['organization_id']]
    );

    if (!$existingQuotation) {
        header('Location: quotation_manager.php?error=quotation_not_found');
        exit;
    }

    // Fetch existing quotation items
    $existingItems = $db->fetchAll(
        "SELECT * FROM quotation_items_new WHERE quotation_id = ? ORDER BY sort_order, id",
        [$edit_id]
    );

    // Use existing quotation data as serviceRequest for consistency
    $serviceRequest = $existingQuotation;
}

// If creating quotation for specific service request
if ($action === 'create' && $request_id > 0) {
    // Get quotation details
    $serviceRequest = $db->fetch(
        "SELECT q.*, u.full_name as requestor_name, u.email as requestor_email,
                q.organization_id
         FROM quotations_new q
         JOIN users_new u ON q.created_by = u.id
         WHERE q.id = ? AND q.status = 'pending'",
        [$request_id]
    );

    if (!$serviceRequest) {
        header('Location: quotation_creator.php?error=request_not_found');
        exit;
    }

    // Organization filtering
    if ($_SESSION['organization_id'] != 15 && $serviceRequest['organization_id'] != $_SESSION['organization_id']) {
        header('Location: quotation_creator.php?error=access_denied');
        exit;
    }

    // Check if quotation already has pricing
    if ($serviceRequest['total_amount'] > 0) {
        header('Location: quotation_creator.php?error=quotation_exists');
        exit;
    }
} elseif ($isStandalone) {
    // Generate standalone quotation ID for direct quotations
    $currentYear = date('Y');

    // Get or create sequence for current year using direct_quotation_sequence
    $sequence = $db->fetch(
        "SELECT last_number FROM direct_quotation_sequence WHERE year = ?",
        [$currentYear]
    );

    if (!$sequence) {
        // Create new sequence for the year
        $db->query(
            "INSERT INTO direct_quotation_sequence (year, last_number) VALUES (?, 1)",
            [$currentYear]
        );
        $nextNumber = 1;
    } else {
        $nextNumber = $sequence['last_number'] + 1;
        // Update sequence
        $db->query(
            "UPDATE direct_quotation_sequence SET last_number = ? WHERE year = ?",
            [$nextNumber, $currentYear]
        );
    }

    // Generate the standalone quotation ID
    $standaloneRequestId = 'D-' . $currentYear . '-' . str_pad($nextNumber, 4, '0', STR_PAD_LEFT);
} else {
    // Get pending quotations for pricing
    $conditions = ["q.status = 'pending'"];
    $params = [];

    // Organization filtering
    if ($_SESSION['organization_id'] != 15) {
        $conditions[] = "q.organization_id = ?";
        $params[] = $_SESSION['organization_id'];
    }

    // Only show quotations that don't have pricing yet
    $conditions[] = "q.total_amount = 0";

    $whereClause = implode(' AND ', $conditions);

    $pendingRequests = $db->fetchAll(
        "SELECT q.*, u.full_name as requestor_name
         FROM quotations_new q
         JOIN users_new u ON q.created_by = u.id
         WHERE {$whereClause}
         ORDER BY q.created_at DESC",
        $params
    );

    // Get recent quotations for management
    $recentQuotations = $db->fetchAll(
        "SELECT q.*, u.full_name as requestor_name, u.email as requestor_email
         FROM quotations_new q
         JOIN users_new u ON q.created_by = u.id
         WHERE {$whereClause}
         ORDER BY q.created_at DESC
         LIMIT 10",
        $params
    );
}

// Get organization and requestor data for auto-population (for requestors)
if ($_SESSION['role'] === 'requestor') {
    $orgData = $db->fetch(
        "SELECT name FROM organizations_new WHERE id = ?",
        [$_SESSION['organization_id']]
    );

    // Get requestor's personal email/phone from users table
    $requestorData = $db->fetch(
        "SELECT email, phone FROM users_new WHERE id = ?",
        [$_SESSION['user_id']]
    );
}

$pageTitle = 'Quotation Creator';
include '../includes/admin_head.php';
?>

<?php include '../includes/admin_sidebar_new.php'; ?>
                <div class="layout-content-container flex flex-col flex-1 overflow-y-auto">
                    <?php include '../includes/admin_header.php'; ?>

                    <div id="mainContent" class="p-6">
                        <?php
                        // Check if database needs updating
                        $columns = $db->fetchAll("DESCRIBE quotations_new");
                        $columnNames = $columns ? array_column($columns, 'Field') : [];
                        $needsDbUpdate = !in_array('quotation_number', $columnNames);

                        if ($needsDbUpdate): ?>
                            <div class="bg-yellow-50 border border-yellow-200 rounded-lg p-4 mb-6">
                                <div class="flex items-center gap-3">
                                    <span class="material-icons text-yellow-600">warning</span>
                                    <div>
                                        <h3 class="text-yellow-800 font-semibold">Database Update Required</h3>
                                        <p class="text-yellow-700 text-sm mt-1">
                                            The Quotation Creator feature requires database updates to work properly.
                                            <button id="updateDatabaseBtn" class="text-yellow-800 font-semibold underline hover:text-yellow-900 ml-2">
                                                Click here to update now
                                            </button>
                                        </p>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>

                        <?php if ($showChoice): ?>
                            <!-- Choice Dialog -->
                            <div class="bg-white rounded-lg border border-blue-100 shadow-sm mb-6">
                                <div class="p-4 border-b border-blue-100">
                                    <h2 class="text-blue-900 text-lg font-semibold">Create Quotation</h2>
                                    <p class="text-blue-600 text-sm mt-1">Choose the type of quotation you want to create</p>
                                </div>
                                <div class="p-6">
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                        <!-- Pending Quotations -->
                                        <div class="border-2 border-blue-100 rounded-lg p-6 hover:border-blue-300 hover:bg-blue-50 transition-colors">
                                            <div class="text-center">
                                                <div class="w-16 h-16 bg-blue-100 rounded-full flex items-center justify-center mx-auto mb-4">
                                                    <span class="material-icons text-blue-600 text-2xl">pending_actions</span>
                                                </div>
                                                <h3 class="text-blue-900 text-lg font-semibold mb-2">Pending Quotations</h3>
                                                <p class="text-blue-600 text-sm mb-4">Add pricing to quotations created by requestors</p>
                                                <a href="quotation_creator.php?action=list" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg font-medium inline-flex items-center gap-2">
                                                    <span class="material-icons text-sm">search</span>
                                                    Browse Quotations
                                                </a>
                                            </div>
                                        </div>

                                        <!-- Walk-in Customer Quotation -->
                                        <div class="border-2 border-green-100 rounded-lg p-6 hover:border-green-300 hover:bg-green-50 transition-colors">
                                            <div class="text-center">
                                                <div class="w-16 h-16 bg-green-100 rounded-full flex items-center justify-center mx-auto mb-4">
                                                    <span class="material-icons text-green-600 text-2xl">person_add</span>
                                                </div>
                                                <h3 class="text-green-900 text-lg font-semibold mb-2">Walk-in Customer</h3>
                                                <p class="text-green-600 text-sm mb-4">Create direct quotation for a walk-in customer or verbal request</p>
                                                <a href="quotation_creator.php?action=standalone" class="bg-green-600 hover:bg-green-700 text-white px-4 py-2 rounded-lg font-medium inline-flex items-center gap-2">
                                                    <span class="material-icons text-sm">add</span>
                                                    Create Direct
                                                </a>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php elseif ($showRequestorForm): ?>
                            <!-- Requestor Service Request Form -->
                            <div class="bg-white rounded-lg border border-blue-100 shadow-sm mb-6">
                                <div class="p-4 border-b border-blue-100">
                                    <h2 class="text-blue-900 text-lg font-semibold">Submit Service Request</h2>
                                    <p class="text-blue-600 text-sm mt-1">Request service for a vehicle on behalf of <?php echo htmlspecialchars($orgData['name']); ?></p>
                                </div>

                                <div class="p-6">
                                    <form id="requestorQuotationForm">
                                        <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                                        <input type="hidden" name="action" value="create">

                                        <!-- Auto-populated Customer Info (Hidden but sent) -->
                                        <input type="hidden" name="customer_name" value="<?php echo htmlspecialchars($orgData['name']); ?>">
                                        <input type="hidden" name="customer_email" value="<?php echo htmlspecialchars($requestorData['email'] ?: ''); ?>">
                                        <input type="hidden" name="customer_phone" value="<?php echo htmlspecialchars($requestorData['phone'] ?: ''); ?>">

                                        <!-- Display Customer Info -->
                                        <div class="bg-blue-50 rounded-lg p-4 mb-6">
                                            <h3 class="text-blue-900 text-md font-semibold mb-3">Request Information</h3>
                                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                                <div>
                                                    <p class="text-blue-700 text-sm"><strong>Organization:</strong> <?php echo htmlspecialchars($orgData['name']); ?></p>
                                                    <?php if (!empty($requestorData['email'])): ?>
                                                        <p class="text-blue-700 text-sm"><strong>Requestor Email:</strong> <?php echo htmlspecialchars($requestorData['email']); ?></p>
                                                    <?php endif; ?>
                                                </div>
                                                <div>
                                                    <?php if (!empty($requestorData['phone'])): ?>
                                                        <p class="text-blue-700 text-sm"><strong>Requestor Phone:</strong> <?php echo htmlspecialchars($requestorData['phone']); ?></p>
                                                    <?php endif; ?>
                                                    <p class="text-blue-700 text-sm"><strong>Requestor:</strong> <?php echo htmlspecialchars($_SESSION['full_name']); ?></p>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Vehicle Information -->
                                        <div class="mb-6">
                                            <h3 class="text-blue-900 text-md font-semibold mb-4">Choose a vehicle</h3>

                                            <!-- Smart Vehicle Search -->
                                            <div class="mb-4 relative">
                                                <div id="vehicleSearchContainer">
                                                    <label for="vehicleSearchInput" class="block text-blue-700 text-sm font-medium mb-2">Start typing to search for your vehicle</label>
                                                    <div class="relative">
                                                        <input type="text"
                                                               id="vehicleSearchInput"
                                                               placeholder="Start typing to see list of vehicles..."
                                                               class="w-full px-3 py-2 border border-blue-200 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                                                               autocomplete="off">
                                                        <div id="vehicleDropdown" class="absolute top-full left-0 right-0 bg-white border border-blue-200 rounded-lg shadow-lg z-10 max-h-60 overflow-y-auto hidden">
                                                            <!-- Dropdown items will be populated here -->
                                                        </div>
                                                        <div id="searchLoading" class="absolute right-3 top-3 hidden">
                                                            <div class="animate-spin rounded-full h-4 w-4 border-b-2 border-blue-600"></div>
                                                        </div>
                                                    </div>
                                                </div>

                                                <!-- Manual Entry Fields (Initially Hidden) -->
                                                <div id="manualEntryContainer" class="hidden">
                                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                                        <div>
                                                            <label for="manual_registration" class="block text-blue-700 text-sm font-medium mb-2">New vehicle registration number *</label>
                                                            <input type="text"
                                                                   id="manual_registration"
                                                                   placeholder="e.g., DL01AB1234"
                                                                   class="w-full px-3 py-2 border border-blue-200 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 uppercase">
                                                        </div>
                                                        <div>
                                                            <label for="manual_model" class="block text-blue-700 text-sm font-medium mb-2">Model *</label>
                                                            <input type="text"
                                                                   id="manual_model"
                                                                   placeholder="e.g., Toyota Camry"
                                                                   class="w-full px-3 py-2 border border-blue-200 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                                                        </div>
                                                    </div>
                                                    <div class="mt-3">
                                                        <button type="button" onclick="switchToSearchMode()" class="text-blue-600 hover:text-blue-800 text-sm font-medium">
                                                            ← Back to search mode
                                                        </button>
                                                    </div>
                                                </div>
                                            </div>

                                            <!-- Hidden inputs for form submission -->
                                            <input type="hidden" id="vehicle_registration" name="vehicle_registration">
                                            <input type="hidden" id="vehicle_make_model" name="vehicle_make_model">

                                            <!-- Selected Vehicle Display -->
                                            <div id="selectedVehicleDisplay" class="mt-3 p-3 bg-green-50 border border-green-200 rounded-lg hidden">
                                                <div class="flex items-center justify-between">
                                                    <div class="flex items-center gap-2">
                                                        <span class="material-icons text-green-600 text-sm">check_circle</span>
                                                        <div>
                                                            <div class="font-medium text-green-800" id="selectedVehicleReg"></div>
                                                            <div class="text-sm text-green-600" id="selectedVehicleModel"></div>
                                                        </div>
                                                    </div>
                                                    <button type="button" onclick="clearVehicleSelection()" class="text-green-600 hover:text-green-800">
                                                        <span class="material-icons text-sm">close</span>
                                                    </button>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Problem Description -->
                                        <div class="mb-6">
                                            <h3 class="text-blue-900 text-md font-semibold mb-4">Problem Description</h3>
                                            <div class="mb-4">
                                                <label for="problem_description" class="block text-blue-700 text-sm font-medium mb-2">Describe the vehicle problem in detail *</label>
                                                <textarea id="problem_description"
                                                          name="problem_description"
                                                          required
                                                          rows="4"
                                                          class="w-full px-3 py-2 border border-blue-200 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                                                          placeholder="Please provide a detailed description of the vehicle problem (minimum 10 characters)"></textarea>
                                                <p class="text-blue-500 text-xs mt-1">Minimum 10 characters required</p>
                                            </div>
                                            <div>
                                                <label for="priority" class="block text-blue-700 text-sm font-medium mb-2">Priority Level</label>
                                                <select id="priority"
                                                        name="priority"
                                                        class="w-full px-3 py-2 border border-blue-200 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                                                    <option value="low" selected>Low</option>
                                                    <option value="medium">Medium</option>
                                                    <option value="high">High</option>
                                                    <option value="urgent">Urgent</option>
                                                </select>
                                            </div>
                                        </div>

                                        <!-- Submit Button -->
                                        <div class="flex justify-end gap-3">
                                            <button type="button"
                                                    onclick="window.location.href='quotation_manager.php'"
                                                    class="px-4 py-2 border border-blue-200 text-blue-700 rounded-lg hover:bg-blue-50 transition-colors">
                                                Cancel
                                            </button>
                                            <button type="button" id="previewRequestorBtn" class="bg-green-600 text-white px-6 py-2 rounded-lg hover:bg-green-700 inline-flex items-center gap-2">
                                                <span class="material-icons text-sm">visibility</span>
                                                Preview Request
                                            </button>
                                            <button type="submit"
                                                    class="bg-blue-600 hover:bg-blue-700 text-white px-6 py-2 rounded-lg font-medium flex items-center gap-2 transition-colors">
                                                <span class="material-icons text-sm">send</span>
                                                Submit Service Request
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        <?php elseif ($isStandalone): ?>
                            <!-- Standalone Quotation Creation Form -->
                            <div class="bg-white rounded-lg border border-blue-100 shadow-sm mb-6">
                                <div class="p-4 border-b border-blue-100">
                                    <div class="flex justify-between items-center">
                                        <h2 class="text-blue-900 text-lg font-semibold">Create Direct Quotation</h2>
                                        <a href="quotation_manager.php" class="text-blue-600 hover:text-blue-800 text-sm">← Back</a>
                                    </div>
                                </div>

                                <!-- Customer Information Form (Editable) -->
                                <div class="p-6 bg-blue-50 border-b border-blue-100">
                                    <h3 class="text-blue-900 text-md font-semibold mb-4">Customer Information</h3>
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                                        <div>
                                            <p class="text-blue-700 text-sm"><strong>Quotation ID:</strong> <?php echo $standaloneRequestId; ?></p>
                                            <p class="text-blue-700 text-sm"><strong>Quotation Date:</strong> <?php echo date('M d, Y'); ?></p>
                                        </div>
                                        <div>
                                            <p class="text-blue-600 text-sm"><em>Walk-in Customer / Direct Quotation</em></p>
                                        </div>
                                    </div>

                                    <!-- Editable Customer Fields -->
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                        <div>
                                            <label for="vehicleRegistration" class="block text-blue-700 text-sm font-medium mb-2">Vehicle Registration Number (Optional)</label>
                                            <input type="text" id="vehicleRegistration" name="vehicle_registration" class="w-full px-3 py-2 border border-blue-200 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-blue-500 text-blue-900">
                                        </div>
                                        <div>
                                            <label for="customerName" class="block text-blue-700 text-sm font-medium mb-2">Customer Name</label>
                                            <input type="text" id="customerName" name="customer_name" required class="w-full px-3 py-2 border border-blue-200 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-blue-500 text-blue-900">
                                        </div>
                                        <div>
                                            <label for="customerEmail" class="block text-blue-700 text-sm font-medium mb-2">Customer Email (Optional)</label>
                                            <input type="email" id="customerEmail" name="customer_email" class="w-full px-3 py-2 border border-blue-200 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-blue-500 text-blue-900">
                                        </div>
                                        <div>
                                            <label for="customerPhone" class="block text-blue-700 text-sm font-medium mb-2">Customer Phone (Optional)</label>
                                            <input type="text" id="customerPhone" name="customer_phone" class="w-full px-3 py-2 border border-blue-200 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-blue-500 text-blue-900">
                                        </div>
                                        <div>
                                            <label for="problemDescription" class="block text-blue-700 text-sm font-medium mb-2">Problem Description</label>
                                            <textarea id="problemDescription" name="problem_description" rows="3" required class="w-full px-3 py-2 border border-blue-200 rounded-md focus:ring-2 focus:ring-blue-500 focus:border-blue-500 text-blue-900"></textarea>
                                        </div>
                                    </div>
                                </div>

                                <!-- Quotation Form -->
                                <form id="quotationForm" data-ajax action="../api/quotation_creator.php" method="POST">
                                    <input type="hidden" name="action" value="create_standalone">
                                    <input type="hidden" name="request_id" value="<?php echo $standaloneRequestId; ?>">
                                    <?php echo csrfField(); ?>

                                    <!-- Hidden inputs for customer data (will be populated by JavaScript) -->
                                    <input type="hidden" name="vehicle_registration" id="hiddenVehicleRegistration">
                                    <input type="hidden" name="customer_name" id="hiddenCustomerName">
                                    <input type="hidden" name="customer_email" id="hiddenCustomerEmail">
                                    <input type="hidden" name="customer_phone" id="hiddenCustomerPhone">
                                    <input type="hidden" name="problem_description" id="hiddenProblemDescription">

                                    <div class="p-6 space-y-6">
                                        <!-- Parts and Miscellaneous Items -->
                                        <div>
                                            <h4 class="text-blue-900 font-semibold mb-3">Base Service Charge</h4>
                                            
                                            <!-- Base Service Charge Row -->
                                            <div class="border border-blue-200 rounded-lg p-4 mb-4 bg-blue-50">
                                                <div class="grid grid-cols-1 gap-4">
                                                    <div class="input-field">
                                                        <input type="number" id="baseServiceCharge" name="base_service_charge" step="0.01" min="0" required>
                                                        <label for="baseServiceCharge"></label>
                                                    </div>
                                                </div>
                                            </div>
                                            
                                            <div class="flex justify-between items-center mb-3">
                                                <h4 class="text-blue-900 font-semibold">Price Breakup</h4>
                                                <button type="button" id="addItemBtnStandalone" class="bg-blue-600 text-white px-3 py-1 rounded text-sm hover:bg-blue-700">
                                                    <span class="material-icons text-sm">add</span> Add Item
                                                </button>
                                            </div>
                                            <div class="overflow-x-auto">
                                                <table class="w-full border border-blue-200 rounded-lg">
                                                    <thead class="bg-blue-50">
                                                        <tr>
                                                            <th class="px-4 py-2 text-left text-blue-900 text-sm font-medium">Type</th>
                                                            <th class="px-4 py-2 text-left text-blue-900 text-sm font-medium">Description</th>
                                                            <th class="px-4 py-2 text-left text-blue-900 text-sm font-medium">Quantity</th>
                                                            <th class="px-4 py-2 text-left text-blue-900 text-sm font-medium">Rate (₹)</th>
                                                            <th class="px-4 py-2 text-left text-blue-900 text-sm font-medium">Amount (₹)</th>
                                                            <th class="px-4 py-2 text-center text-blue-900 text-sm font-medium">Action</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody id="itemsTableBodyStandalone">
                                                        <!-- Dynamic rows will be added here -->
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>

                                        <!-- Tax Calculations -->
                                        <div class="bg-gray-50 p-4 rounded-lg">
                                            <h4 class="text-blue-900 font-semibold mb-3">Tax Calculations</h4>
                                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                                <div>
                                                    <div class="input-field">
                                                        <input type="number" id="sgstRate" name="sgst_rate" value="9.00" step="0.01" min="0" max="100">
                                                        <label for="sgstRate">SGST Rate (%)</label>
                                                    </div>
                                                    <div class="input-field mt-4">
                                                        <input type="number" id="cgstRate" name="cgst_rate" value="9.00" step="0.01" min="0" max="100">
                                                        <label for="cgstRate">CGST Rate (%)</label>
                                                    </div>
                                                </div>
                                                <div class="space-y-3">
                                                    <div class="flex justify-between">
                                                        <span class="text-blue-700">Subtotal:</span>
                                                        <span id="subtotalDisplay" class="text-blue-900 font-medium">₹0.00</span>
                                                    </div>
                                                    <div class="flex justify-between">
                                                        <span class="text-blue-700">SGST:</span>
                                                        <span id="sgstDisplay" class="text-blue-900 font-medium">₹0.00</span>
                                                    </div>
                                                    <div class="flex justify-between">
                                                        <span class="text-blue-700">CGST:</span>
                                                        <span id="cgstDisplay" class="text-blue-900 font-medium">₹0.00</span>
                                                    </div>
                                                    <hr class="border-blue-200">
                                                    <div class="flex justify-between">
                                                        <span class="text-blue-900 font-semibold text-lg">Grand Total:</span>
                                                        <span id="grandTotalDisplay" class="text-blue-900 font-bold text-lg">₹0.00</span>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Hidden fields for calculated values -->
                                        <input type="hidden" id="subtotal" name="subtotal">
                                        <input type="hidden" id="sgstAmount" name="sgst_amount">
                                        <input type="hidden" id="cgstAmount" name="cgst_amount">
                                        <input type="hidden" id="totalAmount" name="total_amount">

                                        <!-- Action Buttons -->
                                        <div class="flex justify-end space-x-3 pt-4 border-t border-blue-100">
                                            <button type="button" id="previewQuotationBtn" class="bg-green-600 text-white px-6 py-2 rounded-lg hover:bg-green-700 inline-flex items-center gap-2">
                                                <span class="material-icons text-sm">visibility</span>
                                                Preview Quotation
                                            </button>
                                            <button type="submit" class="bg-blue-600 text-white px-6 py-2 rounded-lg hover:bg-blue-700">
                                                Create Quotation
                                            </button>
                                        </div>
                                    </div>
                                </form>
                            </div>

                        <?php elseif (($action === 'create' || $isEditMode) && isset($serviceRequest)): ?>
                            <!-- Quotation Creation/Edit Form -->
                            <div class="bg-white rounded-lg border border-blue-100 shadow-sm mb-6">
                                <div class="p-4 border-b border-blue-100">
                                    <div class="flex justify-between items-center">&nbsp;</h2>
                                        <a href="quotation_manager.php" class="text-blue-600 hover:text-blue-800 text-sm">← Back</a>
                                    </div>
                                </div>

                                <!-- Service Request Information -->
                                <div class="p-6 bg-blue-50 border-b border-blue-100">
                                    <h3 class="text-blue-900 text-md font-semibold mb-3">Service Request Details</h3>
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                        <div>
                                            <p class="text-blue-700 text-sm"><strong>Quotation Number:</strong> <?php echo htmlspecialchars($serviceRequest['quotation_number']); ?></p>
                                            <p class="text-blue-700 text-sm"><strong>Vehicle:</strong> <?php echo htmlspecialchars($serviceRequest['vehicle_registration']); ?></p>
                                            <p class="text-blue-700 text-sm"><strong>Requestor:</strong> <?php echo htmlspecialchars($serviceRequest['requestor_name']); ?></p>
                                        </div>
                                        <div>
                                            <p class="text-blue-700 text-sm"><strong>Email:</strong> <?php echo htmlspecialchars($serviceRequest['requestor_email'] ?? 'Not provided'); ?></p>
                                            <p class="text-blue-700 text-sm"><strong>Request Date:</strong> <?php echo date('M d, Y', strtotime($serviceRequest['created_at'])); ?></p>
                                        </div>
                                    </div>
                                    <div class="mt-3">
                                        <p class="text-blue-700 text-sm"><strong>Problem Description:</strong></p>
                                        <p class="text-blue-600 text-sm bg-white p-3 rounded mt-1"><?php echo htmlspecialchars($serviceRequest['problem_description']); ?></p>
                                    </div>
                                </div>

                                <!-- Quotation Form -->
                                <form id="quotationForm" data-ajax action="../api/quotation_creator.php" method="POST">
                                    <input type="hidden" name="action" value="<?php echo $isEditMode ? 'update' : 'create'; ?>">
                                    <?php if ($isEditMode): ?>
                                        <input type="hidden" name="quotation_id" value="<?php echo $existingQuotation['id']; ?>">
                                    <?php else: ?>
                                        <input type="hidden" name="request_id" value="<?php echo $serviceRequest['id']; ?>">
                                    <?php endif; ?>
                                    <?php echo csrfField(); ?>

                                    <div class="p-6 space-y-6">
                                        <?php if ($isEditMode && $existingQuotation['status'] === 'rejected' && !empty($existingQuotation['rejection_reason'])): ?>
                                        <!-- Rejection Reason Alert -->
                                        <div class="bg-red-50 border border-red-200 rounded-lg p-4 mb-6">
                                            <div class="flex items-start">
                                                <span class="material-icons text-red-600 mr-2">error</span>
                                                <div>
                                                    <h4 class="font-semibold text-red-900 mb-1">Quotation was Rejected</h4>
                                                    <p class="text-sm text-red-800"><?php echo htmlspecialchars($existingQuotation['rejection_reason']); ?></p>
                                                </div>
                                            </div>
                                        </div>
                                        <?php endif; ?>
                                        <!-- Parts and Miscellaneous Items -->
                                        <div>
                                            <h4 class="text-blue-900 font-semibold mb-3">Base Service Charge</h4>

                                            <!-- Base Service Charge Row -->
                                            <div class="border border-blue-200 rounded-lg p-4 mb-4 bg-blue-50">
                                                <div class="grid grid-cols-1 gap-4">
                                                    <div class="input-field">
                                                        <input type="number" id="baseServiceCharge" name="base_service_charge" step="0.01" min="0" required
                                                            value="<?php echo $isEditMode ? htmlspecialchars($existingQuotation['base_service_charge']) : ''; ?>">
                                                        <label for="baseServiceCharge"></label>
                                                    </div>
                                                </div>
                                            </div>
                                            
                                            <div class="flex justify-between items-center mb-3">
                                                <h4 class="text-blue-900 font-semibold">Price Breakup</h4>
                                                <button type="button" id="addItemBtn" class="bg-blue-600 text-white px-3 py-1 rounded text-sm hover:bg-blue-700">
                                                    <span class="material-icons text-sm">add</span> Add Item
                                                </button>
                                            </div>
                                            <div class="overflow-x-auto">
                                                <table class="w-full border border-blue-200 rounded-lg">
                                                    <thead class="bg-blue-50">
                                                        <tr>
                                                            <th class="px-4 py-2 text-left text-blue-900 text-sm font-medium">Type</th>
                                                            <th class="px-4 py-2 text-left text-blue-900 text-sm font-medium">Description</th>
                                                            <th class="px-4 py-2 text-left text-blue-900 text-sm font-medium">Quantity</th>
                                                            <th class="px-4 py-2 text-left text-blue-900 text-sm font-medium">Rate (₹)</th>
                                                            <th class="px-4 py-2 text-left text-blue-900 text-sm font-medium">Amount (₹)</th>
                                                            <th class="px-4 py-2 text-center text-blue-900 text-sm font-medium">Action</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody id="itemsTableBody">
                                                        <!-- Dynamic rows will be added here -->
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>

                                        <!-- Tax Calculations -->
                                        <div class="bg-gray-50 p-4 rounded-lg">
                                            <h4 class="text-blue-900 font-semibold mb-3">Tax Calculations</h4>
                                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                                <div>
                                                    <div class="input-field">
                                                        <input type="number" id="sgstRate" name="sgst_rate"
                                                            value="<?php echo $isEditMode ? number_format((float)$existingQuotation['tax_rate'] / 2, 2, '.', '') : '9.00'; ?>"
                                                            step="0.01" min="0" max="100">
                                                        <label for="sgstRate">SGST Rate (%)</label>
                                                    </div>
                                                    <div class="input-field mt-4">
                                                        <input type="number" id="cgstRate" name="cgst_rate"
                                                            value="<?php echo $isEditMode ? number_format((float)$existingQuotation['tax_rate'] / 2, 2, '.', '') : '9.00'; ?>"
                                                            step="0.01" min="0" max="100">
                                                        <label for="cgstRate">CGST Rate (%)</label>
                                                    </div>
                                                </div>
                                                <div class="space-y-3">
                                                    <div class="flex justify-between">
                                                        <span class="text-blue-700">Subtotal:</span>
                                                        <span id="subtotalDisplay" class="text-blue-900 font-medium">₹0.00</span>
                                                    </div>
                                                    <div class="flex justify-between">
                                                        <span class="text-blue-700">SGST:</span>
                                                        <span id="sgstDisplay" class="text-blue-900 font-medium">₹0.00</span>
                                                    </div>
                                                    <div class="flex justify-between">
                                                        <span class="text-blue-700">CGST:</span>
                                                        <span id="cgstDisplay" class="text-blue-900 font-medium">₹0.00</span>
                                                    </div>
                                                    <hr class="border-blue-200">
                                                    <div class="flex justify-between">
                                                        <span class="text-blue-900 font-semibold text-lg">Grand Total:</span>
                                                        <span id="grandTotalDisplay" class="text-blue-900 font-bold text-lg">₹0.00</span>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Hidden fields for calculated values -->
                                        <input type="hidden" id="subtotal" name="subtotal">
                                        <input type="hidden" id="sgstAmount" name="sgst_amount">
                                        <input type="hidden" id="cgstAmount" name="cgst_amount">
                                        <input type="hidden" id="totalAmount" name="total_amount">

                                        <!-- Action Buttons -->
                                        <div class="flex justify-end space-x-3 pt-4 border-t border-blue-100">
                                            <button type="button" onclick="window.location.href='quotation_manager.php'" class="bg-gray-500 text-white px-6 py-2 rounded-lg hover:bg-gray-600">
                                                Cancel
                                            </button>
                                            <button type="button" id="previewQuotationBtnRegular" class="bg-green-600 text-white px-6 py-2 rounded-lg hover:bg-green-700 inline-flex items-center gap-2">
                                                <span class="material-icons text-sm">visibility</span>
                                                Preview Quotation
                                            </button>
                                            <?php if ($isEditMode && $existingQuotation['status'] === 'rejected'): ?>
                                            <button type="submit" id="saveAndResendBtn" class="bg-purple-600 text-white px-6 py-2 rounded-lg hover:bg-purple-700">
                                                Save & Resend for Approval
                                            </button>
                                            <?php endif; ?>
                                            <button type="submit" id="saveQuotationBtn" class="bg-blue-600 text-white px-6 py-2 rounded-lg hover:bg-blue-700">
                                                <?php echo $isEditMode ? 'Save Changes' : 'Send Quotation for Approval'; ?>
                                            </button>
                                        </div>
                                    </div>
                                </form>
                            </div>

                        <?php else: ?>
                            <!-- Service Requests List -->
                            <div class="bg-white rounded-lg border border-blue-100 shadow-sm">
                                <div class="p-4 border-b border-blue-100">
                                    <h2 class="text-blue-900 text-lg font-semibold">Pending Quotations</h2>
                                    <p class="text-blue-600 text-sm mt-1">Select a quotation to add pricing details</p>
                                </div>

                                <?php if (!empty($pendingRequests)): ?>
                                    <div class="overflow-x-auto">
                                        <table class="w-full">
                                            <thead class="bg-blue-50">
                                                <tr>
                                                    <th class="px-6 py-3 text-left text-blue-900 text-sm font-semibold">Quotation ID</th>
                                                    <th class="px-6 py-3 text-left text-blue-900 text-sm font-semibold">Vehicle</th>
                                                    <th class="px-6 py-3 text-left text-blue-900 text-sm font-semibold">Customer</th>
                                                    <th class="px-6 py-3 text-left text-blue-900 text-sm font-semibold">Problem</th>
                                                    <th class="px-6 py-3 text-left text-blue-900 text-sm font-semibold">Date</th>
                                                    <th class="px-6 py-3 text-left text-blue-900 text-sm font-semibold">Actions</th>
                                                </tr>
                                            </thead>
                                            <tbody class="divide-y divide-blue-100">
                                                <?php foreach ($pendingRequests as $request): ?>
                                                    <tr class="hover:bg-blue-50">
                                                        <td class="px-6 py-4 text-blue-900 text-sm font-medium">#<?php echo $request['id']; ?></td>
                                                        <td class="px-6 py-4 text-blue-700 text-sm"><?php echo htmlspecialchars($request['vehicle_registration']); ?></td>
                                                        <td class="px-6 py-4 text-blue-700 text-sm"><?php echo htmlspecialchars($request['requestor_name']); ?></td>
                                                        <td class="px-6 py-4 text-blue-600 text-sm max-w-xs truncate"><?php echo htmlspecialchars(substr($request['problem_description'], 0, 60)); ?>...</td>
                                                        <td class="px-6 py-4 text-blue-600 text-sm"><?php echo date('M d, Y', strtotime($request['created_at'])); ?></td>
                                                        <td class="px-6 py-4">
                                                            <a href="quotation_creator.php?action=create&request_id=<?php echo $request['id']; ?>" class="bg-blue-600 text-white px-4 py-2 rounded text-sm hover:bg-blue-700 transition-colors inline-flex items-center gap-1">
                                                                <span class="material-icons text-sm">add_business</span>
                                                                <span>Create Quotation</span>
                                                            </a>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                <?php else: ?>
                                    <div class="text-center py-8 text-gray-500">
                                        <div class="flex flex-col items-center gap-2">
                                            <span class="material-icons text-4xl text-gray-300">assignment</span>
                                            <p>No pending service requests found</p>
                                            <p class="text-sm text-gray-400">All quotations have been priced or are completed</p>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <!-- Recent Quotations Section -->
                            <?php if (!empty($recentQuotations)): ?>
                                <div class="bg-white rounded-lg border border-blue-100 shadow-sm mt-6">
                                    <div class="p-4 border-b border-blue-100">
                                        <h2 class="text-blue-900 text-lg font-semibold">Recent Quotations</h2>
                                        <p class="text-blue-600 text-sm mt-1">Manage and send created quotations</p>
                                    </div>

                                    <div class="overflow-x-auto">
                                        <table class="w-full">
                                            <thead class="bg-blue-50">
                                                <tr>
                                                    <th class="px-6 py-3 text-left text-blue-900 text-sm font-semibold">Quotation No</th>
                                                    <th class="px-6 py-3 text-left text-blue-900 text-sm font-semibold">Vehicle</th>
                                                    <th class="px-6 py-3 text-left text-blue-900 text-sm font-semibold">Requestor</th>
                                                    <th class="px-6 py-3 text-left text-blue-900 text-sm font-semibold">Amount</th>
                                                    <th class="px-6 py-3 text-left text-blue-900 text-sm font-semibold">Date</th>
                                                    <th class="px-6 py-3 text-left text-blue-900 text-sm font-semibold">Actions</th>
                                                </tr>
                                            </thead>
                                            <tbody class="divide-y divide-blue-100">
                                                <?php foreach ($recentQuotations as $quotation): ?>
                                                    <tr class="hover:bg-blue-50">
                                                        <td class="px-6 py-4 text-blue-900 text-sm font-medium"><?php echo htmlspecialchars($quotation['quotation_number']); ?></td>
                                                        <td class="px-6 py-4 text-blue-700 text-sm"><?php echo htmlspecialchars($quotation['vehicle_registration']); ?></td>
                                                        <td class="px-6 py-4 text-blue-700 text-sm"><?php echo htmlspecialchars($quotation['requestor_name']); ?></td>
                                                        <td class="px-6 py-4 text-blue-900 text-sm font-medium">₹<?php echo number_format($quotation['total_amount'], 2); ?></td>
                                                        <td class="px-6 py-4 text-blue-600 text-sm"><?php echo date('M d, Y', strtotime($quotation['created_at'])); ?></td>
                                                        <td class="px-6 py-4">
                                                            <div class="flex items-center space-x-2">
                                                                <a href="../api/quotation_pdf.php?action=preview&quotation_id=<?php echo $quotation['id']; ?>" target="_blank" class="text-blue-600 hover:text-blue-800 p-1" title="Preview PDF">
                                                                    <span class="material-icons text-sm">visibility</span>
                                                                </a>
                                                                <a href="../api/quotation_pdf.php?action=download&quotation_id=<?php echo $quotation['id']; ?>" class="text-green-600 hover:text-green-800 p-1" title="Download PDF">
                                                                    <span class="material-icons text-sm">download</span>
                                                                </a>
                                                                <button type="button" onclick="sendToRequestor(<?php echo $quotation['id']; ?>, '<?php echo htmlspecialchars($quotation['requestor_email'] ?? ''); ?>')" class="text-orange-600 hover:text-orange-800 p-1" title="Send to Requestor">
                                                                    <span class="material-icons text-sm">send</span>
                                                                </button>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>

                    <!-- Preview Content Area (Hidden by default) -->
                    <div id="previewContent" style="display: none; position: relative; height: calc(100vh - 140px);">
                        <!-- Floating Action Buttons -->
                        <div class="fixed top-20 right-6 z-50 flex flex-col gap-2">
                            <button type="button" onclick="printPreview()" class="inline-flex items-center justify-center w-12 h-12 text-blue-700 bg-white border border-blue-200 rounded-full shadow-lg hover:bg-blue-50 transition-all duration-200" title="Print Preview">
                                <span class="material-icons text-lg">print</span>
                            </button>
                            <button type="button" onclick="closePreview()" class="inline-flex items-center justify-center w-12 h-12 text-gray-700 bg-white border border-gray-300 rounded-full shadow-lg hover:bg-gray-50 transition-all duration-200" title="Back to Form">
                                <span class="material-icons text-lg">arrow_back</span>
                            </button>
                        </div>

                        <div id="previewIframeContainer" class="w-full h-full">
                            <!-- Preview iframe will be loaded here -->
                            <div class="flex items-center justify-center h-full text-gray-500 bg-gray-50">
                                <div class="text-center">
                                    <span class="material-icons text-4xl mb-2">description</span>
                                    <p>Loading preview...</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Send to Requestor Modal -->
    <div id="sendToRequestorModal" class="modal-overlay" style="display: none;">
        <div class="modal">
            <div class="modal-header">
                <h3 class="modal-title">Send Quotation to Requestor</h3>
                <button type="button" class="modal-close">
                    <span class="material-icons">close</span>
                </button>
            </div>
            <form id="sendToRequestorForm" data-ajax action="../api/quotation_creator.php" data-reload-on-success>
                <div class="modal-content">
                    <input type="hidden" name="action" value="send_to_requestor">
                    <input type="hidden" id="send_quotation_id" name="quotation_id">
                    <?php echo csrfField(); ?>

                    <div class="alert alert-info">
                        <span class="material-icons">info</span>
                        <div>
                            <strong>Send Quotation</strong>
                            <p id="send_requestor_email" class="text-muted"></p>
                        </div>
                    </div>

                    <p class="text-gray-600 text-sm">The quotation will be marked as sent and notification will be sent to the requestor.</p>
                </div>
                <div class="modal-actions">
                    <button type="button" class="btn btn-text" data-close-modal>Cancel</button>
                    <button type="submit" class="btn btn-primary">Send Quotation</button>
                </div>
            </form>
        </div>
    </div>


    <!-- JavaScript for dynamic form functionality -->
    <script src="../assets/js/material.js"></script>
    <script src="../assets/js/main.js"></script>

    <!-- Datalist styling (limited but some basic theming possible) -->
    <style>
        /* Basic datalist styling - limited browser support */
        datalist {
            font-family: inherit;
        }

        /* Enhance input with datalist */
        input[list] {
            position: relative;
        }

        /* Style for validation states */
        input.stock-warning {
            border-color: #ef4444 !important;
            box-shadow: 0 0 0 1px rgba(239, 68, 68, 0.3);
        }
    </style>
    <?php if ($action === 'create' || $isStandalone || $isEditMode): ?>
    <script>
        let itemCounter = 0;

        // Detect if we're in standalone or regular mode
        const isStandaloneMode = document.getElementById('addItemBtnStandalone') !== null;
        const addButton = isStandaloneMode ? 'addItemBtnStandalone' : 'addItemBtn';
        const tableBody = isStandaloneMode ? 'itemsTableBodyStandalone' : 'itemsTableBody';

        // Edit mode flag
        const isEditMode = <?php echo $isEditMode ? 'true' : 'false'; ?>;

        // Add new item row
        document.getElementById(addButton).addEventListener('click', function() {
            addItemRow();
        });

        function addItemRow() {
            const tbody = document.getElementById(tableBody);
            const row = document.createElement('tr');
            row.className = 'border-t border-blue-100';
            row.innerHTML = `
                <td class="px-4 py-2">
                    <select name="items[${itemCounter}][type]" class="item-type w-full px-3 py-2 border border-blue-200 rounded text-sm">
                        <option value="parts">Parts</option>
                        <option value="misc">Miscellaneous</option>
                    </select>
                </td>
                <td class="px-4 py-2">
                    <input type="text" name="items[${itemCounter}][description]" list="inventory-items-${itemCounter}" class="item-description w-full px-3 py-2 border border-blue-200 rounded text-sm" placeholder="Item description" autocomplete="off" required>
                    <datalist id="inventory-items-${itemCounter}" class="inventory-datalist"></datalist>
                    <input type="hidden" name="items[${itemCounter}][inventory_item_id]" class="inventory-item-id">
                    <div class="stock-info text-xs text-blue-600 mt-1 hidden"></div>
                </td>
                <td class="px-4 py-2">
                    <input type="number" name="items[${itemCounter}][quantity]" step="1" min="1" value="1" class="item-quantity w-full px-3 py-2 border border-blue-200 rounded text-sm" required>
                </td>
                <td class="px-4 py-2">
                    <input type="number" name="items[${itemCounter}][rate]" step="1" min="0" class="item-rate w-full px-3 py-2 border border-blue-200 rounded text-sm" placeholder="0.00" required>
                </td>
                <td class="px-4 py-2">
                    <input type="number" name="items[${itemCounter}][amount]" step="0.01" min="0" class="item-amount w-full px-3 py-2 border border-blue-200 rounded text-sm bg-gray-100" readonly>
                </td>
                <td class="px-4 py-2 text-center">
                    <button type="button" class="text-red-600 hover:text-red-800" onclick="removeItemRow(this)">
                        <span class="material-icons text-sm">delete</span>
                    </button>
                </td>
            `;
            tbody.appendChild(row);

            // Get elements for this row
            const typeSelect = row.querySelector('.item-type');
            const descriptionInput = row.querySelector('.item-description');
            const quantityInput = row.querySelector('.item-quantity');
            const rateInput = row.querySelector('.item-rate');
            const datalist = row.querySelector('.inventory-datalist');
            const stockInfo = row.querySelector('.stock-info');
            const inventoryItemId = row.querySelector('.inventory-item-id');

            // Add event listeners for calculation
            quantityInput.addEventListener('input', calculateRowAmount);
            rateInput.addEventListener('input', calculateRowAmount);

            // Add type change listener
            typeSelect.addEventListener('change', function() {
                toggleInventorySearch(row);
            });

            // Initialize inventory search for parts (default selection)
            toggleInventorySearch(row);

            // Add inventory search functionality
            setupInventorySearch(descriptionInput, datalist, rateInput, stockInfo, inventoryItemId, quantityInput);

            itemCounter++;
        }

        function toggleInventorySearch(row) {
            const typeSelect = row.querySelector('.item-type');
            const descriptionInput = row.querySelector('.item-description');
            const stockInfo = row.querySelector('.stock-info');
            const rateInput = row.querySelector('.item-rate');
            const inventoryItemId = row.querySelector('.inventory-item-id');
            const datalist = row.querySelector('.inventory-datalist');

            if (typeSelect.value === 'parts') {
                descriptionInput.placeholder = 'Type to search inventory items...';
                descriptionInput.style.borderColor = '#3b82f6';
                // Load inventory items into datalist
                loadInventoryItems(datalist);
            } else {
                descriptionInput.placeholder = 'Item description';
                descriptionInput.style.borderColor = '#d1d5db';
                stockInfo.classList.add('hidden');
                stockInfo.textContent = '';
                rateInput.value = '';
                inventoryItemId.value = '';
                // Clear datalist
                datalist.innerHTML = '';
            }
        }

        function setupInventorySearch(input, datalist, rateInput, stockInfo, inventoryItemId, quantityInput) {
            let inventoryItems = {};

            // When user selects from datalist or types a matching item
            input.addEventListener('input', function() {
                const selectedItemName = this.value.trim();
                const selectedItem = inventoryItems[selectedItemName];

                if (selectedItem) {
                    // Auto-fill rate and show stock info
                    rateInput.value = selectedItem.selling_price.toFixed(2);
                    inventoryItemId.value = selectedItem.id;

                    const stockClass = selectedItem.current_stock <= 0 ? 'text-red-600' :
                                      selectedItem.current_stock <= 10 ? 'text-orange-600' : 'text-green-600';

                    // Don't show stock info since it's already in datalist
                    stockInfo.classList.add('hidden');

                    // Store selected item for validation
                    input.selectedItem = selectedItem;

                    // Validate current quantity
                    validateQuantity(selectedItem, quantityInput, stockInfo);

                    // Trigger amount calculation
                    calculateRowAmount({ target: rateInput });
                } else {
                    // Clear auto-filled data if not an inventory item
                    inventoryItemId.value = '';
                    input.selectedItem = null;
                }
            });

            // Store reference to inventory items for this input
            input.inventoryItems = inventoryItems;

            // Validate quantity against stock
            quantityInput.addEventListener('input', function() {
                const selectedItem = input.selectedItem;
                validateQuantity(selectedItem, quantityInput, stockInfo);
            });
        }

        function loadInventoryItems(datalist) {
            fetch('../api/inventory_search.php?q=')
                .then(response => response.json())
                .then(data => {
                    datalist.innerHTML = '';
                    const input = datalist.previousElementSibling;
                    const inventoryItems = {};

                    if (data.items && data.items.length > 0) {
                        data.items.forEach(item => {
                            const option = document.createElement('option');
                            option.value = item.name;
                            option.textContent = `${item.name} (Stock: ${item.current_stock} units) - ₹${item.selling_price.toFixed(2)}`;
                            datalist.appendChild(option);

                            // Store item data for later use
                            inventoryItems[item.name] = item;
                        });
                    }

                    // Update the inventory items reference
                    if (input && input.inventoryItems) {
                        Object.assign(input.inventoryItems, inventoryItems);
                    }
                })
                .catch(error => {
                    console.error('Failed to load inventory items:', error);
                });
        }


        function validateQuantity(item, quantityInput, stockInfo) {
            if (!item || !quantityInput.value) return;

            const requestedQuantity = parseFloat(quantityInput.value) || 0;
            const availableStock = item.current_stock;

            if (requestedQuantity > availableStock) {
                quantityInput.classList.add('stock-warning');
                quantityInput.title = availableStock <= 0 ?
                    `⚠ Out of Stock!` :
                    `⚠ Insufficient Stock (Available: ${availableStock})`;
            } else {
                quantityInput.classList.remove('stock-warning');
                quantityInput.title = '';
            }
        }

        function removeItemRow(button) {
            button.closest('tr').remove();
            calculateTotals();
        }

        function calculateRowAmount(event) {
            const row = event.target.closest('tr');
            const quantity = parseFloat(row.querySelector('.item-quantity').value) || 0;
            const rate = parseFloat(row.querySelector('.item-rate').value) || 0;
            const amount = quantity * rate;

            row.querySelector('.item-amount').value = amount.toFixed(2);
            calculateTotals();
        }

        function calculateTotals() {
            const baseServiceCharge = parseFloat(document.getElementById('baseServiceCharge').value) || 0;

            // Calculate items total
            let itemsTotal = 0;
            document.querySelectorAll('.item-amount').forEach(input => {
                itemsTotal += parseFloat(input.value) || 0;
            });

            // Calculate subtotal
            const subtotal = baseServiceCharge + itemsTotal;

            // Get tax rates
            const sgstRate = parseFloat(document.getElementById('sgstRate').value) || 0;
            const cgstRate = parseFloat(document.getElementById('cgstRate').value) || 0;

            // Calculate tax amounts
            const sgstAmount = (subtotal * sgstRate) / 100;
            const cgstAmount = (subtotal * cgstRate) / 100;

            // Calculate grand total
            const grandTotal = subtotal + sgstAmount + cgstAmount;

            // Update displays
            document.getElementById('subtotalDisplay').textContent = '₹' + subtotal.toFixed(2);
            document.getElementById('sgstDisplay').textContent = '₹' + sgstAmount.toFixed(2);
            document.getElementById('cgstDisplay').textContent = '₹' + cgstAmount.toFixed(2);
            document.getElementById('grandTotalDisplay').textContent = '₹' + grandTotal.toFixed(2);

            // Update hidden fields
            document.getElementById('subtotal').value = subtotal.toFixed(2);
            document.getElementById('sgstAmount').value = sgstAmount.toFixed(2);
            document.getElementById('cgstAmount').value = cgstAmount.toFixed(2);
            document.getElementById('totalAmount').value = grandTotal.toFixed(2);
        }

        // Add event listeners
        document.getElementById('baseServiceCharge').addEventListener('input', calculateTotals);
        document.getElementById('sgstRate').addEventListener('input', calculateTotals);
        document.getElementById('cgstRate').addEventListener('input', calculateTotals);

        // Load existing items in edit mode, or add default row for new quotation
        <?php if ($isEditMode && !empty($existingItems)): ?>
        // Load existing quotation items
        const existingItems = <?php echo json_encode($existingItems); ?>;
        existingItems.forEach(item => {
            const row = addItemRowWithData(item);
        });
        // Recalculate totals with existing data
        calculateTotals();
        <?php else: ?>
        // Add one default row for new quotation
        addItemRow();
        <?php endif; ?>

        // Function to add row with existing data
        function addItemRowWithData(itemData) {
            const tbody = document.getElementById(tableBody);
            const row = document.createElement('tr');
            row.className = 'border-t border-blue-100';
            row.innerHTML = `
                <td class="px-4 py-2">
                    <select name="items[${itemCounter}][type]" class="item-type w-full px-3 py-2 border border-blue-200 rounded text-sm">
                        <option value="parts" ${itemData.item_type === 'parts' ? 'selected' : ''}>Parts</option>
                        <option value="misc" ${itemData.item_type === 'misc' ? 'selected' : ''}>Miscellaneous</option>
                    </select>
                </td>
                <td class="px-4 py-2">
                    <input type="text" name="items[${itemCounter}][description]" list="inventory-items-${itemCounter}" class="item-description w-full px-3 py-2 border border-blue-200 rounded text-sm" placeholder="Item description" value="${itemData.description || ''}" autocomplete="off" required>
                    <datalist id="inventory-items-${itemCounter}" class="inventory-datalist"></datalist>
                    <input type="hidden" name="items[${itemCounter}][inventory_item_id]" class="inventory-item-id" value="${itemData.inventory_item_id || ''}">
                    <div class="stock-info text-xs text-blue-600 mt-1 hidden"></div>
                </td>
                <td class="px-4 py-2">
                    <input type="number" name="items[${itemCounter}][quantity]" step="1" min="1" value="${itemData.quantity || 1}" class="item-quantity w-full px-3 py-2 border border-blue-200 rounded text-sm" required>
                </td>
                <td class="px-4 py-2">
                    <input type="number" name="items[${itemCounter}][rate]" step="1" min="0" value="${itemData.rate || 0}" class="item-rate w-full px-3 py-2 border border-blue-200 rounded text-sm" placeholder="0.00" required>
                </td>
                <td class="px-4 py-2">
                    <input type="number" name="items[${itemCounter}][amount]" step="0.01" min="0" value="${itemData.amount || 0}" class="item-amount w-full px-3 py-2 border border-blue-200 rounded text-sm bg-gray-100" readonly>
                </td>
                <td class="px-4 py-2 text-center">
                    <button type="button" class="text-red-600 hover:text-red-800" onclick="removeItemRow(this)">
                        <span class="material-icons text-sm">delete</span>
                    </button>
                </td>
            `;
            tbody.appendChild(row);

            // Get elements for this row
            const typeSelect = row.querySelector('.item-type');
            const descriptionInput = row.querySelector('.item-description');
            const quantityInput = row.querySelector('.item-quantity');
            const rateInput = row.querySelector('.item-rate');
            const datalist = row.querySelector('.inventory-datalist');
            const stockInfo = row.querySelector('.stock-info');
            const inventoryItemId = row.querySelector('.inventory-item-id');

            // Add event listeners for calculation
            quantityInput.addEventListener('input', calculateRowAmount);
            rateInput.addEventListener('input', calculateRowAmount);

            // Add type change listener
            typeSelect.addEventListener('change', function() {
                toggleInventorySearch(row);
            });

            // Initialize inventory search for parts
            toggleInventorySearch(row);

            // Add inventory search functionality
            setupInventorySearch(descriptionInput, datalist, rateInput, stockInfo, inventoryItemId, quantityInput);

            itemCounter++;
            return row;
        }
    </script>
    <?php endif; ?>

    <?php if ($isEditMode): ?>
    <script>
        // Handle Save & Resend button for edit mode
        document.addEventListener('DOMContentLoaded', function() {
            const quotationForm = document.getElementById('quotationForm');
            const saveAndResendBtn = document.getElementById('saveAndResendBtn');
            const actionInput = quotationForm.querySelector('input[name="action"]');

            if (saveAndResendBtn) {
                saveAndResendBtn.addEventListener('click', function(e) {
                    e.preventDefault();
                    // Change action to update_and_resend
                    actionInput.value = 'update_and_resend';
                    quotationForm.requestSubmit();
                });
            }

            // Regular save button keeps action as 'update'
            const saveBtn = document.getElementById('saveQuotationBtn');
            if (saveBtn) {
                saveBtn.addEventListener('click', function(e) {
                    // Make sure action is 'update'
                    actionInput.value = 'update';
                });
            }
        });
    </script>
    <?php endif; ?>

    <script>
        // Database update functionality
        document.addEventListener('DOMContentLoaded', function() {
            const updateBtn = document.getElementById('updateDatabaseBtn');
            if (updateBtn) {
                updateBtn.addEventListener('click', function() {
                    this.textContent = 'Updating...';
                    this.disabled = true;

                    fetch('../api/update_database.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                        }
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            showNotification(data.message, 'success');
                            setTimeout(() => {
                                window.location.reload();
                            }, 2000);
                        } else {
                            showNotification(data.error || 'Update failed', 'error');
                            this.textContent = 'Click here to update now';
                            this.disabled = false;
                        }
                    })
                    .catch(error => {
                        showNotification('Update failed: ' + error.message, 'error');
                        this.textContent = 'Click here to update now';
                        this.disabled = false;
                    });
                });
            }
        });

        // Send to Requestor functionality
        function sendToRequestor(quotationId, requestorEmail) {
            document.getElementById('send_quotation_id').value = quotationId;
            document.getElementById('send_requestor_email').textContent = 'Sending to: ' + requestorEmail;
            document.getElementById('sendToRequestorModal').style.display = 'flex';
        }

        // Simple notification function
        function showNotification(message, type = 'info') {
            // Create notification element
            const notification = document.createElement('div');
            notification.className = `fixed top-4 right-4 z-[9999] px-6 py-4 rounded-lg shadow-xl max-w-sm text-white transform transition-all duration-300 translate-x-full ${
                type === 'error' ? 'bg-red-600 border-l-4 border-red-800' :
                type === 'success' ? 'bg-green-600 border-l-4 border-green-800' :
                'bg-blue-600 border-l-4 border-blue-800'
            }`;
            notification.innerHTML = `
                <div class="flex items-center gap-3">
                    <span class="material-icons text-lg">${
                        type === 'error' ? 'error' :
                        type === 'success' ? 'check_circle' :
                        'info'
                    }</span>
                    <p class="text-sm font-medium">${message}</p>
                    <button onclick="this.parentElement.parentElement.remove()" class="ml-2 text-white hover:text-gray-200">
                        <span class="material-icons text-lg">close</span>
                    </button>
                </div>
            `;

            // Add to page
            document.body.appendChild(notification);

            // Trigger animation
            setTimeout(() => {
                notification.classList.remove('translate-x-full');
            }, 10);

            // Auto-remove after 5 seconds
            setTimeout(() => {
                if (notification && notification.parentNode) {
                    notification.classList.add('translate-x-full');
                    setTimeout(() => {
                        if (notification && notification.parentNode) {
                            notification.parentNode.removeChild(notification);
                        }
                    }, 300);
                }
            }, 5000);

            // Also try Material fallback if available
            if (typeof Material !== 'undefined' && Material.showSnackbar) {
                Material.showSnackbar(message, type);
            }
        }

        // Modal handling
        document.addEventListener('DOMContentLoaded', function() {
            const modal = document.getElementById('sendToRequestorModal');
            if (modal) {
                modal.addEventListener('click', function(e) {
                    if (e.target === this) {
                        this.style.display = 'none';
                    }
                });

                const closeButtons = modal.querySelectorAll('.modal-close, [data-close-modal]');
                closeButtons.forEach(button => {
                    button.addEventListener('click', function() {
                        modal.style.display = 'none';
                    });
                });
            }
        });

        // Sync customer information fields with hidden form fields for standalone quotations
        function syncCustomerFields() {
            const vehicleReg = document.getElementById('vehicleRegistration');
            const customerName = document.getElementById('customerName');
            const customerEmail = document.getElementById('customerEmail');
            const customerPhone = document.getElementById('customerPhone');
            const problemDesc = document.getElementById('problemDescription');

            // Check if elements exist (only in standalone mode)
            if (vehicleReg && customerName && customerEmail && customerPhone && problemDesc) {
                document.getElementById('hiddenVehicleRegistration').value = vehicleReg.value;
                document.getElementById('hiddenCustomerName').value = customerName.value;
                document.getElementById('hiddenCustomerEmail').value = customerEmail.value;
                document.getElementById('hiddenCustomerPhone').value = customerPhone.value;
                document.getElementById('hiddenProblemDescription').value = problemDesc.value;
            }
        }

        // Add event listeners to sync fields when they change
        document.addEventListener('DOMContentLoaded', function() {
            const fieldsToSync = ['vehicleRegistration', 'customerName', 'customerEmail', 'customerPhone', 'problemDescription'];

            fieldsToSync.forEach(fieldId => {
                const field = document.getElementById(fieldId);
                if (field) {
                    field.addEventListener('input', syncCustomerFields);
                    field.addEventListener('blur', syncCustomerFields);
                }
            });

            // Sync before form submission
            const quotationForm = document.getElementById('quotationForm');
            if (quotationForm) {
                quotationForm.addEventListener('submit', function(e) {
                    syncCustomerFields();
                });
            }

            // Add phone number validation (numbers only)
            const phoneField = document.getElementById('customerPhone');
            if (phoneField) {
                phoneField.addEventListener('input', function(e) {
                    // Remove any non-digit characters except +, -, space, and parentheses
                    e.target.value = e.target.value.replace(/[^0-9+\-\s()]/g, '');
                });
            }
        });

        // Quotation Preview functionality
        let originalPageTitle = '';
        let currentPreviewData = null;
        let isPreviewMode = false;

        function showPreview() {
            // Store original title and update main header (not sidebar)
            const headerTitle = document.querySelector('h1.text-blue-900.text-3xl.font-bold');
            if (headerTitle) {
                originalPageTitle = headerTitle.textContent;
                headerTitle.textContent = 'Quotation Preview';
            }

            // Hide the main content
            const mainContent = document.getElementById('mainContent');
            if (mainContent) {
                mainContent.style.display = 'none';
            }

            // Show the preview content
            const previewContent = document.getElementById('previewContent');
            if (previewContent) {
                previewContent.style.display = 'block';
            }

            // Set preview mode flag
            isPreviewMode = true;
        }

        function closePreview() {
            // Restore original title (main header only, not sidebar)
            const headerTitle = document.querySelector('h1.text-blue-900.text-3xl.font-bold');
            if (headerTitle && originalPageTitle) {
                headerTitle.textContent = originalPageTitle;
            }

            // Hide the preview content
            const previewContent = document.getElementById('previewContent');
            if (previewContent) {
                previewContent.style.display = 'none';
            }

            // Show the main content again
            const mainContent = document.getElementById('mainContent');
            if (mainContent) {
                mainContent.style.display = 'block';
            }

            // Clear the preview iframe container
            const previewIframeContainer = document.getElementById('previewIframeContainer');
            if (previewIframeContainer) {
                previewIframeContainer.innerHTML = `
                    <div class="flex items-center justify-center h-full text-gray-500 bg-gray-50">
                        <div class="text-center">
                            <span class="material-icons text-4xl mb-2">description</span>
                            <p>Loading preview...</p>
                        </div>
                    </div>
                `;
            }

            // Reset preview mode flag and clear data
            isPreviewMode = false;
            currentPreviewData = null;
        }

        function printPreview() {
            const iframe = document.querySelector('#previewIframeContainer iframe');
            if (iframe && iframe.contentWindow) {
                iframe.contentWindow.print();
            }
        }

        function validateQuotationForm(isStandalone = false) {
            let errors = [];

            if (isStandalone) {
                // For standalone quotations, validate the visible form fields
                const customerName = document.getElementById('customerName');
                const problemDesc = document.getElementById('problemDescription');

                // 1. Customer name first
                if (!customerName || !customerName.value.trim()) {
                    errors.push('Customer name is required');
                }

                // 2. Problem description second
                if (!problemDesc || !problemDesc.value.trim()) {
                    errors.push('Problem description is required');
                }
            } else {
                // For service request quotations, customer data comes from hidden fields
                // populated from service request - no validation needed for customer fields
                // as they're pre-populated from the database
            }

            // 3. Vehicle registration (only for standalone quotations)
            if (isStandalone) {
                // Vehicle registration is optional for standalone (walk-in customers)
            }

            // 4. Base service charge last (financial validation)
            const baseCharge = document.getElementById('baseServiceCharge');
            if (!baseCharge || !baseCharge.value || parseFloat(baseCharge.value) <= 0) {
                errors.push('Base service charge is required and must be greater than zero');
            }

            // 5. Stock validation for parts items
            const stockErrors = validateInventoryStock();
            if (stockErrors.length > 0) {
                errors.push(...stockErrors);
            }

            // For standalone quotations, vehicle registration and email are optional
            // (walk-in customers may not have these details)

            return errors;
        }

        function validateInventoryStock() {
            const errors = [];
            const currentTableBody = document.getElementById(tableBody);

            if (!currentTableBody) return errors;

            const rows = currentTableBody.querySelectorAll('tr');

            rows.forEach((row, index) => {
                const typeSelect = row.querySelector('.item-type');
                const descriptionInput = row.querySelector('.item-description');
                const quantityInput = row.querySelector('.item-quantity');
                const inventoryItemId = row.querySelector('.inventory-item-id');

                if (typeSelect && typeSelect.value === 'parts' && inventoryItemId && inventoryItemId.value) {
                    const selectedItem = descriptionInput ? descriptionInput.selectedItem : null;
                    const requestedQuantity = parseFloat(quantityInput?.value || 0);

                    if (selectedItem && requestedQuantity > selectedItem.current_stock) {
                        if (selectedItem.current_stock <= 0) {
                            errors.push(`Item "${selectedItem.name}" is out of stock`);
                        } else {
                            errors.push(`Insufficient stock for "${selectedItem.name}". Available: ${selectedItem.current_stock}, Requested: ${requestedQuantity}`);
                        }
                    }
                }
            });

            return errors;
        }

        function previewQuotation(isStandalone = false) {
            // Validate form first
            const errors = validateQuotationForm(isStandalone);
            if (errors.length > 0) {
                showNotification(errors[0], 'error');
                return;
            }

            // Sync customer fields for standalone
            if (isStandalone) {
                syncCustomerFields();
            }

            // Collect form data
            const quotationForm = document.getElementById('quotationForm');
            const formData = new FormData(quotationForm);

            // Add preview-specific data
            formData.set('action', 'preview');
            formData.set('quotation_type', isStandalone ? 'standalone' : 'regular');

            // Detect current theme for preview styling
            const isDarkMode = document.documentElement.classList.contains('dark') ||
                              document.body.classList.contains('dark-theme') ||
                              window.ThemeManager?.getCurrentTheme() === 'dark';
            formData.set('theme', isDarkMode ? 'dark' : 'light');

            // Store the form data for theme switching
            currentPreviewData = {
                formData: formData,
                isStandalone: isStandalone
            };

            // Show loading state
            showPreview();
            const previewIframeContainer = document.getElementById('previewIframeContainer');
            previewIframeContainer.innerHTML = `
                <div class="flex items-center justify-center h-full text-gray-500">
                    <div class="text-center">
                        <div class="inline-block animate-spin rounded-full h-8 w-8 border-b-2 border-blue-600 mb-2"></div>
                        <p>Generating preview...</p>
                    </div>
                </div>
            `;

            // Make the preview request
            fetch('../api/quotation_creator.php', {
                method: 'POST',
                body: formData
            })
            .then(response => {
                if (response.ok) {
                    return response.text();
                } else {
                    // Handle error responses
                    return response.text().then(text => {
                        try {
                            const data = JSON.parse(text);
                            throw new Error(data.error || 'Failed to generate preview');
                        } catch (jsonError) {
                            // If response is not JSON, show raw text
                            throw new Error(`Server error (${response.status}): ${text.substring(0, 200)}...`);
                        }
                    });
                }
            })
            .then(html => {
                // Create an iframe to display the preview
                const iframe = document.createElement('iframe');
                iframe.style.width = '100%';
                iframe.style.height = '100%';
                iframe.style.border = 'none';
                iframe.style.background = 'transparent';
                iframe.style.display = 'block';

                previewIframeContainer.innerHTML = '';
                previewIframeContainer.appendChild(iframe);

                // Write the HTML content to the iframe
                iframe.contentDocument.open();
                iframe.contentDocument.write(html);
                iframe.contentDocument.close();
            })
            .catch(error => {
                console.error('Preview error:', error);
                previewIframeContainer.innerHTML = `
                    <div class="flex items-center justify-center h-full text-red-500 bg-gray-50">
                        <div class="text-center">
                            <span class="material-icons text-4xl mb-2">error</span>
                            <p>Failed to generate preview</p>
                            <p class="text-sm mt-1">${error.message}</p>
                        </div>
                    </div>
                `;
                showNotification('Failed to generate preview: ' + error.message, 'error');
            });
        }

        // Requestor Preview Function
        function previewRequestorQuotation() {
            // Validate requestor form
            const errors = validateRequestorForm();
            if (errors.length > 0) {
                showNotification(errors[0], 'error');
                return;
            }

            // Collect form data from requestor form
            const requestorForm = document.getElementById('requestorQuotationForm');
            const formData = new FormData(requestorForm);

            // Add preview-specific data
            formData.set('action', 'preview_requestor');

            // Detect current theme for preview styling
            const isDarkMode = document.documentElement.classList.contains('dark') ||
                              document.body.classList.contains('dark-theme') ||
                              window.ThemeManager?.getCurrentTheme() === 'dark';
            formData.set('theme', isDarkMode ? 'dark' : 'light');

            // Store the form data for theme switching
            currentPreviewData = {
                formData: formData,
                isRequestor: true
            };

            // Show loading state
            showPreview();
            const previewIframeContainer = document.getElementById('previewIframeContainer');
            previewIframeContainer.innerHTML = `
                <div class="flex items-center justify-center h-full text-gray-500">
                    <div class="text-center">
                        <div class="inline-block animate-spin rounded-full h-8 w-8 border-b-2 border-blue-600 mb-2"></div>
                        <p>Generating preview...</p>
                    </div>
                </div>
            `;

            // Make the preview request
            fetch('../api/quotation_creator.php', {
                method: 'POST',
                body: formData
            })
            .then(response => {
                if (response.ok) {
                    return response.text();
                } else {
                    return response.text().then(text => {
                        try {
                            const data = JSON.parse(text);
                            throw new Error(data.error || 'Failed to generate preview');
                        } catch (jsonError) {
                            throw new Error(`Server error (${response.status}): ${text.substring(0, 200)}...`);
                        }
                    });
                }
            })
            .then(html => {
                // Create an iframe to display the preview
                const iframe = document.createElement('iframe');
                iframe.style.width = '100%';
                iframe.style.height = '100%';
                iframe.style.border = 'none';
                iframe.style.background = 'transparent';
                iframe.style.display = 'block';

                previewIframeContainer.innerHTML = '';
                previewIframeContainer.appendChild(iframe);

                // Write the HTML content to the iframe
                iframe.contentDocument.open();
                iframe.contentDocument.write(html);
                iframe.contentDocument.close();
            })
            .catch(error => {
                console.error('Preview error:', error);
                previewIframeContainer.innerHTML = `
                    <div class="flex items-center justify-center h-full text-red-500 bg-gray-50">
                        <div class="text-center">
                            <span class="material-icons text-4xl mb-2">error</span>
                            <p>Failed to generate preview</p>
                            <p class="text-sm mt-1">${error.message}</p>
                        </div>
                    </div>
                `;
                showNotification('Failed to generate preview: ' + error.message, 'error');
            });
        }

        // Function to validate requestor form
        function validateRequestorForm() {
            const errors = [];

            // Check if vehicle is selected - check both manual entry fields and selected vehicle field
            const manualRegistration = document.getElementById('manual_registration')?.value || '';
            const manualModel = document.getElementById('manual_model')?.value || '';
            const selectedVehicleRegistration = document.getElementById('vehicle_registration')?.value || '';

            // Check if either manual entry is filled or a vehicle is selected
            if (manualRegistration.trim() && manualModel.trim()) {
                // Manual entry is valid - update hidden fields for form submission
                if (document.getElementById('vehicle_registration')) {
                    document.getElementById('vehicle_registration').value = manualRegistration.trim();
                }
                if (document.getElementById('vehicle_make_model')) {
                    document.getElementById('vehicle_make_model').value = manualModel.trim();
                }
            } else if (!selectedVehicleRegistration.trim()) {
                errors.push('Please select or enter a vehicle');
            }

            // Check problem description
            const problemDescription = document.getElementById('problem_description').value;
            if (!problemDescription || problemDescription.trim().length < 10) {
                errors.push('Problem description must be at least 10 characters long');
            }

            return errors;
        }

        // Function to refresh preview when theme changes
        function refreshPreviewForTheme() {
            if (!isPreviewMode || !currentPreviewData) {
                return;
            }

            // Update theme in stored form data
            const isDarkMode = document.documentElement.classList.contains('dark') ||
                              document.body.classList.contains('dark-theme') ||
                              window.ThemeManager?.getCurrentTheme() === 'dark';

            // Create new FormData with updated theme
            const updatedFormData = new FormData();
            for (let [key, value] of currentPreviewData.formData.entries()) {
                if (key !== 'theme') {
                    updatedFormData.set(key, value);
                }
            }
            updatedFormData.set('theme', isDarkMode ? 'dark' : 'light');

            // Show loading state
            const previewIframeContainer = document.getElementById('previewIframeContainer');
            if (previewIframeContainer) {
                previewIframeContainer.innerHTML = `
                    <div class="flex items-center justify-center h-full text-gray-500 bg-gray-50">
                        <div class="text-center">
                            <div class="inline-block animate-spin rounded-full h-8 w-8 border-b-2 border-blue-600 mb-2"></div>
                            <p>Updating theme...</p>
                        </div>
                    </div>
                `;

                // Make the preview request with updated theme
                fetch('../api/quotation_creator.php', {
                    method: 'POST',
                    body: updatedFormData
                })
                .then(response => {
                    if (response.ok) {
                        return response.text();
                    } else {
                        throw new Error('Failed to refresh preview');
                    }
                })
                .then(html => {
                    // Create an iframe to display the updated preview
                    const iframe = document.createElement('iframe');
                    iframe.style.width = '100%';
                    iframe.style.height = '100%';
                    iframe.style.border = 'none';
                    iframe.style.background = 'transparent';
                    iframe.style.display = 'block';

                    previewIframeContainer.innerHTML = '';
                    previewIframeContainer.appendChild(iframe);

                    // Write the HTML content to the iframe
                    iframe.contentDocument.open();
                    iframe.contentDocument.write(html);
                    iframe.contentDocument.close();
                })
                .catch(error => {
                    console.error('Preview refresh error:', error);
                    previewIframeContainer.innerHTML = `
                        <div class="flex items-center justify-center h-full text-red-500 bg-gray-50">
                            <div class="text-center">
                                <span class="material-icons text-4xl mb-2">error</span>
                                <p>Failed to update theme</p>
                            </div>
                        </div>
                    `;
                });
            }
        }

        // Add event listeners for preview buttons
        document.addEventListener('DOMContentLoaded', function() {
            // Standalone quotation preview button
            const previewBtnStandalone = document.getElementById('previewQuotationBtn');
            if (previewBtnStandalone) {
                previewBtnStandalone.addEventListener('click', function() {
                    previewQuotation(true);
                });
            }

            // Regular quotation preview button
            const previewBtnRegular = document.getElementById('previewQuotationBtnRegular');
            if (previewBtnRegular) {
                previewBtnRegular.addEventListener('click', function() {
                    previewQuotation(false);
                });
            }

            // Requestor preview button
            const previewBtnRequestor = document.getElementById('previewRequestorBtn');
            if (previewBtnRequestor) {
                previewBtnRequestor.addEventListener('click', function() {
                    previewRequestorQuotation();
                });
            }

            // Close preview on escape key
            document.addEventListener('keydown', function(e) {
                if (e.key === 'Escape' && document.getElementById('previewContent').style.display === 'block') {
                    closePreview();
                }
            });

            // Listen for theme changes and refresh preview if in preview mode
            if (window.ThemeManager) {
                document.addEventListener('themeChanged', function(e) {
                    refreshPreviewForTheme();
                });
            }

            // Also listen for manual theme class changes (fallback)
            const observer = new MutationObserver(function(mutations) {
                mutations.forEach(function(mutation) {
                    if (mutation.type === 'attributes' &&
                        (mutation.attributeName === 'class' || mutation.attributeName === 'data-theme')) {
                        // Small delay to ensure theme change is complete
                        setTimeout(refreshPreviewForTheme, 100);
                    }
                });
            });

            // Observe changes to document element and body
            observer.observe(document.documentElement, {
                attributes: true,
                attributeFilter: ['class', 'data-theme']
            });
            observer.observe(document.body, {
                attributes: true,
                attributeFilter: ['class', 'data-theme']
            });

            // Custom snackbar function (global scope)
            window.showCustomSnackbar = function(message, type = 'success') {
                const snackbar = document.createElement('div');
                snackbar.textContent = message;

                const colors = {
                    success: '#22c55e',
                    error: '#ef4444',
                    warning: '#f59e0b',
                    info: '#3b82f6'
                };

                snackbar.style.cssText = `
                    position: fixed;
                    bottom: 2rem;
                    left: 50%;
                    transform: translateX(-50%);
                    background: ${colors[type] || colors.success};
                    color: white;
                    padding: 1rem 1.5rem;
                    border-radius: 8px;
                    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
                    z-index: 1002;
                    font-family: Inter, sans-serif;
                    font-size: 14px;
                    font-weight: 500;
                    max-width: 80%;
                    text-align: center;
                    animation: snackbarSlideUp 0.3s ease;
                `;

                // Add animation styles if not exist
                if (!document.querySelector('#snackbar-styles')) {
                    const style = document.createElement('style');
                    style.id = 'snackbar-styles';
                    style.textContent = `
                        @keyframes snackbarSlideUp {
                            from {
                                opacity: 0;
                                transform: translateX(-50%) translateY(100px);
                            }
                            to {
                                opacity: 1;
                                transform: translateX(-50%) translateY(0);
                            }
                        }
                        @keyframes snackbarSlideDown {
                            from {
                                opacity: 1;
                                transform: translateX(-50%) translateY(0);
                            }
                            to {
                                opacity: 0;
                                transform: translateX(-50%) translateY(100px);
                            }
                        }
                    `;
                    document.head.appendChild(style);
                }

                document.body.appendChild(snackbar);

                // Auto remove after 6 seconds
                setTimeout(() => {
                    snackbar.style.animation = 'snackbarSlideDown 0.3s ease';
                    setTimeout(() => snackbar.remove(), 300);
                }, 6000);
            }

            // Requestor form submission
            const requestorForm = document.getElementById('requestorQuotationForm');
            if (requestorForm) {
                requestorForm.addEventListener('submit', function(e) {
                    e.preventDefault();

                    const formData = new FormData(this);
                    const submitBtn = this.querySelector('button[type="submit"]');
                    const originalBtnText = submitBtn.innerHTML;

                    // Show loading state
                    submitBtn.disabled = true;
                    submitBtn.innerHTML = '<span class="material-icons text-sm animate-spin">refresh</span> Submitting...';

                    // Submit the form
                    fetch('../api/quotations_new.php', {
                        method: 'POST',
                        body: formData
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            // Show success snackbar with quotation number
                            window.showCustomSnackbar(`🎉 Service request submitted successfully! Request Number: ${data.quotation_number}`, 'success');

                            // Redirect to quotation manager after a short delay
                            setTimeout(() => {
                                window.location.href = 'quotation_manager.php';
                            }, 2000);
                        } else {
                            window.showCustomSnackbar(`❌ Error: ${data.error || 'Failed to submit service request'}`, 'error');
                        }
                    })
                    .catch(error => {
                        console.error('Error:', error);
                        window.showCustomSnackbar('🔧 Network error occurred. Please try again.', 'error');
                    })
                    .finally(() => {
                        // Reset button state
                        submitBtn.disabled = false;
                        submitBtn.innerHTML = originalBtnText;
                    });
                });
            }
        });

        // Vehicle Selection Functions
        async function openVehicleSelectModal() {
            try {
                const response = await fetch('../api/vehicles_new.php?action=list&limit=50');
                const result = await response.json();

                if (result.success) {
                    displayVehicleSelectModal(result.vehicles);
                } else {
                    window.showCustomSnackbar(result.error || 'Failed to load vehicles', 'error');
                }
            } catch (error) {
                console.error('Error loading vehicles:', error);
                window.showCustomSnackbar('Failed to load vehicles', 'error');
            }
        }

        function displayVehicleSelectModal(vehicles) {
            let modalHtml = `
                <div id="vehicleSelectModal" class="fixed inset-0 bg-black bg-opacity-50 z-50">
                    <div class="flex items-center justify-center min-h-screen p-4">
                        <div class="bg-white rounded-lg shadow-lg max-w-2xl w-full max-h-[80vh] overflow-y-auto">
                            <div class="p-4 border-b">
                                <div class="flex justify-between items-center">
                                    <h3 class="text-lg font-semibold text-blue-900">Select Vehicle</h3>
                                    <button onclick="closeVehicleSelectModal()" class="text-gray-400 hover:text-gray-600">
                                        <span class="material-icons">close</span>
                                    </button>
                                </div>
                            </div>
                            <div class="p-4">
            `;

            if (vehicles.length === 0) {
                modalHtml += `
                    <div class="text-center py-8">
                        <span class="material-icons text-6xl text-gray-300">directions_car</span>
                        <p class="text-gray-600 mt-2">No vehicles found</p>
                        <button onclick="closeVehicleSelectModal(); openQuickAddVehicleModal();"
                                class="mt-4 bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700">
                            Add Vehicle
                        </button>
                    </div>
                `;
            } else {
                modalHtml += `
                    <div class="grid gap-3">
                        ${vehicles.map(vehicle => `
                            <div class="border border-gray-200 rounded-lg p-3 hover:bg-blue-50 cursor-pointer"
                                 onclick="selectVehicle('${vehicle.registration_number}', '${vehicle.make_model || ''}', '${vehicle.year || ''}', '${vehicle.color || ''}')">
                                <div class="flex justify-between items-start">
                                    <div>
                                        <h4 class="font-medium text-blue-900">${vehicle.registration_number}</h4>
                                        <p class="text-sm text-blue-700">${vehicle.make_model || 'No make/model specified'}</p>
                                        <div class="flex gap-4 text-xs text-gray-600 mt-1">
                                            ${vehicle.year ? `<span>Year: ${vehicle.year}</span>` : ''}
                                            ${vehicle.color ? `<span>Color: ${vehicle.color}</span>` : ''}
                                            ${vehicle.owner_name ? `<span>Owner: ${vehicle.owner_name}</span>` : ''}
                                        </div>
                                    </div>
                                    <span class="material-icons text-blue-600">arrow_forward</span>
                                </div>
                            </div>
                        `).join('')}
                    </div>
                `;
            }

            modalHtml += `
                            </div>
                        </div>
                    </div>
                </div>
            `;

            document.body.insertAdjacentHTML('beforeend', modalHtml);
        }

        function selectVehicle(registration, makeModel, year, color) {
            // Populate form fields
            document.getElementById('vehicle_registration').value = registration;
            document.getElementById('vehicle_make_model').value = makeModel;

            // Show selected vehicle info
            const infoDiv = document.getElementById('selectedVehicleInfo');
            const textSpan = document.getElementById('selectedVehicleText');
            textSpan.textContent = `Selected: ${registration} - ${makeModel}`;
            infoDiv.classList.remove('hidden');

            // Close modal
            closeVehicleSelectModal();

            window.showCustomSnackbar(`Vehicle ${registration} selected`, 'success');
        }

        function clearVehicleSelection() {
            document.getElementById('vehicle_registration').value = '';
            document.getElementById('vehicle_make_model').value = '';
            document.getElementById('selectedVehicleInfo').classList.add('hidden');
        }

        function closeVehicleSelectModal() {
            const modal = document.getElementById('vehicleSelectModal');
            if (modal) {
                modal.remove();
            }
        }

        function openQuickAddVehicleModal() {
            const modalHtml = `
                <div id="quickAddVehicleModal" class="fixed inset-0 bg-black bg-opacity-50 z-50">
                    <div class="flex items-center justify-center min-h-screen p-4">
                        <div class="bg-white rounded-lg shadow-lg max-w-md w-full">
                            <div class="p-4 border-b">
                                <div class="flex justify-between items-center">
                                    <h3 class="text-lg font-semibold text-blue-900">Quick Add Vehicle</h3>
                                    <button onclick="closeQuickAddVehicleModal()" class="text-gray-400 hover:text-gray-600">
                                        <span class="material-icons">close</span>
                                    </button>
                                </div>
                            </div>
                            <form id="quickAddVehicleForm" class="p-4 space-y-4">
                                <div>
                                    <label class="block text-sm font-medium text-blue-900 mb-2">Registration Number *</label>
                                    <input type="text" id="quick_registration" required
                                           class="w-full px-3 py-2 border border-blue-200 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 uppercase"
                                           placeholder="e.g., DL01AB1234">
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-blue-900 mb-2">Make & Model</label>
                                    <input type="text" id="quick_make_model"
                                           class="w-full px-3 py-2 border border-blue-200 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"
                                           placeholder="e.g., Toyota Camry 2020">
                                </div>
                                <div class="flex justify-end gap-2 pt-4">
                                    <button type="button" onclick="closeQuickAddVehicleModal()"
                                            class="px-4 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50">
                                        Cancel
                                    </button>
                                    <button type="submit"
                                            class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                                        Add & Select
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            `;

            document.body.insertAdjacentHTML('beforeend', modalHtml);

            // Auto-uppercase registration input
            document.getElementById('quick_registration').addEventListener('input', function() {
                this.value = this.value.toUpperCase();
            });

            // Handle form submission
            document.getElementById('quickAddVehicleForm').addEventListener('submit', async function(e) {
                e.preventDefault();

                const formData = new FormData();
                formData.append('action', 'create');
                formData.append('registration_number', document.getElementById('quick_registration').value);
                formData.append('make_model', document.getElementById('quick_make_model').value);
                formData.append('year', document.getElementById('quick_year').value);
                formData.append('color', document.getElementById('quick_color').value);
                formData.append('csrf_token', '<?php echo generateCSRFToken(); ?>');

                try {
                    const response = await fetch('../api/vehicles_new.php', {
                        method: 'POST',
                        body: formData
                    });

                    const result = await response.json();

                    if (result.success) {
                        // Auto-select the newly created vehicle
                        const registration = document.getElementById('quick_registration').value;
                        const makeModel = document.getElementById('quick_make_model').value;

                        selectVehicle(registration, makeModel,
                                    document.getElementById('quick_year').value,
                                    document.getElementById('quick_color').value);

                        closeQuickAddVehicleModal();
                        window.showCustomSnackbar('Vehicle added and selected successfully!', 'success');
                    } else {
                        window.showCustomSnackbar(result.error || 'Failed to add vehicle', 'error');
                    }
                } catch (error) {
                    console.error('Error adding vehicle:', error);
                    window.showCustomSnackbar('Network error occurred', 'error');
                }
            });
        }

        function closeQuickAddVehicleModal() {
            const modal = document.getElementById('quickAddVehicleModal');
            if (modal) {
                modal.remove();
            }
        }

        // Smart Vehicle Search Functionality
        let searchTimeout;
        let isManualMode = false;

        document.addEventListener('DOMContentLoaded', function() {
            const searchInput = document.getElementById('vehicleSearchInput');
            const dropdown = document.getElementById('vehicleDropdown');
            const loading = document.getElementById('searchLoading');

            if (searchInput) {
                // Real-time search with debouncing
                searchInput.addEventListener('input', function() {
                    const query = this.value.trim();

                    // Clear previous timeout
                    clearTimeout(searchTimeout);

                    if (query.length === 0) {
                        hideDropdown();
                        return;
                    }

                    // Show loading indicator
                    showLoading(true);

                    // Debounced search (300ms delay)
                    searchTimeout = setTimeout(() => {
                        searchVehicles(query);
                    }, 300);
                });

                // Handle keyboard navigation
                searchInput.addEventListener('keydown', function(e) {
                    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                        e.preventDefault();
                        navigateDropdown(e.key === 'ArrowDown' ? 1 : -1);
                    } else if (e.key === 'Enter') {
                        e.preventDefault();
                        selectHighlightedItem();
                    } else if (e.key === 'Escape') {
                        hideDropdown();
                    }
                });

                // Auto-uppercase registration input
                searchInput.addEventListener('input', function() {
                    // Only auto-uppercase if it looks like a registration number (contains letters/numbers)
                    if (/^[A-Za-z0-9\-\s]*$/.test(this.value)) {
                        this.value = this.value.toUpperCase();
                    }
                });
            }

            // Click outside to close dropdown
            document.addEventListener('click', function(e) {
                if (!e.target.closest('#vehicleSearchContainer')) {
                    const dropdown = document.getElementById('vehicleDropdown');
                    if (dropdown) hideDropdown();
                }
            });

            // Auto-uppercase manual registration input
            const manualReg = document.getElementById('manual_registration');
            if (manualReg) {
                manualReg.addEventListener('input', function() {
                    this.value = this.value.toUpperCase();
                });
            }
        });

        async function searchVehicles(query) {
            try {
                const response = await fetch(`../api/vehicles_new.php?action=search&q=${encodeURIComponent(query)}&limit=10`);
                const result = await response.json();

                showLoading(false);

                if (result.success) {
                    if (result.vehicles.length > 0) {
                        displaySearchResults(result.vehicles);
                    } else {
                        // No vehicles found - show "switch to manual entry" option
                        showNoResultsOption(query);
                    }
                } else {
                    console.error('Search error:', result.error);
                    hideDropdown();
                }
            } catch (error) {
                console.error('Search request failed:', error);
                showLoading(false);
                hideDropdown();
            }
        }

        function displaySearchResults(vehicles) {
            const dropdown = document.getElementById('vehicleDropdown');

            let html = '';
            vehicles.forEach((vehicle, index) => {
                html += `
                    <div class="vehicle-item px-3 py-2 hover:bg-blue-50 cursor-pointer border-b border-gray-100 last:border-b-0"
                         onclick="selectVehicleFromSearch('${vehicle.registration_number}', '${vehicle.make_model || ''}')">
                        <div class="font-medium text-blue-900">${vehicle.registration_number}</div>
                        <div class="text-sm text-blue-600">${vehicle.make_model || 'No model specified'}</div>
                    </div>
                `;
            });

            dropdown.innerHTML = html;
            showDropdown();
        }

        function showNoResultsOption(query) {
            const dropdown = document.getElementById('vehicleDropdown');

            dropdown.innerHTML = `
                <div class="px-3 py-4 text-center">
                    <div class="text-gray-600 mb-2">No vehicles found for "${query}"</div>
                    <button type="button" onclick="switchToManualEntry('${query}')"
                            class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg text-sm font-medium">
                        Add as new vehicle
                    </button>
                </div>
            `;

            showDropdown();
        }

        function selectVehicleFromSearch(registration, makeModel) {
            // Update hidden form fields
            document.getElementById('vehicle_registration').value = registration;
            document.getElementById('vehicle_make_model').value = makeModel;

            // Show selected vehicle display
            document.getElementById('selectedVehicleReg').textContent = registration;
            document.getElementById('selectedVehicleModel').textContent = makeModel;
            document.getElementById('selectedVehicleDisplay').classList.remove('hidden');

            // Hide search container
            document.getElementById('vehicleSearchContainer').classList.add('hidden');

            hideDropdown();
        }

        function switchToManualEntry(initialQuery = '') {
            isManualMode = true;

            // Hide search container and dropdown
            document.getElementById('vehicleSearchContainer').classList.add('hidden');
            hideDropdown();

            // Show manual entry container
            document.getElementById('manualEntryContainer').classList.remove('hidden');

            // If there was a search query, try to pre-fill registration field
            if (initialQuery && /^[A-Za-z0-9\-\s]*$/.test(initialQuery)) {
                document.getElementById('manual_registration').value = initialQuery.toUpperCase();
            }

            // Focus on the first manual entry field
            setTimeout(() => {
                const firstField = document.getElementById('manual_registration');
                if (firstField) firstField.focus();
            }, 100);
        }

        function switchToSearchMode() {
            isManualMode = false;

            // Clear manual fields
            document.getElementById('manual_registration').value = '';
            document.getElementById('manual_model').value = '';

            // Hide manual entry container
            document.getElementById('manualEntryContainer').classList.add('hidden');

            // Show search container
            document.getElementById('vehicleSearchContainer').classList.remove('hidden');

            // Focus on search input
            setTimeout(() => {
                const searchInput = document.getElementById('vehicleSearchInput');
                if (searchInput) {
                    searchInput.value = '';
                    searchInput.focus();
                }
            }, 100);
        }

        function clearVehicleSelection() {
            // Clear hidden form fields
            document.getElementById('vehicle_registration').value = '';
            document.getElementById('vehicle_make_model').value = '';

            // Hide selected vehicle display
            document.getElementById('selectedVehicleDisplay').classList.add('hidden');

            // Show search container
            document.getElementById('vehicleSearchContainer').classList.remove('hidden');

            // Clear search input
            document.getElementById('vehicleSearchInput').value = '';

            // Focus on search input
            setTimeout(() => {
                document.getElementById('vehicleSearchInput').focus();
            }, 100);
        }

        function showDropdown() {
            const dropdown = document.getElementById('vehicleDropdown');
            if (dropdown) {
                dropdown.classList.remove('hidden');
            }
        }

        function hideDropdown() {
            const dropdown = document.getElementById('vehicleDropdown');
            if (dropdown) {
                dropdown.classList.add('hidden');
            }
        }

        function showLoading(show) {
            const loading = document.getElementById('searchLoading');
            if (!loading) return;
            if (show) {
                loading.classList.remove('hidden');
            } else {
                loading.classList.add('hidden');
            }
        }

        function navigateDropdown(direction) {
            const dropdown = document.getElementById('vehicleDropdown');
            if (!dropdown) return;
            const items = dropdown.querySelectorAll('.vehicle-item');

            if (items.length === 0) return;

            let currentIndex = -1;
            items.forEach((item, index) => {
                if (item.classList.contains('highlighted')) {
                    item.classList.remove('highlighted', 'bg-blue-100');
                    currentIndex = index;
                }
            });

            const newIndex = Math.max(0, Math.min(items.length - 1, currentIndex + direction));
            items[newIndex].classList.add('highlighted', 'bg-blue-100');
        }

        function selectHighlightedItem() {
            const highlighted = document.querySelector('.vehicle-item.highlighted');
            if (highlighted) {
                highlighted.click();
            }
        }

        // Form submission validation
        document.addEventListener('DOMContentLoaded', function() {
            const form = document.getElementById('requestorQuotationForm');
            if (!form) {
                return;
            }

            const manualRegistrationInput = document.getElementById('manual_registration');
            const manualModelInput = document.getElementById('manual_model');
            const hiddenVehicleReg = document.getElementById('vehicle_registration');
            const hiddenVehicleModel = document.getElementById('vehicle_make_model');

            form.addEventListener('submit', function(e) {
                if (!hiddenVehicleReg) {
                    return;
                }

                if (isManualMode) {
                    const regValue = manualRegistrationInput ? manualRegistrationInput.value.trim() : '';
                    const modelValue = manualModelInput ? manualModelInput.value.trim() : '';

                    if (!regValue || !modelValue) {
                        e.preventDefault();
                        window.showCustomSnackbar('Please fill in both registration number and model', 'error');
                        return;
                    }

                    hiddenVehicleReg.value = regValue;
                    if (hiddenVehicleModel) {
                        hiddenVehicleModel.value = modelValue;
                    }
                } else {
                    const registrationValue = hiddenVehicleReg.value ? hiddenVehicleReg.value.trim() : '';
                    if (!registrationValue) {
                        e.preventDefault();
                        window.showCustomSnackbar('Please select or enter a vehicle', 'error');
                    }
                }
            });
        });
    </script>
</body>
</html>
