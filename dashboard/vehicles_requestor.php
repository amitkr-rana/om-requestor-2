<?php
require_once '../includes/functions.php';

requireLogin();

// Handle pagination
$page = (int)($_GET['page'] ?? 1);
$limit = 10;
$offset = ($page - 1) * $limit;

// Handle filters
$search = sanitize($_GET['search'] ?? '');

// Get organization name
$orgResult = $db->fetch("SELECT name FROM organizations_new WHERE id = ?", [$_SESSION['organization_id']]);
$organizationName = $orgResult ? $orgResult['name'] : 'Organization';

$pageTitle = 'Vehicle Management';
include '../includes/admin_head.php';
?>
<?php include '../includes/admin_sidebar_new.php'; ?>
                <div class="layout-content-container flex flex-col flex-1 overflow-y-auto">
                    <?php include '../includes/admin_header.php'; ?>

                    <!-- Main Content -->
                    <div class="p-6">
                        <!-- Vehicle Stats -->
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
                            <div class="bg-white rounded-lg p-4 border border-blue-100 shadow-sm">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-lg bg-blue-100 flex items-center justify-center">
                                        <span class="material-icons text-blue-600 text-lg">directions_car</span>
                                    </div>
                                    <div>
                                        <p class="text-blue-600 text-xs font-medium uppercase tracking-wide">Total Vehicles</p>
                                        <p id="totalVehicles" class="text-blue-900 text-xl font-bold">-</p>
                                    </div>
                                </div>
                            </div>
                            <div class="bg-white rounded-lg p-4 border border-blue-100 shadow-sm">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-lg bg-green-100 flex items-center justify-center">
                                        <span class="material-icons text-green-600 text-lg">verified</span>
                                    </div>
                                    <div>
                                        <p class="text-green-600 text-xs font-medium uppercase tracking-wide">Active Vehicles</p>
                                        <p id="activeVehicles" class="text-green-900 text-xl font-bold">-</p>
                                    </div>
                                </div>
                            </div>
                            <div class="bg-white rounded-lg p-4 border border-blue-100 shadow-sm">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-lg bg-purple-100 flex items-center justify-center">
                                        <span class="material-icons text-purple-600 text-lg">schedule</span>
                                    </div>
                                    <div>
                                        <p class="text-purple-600 text-xs font-medium uppercase tracking-wide">Recent Additions</p>
                                        <p id="recentVehicles" class="text-purple-900 text-xl font-bold">-</p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Filters and Actions -->
                        <div class="bg-white rounded-lg border border-blue-100 shadow-sm mb-6">
                            <div class="p-4 border-b border-blue-100">
                                <div class="flex justify-between items-center">
                                    <h2 class="text-blue-900 text-lg font-semibold">Vehicle Management</h2>
                                    <button type="button" onclick="openCreateModal()" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg font-medium flex items-center gap-2">
                                        <span class="material-icons text-sm">add</span>
                                        Add Vehicle
                                    </button>
                                </div>
                            </div>

                            <!-- Search and Filters -->
                            <div class="p-4 bg-gray-50">
                                <div class="flex gap-4 items-end">
                                    <div class="flex-1">
                                        <label for="searchInput" class="block text-sm font-medium text-blue-900 mb-2">Search Vehicles</label>
                                        <input type="text" id="searchInput" placeholder="Search by registration or model..."
                                               class="w-full px-3 py-2 border border-blue-200 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                                    </div>
                                    <button type="button" onclick="searchVehicles()" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg font-medium flex items-center gap-2">
                                        <span class="material-icons text-sm">search</span>
                                        Search
                                    </button>
                                    <button type="button" onclick="clearSearch()" class="border border-blue-200 hover:bg-blue-50 text-blue-700 px-4 py-2 rounded-lg font-medium">Clear</button>
                                </div>
                            </div>
                        </div>

                        <!-- Vehicles Table -->
                        <div class="bg-white rounded-lg border border-blue-100 shadow-sm">
                            <div class="overflow-x-auto">
                                <table class="w-full">
                                    <thead class="bg-blue-50">
                                        <tr>
                                            <th class="px-6 py-3 text-left text-blue-900 text-sm font-semibold">Registration Number</th>
                                            <th class="px-6 py-3 text-left text-blue-900 text-sm font-semibold">Model</th>
                                            <th class="px-6 py-3 text-left text-blue-900 text-sm font-semibold">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody id="vehiclesTableBody" class="divide-y divide-blue-100">
                                        <!-- Vehicles will be loaded here -->
                                    </tbody>
                                </table>
                            </div>

                            <!-- Pagination -->
                            <div id="paginationContainer" class="p-6 border-t border-blue-100">
                                <!-- Pagination will be loaded here -->
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Create Vehicle Modal -->
    <div id="createVehicleModal" class="fixed inset-0 bg-black bg-opacity-50 hidden z-50">
        <div class="flex items-center justify-center min-h-screen p-4">
            <div class="bg-white rounded-lg shadow-lg max-w-lg w-full">
                <div class="p-6">
                    <div class="flex justify-between items-center mb-4">
                        <h3 class="text-lg font-semibold text-blue-900">Add New Vehicle</h3>
                        <button onclick="closeCreateModal()" class="text-gray-400 hover:text-gray-600">
                            <span class="material-icons">close</span>
                        </button>
                    </div>
                    <form id="createVehicleForm">
                        <div class="grid grid-cols-1 gap-4 mb-4">
                            <div>
                                <label for="registration_number" class="block text-sm font-medium text-blue-900 mb-2">Registration Number *</label>
                                <input type="text" id="registration_number" name="registration_number" required
                                       placeholder="e.g., DL01AB1234"
                                       class="w-full px-3 py-2 border border-blue-200 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 uppercase">
                            </div>
                            <div>
                                <label for="make_model" class="block text-sm font-medium text-blue-900 mb-2">Model *</label>
                                <input type="text" id="make_model" name="make_model" required
                                       placeholder="e.g., Toyota Camry"
                                       class="w-full px-3 py-2 border border-blue-200 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            </div>
                        </div>
                        <div class="flex justify-end gap-2">
                            <button type="button" onclick="closeCreateModal()" class="px-4 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50 transition-colors">
                                Cancel
                            </button>
                            <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors">
                                Add Vehicle
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Edit Vehicle Modal -->
    <div id="editVehicleModal" class="fixed inset-0 bg-black bg-opacity-50 hidden z-50">
        <div class="flex items-center justify-center min-h-screen p-4">
            <div class="bg-white rounded-lg shadow-lg max-w-lg w-full">
                <div class="p-6">
                    <div class="flex justify-between items-center mb-4">
                        <h3 class="text-lg font-semibold text-blue-900">Edit Vehicle</h3>
                        <button onclick="closeEditModal()" class="text-gray-400 hover:text-gray-600">
                            <span class="material-icons">close</span>
                        </button>
                    </div>
                    <form id="editVehicleForm">
                        <input type="hidden" id="edit_vehicle_id" name="vehicle_id">
                        <div class="grid grid-cols-1 gap-4 mb-4">
                            <div>
                                <label for="edit_registration_number" class="block text-sm font-medium text-blue-900 mb-2">Registration Number *</label>
                                <input type="text" id="edit_registration_number" name="registration_number" required
                                       placeholder="e.g., DL01AB1234"
                                       class="w-full px-3 py-2 border border-blue-200 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 uppercase">
                            </div>
                            <div>
                                <label for="edit_make_model" class="block text-sm font-medium text-blue-900 mb-2">Model *</label>
                                <input type="text" id="edit_make_model" name="make_model" required
                                       placeholder="e.g., Toyota Camry"
                                       class="w-full px-3 py-2 border border-blue-200 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                            </div>
                        </div>
                        <div class="flex justify-end gap-2">
                            <button type="button" onclick="closeEditModal()" class="px-4 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50 transition-colors">
                                Cancel
                            </button>
                            <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors">
                                Update Vehicle
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script>
        let currentPage = 1;
        let currentSearch = '';

        // Initialize page
        document.addEventListener('DOMContentLoaded', function() {
            loadVehicles();
            setupSearchListener();
        });

        function setupSearchListener() {
            const searchInput = document.getElementById('searchInput');
            searchInput.addEventListener('keypress', function(e) {
                if (e.key === 'Enter') {
                    searchVehicles();
                }
            });
        }

        async function loadVehicles(page = 1, search = '') {
            try {
                const params = new URLSearchParams({
                    action: 'list',
                    page: page,
                    limit: 10,
                    search: search
                });

                const response = await fetch(`../api/vehicles_new.php?${params}`);
                const result = await response.json();

                if (result.success) {
                    displayVehicles(result.vehicles);
                    displayPagination(result.pagination);
                    updateStats(result.vehicles, result.pagination.total);
                } else {
                    showError(result.error || 'Failed to load vehicles');
                }
            } catch (error) {
                console.error('Error loading vehicles:', error);
                showError('Network error occurred');
            }
        }

        function displayVehicles(vehicles) {
            const tbody = document.getElementById('vehiclesTableBody');

            if (vehicles.length === 0) {
                tbody.innerHTML = `
                    <tr>
                        <td colspan="3" class="px-6 py-8 text-center text-blue-600">
                            <div class="flex flex-col items-center gap-2">
                                <span class="material-icons text-4xl text-blue-300">directions_car</span>
                                <span>No vehicles found</span>
                                <button onclick="openCreateModal()" class="mt-2 text-blue-600 hover:text-blue-800 text-sm underline">
                                    Add your first vehicle
                                </button>
                            </div>
                        </td>
                    </tr>
                `;
                return;
            }

            tbody.innerHTML = vehicles.map(vehicle => `
                <tr class="hover:bg-blue-50 ${vehicle.is_active ? '' : 'opacity-60 bg-gray-50'}">
                    <td class="px-6 py-4 text-blue-900 text-sm font-medium">
                        ${escapeHtml(vehicle.registration_number)}
                        ${vehicle.is_active ? '' : '<span class="ml-2 px-2 py-1 text-xs rounded-full bg-gray-200 text-gray-600">Inactive</span>'}
                    </td>
                    <td class="px-6 py-4 text-blue-700 text-sm">${escapeHtml(vehicle.make_model || '-')}</td>
                    <td class="px-6 py-4">
                        <div class="flex items-center gap-2">
                            <button onclick="editVehicle(${vehicle.id})" class="text-blue-600 hover:text-blue-900 p-1 hover:bg-blue-100 rounded transition-colors" title="Edit vehicle">
                                <span class="material-icons text-sm">edit</span>
                            </button>
                            <button onclick="toggleVehicleStatus(${vehicle.id}, ${vehicle.is_active}, '${escapeHtml(vehicle.registration_number)}')"
                                class="${vehicle.is_active ? 'text-orange-600 hover:text-orange-900 hover:bg-orange-100' : 'text-green-600 hover:text-green-900 hover:bg-green-100'} p-1 rounded transition-colors"
                                title="${vehicle.is_active ? 'Deactivate vehicle' : 'Activate vehicle'}">
                                <span class="material-icons text-sm">${vehicle.is_active ? 'power_settings_new' : 'power'}</span>
                            </button>
                            <button onclick="deleteVehicle(${vehicle.id}, '${escapeHtml(vehicle.registration_number)}')" class="text-red-600 hover:text-red-900 p-1 hover:bg-red-100 rounded transition-colors" title="Delete vehicle">
                                <span class="material-icons text-sm">delete</span>
                            </button>
                        </div>
                    </td>
                </tr>
            `).join('');
        }

        function displayPagination(pagination) {
            const container = document.getElementById('paginationContainer');

            if (pagination.pages <= 1) {
                container.innerHTML = '';
                return;
            }

            let paginationHtml = `
                <div class="flex items-center justify-between">
                    <div class="text-sm text-gray-700">
                        Showing ${((pagination.page - 1) * pagination.limit) + 1} to ${Math.min(pagination.page * pagination.limit, pagination.total)} of ${pagination.total} vehicles
                    </div>
                    <div class="flex gap-2">
            `;

            // Previous button
            if (pagination.page > 1) {
                paginationHtml += `<button onclick="loadVehicles(${pagination.page - 1}, '${currentSearch}')" class="px-3 py-2 text-sm border rounded-md hover:bg-gray-50">Previous</button>`;
            }

            // Page numbers
            for (let i = Math.max(1, pagination.page - 2); i <= Math.min(pagination.pages, pagination.page + 2); i++) {
                const isActive = i === pagination.page;
                paginationHtml += `<button onclick="loadVehicles(${i}, '${currentSearch}')" class="px-3 py-2 text-sm border rounded-md ${isActive ? 'bg-blue-600 text-white' : 'hover:bg-gray-50'}">${i}</button>`;
            }

            // Next button
            if (pagination.page < pagination.pages) {
                paginationHtml += `<button onclick="loadVehicles(${pagination.page + 1}, '${currentSearch}')" class="px-3 py-2 text-sm border rounded-md hover:bg-gray-50">Next</button>`;
            }

            paginationHtml += `
                    </div>
                </div>
            `;

            container.innerHTML = paginationHtml;
        }

        function updateStats(vehicles, total) {
            document.getElementById('totalVehicles').textContent = total;
            document.getElementById('activeVehicles').textContent = vehicles.filter(v => v.is_active).length;

            // Count recent vehicles (last 30 days)
            const thirtyDaysAgo = new Date();
            thirtyDaysAgo.setDate(thirtyDaysAgo.getDate() - 30);
            const recentCount = vehicles.filter(v => new Date(v.created_at) >= thirtyDaysAgo).length;
            document.getElementById('recentVehicles').textContent = recentCount;
        }

        function searchVehicles() {
            currentSearch = document.getElementById('searchInput').value;
            currentPage = 1;
            loadVehicles(currentPage, currentSearch);
        }

        function clearSearch() {
            document.getElementById('searchInput').value = '';
            currentSearch = '';
            currentPage = 1;
            loadVehicles(currentPage, '');
        }

        // Modal functions
        function openCreateModal() {
            document.getElementById('createVehicleModal').classList.remove('hidden');
            document.getElementById('createVehicleForm').reset();
        }

        function closeCreateModal() {
            document.getElementById('createVehicleModal').classList.add('hidden');
        }

        function openEditModal() {
            document.getElementById('editVehicleModal').classList.remove('hidden');
        }

        function closeEditModal() {
            document.getElementById('editVehicleModal').classList.add('hidden');
        }

        // Form handlers
        document.getElementById('createVehicleForm').addEventListener('submit', async function(e) {
            e.preventDefault();

            const formData = new FormData(this);
            formData.append('action', 'create');
            formData.append('csrf_token', '<?php echo generateCSRFToken(); ?>');

            try {
                const response = await fetch('../api/vehicles_new.php', {
                    method: 'POST',
                    body: formData
                });

                const result = await response.json();

                if (result.success) {
                    window.showCustomSnackbar('Vehicle added successfully!', 'success');
                    closeCreateModal();
                    loadVehicles(currentPage, currentSearch);
                } else {
                    showError(result.error || 'Failed to add vehicle');
                }
            } catch (error) {
                console.error('Error:', error);
                showError('Network error occurred');
            }
        });

        document.getElementById('editVehicleForm').addEventListener('submit', async function(e) {
            e.preventDefault();

            const formData = new FormData(this);
            formData.append('action', 'update');
            formData.append('csrf_token', '<?php echo generateCSRFToken(); ?>');

            try {
                const response = await fetch('../api/vehicles_new.php', {
                    method: 'POST',
                    body: formData
                });

                const result = await response.json();

                if (result.success) {
                    window.showCustomSnackbar('Vehicle updated successfully!', 'success');
                    closeEditModal();
                    loadVehicles(currentPage, currentSearch);
                } else {
                    showError(result.error || 'Failed to update vehicle');
                }
            } catch (error) {
                console.error('Error:', error);
                showError('Network error occurred');
            }
        });

        async function editVehicle(vehicleId) {
            try {
                const response = await fetch(`../api/vehicles_new.php?action=get&id=${vehicleId}`);
                const result = await response.json();

                if (result.success && result.vehicle) {
                    const vehicle = result.vehicle;

                    // Populate edit form
                    document.getElementById('edit_vehicle_id').value = vehicle.id;
                    document.getElementById('edit_registration_number').value = vehicle.registration_number || '';
                    document.getElementById('edit_make_model').value = vehicle.make_model || '';

                    openEditModal();
                } else {
                    showError(result.error || 'Failed to load vehicle data');
                }
            } catch (error) {
                console.error('Error:', error);
                showError('Failed to load vehicle data');
            }
        }

        async function toggleVehicleStatus(vehicleId, currentStatus, registrationNumber) {
            const action = currentStatus ? 'deactivate' : 'activate';
            if (!confirm(`Are you sure you want to ${action} vehicle ${registrationNumber}?`)) {
                return;
            }

            const formData = new FormData();
            formData.append('action', 'toggle_status');
            formData.append('vehicle_id', vehicleId);
            formData.append('csrf_token', '<?php echo generateCSRFToken(); ?>');

            try {
                const response = await fetch('../api/vehicles_new.php', {
                    method: 'POST',
                    body: formData
                });

                const result = await response.json();

                if (result.success) {
                    window.showCustomSnackbar(result.message, 'success');
                    loadVehicles(currentPage, currentSearch);
                } else {
                    showError(result.error || `Failed to ${action} vehicle`);
                }
            } catch (error) {
                console.error('Error:', error);
                showError('Network error occurred');
            }
        }

        async function deleteVehicle(vehicleId, registrationNumber) {
            if (!confirm(`Are you sure you want to delete vehicle ${registrationNumber}? This action cannot be undone.`)) {
                return;
            }

            const formData = new FormData();
            formData.append('action', 'delete');
            formData.append('vehicle_id', vehicleId);
            formData.append('csrf_token', '<?php echo generateCSRFToken(); ?>');

            try {
                const response = await fetch('../api/vehicles_new.php', {
                    method: 'POST',
                    body: formData
                });

                const result = await response.json();

                if (result.success) {
                    window.showCustomSnackbar('Vehicle deleted successfully!', 'success');
                    loadVehicles(currentPage, currentSearch);
                } else {
                    showError(result.error || 'Failed to delete vehicle');
                }
            } catch (error) {
                console.error('Error:', error);
                showError('Network error occurred');
            }
        }

        // Utility functions
        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }

        function formatDate(dateString) {
            const date = new Date(dateString);
            return date.toLocaleDateString('en-US', {
                year: 'numeric',
                month: 'short',
                day: 'numeric'
            });
        }

        function showError(message) {
            if (typeof window.showCustomSnackbar === 'function') {
                window.showCustomSnackbar(message, 'error');
            } else {
                alert(message);
            }
        }

        // Auto-uppercase registration number inputs
        document.getElementById('registration_number').addEventListener('input', function() {
            this.value = this.value.toUpperCase();
        });

        document.getElementById('edit_registration_number').addEventListener('input', function() {
            this.value = this.value.toUpperCase();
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
        };
    </script>
</body>
</html>