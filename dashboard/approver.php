<?php
require_once '../includes/functions.php';

requireRole('approver');

// Handle filters
$status_filter = sanitize($_GET['status'] ?? '');
$priority_filter = sanitize($_GET['priority'] ?? '');

// Get approver's statistics for new quotations system
$pendingResult = $db->fetch("SELECT COUNT(*) as count FROM quotations_new WHERE status = 'sent' AND organization_id = ?", [$_SESSION['organization_id']]);
$approvedResult = $db->fetch("SELECT COUNT(*) as count FROM quotations_new WHERE status = 'approved' AND organization_id = ?", [$_SESSION['organization_id']]);
$rejectedResult = $db->fetch("SELECT COUNT(*) as count FROM quotations_new WHERE status = 'rejected' AND organization_id = ?", [$_SESSION['organization_id']]);
$totalAmountResult = $db->fetch(
    "SELECT COALESCE(SUM(total_amount), 0) as total
     FROM quotations_new
     WHERE status = 'approved' AND organization_id = ?",
    [$_SESSION['organization_id']]
);

$stats = [
    'pending_approvals' => $pendingResult ? $pendingResult['count'] : 0,
    'approved_count' => $approvedResult ? $approvedResult['count'] : 0,
    'rejected_count' => $rejectedResult ? $rejectedResult['count'] : 0,
    'total_amount_approved' => $totalAmountResult ? $totalAmountResult['total'] : 0
];

// Build query conditions for filtered quotations
$conditions = ["q.organization_id = ?"];
$params = [$_SESSION['organization_id']];

// Status filter - default to sent (pending approval) if no filter specified
if ($status_filter) {
    $conditions[] = "q.status = ?";
    $params[] = $status_filter;
} else {
    // Default to pending approval quotations
    $conditions[] = "q.status = 'sent'";
}

if ($priority_filter) {
    $conditions[] = "q.priority = ?";
    $params[] = $priority_filter;
}

$whereClause = 'WHERE ' . implode(' AND ', $conditions);

// Get quotations based on filters
$quotations = $db->fetchAll(
    "SELECT q.*, u.full_name as created_by_name
     FROM quotations_new q
     LEFT JOIN users_new u ON q.created_by = u.id
     {$whereClause}
     ORDER BY q.created_at DESC",
    $params
);

// For backward compatibility, set pendingApprovals to quotations when no status filter
$pendingApprovals = ($status_filter === '' || $status_filter === 'sent') ? $quotations : [];

// Get recent approved/rejected quotations
$recentDecisions = $db->fetchAll(
    "SELECT q.*, u.full_name as created_by_name, a.full_name as approved_by_name
     FROM quotations_new q
     LEFT JOIN users_new u ON q.created_by = u.id
     LEFT JOIN users_new a ON q.approved_by = a.id
     WHERE q.status IN ('approved', 'rejected') AND q.organization_id = ?
     ORDER BY q.updated_at DESC
     LIMIT 10",
    [$_SESSION['organization_id']]
);

// Set page title
$pageTitle = 'Approver Dashboard';
?>

<?php include '../includes/admin_head.php'; ?>
<style>
    /* Hide scrollbar for Chrome, Safari and Opera */
    #previewIframeContainer::-webkit-scrollbar,
    #previewIframeContainer iframe::-webkit-scrollbar {
        display: none;
    }

    /* Hide scrollbar for IE, Edge and Firefox */
    #previewIframeContainer,
    #previewIframeContainer iframe {
        -ms-overflow-style: none;  /* IE and Edge */
        scrollbar-width: none;  /* Firefox */
    }
</style>
<?php include '../includes/admin_sidebar_new.php'; ?>
                <div class="layout-content-container flex flex-col flex-1 overflow-y-auto">
                    <?php include '../includes/admin_header.php'; ?>

                    <!-- Main Content -->
                    <div class="p-6">
                        <div id="mainContent">

                        <!-- Approval Statistics -->
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 mb-6">
                            <div class="bg-white dark:bg-gray-800 rounded-lg p-4 border border-orange-100 dark:border-orange-900 shadow-sm">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-lg bg-orange-100 dark:bg-orange-900 flex items-center justify-center">
                                        <span class="material-icons text-orange-600 dark:text-orange-400 text-lg">pending_actions</span>
                                    </div>
                                    <div>
                                        <p class="text-orange-600 dark:text-orange-400 text-xs font-medium uppercase tracking-wide">Pending</p>
                                        <p class="text-orange-900 dark:text-orange-100 text-xl font-bold"><?php echo $stats['pending_approvals']; ?></p>
                                    </div>
                                </div>
                            </div>

                            <div class="bg-white dark:bg-gray-800 rounded-lg p-4 border border-green-100 dark:border-green-900 shadow-sm">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-lg bg-green-100 dark:bg-green-900 flex items-center justify-center">
                                        <span class="material-icons text-green-600 dark:text-green-400 text-lg">check_circle</span>
                                    </div>
                                    <div>
                                        <p class="text-green-600 dark:text-green-400 text-xs font-medium uppercase tracking-wide">Approved</p>
                                        <p class="text-green-900 dark:text-green-100 text-xl font-bold"><?php echo $stats['approved_count']; ?></p>
                                    </div>
                                </div>
                            </div>

                            <div class="bg-white dark:bg-gray-800 rounded-lg p-4 border border-red-100 dark:border-red-900 shadow-sm">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-lg bg-red-100 dark:bg-red-900 flex items-center justify-center">
                                        <span class="material-icons text-red-600 dark:text-red-400 text-lg">cancel</span>
                                    </div>
                                    <div>
                                        <p class="text-red-600 dark:text-red-400 text-xs font-medium uppercase tracking-wide">Rejected</p>
                                        <p class="text-red-900 dark:text-red-100 text-xl font-bold"><?php echo $stats['rejected_count']; ?></p>
                                    </div>
                                </div>
                            </div>

                            <div class="bg-white dark:bg-gray-800 rounded-lg p-4 border border-purple-100 dark:border-purple-900 shadow-sm">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-lg bg-purple-100 dark:bg-purple-900 flex items-center justify-center">
                                        <span class="material-icons text-purple-600 dark:text-purple-400 text-lg">account_balance_wallet</span>
                                    </div>
                                    <div>
                                        <p class="text-purple-600 dark:text-purple-400 text-xs font-medium uppercase tracking-wide">Total Value</p>
                                        <p class="text-purple-900 dark:text-purple-100 text-xl font-bold"><?php echo formatCurrency($stats['total_amount_approved']); ?></p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Status Filters -->
                        <div class="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-200 dark:border-gray-700 mb-6">
                            <div class="border-b border-gray-200 dark:border-gray-700 p-4">
                                <h3 class="text-lg font-semibold text-gray-900 dark:text-white">Filters</h3>
                            </div>
                            <div class="p-4">
                                <form method="GET" class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                    <div>
                                        <label for="status" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Status</label>
                                        <select id="status" name="status" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500 bg-white dark:bg-gray-700 text-gray-900 dark:text-white">
                                            <option value="">All Statuses</option>
                                            <option value="sent" <?php echo $status_filter === 'sent' ? 'selected' : ''; ?>>Pending Approval</option>
                                            <option value="approved" <?php echo $status_filter === 'approved' ? 'selected' : ''; ?>>Approved</option>
                                            <option value="rejected" <?php echo $status_filter === 'rejected' ? 'selected' : ''; ?>>Rejected</option>
                                        </select>
                                    </div>

                                    <div>
                                        <label for="priority" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Priority</label>
                                        <select id="priority" name="priority" class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-md shadow-sm focus:outline-none focus:ring-blue-500 focus:border-blue-500 bg-white dark:bg-gray-700 text-gray-900 dark:text-white">
                                            <option value="">All Priorities</option>
                                            <option value="low" <?php echo $priority_filter === 'low' ? 'selected' : ''; ?>>Low</option>
                                            <option value="medium" <?php echo $priority_filter === 'medium' ? 'selected' : ''; ?>>Medium</option>
                                            <option value="high" <?php echo $priority_filter === 'high' ? 'selected' : ''; ?>>High</option>
                                            <option value="urgent" <?php echo $priority_filter === 'urgent' ? 'selected' : ''; ?>>Urgent</option>
                                        </select>
                                    </div>

                                    <div class="flex items-end gap-2">
                                        <button type="submit" class="flex-1 inline-flex items-center justify-center px-4 py-2 border border-transparent rounded-md shadow-sm text-sm font-medium text-white bg-blue-600 hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500">
                                            <span class="material-icons text-sm mr-2">search</span>
                                            Apply Filters
                                        </button>
                                        <a href="approver.php" class="inline-flex items-center justify-center px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-md shadow-sm text-sm font-medium text-gray-700 dark:text-gray-200 bg-white dark:bg-gray-700 hover:bg-gray-50 dark:hover:bg-gray-600 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500">
                                            Clear
                                        </a>
                                    </div>
                                </form>
                            </div>
                        </div>

                        <!-- Quotations List -->
                        <div id="quotationsList" class="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-200 dark:border-gray-700 mb-6">
                            <div class="border-b border-gray-200 dark:border-gray-700 p-4 flex justify-between items-center">
                                <h3 class="text-lg font-semibold text-gray-900 dark:text-white">
                                    <?php
                                    $sectionTitle = 'Pending Approvals';
                                    if ($status_filter) {
                                        $statusTitles = [
                                            'sent' => 'Pending Approvals',
                                            'approved' => 'Approved Quotations',
                                            'rejected' => 'Rejected Quotations',
                                            'sent' => 'Sent Quotations',
                                            'repair_in_progress' => 'In Progress Quotations',
                                            'repair_complete' => 'Completed Quotations'
                                        ];
                                        $sectionTitle = $statusTitles[$status_filter] ?? 'Quotations';
                                    }
                                    echo $sectionTitle . ' (' . count($quotations) . ')';
                                    ?>
                                </h3>
                                <?php if (!empty($quotations) && ($status_filter === '' || $status_filter === 'sent')): ?>
                                <div class="flex gap-2">
                                    <button type="button" class="inline-flex items-center px-3 py-2 border border-gray-300 dark:border-gray-600 shadow-sm text-sm leading-4 font-medium rounded-md text-gray-700 dark:text-gray-200 bg-white dark:bg-gray-700 hover:bg-gray-50 dark:hover:bg-gray-600 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500" onclick="toggleBulkActions()">
                                        <span class="material-icons text-sm mr-1">done_all</span>
                                        Bulk Actions
                                    </button>
                                </div>
                                <?php endif; ?>
                            </div>
                            <div class="overflow-x-auto">
                                <?php if (!empty($quotations)): ?>
                                <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                                    <thead class="bg-gray-50 dark:bg-gray-700">
                                        <tr>
                                            <th scope="col" class="px-6 py-3 text-left">
                                                <input type="checkbox" id="selectAll" onchange="toggleSelectAll()" class="rounded border-gray-300 dark:border-gray-600 text-blue-600 focus:ring-blue-500">
                                            </th>
                                            <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">ID</th>
                                            <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">Customer</th>
                                            <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">Vehicle</th>
                                            <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">Amount</th>
                                            <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">Priority</th>
                                            <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">Created</th>
                                            <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-white dark:bg-gray-800 divide-y divide-gray-200 dark:divide-gray-700">
                                        <?php foreach ($quotations as $quotation): ?>
                                        <tr class="hover:bg-gray-50 dark:hover:bg-gray-700">
                                            <td class="px-6 py-4 whitespace-nowrap">
                                                <input type="checkbox" class="approval-checkbox rounded border-gray-300 dark:border-gray-600 text-blue-600 focus:ring-blue-500" value="<?php echo $quotation['id']; ?>">
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900 dark:text-white">
                                                #<?php echo $quotation['quotation_number']; ?>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-gray-200">
                                                <?php echo htmlspecialchars($quotation['customer_name']); ?>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-gray-200">
                                                <?php echo htmlspecialchars($quotation['vehicle_registration']); ?>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900 dark:text-white">
                                                <?php echo formatCurrency($quotation['total_amount']); ?>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap">
                                                <?php
                                                $priorityColors = [
                                                    'low' => 'bg-green-100 text-green-800',
                                                    'medium' => 'bg-yellow-100 text-yellow-800',
                                                    'high' => 'bg-red-100 text-red-800'
                                                ];
                                                $priorityColor = $priorityColors[$quotation['priority']] ?? 'bg-gray-100 text-gray-800';
                                                ?>
                                                <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full <?php echo $priorityColor; ?>">
                                                    <?php echo ucfirst($quotation['priority']); ?>
                                                </span>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">
                                                <?php echo formatDate($quotation['created_at']); ?>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                                <div class="flex space-x-2 items-center">
                                                    <button type="button" class="text-blue-600 hover:text-blue-900 dark:text-blue-400 dark:hover:text-blue-300" onclick="openQuotationPreview(<?php echo (int) $quotation['id']; ?>, <?php echo htmlspecialchars(json_encode($quotation['quotation_number']), ENT_QUOTES, 'UTF-8'); ?>, <?php echo htmlspecialchars(json_encode($quotation['status']), ENT_QUOTES, 'UTF-8'); ?>)" title="View Details">
                                                        <span class="material-icons text-sm">visibility</span>
                                                    </button>
                                                    <?php if ($quotation['status'] === 'sent'): ?>
                                                    <button type="button" class="text-green-600 hover:text-green-900 dark:text-green-400 dark:hover:text-green-300" onclick="processQuotation(<?php echo $quotation['id']; ?>, 'approved')" title="Approve">
                                                        <span class="material-icons text-sm">check</span>
                                                    </button>
                                                    <button type="button" class="text-red-600 hover:text-red-900 dark:text-red-400 dark:hover:text-red-300" onclick="processQuotation(<?php echo $quotation['id']; ?>, 'rejected')" title="Reject">
                                                        <span class="material-icons text-sm">close</span>
                                                    </button>
                                                    <?php else: ?>
                                                    <span class="text-gray-400 text-xs">
                                                        <?php echo ucfirst(str_replace('_', ' ', $quotation['status'])); ?>
                                                    </span>
                                                    <?php endif; ?>
                                                    <div class="relative">
                                                        <button class="text-gray-600 hover:text-gray-800 dark:text-gray-400 dark:hover:text-gray-200 p-1" onclick="toggleApproverActionMenu(<?php echo $quotation['id']; ?>)" title="More Actions">
                                                            <span class="material-icons text-sm">more_vert</span>
                                                        </button>
                                                        <div id="approverActionMenu<?php echo $quotation['id']; ?>" class="hidden absolute right-0 mt-2 w-48 bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-lg shadow-lg z-50">
                                                            <button class="block w-full text-left px-4 py-2 text-sm text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 rounded-t-lg" onclick="viewHistory(<?php echo $quotation['id']; ?>)">
                                                                <span class="material-icons text-sm mr-2">history</span> History
                                                            </button>
                                                        </div>
                                                    </div>
                                                </div>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                                <?php else: ?>
                                <div class="text-center py-12">
                                    <span class="material-icons text-gray-400 dark:text-gray-500 text-6xl mb-4">
                                        <?php echo $status_filter === 'approved' ? 'check_circle' : ($status_filter === 'rejected' ? 'cancel' : 'receipt_long'); ?>
                                    </span>
                                    <h3 class="text-lg font-medium text-gray-900 dark:text-white mb-2">
                                        No <?php echo $sectionTitle; ?> Found
                                    </h3>
                                    <p class="text-gray-500 dark:text-gray-400">
                                        <?php if ($status_filter === '' || $status_filter === 'sent'): ?>
                                            All quotations have been processed.
                                        <?php else: ?>
                                            No quotations match the selected filters.
                                        <?php endif; ?>
                                    </p>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Recent Decisions -->
                        <?php if (!empty($recentDecisions)): ?>
                        <div id="recentDecisions" class="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-200 dark:border-gray-700">
                            <div class="border-b border-gray-200 dark:border-gray-700 p-4 flex justify-between items-center">
                                <h3 class="text-lg font-semibold text-gray-900 dark:text-white">Recent Decisions</h3>
                                <a href="quotation_manager.php?status=approved,rejected" class="inline-flex items-center px-3 py-2 border border-gray-300 dark:border-gray-600 shadow-sm text-sm leading-4 font-medium rounded-md text-gray-700 dark:text-gray-200 bg-white dark:bg-gray-700 hover:bg-gray-50 dark:hover:bg-gray-600">
                                    View All
                                </a>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                                    <thead class="bg-gray-50 dark:bg-gray-700">
                                        <tr>
                                            <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">ID</th>
                                            <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">Customer</th>
                                            <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">Vehicle</th>
                                            <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">Amount</th>
                                            <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">Status</th>
                                            <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-300 uppercase tracking-wider">Decision Date</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-white dark:bg-gray-800 divide-y divide-gray-200 dark:divide-gray-700">
                                        <?php foreach ($recentDecisions as $decision): ?>
                                        <tr class="hover:bg-gray-50 dark:hover:bg-gray-700">
                                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900 dark:text-white">
                                                #<?php echo $decision['quotation_number']; ?>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-gray-200">
                                                <?php echo htmlspecialchars($decision['customer_name']); ?>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-gray-200">
                                                <?php echo htmlspecialchars($decision['vehicle_registration']); ?>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900 dark:text-white">
                                                <?php echo formatCurrency($decision['total_amount']); ?>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap">
                                                <?php
                                                $statusColors = [
                                                    'approved' => 'bg-green-100 text-green-800',
                                                    'rejected' => 'bg-red-100 text-red-800'
                                                ];
                                                $statusColor = $statusColors[$decision['status']] ?? 'bg-gray-100 text-gray-800';
                                                ?>
                                                <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full <?php echo $statusColor; ?>">
                                                    <?php echo ucfirst($decision['status']); ?>
                                                </span>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">
                                                <?php echo formatDate($decision['updated_at']); ?>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        <?php endif; ?>

                        </div>
                        <div id="previewContent" class="hidden" style="position: relative; height: calc(100vh - 140px);">
                            <!-- Floating Action Buttons (Right Side) -->
                            <div class="fixed right-6 top-1/2 transform -translate-y-1/2 flex flex-col gap-3 z-50">
                                <button id="previewApproveBtn" type="button" onclick="processPreviewAction('approved')"
                                        class="inline-flex items-center justify-center w-12 h-12 text-white bg-green-600 hover:bg-green-700 rounded-full shadow-lg transition-all duration-200"
                                        title="Approve">
                                    <span class="material-icons text-sm">check</span>
                                </button>
                                <button id="previewDeclineBtn" type="button" onclick="processPreviewAction('rejected')"
                                        class="inline-flex items-center justify-center w-12 h-12 text-white bg-red-600 hover:bg-red-700 rounded-full shadow-lg transition-all duration-200"
                                        title="Decline">
                                    <span class="material-icons text-sm">close</span>
                                </button>
                                <button type="button" onclick="printPreview()"
                                        class="inline-flex items-center justify-center w-12 h-12 text-blue-700 bg-white dark:bg-gray-700 dark:text-blue-300 border border-blue-200 dark:border-blue-400 rounded-full shadow-lg hover:bg-blue-50 dark:hover:bg-gray-600 transition-all duration-200"
                                        title="Print Preview">
                                    <span class="material-icons text-sm">print</span>
                                </button>
                                <button type="button" onclick="closePreview()"
                                        class="inline-flex items-center justify-center w-12 h-12 text-gray-700 dark:text-gray-200 bg-white dark:bg-gray-700 border border-gray-300 dark:border-gray-600 rounded-full shadow-lg hover:bg-gray-50 dark:hover:bg-gray-600 transition-all duration-200"
                                        title="Back to List">
                                    <span class="material-icons text-sm">arrow_back</span>
                                </button>
                            </div>

                            <div class="bg-white dark:bg-gray-800 rounded-lg shadow-sm border border-gray-200 dark:border-gray-700 h-full overflow-hidden">
                                <div class="relative h-full overflow-hidden">
                                    <div id="previewIframeContainer" class="relative w-full h-full overflow-hidden">
                                        <div class="flex items-center justify-center h-full text-gray-500 bg-gray-50 dark:bg-gray-900 dark:text-gray-400">
                                            <div class="text-center">
                                                <span class="material-icons text-4xl mb-2">description</span>
                                                <p>Select a quotation to preview.</p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <style>
        /* Force dark mode text colors when theme-dark is active */
        .theme-dark .text-orange-900 { color: rgb(254, 243, 235) !important; }
        .theme-dark .text-green-900 { color: rgb(240, 253, 244) !important; }
        .theme-dark .text-red-900 { color: rgb(254, 242, 242) !important; }
        .theme-dark .text-purple-900 { color: rgb(250, 245, 255) !important; }
        .theme-dark .text-gray-900 { color: rgb(255, 255, 255) !important; }
        .theme-dark .text-gray-600 { color: rgb(209, 213, 219) !important; }
        .theme-dark .text-gray-500 { color: rgb(156, 163, 175) !important; }
    </style>

    <script>
        // Ensure Tailwind dark mode works by syncing with theme-dark class
        function syncTailwindDarkMode() {
            if (document.documentElement.classList.contains('theme-dark')) {
                document.documentElement.classList.add('dark');
            } else {
                document.documentElement.classList.remove('dark');
            }
        }

        // Run on page load
        document.addEventListener('DOMContentLoaded', syncTailwindDarkMode);

        // Also run whenever theme changes
        document.addEventListener('themeChanged', syncTailwindDarkMode);

        // Run immediately
        syncTailwindDarkMode();


        function toggleSelectAll() {
            const selectAll = document.getElementById('selectAll');
            const checkboxes = document.querySelectorAll('.approval-checkbox');

            checkboxes.forEach(checkbox => {
                checkbox.checked = selectAll.checked;
            });
        }

        function toggleBulkActions() {
            const selectedIds = getSelectedApprovals();
            if (selectedIds.length === 0) {
                alert('Please select at least one quotation first.');
                return;
            }

            const action = confirm('Approve selected quotations? Click Cancel to reject them instead.');
            if (action === null) return; // User clicked Cancel on first dialog

            const status = action ? 'approved' : 'rejected';
            bulkProcessQuotations(selectedIds, status);
        }

        function getSelectedApprovals() {
            const checkboxes = document.querySelectorAll('.approval-checkbox:checked');
            return Array.from(checkboxes).map(cb => cb.value);
        }

        let currentPreviewQuotationId = null;

        function openQuotationPreview(quotationId, quotationNumber, status) {
            currentPreviewQuotationId = quotationId;

            const mainContent = document.getElementById('mainContent');
            const previewContent = document.getElementById('previewContent');

            if (mainContent) {
                mainContent.classList.add('hidden');
            }

            if (previewContent) {
                previewContent.classList.remove('hidden');
            }

            updatePreviewHeader(quotationNumber, status);
            loadPreviewIframe(quotationId, quotationNumber);
        }

        function updatePreviewHeader(quotationNumber, status) {
            const titleEl = document.getElementById('previewTitle');
            if (titleEl) {
                titleEl.textContent = `Quotation #${quotationNumber}`;
            }

            const statusBadge = document.getElementById('previewStatusBadge');
            if (statusBadge) {
                const baseClasses = 'inline-flex items-center px-3 py-1 text-xs font-semibold rounded-full';
                const colors = {
                    sent: 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900 dark:text-yellow-200',
                    approved: 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-200',
                    rejected: 'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-200',
                    repair_in_progress: 'bg-blue-100 text-blue-800 dark:bg-blue-900 dark:text-blue-200',
                    repair_complete: 'bg-purple-100 text-purple-800 dark:bg-purple-900 dark:text-purple-200',
                    bill_generated: 'bg-teal-100 text-teal-800 dark:bg-teal-900 dark:text-teal-200',
                    paid: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900 dark:text-emerald-200'
                };

                statusBadge.className = `${baseClasses} ${colors[status] || 'bg-gray-200 text-gray-700 dark:bg-gray-800 dark:text-gray-200'}`;
                statusBadge.textContent = formatStatus(status);
            }

            setPreviewActionState(status);
        }

        function formatStatus(value) {
            return value.replace(/_/g, ' ').replace(/\b\w/g, char => char.toUpperCase());
        }

        function setPreviewActionState(status) {
            const approveBtn = document.getElementById('previewApproveBtn');
            const declineBtn = document.getElementById('previewDeclineBtn');
            const isPending = status === 'sent';

            [approveBtn, declineBtn].forEach(btn => {
                if (!btn) return;
                btn.disabled = !isPending;
                btn.classList.toggle('opacity-50', !isPending);
                btn.classList.toggle('cursor-not-allowed', !isPending);
            });
        }

        function loadPreviewIframe(quotationId, quotationNumber) {
            const iframeContainer = document.getElementById('previewIframeContainer');
            if (!iframeContainer) {
                return;
            }

            iframeContainer.innerHTML = '';

            const loader = document.createElement('div');
            loader.className = 'absolute inset-0 flex items-center justify-center text-gray-500 bg-gray-50 dark:bg-gray-900 dark:text-gray-400';
            loader.innerHTML = `<div class="text-center"><div class="inline-block animate-spin rounded-full h-8 w-8 border-b-2 border-blue-600 mb-2"></div><p>Loading preview...</p></div>`;
            iframeContainer.appendChild(loader);

            const iframe = document.createElement('iframe');
            iframe.className = 'w-full h-full border-0 hidden';
            iframe.title = `Quotation ${quotationNumber} preview`;

            // Detect current theme
            const isDark = document.documentElement.classList.contains('theme-dark') ||
                          document.documentElement.classList.contains('dark');
            const theme = isDark ? 'dark' : 'light';

            // Banner logic is now handled by the API based on status
            iframe.src = `../api/quotation_creator.php?action=view_quotation_pdf&id=${quotationId}&theme=${theme}`;
            iframe.addEventListener('load', () => {
                loader.remove();
                iframe.classList.remove('hidden');
            });

            iframeContainer.appendChild(iframe);
        }

        function closePreview() {
            const mainContent = document.getElementById('mainContent');
            const previewContent = document.getElementById('previewContent');

            if (mainContent) {
                mainContent.classList.remove('hidden');
            }

            if (previewContent) {
                previewContent.classList.add('hidden');
            }

            resetPreviewContainer();
            currentPreviewQuotationId = null;
        }

        function resetPreviewContainer() {
            const iframeContainer = document.getElementById('previewIframeContainer');
            if (!iframeContainer) {
                return;
            }

            iframeContainer.innerHTML = `
                <div class="flex items-center justify-center h-full text-gray-500 bg-gray-50 dark:bg-gray-900 dark:text-gray-400">
                    <div class="text-center">
                        <span class="material-icons text-4xl mb-2">description</span>
                        <p>Select a quotation to preview.</p>
                    </div>
                </div>
            `;
        }

        function printPreview() {
            const iframe = document.querySelector('#previewIframeContainer iframe');
            if (iframe && iframe.contentWindow) {
                iframe.contentWindow.focus();
                iframe.contentWindow.print();
            }
        }

        function processPreviewAction(status) {
            if (!currentPreviewQuotationId) {
                return;
            }

            processQuotation(currentPreviewQuotationId, status);
        }
        function processQuotation(quotationId, status) {
            const action = status === 'approved' ? 'approve' : 'reject';

            // For rejection, show modal to get rejection reason
            if (status === 'rejected') {
                showRejectionReasonModal(quotationId);
                return;
            }

            // For approval, just confirm
            if (!confirm(`Are you sure you want to ${action} this quotation?`)) {
                return;
            }

            // Process single quotation
            const formData = new FormData();
            formData.append('action', 'update_status');
            formData.append('quotation_id', quotationId);
            formData.append('status', status);
            formData.append('csrf_token', '<?php echo generateCSRFToken(); ?>');

            fetch('../api/quotations_new.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    location.reload();
                } else {
                    alert(data.error || 'Failed to process quotation');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Network error occurred');
            });
        }

        function showRejectionReasonModal(quotationId) {
            // Create modal HTML
            const modalHTML = `
                <div id="rejectionReasonModal" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
                    <div class="bg-white dark:bg-gray-800 rounded-lg p-6 max-w-md w-full mx-4">
                        <h3 class="text-lg font-semibold text-gray-900 dark:text-white mb-4">Rejection Reason Required</h3>
                        <p class="text-sm text-gray-600 dark:text-gray-400 mb-4">Please provide a reason for rejecting this quotation:</p>
                        <textarea
                            id="rejectionReasonInput"
                            rows="4"
                            class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-md focus:outline-none focus:ring-2 focus:ring-red-500 dark:bg-gray-700 dark:text-white"
                            placeholder="Enter rejection reason..."
                        ></textarea>
                        <div id="rejectionReasonError" class="text-red-600 text-sm mt-2 hidden">Rejection reason is required</div>
                        <div class="flex justify-end gap-3 mt-6">
                            <button
                                onclick="closeRejectionReasonModal()"
                                class="px-4 py-2 text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 rounded-md">
                                Cancel
                            </button>
                            <button
                                onclick="submitRejection(${quotationId})"
                                class="px-4 py-2 bg-red-600 text-white hover:bg-red-700 rounded-md">
                                Reject Quotation
                            </button>
                        </div>
                    </div>
                </div>
            `;

            document.body.insertAdjacentHTML('beforeend', modalHTML);
            document.getElementById('rejectionReasonInput').focus();
        }

        function closeRejectionReasonModal() {
            const modal = document.getElementById('rejectionReasonModal');
            if (modal) {
                modal.remove();
            }
        }

        function submitRejection(quotationId) {
            const reasonInput = document.getElementById('rejectionReasonInput');
            const errorDiv = document.getElementById('rejectionReasonError');
            const rejectionReason = reasonInput.value.trim();

            // Validate rejection reason
            if (!rejectionReason) {
                errorDiv.classList.remove('hidden');
                reasonInput.focus();
                return;
            }

            errorDiv.classList.add('hidden');

            // Submit rejection with reason
            const formData = new FormData();
            formData.append('action', 'update_status');
            formData.append('quotation_id', quotationId);
            formData.append('status', 'rejected');
            formData.append('rejection_reason', rejectionReason);
            formData.append('csrf_token', '<?php echo generateCSRFToken(); ?>');

            fetch('../api/quotations_new.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    closeRejectionReasonModal();
                    location.reload();
                } else {
                    alert(data.error || 'Failed to reject quotation');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Network error occurred');
            });
        }

        function bulkProcessQuotations(quotationIds, status) {
            const action = status === 'approved' ? 'approve' : 'reject';

            // For bulk rejection, show modal to get rejection reason
            if (status === 'rejected') {
                showBulkRejectionReasonModal(quotationIds);
                return;
            }

            // For approval, just confirm
            if (!confirm(`Are you sure you want to ${action} ${quotationIds.length} quotation(s)?`)) {
                return;
            }

            const formData = new FormData();
            formData.append('action', 'bulk_update_status');
            formData.append('quotation_ids', JSON.stringify(quotationIds));
            formData.append('status', status);
            formData.append('csrf_token', '<?php echo generateCSRFToken(); ?>');

            fetch('../api/quotations_new.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert(`Successfully ${status} ${quotationIds.length} quotation(s)`);
                    location.reload();
                } else {
                    alert(data.error || 'Failed to process quotations');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Network error occurred');
            });
        }

        function showBulkRejectionReasonModal(quotationIds) {
            // Create modal HTML
            const modalHTML = `
                <div id="bulkRejectionReasonModal" class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50">
                    <div class="bg-white dark:bg-gray-800 rounded-lg p-6 max-w-md w-full mx-4">
                        <h3 class="text-lg font-semibold text-gray-900 dark:text-white mb-4">Rejection Reason Required</h3>
                        <p class="text-sm text-gray-600 dark:text-gray-400 mb-4">Please provide a reason for rejecting ${quotationIds.length} quotation(s):</p>
                        <textarea
                            id="bulkRejectionReasonInput"
                            rows="4"
                            class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-md focus:outline-none focus:ring-2 focus:ring-red-500 dark:bg-gray-700 dark:text-white"
                            placeholder="Enter rejection reason..."
                        ></textarea>
                        <div id="bulkRejectionReasonError" class="text-red-600 text-sm mt-2 hidden">Rejection reason is required</div>
                        <div class="flex justify-end gap-3 mt-6">
                            <button
                                onclick="closeBulkRejectionReasonModal()"
                                class="px-4 py-2 text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 rounded-md">
                                Cancel
                            </button>
                            <button
                                onclick="submitBulkRejection(${JSON.stringify(quotationIds)})"
                                class="px-4 py-2 bg-red-600 text-white hover:bg-red-700 rounded-md">
                                Reject ${quotationIds.length} Quotation(s)
                            </button>
                        </div>
                    </div>
                </div>
            `;

            document.body.insertAdjacentHTML('beforeend', modalHTML);
            document.getElementById('bulkRejectionReasonInput').focus();
        }

        function closeBulkRejectionReasonModal() {
            const modal = document.getElementById('bulkRejectionReasonModal');
            if (modal) {
                modal.remove();
            }
        }

        function submitBulkRejection(quotationIds) {
            const reasonInput = document.getElementById('bulkRejectionReasonInput');
            const errorDiv = document.getElementById('bulkRejectionReasonError');
            const rejectionReason = reasonInput.value.trim();

            // Validate rejection reason
            if (!rejectionReason) {
                errorDiv.classList.remove('hidden');
                reasonInput.focus();
                return;
            }

            errorDiv.classList.add('hidden');

            // Submit bulk rejection with reason
            const formData = new FormData();
            formData.append('action', 'bulk_update_status');
            formData.append('quotation_ids', JSON.stringify(quotationIds));
            formData.append('status', 'rejected');
            formData.append('rejection_reason', rejectionReason);
            formData.append('csrf_token', '<?php echo generateCSRFToken(); ?>');

            fetch('../api/quotations_new.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    closeBulkRejectionReasonModal();
                    alert(`Successfully rejected ${quotationIds.length} quotation(s)`);
                    location.reload();
                } else {
                    alert(data.error || 'Failed to reject quotations');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Network error occurred');
            });
        }

        // Listen for theme changes and reload iframe if preview is open
        document.addEventListener('themeChanged', function() {
            if (currentPreviewQuotationId) {
                const iframe = document.querySelector('#previewIframeContainer iframe');
                if (iframe) {
                    // Detect new theme
                    const isDark = document.documentElement.classList.contains('theme-dark') ||
                                  document.documentElement.classList.contains('dark');
                    const theme = isDark ? 'dark' : 'light';

                    // Update iframe src with new theme
                    const currentSrc = iframe.src;
                    const url = new URL(currentSrc);
                    url.searchParams.set('theme', theme);
                    iframe.src = url.toString();
                }
            }
        });

        // Toggle action menu dropdown
        function toggleApproverActionMenu(id) {
            const menu = document.getElementById(`approverActionMenu${id}`);
            const allMenus = document.querySelectorAll('[id^="approverActionMenu"]');

            // Close all other menus
            allMenus.forEach(m => {
                if (m !== menu) {
                    m.classList.add('hidden');
                }
            });

            // Toggle current menu
            menu.classList.toggle('hidden');
        }

        // View quotation history
        function viewHistory(id) {
            window.location.href = `quotation_history.php?id=${id}`;
        }

        // Close menus when clicking outside
        document.addEventListener('click', function(event) {
            if (!event.target.closest('.relative')) {
                const allMenus = document.querySelectorAll('[id^="approverActionMenu"]');
                allMenus.forEach(menu => {
                    menu.classList.add('hidden');
                });
            }
        });
    </script>
</body>
</html>

