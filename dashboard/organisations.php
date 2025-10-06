<?php
require_once '../includes/functions.php';

requireRole('admin');

// Handle pagination
$page = (int)($_GET['page'] ?? 1);
$limit = ITEMS_PER_PAGE;
$offset = ($page - 1) * $limit;

// Handle filters
$search = sanitize($_GET['search'] ?? '');

// Build query conditions - exclude Om Engineers (id = 15)
$conditions = ["o.id != 15"];
$params = [];

if ($search) {
    $conditions[] = "(o.name LIKE ? OR o.email LIKE ? OR o.phone LIKE ? OR o.gstin LIKE ?)";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
}

$whereClause = 'WHERE ' . implode(' AND ', $conditions);

// Get total count
$totalResult = $db->fetch(
    "SELECT COUNT(*) as count FROM organizations_new o {$whereClause}",
    $params
);
$totalOrgs = $totalResult ? $totalResult['count'] : 0;

// Get organizations with pagination
$orgsResult = $db->fetchAll(
    "SELECT o.*,
            (SELECT COUNT(*) FROM users_new WHERE organization_id = o.id) as user_count,
            (SELECT COUNT(*) FROM quotations_new WHERE organization_id = o.id) as quotation_count,
            (SELECT COUNT(*) FROM vehicles_new WHERE organization_id = o.id) as vehicle_count
     FROM organizations_new o
     {$whereClause}
     ORDER BY o.created_at DESC
     LIMIT {$limit} OFFSET {$offset}",
    $params
);
$organizations = $orgsResult ?: [];

$pagination = paginate($page, $totalOrgs, $limit);

// Get organization statistics
$totalOrgsStatsResult = $db->fetch("SELECT COUNT(*) as count FROM organizations_new WHERE id != 15");
$activeOrgsResult = $db->fetch("SELECT COUNT(*) as count FROM organizations_new WHERE id != 15 AND is_active = 1");
$inactiveOrgsResult = $db->fetch("SELECT COUNT(*) as count FROM organizations_new WHERE id != 15 AND is_active = 0");

$totalOrgsStats = $totalOrgsStatsResult ? $totalOrgsStatsResult['count'] : 0;
$activeOrgs = $activeOrgsResult ? $activeOrgsResult['count'] : 0;
$inactiveOrgs = $inactiveOrgsResult ? $inactiveOrgsResult['count'] : 0;

$pageTitle = 'Organisation Management';
include '../includes/admin_head.php';
?>
<?php include '../includes/admin_sidebar_new.php'; ?>
                <div class="layout-content-container flex flex-col flex-1 overflow-y-auto">
                    <?php include '../includes/admin_header.php'; ?>

                    <!-- Main Content -->
                    <div class="p-6">
                        <!-- Organization Statistics -->
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
                            <div class="bg-white rounded-lg p-4 border border-blue-100 shadow-sm">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-lg bg-blue-100 flex items-center justify-center">
                                        <span class="material-icons text-blue-600 text-lg">business</span>
                                    </div>
                                    <div>
                                        <p class="text-blue-600 text-xs font-medium uppercase tracking-wide">Total Organisations</p>
                                        <p class="text-blue-900 text-xl font-bold"><?php echo $totalOrgsStats; ?></p>
                                    </div>
                                </div>
                            </div>

                            <div class="bg-white rounded-lg p-4 border border-green-100 shadow-sm">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-lg bg-green-100 flex items-center justify-center">
                                        <span class="material-icons text-green-600 text-lg">check_circle</span>
                                    </div>
                                    <div>
                                        <p class="text-green-600 text-xs font-medium uppercase tracking-wide">Active</p>
                                        <p class="text-green-900 text-xl font-bold"><?php echo $activeOrgs; ?></p>
                                    </div>
                                </div>
                            </div>

                            <div class="bg-white rounded-lg p-4 border border-red-100 shadow-sm">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-lg bg-red-100 flex items-center justify-center">
                                        <span class="material-icons text-red-600 text-lg">block</span>
                                    </div>
                                    <div>
                                        <p class="text-red-600 text-xs font-medium uppercase tracking-wide">Inactive</p>
                                        <p class="text-red-900 text-xl font-bold"><?php echo $inactiveOrgs; ?></p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Filters and Actions -->
                        <div class="bg-white rounded-lg border border-blue-100 shadow-sm mb-6">
                            <div class="p-4 border-b border-blue-100">
                                <div class="flex justify-between items-center">
                                    <h2 class="text-blue-900 text-lg font-semibold">Filters</h2>
                                    <button type="button" onclick="openCreateModal()" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg font-medium flex items-center gap-2">
                                        <span class="material-icons text-sm">add_business</span>
                                        Add Organisation
                                    </button>
                                </div>
                            </div>

                            <!-- Filters -->
                            <div class="p-4 bg-gray-50">
                                <form method="GET" action="" class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                    <div>
                                        <label for="search" class="block text-sm font-medium text-blue-900 mb-2">Search</label>
                                        <input type="text" id="search" name="search" value="<?php echo htmlspecialchars($search); ?>"
                                               placeholder="Search organisations..."
                                               class="w-full px-3 py-2 border border-blue-200 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                                    </div>
                                    <div class="flex items-end gap-2">
                                        <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg font-medium flex items-center gap-2">
                                            <span class="material-icons text-sm">search</span>
                                            Search
                                        </button>
                                        <a href="organisations.php" class="border border-blue-200 hover:bg-blue-50 text-blue-700 px-4 py-2 rounded-lg font-medium">Clear</a>
                                    </div>
                                </form>
                            </div>
                        </div>

                        <!-- Organizations Table -->
                        <div class="bg-white rounded-lg border border-blue-100 shadow-sm">
                            <div class="overflow-x-auto">
                                <table class="w-full">
                                    <thead class="bg-blue-50">
                                        <tr>
                                            <th class="text-left px-4 py-3 text-blue-900 font-medium text-sm">ID</th>
                                            <th class="text-left px-4 py-3 text-blue-900 font-medium text-sm">Name</th>
                                            <th class="text-left px-4 py-3 text-blue-900 font-medium text-sm">Email</th>
                                            <th class="text-left px-4 py-3 text-blue-900 font-medium text-sm">Phone</th>
                                            <th class="text-left px-4 py-3 text-blue-900 font-medium text-sm">GSTIN</th>
                                            <th class="text-left px-4 py-3 text-blue-900 font-medium text-sm">Users</th>
                                            <th class="text-left px-4 py-3 text-blue-900 font-medium text-sm">Vehicles</th>
                                            <th class="text-left px-4 py-3 text-blue-900 font-medium text-sm">Quotations</th>
                                            <th class="text-left px-4 py-3 text-blue-900 font-medium text-sm">Status</th>
                                            <th class="text-left px-4 py-3 text-blue-900 font-medium text-sm">Created</th>
                                            <th class="text-left px-4 py-3 text-blue-900 font-medium text-sm">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($organizations)): ?>
                                        <tr>
                                            <td colspan="11" class="px-4 py-8 text-center text-blue-500">
                                                No organisations found.
                                            </td>
                                        </tr>
                                        <?php else: ?>
                                        <?php foreach ($organizations as $org): ?>
                                        <tr class="border-t border-blue-100 hover:bg-blue-50 transition-colors">
                                            <td class="px-4 py-3 text-blue-900 text-sm"><?php echo $org['id']; ?></td>
                                            <td class="px-4 py-3 text-blue-900 text-sm font-medium"><?php echo htmlspecialchars($org['name']); ?></td>
                                            <td class="px-4 py-3 text-blue-600 text-sm"><?php echo htmlspecialchars($org['email'] ?? '-'); ?></td>
                                            <td class="px-4 py-3 text-blue-900 text-sm"><?php echo htmlspecialchars($org['phone'] ?? '-'); ?></td>
                                            <td class="px-4 py-3 text-blue-900 text-sm"><?php echo htmlspecialchars($org['gstin'] ?? '-'); ?></td>
                                            <td class="px-4 py-3 text-blue-900 text-sm">
                                                <span class="bg-purple-100 text-purple-800 px-2 py-1 rounded-full text-xs font-medium">
                                                    <?php echo $org['user_count']; ?>
                                                </span>
                                            </td>
                                            <td class="px-4 py-3 text-blue-900 text-sm">
                                                <span class="bg-blue-100 text-blue-800 px-2 py-1 rounded-full text-xs font-medium">
                                                    <?php echo $org['vehicle_count']; ?>
                                                </span>
                                            </td>
                                            <td class="px-4 py-3 text-blue-900 text-sm">
                                                <span class="bg-green-100 text-green-800 px-2 py-1 rounded-full text-xs font-medium">
                                                    <?php echo $org['quotation_count']; ?>
                                                </span>
                                            </td>
                                            <td class="px-4 py-3">
                                                <?php if ($org['is_active']): ?>
                                                    <span class="bg-green-100 text-green-800 px-2 py-1 rounded-full text-xs font-medium">Active</span>
                                                <?php else: ?>
                                                    <span class="bg-red-100 text-red-800 px-2 py-1 rounded-full text-xs font-medium">Inactive</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="px-4 py-3 text-blue-600 text-sm"><?php echo formatDate($org['created_at'], 'd/m/Y'); ?></td>
                                            <td class="px-4 py-3">
                                                <div class="flex gap-2">
                                                    <button onclick='openEditModal(<?php echo json_encode($org); ?>)'
                                                            class="text-blue-600 hover:text-blue-800" title="Edit">
                                                        <span class="material-icons text-lg">edit</span>
                                                    </button>
                                                    <button onclick="confirmDelete(<?php echo $org['id']; ?>, '<?php echo htmlspecialchars(addslashes($org['name'])); ?>')"
                                                            class="text-red-600 hover:text-red-800" title="Delete">
                                                        <span class="material-icons text-lg">delete</span>
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>

                            <!-- Pagination -->
                            <?php if ($totalOrgs > $limit): ?>
                            <div class="border-t border-blue-100 px-4 py-3 flex items-center justify-between">
                                <div class="text-sm text-blue-600">
                                    Showing <?php echo min($offset + 1, $totalOrgs); ?> to <?php echo min($offset + $limit, $totalOrgs); ?> of <?php echo $totalOrgs; ?> organisations
                                </div>
                                <div class="flex gap-2">
                                    <?php if ($page > 1): ?>
                                    <a href="?page=<?php echo $page - 1; ?><?php echo $search ? '&search=' . urlencode($search) : ''; ?>"
                                       class="px-3 py-2 border border-blue-200 rounded-lg text-blue-700 hover:bg-blue-50">
                                        Previous
                                    </a>
                                    <?php endif; ?>

                                    <?php if ($page < $pagination['total_pages']): ?>
                                    <a href="?page=<?php echo $page + 1; ?><?php echo $search ? '&search=' . urlencode($search) : ''; ?>"
                                       class="px-3 py-2 border border-blue-200 rounded-lg text-blue-700 hover:bg-blue-50">
                                        Next
                                    </a>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Create/Edit Organization Modal -->
    <div id="orgModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden flex items-center justify-center">
        <div class="bg-white rounded-lg w-full max-w-2xl mx-4 max-h-[90vh] overflow-y-auto">
            <div class="p-6 border-b border-blue-100">
                <div class="flex justify-between items-center">
                    <h3 id="modalTitle" class="text-xl font-semibold text-blue-900">Add Organisation</h3>
                    <button type="button" onclick="closeModal()" class="text-blue-400 hover:text-blue-600">
                        <span class="material-icons">close</span>
                    </button>
                </div>
            </div>

            <form id="orgForm" class="p-6">
                <input type="hidden" id="org_id" name="org_id">

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                    <div>
                        <label for="name" class="block text-sm font-medium text-blue-900 mb-2">
                            Organisation Name <span class="text-red-500">*</span>
                        </label>
                        <input type="text" id="name" name="name" required
                               class="w-full px-3 py-2 border border-blue-200 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                    </div>

                    <div>
                        <label for="email" class="block text-sm font-medium text-blue-900 mb-2">Email</label>
                        <input type="email" id="email" name="email"
                               class="w-full px-3 py-2 border border-blue-200 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                    <div>
                        <label for="phone" class="block text-sm font-medium text-blue-900 mb-2">Phone</label>
                        <input type="text" id="phone" name="phone"
                               class="w-full px-3 py-2 border border-blue-200 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                    </div>

                    <div>
                        <label for="gstin" class="block text-sm font-medium text-blue-900 mb-2">GSTIN</label>
                        <input type="text" id="gstin" name="gstin" maxlength="15"
                               class="w-full px-3 py-2 border border-blue-200 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                    </div>
                </div>

                <div class="mb-4">
                    <label for="address" class="block text-sm font-medium text-blue-900 mb-2">Address</label>
                    <textarea id="address" name="address" rows="3"
                              class="w-full px-3 py-2 border border-blue-200 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500"></textarea>
                </div>

                <div class="mb-4">
                    <label class="flex items-center">
                        <input type="checkbox" id="is_active" name="is_active" value="1" checked
                               class="w-4 h-4 text-blue-600 border-blue-300 rounded focus:ring-blue-500">
                        <span class="ml-2 text-sm font-medium text-blue-900">Active</span>
                    </label>
                </div>

                <div class="flex justify-end gap-2 pt-4 border-t border-blue-100">
                    <button type="button" onclick="closeModal()"
                            class="px-4 py-2 border border-blue-200 text-blue-700 rounded-lg hover:bg-blue-50">
                        Cancel
                    </button>
                    <button type="submit"
                            class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
                        Save Organisation
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openCreateModal() {
            document.getElementById('modalTitle').textContent = 'Add Organisation';
            document.getElementById('orgForm').reset();
            document.getElementById('org_id').value = '';
            document.getElementById('is_active').checked = true;
            document.getElementById('orgModal').classList.remove('hidden');
        }

        function openEditModal(org) {
            document.getElementById('modalTitle').textContent = 'Edit Organisation';
            document.getElementById('org_id').value = org.id;
            document.getElementById('name').value = org.name;
            document.getElementById('email').value = org.email || '';
            document.getElementById('phone').value = org.phone || '';
            document.getElementById('gstin').value = org.gstin || '';
            document.getElementById('address').value = org.address || '';
            document.getElementById('is_active').checked = org.is_active == 1;
            document.getElementById('orgModal').classList.remove('hidden');
        }

        function closeModal() {
            document.getElementById('orgModal').classList.add('hidden');
        }

        function confirmDelete(orgId, orgName) {
            if (confirm(`Are you sure you want to delete "${orgName}"?\n\nThis will permanently delete:\n• All users in this organisation\n• All vehicles\n• All quotations\n• All related data\n\nThis action cannot be undone!`)) {
                deleteOrganisation(orgId);
            }
        }

        function deleteOrganisation(orgId) {
            fetch('../api/organisation_api.php?action=delete&id=' + orgId, {
                method: 'GET'
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert(data.message);
                    location.reload();
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('An error occurred while deleting the organisation.');
            });
        }

        document.getElementById('orgForm').addEventListener('submit', function(e) {
            e.preventDefault();

            const formData = new FormData(this);
            const orgId = document.getElementById('org_id').value;
            const action = orgId ? 'update' : 'create';

            fetch('../api/organisation_api.php?action=' + action, {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert(data.message);
                    location.reload();
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('An error occurred while saving the organisation.');
            });
        });

        // Close modal on escape key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeModal();
            }
        });
    </script>

<?php include '../includes/admin_footer.php'; ?>
