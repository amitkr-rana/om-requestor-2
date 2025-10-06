<?php
require_once '../includes/functions.php';

requireLogin();

// Get optional quotation ID from URL (if navigating from specific quotation)
$highlight_quotation_id = isset($_GET['id']) ? (int)$_GET['id'] : null;

// Handle pagination and filters
$page = (int)($_GET['page'] ?? 1);
$limit = 20;
$offset = ($page - 1) * $limit;

$search = sanitize($_GET['search'] ?? '');
$date_from = sanitize($_GET['date_from'] ?? '');
$date_to = sanitize($_GET['date_to'] ?? '');

// Build query conditions
$conditions = [];
$params = [];

// Organization filtering based on user role
if ($_SESSION['role'] === 'requestor') {
    // Requestors see only their own quotations
    $conditions[] = "q.created_by = ? AND q.organization_id = ?";
    $params[] = $_SESSION['user_id'];
    $params[] = $_SESSION['organization_id'];
} else {
    // Admin/approver see all quotations in their organization
    $conditions[] = "q.organization_id = ?";
    $params[] = $_SESSION['organization_id'];
}

if ($search) {
    $conditions[] = "(q.quotation_number LIKE ? OR q.customer_name LIKE ? OR q.vehicle_registration LIKE ?)";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
}

if ($date_from) {
    $conditions[] = "DATE(q.created_at) >= ?";
    $params[] = $date_from;
}

if ($date_to) {
    $conditions[] = "DATE(q.created_at) <= ?";
    $params[] = $date_to;
}

$whereClause = !empty($conditions) ? 'WHERE ' . implode(' AND ', $conditions) : '';

// Get total count for pagination
$totalResult = $db->fetch(
    "SELECT COUNT(*) as count FROM quotations_new q {$whereClause}",
    $params
);
$totalQuotations = $totalResult ? $totalResult['count'] : 0;

// Get quotations with pagination
$quotations = $db->fetchAll(
    "SELECT q.*, u.full_name as created_by_name
     FROM quotations_new q
     LEFT JOIN users_new u ON q.created_by = u.id
     {$whereClause}
     ORDER BY q.created_at DESC
     LIMIT {$limit} OFFSET {$offset}",
    $params
);

$pagination = paginate($page, $totalQuotations, $limit);

// Set page title
$pageTitle = 'Quotation History';
?>

<?php include '../includes/admin_head.php'; ?>
<style>
    .accordion-item {
        transition: all 0.3s ease;
    }
    .accordion-content {
        max-height: 0;
        overflow: hidden;
        transition: max-height 0.3s ease;
    }
    .accordion-content.active {
        max-height: 2000px;
    }
    .timeline-item {
        position: relative;
        padding-left: 40px;
        padding-bottom: 20px;
    }
    .timeline-item::before {
        content: '';
        position: absolute;
        left: 12px;
        top: 30px;
        bottom: 0;
        width: 2px;
        background: #e5e7eb;
    }
    .timeline-item:last-child::before {
        display: none;
    }
    .timeline-icon {
        position: absolute;
        left: 0;
        top: 0;
        width: 28px;
        height: 28px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        background: white;
        border: 2px solid;
    }
    .theme-dark .timeline-item::before {
        background: #4b5563;
    }
    .theme-dark .timeline-icon {
        background: #374151;
    }

    /* Override Tailwind dark mode backgrounds and borders */
    .theme-dark .bg-white { background-color: #1f2937 !important; }
    .theme-dark .bg-gray-50 { background-color: #111827 !important; }
    .theme-dark .bg-gray-100 { background-color: #374151 !important; }
    .theme-dark .border-gray-200 { border-color: #374151 !important; }
    .theme-dark .text-gray-900 { color: #ffffff !important; }
    .theme-dark .text-gray-600 { color: #9ca3af !important; }
    .theme-dark .text-gray-500 { color: #6b7280 !important; }
    .theme-dark .text-gray-400 { color: #6b7280 !important; }
    .theme-dark .text-gray-700 { color: #d1d5db !important; }
    .theme-dark .text-red-600 { color: #f87171 !important; }
    .theme-dark .text-green-600 { color: #34d399 !important; }

    /* Force white text in dark mode - AGGRESSIVE */
    .theme-dark .accordion-item *,
    .theme-dark .timeline-item * {
        color: #ffffff !important;
    }

    /* Exceptions - keep these with their special colors */
    .theme-dark .material-icons {
        color: inherit !important;
    }

    /* Disable hover background effect in dark mode */
    .theme-dark .accordion-item > div:first-child:hover {
        background-color: transparent !important;
    }

    /* Fix Clear button visibility in dark mode */
    .theme-dark a.bg-gray-200 {
        background-color: #4b5563 !important;
        color: #ffffff !important;
    }
    .theme-dark a.bg-gray-200:hover {
        background-color: #374151 !important;
    }

    .theme-dark span[class*="bg-yellow"],
    .theme-dark span[class*="bg-blue"],
    .theme-dark span[class*="bg-green"],
    .theme-dark span[class*="bg-red"],
    .theme-dark span[class*="bg-purple"],
    .theme-dark span[class*="bg-teal"],
    .theme-dark span[class*="bg-indigo"],
    .theme-dark span[class*="bg-gray"] {
        color: inherit !important;
    }

    /* Status badge styles - Light mode */
    .status-badge-pending { background: #fef3c7; color: #92400e; border-color: #fbbf24; }
    .status-badge-sent { background: #dbeafe; color: #1e40af; border-color: #60a5fa; }
    .status-badge-approved { background: #d1fae5; color: #065f46; border-color: #34d399; }
    .status-badge-rejected { background: #fee2e2; color: #991b1b; border-color: #f87171; }
    .status-badge-repair-in-progress { background: #e9d5ff; color: #6b21a8; border-color: #a78bfa; }
    .status-badge-repair-complete { background: #ccfbf1; color: #115e59; border-color: #5eead4; }
    .status-badge-bill-generated { background: #e0e7ff; color: #3730a3; border-color: #818cf8; }
    .status-badge-paid { background: #d1fae5; color: #065f46; border-color: #34d399; }
    .status-badge-cancelled { background: #f3f4f6; color: #1f2937; border-color: #9ca3af; }
    .status-badge-default { background: #f3f4f6; color: #1f2937; border-color: #9ca3af; }

    /* Status badge styles - Dark mode */
    .theme-dark .status-badge-pending { background: #78350f !important; color: #fef3c7 !important; border-color: #f59e0b !important; }
    .theme-dark .status-badge-sent { background: #1e3a8a !important; color: #dbeafe !important; border-color: #3b82f6 !important; }
    .theme-dark .status-badge-approved { background: #064e3b !important; color: #d1fae5 !important; border-color: #10b981 !important; }
    .theme-dark .status-badge-rejected { background: #7f1d1d !important; color: #fee2e2 !important; border-color: #dc2626 !important; }
    .theme-dark .status-badge-repair-in-progress { background: #581c87 !important; color: #e9d5ff !important; border-color: #9333ea !important; }
    .theme-dark .status-badge-repair-complete { background: #134e4a !important; color: #ccfbf1 !important; border-color: #14b8a6 !important; }
    .theme-dark .status-badge-bill-generated { background: #312e81 !important; color: #e0e7ff !important; border-color: #6366f1 !important; }
    .theme-dark .status-badge-paid { background: #064e3b !important; color: #d1fae5 !important; border-color: #10b981 !important; }
    .theme-dark .status-badge-cancelled { background: #374151 !important; color: #f3f4f6 !important; border-color: #6b7280 !important; }
    .theme-dark .status-badge-default { background: #374151 !important; color: #f3f4f6 !important; border-color: #6b7280 !important; }

    /* Action badge styles - Light mode */
    .action-badge-created { background: #d1fae5; color: #065f46; border-color: #34d399; }
    .action-badge-updated { background: #dbeafe; color: #1e40af; border-color: #60a5fa; }
    .action-badge-approved { background: #d1fae5; color: #065f46; border-color: #34d399; }
    .action-badge-rejected { background: #fee2e2; color: #991b1b; border-color: #f87171; }
    .action-badge-assigned { background: #e9d5ff; color: #6b21a8; border-color: #a78bfa; }
    .action-badge-completed { background: #d1fae5; color: #065f46; border-color: #34d399; }
    .action-badge-billed { background: #e0e7ff; color: #3730a3; border-color: #818cf8; }
    .action-badge-paid { background: #d1fae5; color: #065f46; border-color: #34d399; }
    .action-badge-cancelled { background: #f3f4f6; color: #1f2937; border-color: #9ca3af; }
    .action-badge-default { background: #dbeafe; color: #1e40af; border-color: #60a5fa; }

    /* Action badge styles - Dark mode */
    .theme-dark .action-badge-created { background: #064e3b !important; color: #d1fae5 !important; border-color: #10b981 !important; }
    .theme-dark .action-badge-updated { background: #1e3a8a !important; color: #dbeafe !important; border-color: #3b82f6 !important; }
    .theme-dark .action-badge-approved { background: #064e3b !important; color: #d1fae5 !important; border-color: #10b981 !important; }
    .theme-dark .action-badge-rejected { background: #7f1d1d !important; color: #fee2e2 !important; border-color: #dc2626 !important; }
    .theme-dark .action-badge-assigned { background: #581c87 !important; color: #e9d5ff !important; border-color: #9333ea !important; }
    .theme-dark .action-badge-completed { background: #064e3b !important; color: #d1fae5 !important; border-color: #10b981 !important; }
    .theme-dark .action-badge-billed { background: #312e81 !important; color: #e0e7ff !important; border-color: #6366f1 !important; }
    .theme-dark .action-badge-paid { background: #064e3b !important; color: #d1fae5 !important; border-color: #10b981 !important; }
    .theme-dark .action-badge-cancelled { background: #374151 !important; color: #f3f4f6 !important; border-color: #6b7280 !important; }
    .theme-dark .action-badge-default { background: #1e3a8a !important; color: #dbeafe !important; border-color: #3b82f6 !important; }
</style>
<?php include '../includes/admin_sidebar_new.php'; ?>
                <div class="layout-content-container flex flex-col flex-1 overflow-y-auto">
                    <?php include '../includes/admin_header.php'; ?>

                    <!-- Main Content -->
                    <div class="p-6">

                        <!-- Search and Filters -->
                        <div class="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-200 dark:border-gray-700 p-4 mb-6">
                            <form method="GET" action="" class="grid grid-cols-1 md:grid-cols-4 gap-4">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Search</label>
                                    <input type="text" name="search" value="<?php echo htmlspecialchars($search); ?>" placeholder="Quotation #, Customer, Vehicle..." class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-md bg-white dark:bg-gray-700 text-gray-900 dark:text-white placeholder-gray-400 dark:placeholder-gray-500">
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">From Date</label>
                                    <input type="date" name="date_from" value="<?php echo htmlspecialchars($date_from); ?>" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-md bg-white dark:bg-gray-700 text-gray-900 dark:text-white [color-scheme:light] dark:[color-scheme:dark]">
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">To Date</label>
                                    <input type="date" name="date_to" value="<?php echo htmlspecialchars($date_to); ?>" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-md bg-white dark:bg-gray-700 text-gray-900 dark:text-white [color-scheme:light] dark:[color-scheme:dark]">
                                </div>
                                <div class="flex items-end gap-2">
                                    <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700">
                                        <span class="material-icons text-sm mr-1">search</span> Search
                                    </button>
                                    <a href="quotation_history.php" class="px-4 py-2 bg-gray-200 dark:bg-gray-600 text-gray-700 dark:text-white rounded-md hover:bg-gray-300 dark:hover:bg-gray-500">
                                        Clear
                                    </a>
                                </div>
                            </form>
                        </div>

                        <!-- Action Buttons -->
                        <div class="mb-4 flex gap-2">
                            <button onclick="expandAll()" class="px-4 py-2 bg-blue-100 dark:bg-blue-900 text-blue-700 dark:text-blue-300 rounded-md hover:bg-blue-200 dark:hover:bg-blue-800 text-sm">
                                <span class="material-icons text-sm mr-1">unfold_more</span> Expand All
                            </button>
                            <button onclick="collapseAll()" class="px-4 py-2 bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 rounded-md hover:bg-gray-200 dark:hover:bg-gray-600 text-sm">
                                <span class="material-icons text-sm mr-1">unfold_less</span> Collapse All
                            </button>
                        </div>

                        <!-- Quotations Accordion List -->
                        <div class="space-y-3">
                            <?php if (empty($quotations)): ?>
                                <div class="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-200 dark:border-gray-700 p-8 text-center">
                                    <span class="material-icons text-6xl text-gray-300 dark:text-gray-600 mb-4">history</span>
                                    <p class="text-gray-500 dark:text-gray-400">No quotations found</p>
                                </div>
                            <?php else: ?>
                                <?php foreach ($quotations as $quotation): ?>
                                    <div class="accordion-item bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-200 dark:border-gray-700"
                                         id="accordion-<?php echo $quotation['id']; ?>"
                                         data-quotation-id="<?php echo $quotation['id']; ?>">
                                        <!-- Accordion Header -->
                                        <div class="p-4 cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-700 flex items-center justify-between"
                                             onclick="toggleAccordion(<?php echo $quotation['id']; ?>)">
                                            <div class="flex-1 grid grid-cols-1 md:grid-cols-5 gap-4">
                                                <div>
                                                    <div class="text-xs text-gray-500 dark:text-gray-400 uppercase tracking-wide mb-1">Quotation</div>
                                                    <div class="font-semibold text-gray-900 dark:text-white"><?php echo htmlspecialchars($quotation['quotation_number']); ?></div>
                                                </div>
                                                <div>
                                                    <div class="text-xs text-gray-500 dark:text-gray-400 uppercase tracking-wide mb-1">Customer</div>
                                                    <div class="text-gray-900 dark:text-white"><?php echo htmlspecialchars($quotation['customer_name']); ?></div>
                                                </div>
                                                <div>
                                                    <div class="text-xs text-gray-500 dark:text-gray-400 uppercase tracking-wide mb-1">Vehicle</div>
                                                    <div class="text-gray-900 dark:text-white"><?php echo htmlspecialchars($quotation['vehicle_registration']); ?></div>
                                                </div>
                                                <div>
                                                    <div class="text-xs text-gray-500 dark:text-gray-400 uppercase tracking-wide mb-1">Current Status</div>
                                                    <div>
                                                        <?php echo getStatusBadge($quotation['status']); ?>
                                                    </div>
                                                </div>
                                                <div>
                                                    <div class="text-xs text-gray-500 dark:text-gray-400 uppercase tracking-wide mb-1">Created</div>
                                                    <div class="text-gray-900 dark:text-white"><?php echo formatDate($quotation['created_at']); ?></div>
                                                </div>
                                            </div>
                                            <div class="ml-4">
                                                <span class="material-icons accordion-arrow transition-transform text-gray-400 dark:text-gray-500">expand_more</span>
                                            </div>
                                        </div>

                                        <!-- Accordion Content (Timeline) -->
                                        <div class="accordion-content" id="content-<?php echo $quotation['id']; ?>">
                                            <div class="p-4 border-t border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900">
                                                <div class="loading-indicator text-center py-8">
                                                    <span class="material-icons animate-spin text-blue-600 text-4xl">refresh</span>
                                                    <p class="text-gray-500 dark:text-gray-400 mt-2">Loading history...</p>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>

                        <!-- Pagination -->
                        <?php if ($pagination['total_pages'] > 1): ?>
                            <div class="mt-6 flex justify-between items-center bg-white dark:bg-gray-800 p-4 rounded-lg border border-gray-200 dark:border-gray-700">
                                <div class="text-sm text-gray-600 dark:text-gray-400">
                                    Showing <?php echo $pagination['showing_from']; ?>-<?php echo $pagination['showing_to']; ?> of <?php echo $totalQuotations; ?> quotations
                                </div>
                                <div class="flex gap-2">
                                    <?php if ($page > 1): ?>
                                        <a href="?page=<?php echo $page - 1; ?><?php echo $search ? '&search=' . urlencode($search) : ''; ?><?php echo $date_from ? '&date_from=' . urlencode($date_from) : ''; ?><?php echo $date_to ? '&date_to=' . urlencode($date_to) : ''; ?>"
                                           class="px-3 py-1 bg-blue-600 text-white rounded hover:bg-blue-700">Previous</a>
                                    <?php endif; ?>

                                    <?php for ($i = 1; $i <= $pagination['total_pages']; $i++): ?>
                                        <?php if ($i == $page): ?>
                                            <span class="px-3 py-1 bg-blue-600 text-white rounded"><?php echo $i; ?></span>
                                        <?php elseif ($i == 1 || $i == $pagination['total_pages'] || abs($i - $page) <= 2): ?>
                                            <a href="?page=<?php echo $i; ?><?php echo $search ? '&search=' . urlencode($search) : ''; ?><?php echo $date_from ? '&date_from=' . urlencode($date_from) : ''; ?><?php echo $date_to ? '&date_to=' . urlencode($date_to) : ''; ?>"
                                               class="px-3 py-1 bg-gray-200 dark:bg-gray-700 text-gray-700 dark:text-gray-300 rounded hover:bg-gray-300 dark:hover:bg-gray-600"><?php echo $i; ?></a>
                                        <?php elseif (abs($i - $page) == 3): ?>
                                            <span class="px-3 py-1 text-gray-500 dark:text-gray-400">...</span>
                                        <?php endif; ?>
                                    <?php endfor; ?>

                                    <?php if ($page < $pagination['total_pages']): ?>
                                        <a href="?page=<?php echo $page + 1; ?><?php echo $search ? '&search=' . urlencode($search) : ''; ?><?php echo $date_from ? '&date_from=' . urlencode($date_from) : ''; ?><?php echo $date_to ? '&date_to=' . urlencode($date_to) : ''; ?>"
                                           class="px-3 py-1 bg-blue-600 text-white rounded hover:bg-blue-700">Next</a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endif; ?>

                    </div>
                </div>
            </div>
        </div>
    </div>

<script>
// Track loaded quotations to avoid refetching
const loadedQuotations = new Set();
const highlightId = <?php echo $highlight_quotation_id ? $highlight_quotation_id : 'null'; ?>;

// Toggle accordion
async function toggleAccordion(quotationId) {
    const content = document.getElementById(`content-${quotationId}`);
    const arrow = document.querySelector(`#accordion-${quotationId} .accordion-arrow`);

    // Check if already open
    const isOpen = content.classList.contains('active');

    if (isOpen) {
        // Close it
        content.classList.remove('active');
        arrow.style.transform = 'rotate(0deg)';
    } else {
        // Open it
        content.classList.add('active');
        arrow.style.transform = 'rotate(180deg)';

        // Load history if not already loaded
        if (!loadedQuotations.has(quotationId)) {
            await loadHistory(quotationId);
        }
    }
}

// Load history via AJAX
async function loadHistory(quotationId) {
    try {
        const response = await fetch('../api/quotations_new.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: new URLSearchParams({
                action: 'get_history',
                quotation_id: quotationId,
                csrf_token: '<?php echo generateCSRFToken(); ?>'
            })
        });

        const result = await response.json();
        if (result.success) {
            loadedQuotations.add(quotationId);
            renderHistory(quotationId, result.history, result.status_log);
        } else {
            showError(quotationId, result.error || 'Failed to load history');
        }
    } catch (error) {
        showError(quotationId, 'Network error. Please try again.');
    }
}

// Render history timeline
function renderHistory(quotationId, history, statusLog) {
    const content = document.getElementById(`content-${quotationId}`);

    // Combine and sort all changes by date
    const allChanges = [];

    // Add status changes (excluding null -> pending which we'll merge with creation)
    statusLog.forEach(change => {
        if (change.from_status !== null || change.to_status !== 'pending') {
            allChanges.push({
                type: 'status',
                timestamp: change.created_at,
                data: change
            });
        }
    });

    // Add field changes (excluding status_changed since we show it from quotation_status_log)
    history.forEach(change => {
        if (change.action !== 'status_changed' && change.action !== 'resent') {
            allChanges.push({
                type: 'field',
                timestamp: change.created_at,
                data: change
            });
        }
    });

    // Sort by timestamp (newest first)
    allChanges.sort((a, b) => new Date(b.timestamp) - new Date(a.timestamp));

    if (allChanges.length === 0) {
        content.innerHTML = `
            <div class="p-4 border-t border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900">
                <p class="text-center text-gray-500 dark:text-gray-400 py-4">No history available for this quotation</p>
            </div>
        `;
        return;
    }

    let html = `
        <div class="p-6 border-t border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900">
            <h4 class="font-semibold text-gray-900 dark:text-white mb-4 flex items-center">
                <span class="material-icons text-blue-600 dark:text-blue-400 mr-2">timeline</span>
                Change History
            </h4>
            <div class="timeline">
    `;

    allChanges.forEach((change, index) => {
        if (change.type === 'status') {
            html += renderStatusChange(change.data);
        } else {
            html += renderFieldChange(change.data);
        }
    });

    html += `
            </div>
        </div>
    `;

    content.innerHTML = html;
}

// Render status change item
function renderStatusChange(change) {
    const statusColors = {
        'pending': 'status-badge-pending',
        'sent': 'status-badge-sent',
        'approved': 'status-badge-approved',
        'rejected': 'status-badge-rejected',
        'repair_in_progress': 'status-badge-repair-in-progress',
        'repair_complete': 'status-badge-repair-complete',
        'bill_generated': 'status-badge-bill-generated',
        'paid': 'status-badge-paid',
        'cancelled': 'status-badge-cancelled'
    };

    const iconClass = statusColors[change.to_status] || 'status-badge-default';

    return `
        <div class="timeline-item">
            <div class="timeline-icon ${iconClass}">
                <span class="material-icons text-sm">swap_horiz</span>
            </div>
            <div class="bg-white dark:bg-gray-800 rounded-lg p-4 shadow-sm border border-gray-200 dark:border-gray-700">
                <div class="flex justify-between items-start mb-2">
                    <div class="flex-1">
                        <div class="font-medium text-gray-900 dark:text-white">Status Changed</div>
                        <div class="text-sm text-gray-600 dark:text-gray-400 mt-1">
                            <span class="inline-block px-2 py-1 rounded text-xs ${statusColors[change.from_status] || 'status-badge-default'}">${formatStatus(change.from_status)}</span>
                            <span class="material-icons text-xs mx-1 text-gray-600 dark:text-gray-400">arrow_forward</span>
                            <span class="inline-block px-2 py-1 rounded text-xs ${statusColors[change.to_status] || 'status-badge-default'}">${formatStatus(change.to_status)}</span>
                        </div>
                    </div>
                </div>
                <div class="text-xs text-gray-500 dark:text-gray-400 flex items-center gap-4">
                    <span class="flex items-center"><span class="material-icons text-xs mr-1">person</span>${change.changed_by_name}</span>
                    <span class="flex items-center"><span class="material-icons text-xs mr-1">access_time</span>${formatTimestamp(change.created_at)}</span>
                </div>
                ${change.notes ? `<div class="mt-2 text-sm text-gray-700 dark:text-gray-300 bg-gray-50 dark:bg-gray-900 p-2 rounded">${change.notes}</div>` : ''}
            </div>
        </div>
    `;
}

// Render field change item
function renderFieldChange(change) {
    const actionIcons = {
        'created': 'add_circle',
        'updated': 'edit',
        'status_changed': 'swap_horiz',
        'approved': 'check_circle',
        'rejected': 'cancel',
        'assigned': 'person_add',
        'completed': 'done',
        'billed': 'receipt',
        'paid': 'payment',
        'cancelled': 'block'
    };

    const actionColors = {
        'created': 'action-badge-created',
        'updated': 'action-badge-updated',
        'approved': 'action-badge-approved',
        'rejected': 'action-badge-rejected',
        'assigned': 'action-badge-assigned',
        'completed': 'action-badge-completed',
        'billed': 'action-badge-billed',
        'paid': 'action-badge-paid',
        'cancelled': 'action-badge-cancelled'
    };

    const icon = actionIcons[change.action] || 'change_circle';
    const iconClass = actionColors[change.action] || 'action-badge-default';

    let changeDescription = '';
    if (change.action === 'created') {
        // For created action, show Pending status badge
        changeDescription = `
            <div class="text-sm text-gray-600 dark:text-gray-400 mt-1">
                <span class="inline-block px-2 py-1 rounded text-xs status-badge-pending">Pending</span>
            </div>
        `;
    } else if (change.field_name && change.old_value && change.new_value) {
        changeDescription = `
            <div class="mt-2 text-sm text-gray-700 dark:text-gray-300">
                <span class="font-medium">${formatFieldName(change.field_name)}:</span>
                <span class="line-through text-red-600 dark:text-red-400">${change.old_value}</span>
                <span class="material-icons text-xs mx-1 text-gray-600 dark:text-gray-400">arrow_forward</span>
                <span class="text-green-600 dark:text-green-400">${change.new_value}</span>
            </div>
        `;
    }

    return `
        <div class="timeline-item">
            <div class="timeline-icon ${iconClass}">
                <span class="material-icons text-sm">${icon}</span>
            </div>
            <div class="bg-white dark:bg-gray-800 rounded-lg p-4 shadow-sm border border-gray-200 dark:border-gray-700">
                <div class="flex justify-between items-start mb-2">
                    <div class="flex-1">
                        <div class="font-medium text-gray-900 dark:text-white">${formatAction(change.action)}</div>
                        ${changeDescription}
                    </div>
                </div>
                <div class="text-xs text-gray-500 dark:text-gray-400 flex items-center gap-4">
                    <span class="flex items-center"><span class="material-icons text-xs mr-1">person</span>${change.changed_by_name}</span>
                    <span class="flex items-center"><span class="material-icons text-xs mr-1">access_time</span>${formatTimestamp(change.created_at)}</span>
                </div>
                ${change.change_reason ? `<div class="mt-2 text-sm text-gray-700 dark:text-gray-300 bg-gray-50 dark:bg-gray-900 p-2 rounded">${change.change_reason}</div>` : ''}
            </div>
        </div>
    `;
}

// Utility functions
function formatStatus(status) {
    const statusMap = {
        'pending': 'Pending',
        'sent': 'Sent for Approval',
        'approved': 'Approved',
        'rejected': 'Rejected',
        'repair_in_progress': 'Repair In Progress',
        'repair_complete': 'Repair Complete',
        'bill_generated': 'Bill Generated',
        'paid': 'Paid',
        'cancelled': 'Cancelled'
    };
    return statusMap[status] || status;
}

function formatAction(action) {
    const actionMap = {
        'created': 'Quotation Created',
        'updated': 'Information Updated',
        'status_changed': 'Status Changed',
        'approved': 'Approved',
        'rejected': 'Rejected',
        'assigned': 'Technician Assigned',
        'completed': 'Completed',
        'billed': 'Bill Generated',
        'paid': 'Payment Recorded',
        'cancelled': 'Cancelled'
    };
    return actionMap[action] || action;
}

function formatFieldName(fieldName) {
    return fieldName.replace(/_/g, ' ').replace(/\b\w/g, l => l.toUpperCase());
}

function formatTimestamp(timestamp) {
    const date = new Date(timestamp);
    const now = new Date();
    const diff = now - date;
    const seconds = Math.floor(diff / 1000);
    const minutes = Math.floor(seconds / 60);
    const hours = Math.floor(minutes / 60);
    const days = Math.floor(hours / 24);

    if (seconds < 60) return 'Just now';
    if (minutes < 60) return `${minutes} min ago`;
    if (hours < 24) return `${hours} hours ago`;
    if (days < 7) return `${days} days ago`;

    return date.toLocaleDateString() + ' ' + date.toLocaleTimeString([], {hour: '2-digit', minute:'2-digit'});
}

function showError(quotationId, message) {
    const content = document.getElementById(`content-${quotationId}`);
    content.innerHTML = `
        <div class="p-4 border-t border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900">
            <div class="text-center text-red-600 dark:text-red-400 py-4">
                <span class="material-icons text-4xl mb-2">error</span>
                <p>${message}</p>
            </div>
        </div>
    `;
}

// Expand all accordions
function expandAll() {
    const accordions = document.querySelectorAll('.accordion-item');
    accordions.forEach(item => {
        const id = item.dataset.quotationId;
        const content = document.getElementById(`content-${id}`);
        const arrow = item.querySelector('.accordion-arrow');

        if (!content.classList.contains('active')) {
            content.classList.add('active');
            arrow.style.transform = 'rotate(180deg)';

            if (!loadedQuotations.has(parseInt(id))) {
                loadHistory(parseInt(id));
            }
        }
    });
}

// Collapse all accordions
function collapseAll() {
    const accordions = document.querySelectorAll('.accordion-item');
    accordions.forEach(item => {
        const id = item.dataset.quotationId;
        const content = document.getElementById(`content-${id}`);
        const arrow = item.querySelector('.accordion-arrow');

        content.classList.remove('active');
        arrow.style.transform = 'rotate(0deg)';
    });
}

// Auto-expand if coming from a specific quotation
if (highlightId) {
    setTimeout(() => {
        toggleAccordion(highlightId);
        document.getElementById(`accordion-${highlightId}`).scrollIntoView({ behavior: 'smooth', block: 'center' });
    }, 500);
}
</script>

</body>
</html>
