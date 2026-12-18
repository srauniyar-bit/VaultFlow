<?php
declare(strict_types=1);
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/helpers.php';
$csrfToken = getCsrfToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
    <title><?php echo htmlspecialchars(APP_NAME, ENT_QUOTES, 'UTF-8'); ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <div class="app-layout">
        <!-- Sidebar -->
        <aside class="sidebar" id="sidebar">
            <div class="sidebar-header">
                <div class="brand">
                    <div class="brand-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/>
                        </svg>
                    </div>
                    <div>
                        <div class="brand-name">VaultFlow</div>
                        <div class="brand-sub">Cloud File Manager</div>
                    </div>
                </div>
                <button class="sidebar-close" id="sidebarClose" aria-label="Close sidebar">&times;</button>
            </div>

            <nav class="sidebar-nav">
                <div class="nav-section-label">Navigation</div>
                <button class="nav-item active" data-view="dashboard" id="navDashboard">
                    <span class="nav-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <rect x="3" y="3" width="7" height="7" rx="1"/>
                            <rect x="14" y="3" width="7" height="7" rx="1"/>
                            <rect x="14" y="14" width="7" height="7" rx="1"/>
                            <rect x="3" y="14" width="7" height="7" rx="1"/>
                        </svg>
                    </span>
                    <span class="nav-label">Dashboard</span>
                </button>

                <button class="nav-item" data-view="all" id="navAllFiles">
                    <span class="nav-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                            <polyline points="14 2 14 8 20 8"/>
                        </svg>
                    </span>
                    <span class="nav-label">All Files</span>
                    <span class="nav-badge" id="sidebarTotalCount">0</span>
                </button>

                <button class="nav-item" data-view="folders" id="navFolders">
                    <span class="nav-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/>
                        </svg>
                    </span>
                    <span class="nav-label">My Folders</span>
                    <span class="nav-badge" id="sidebarFoldersCount">0</span>
                </button>

                <button class="nav-item" data-view="favorites" id="navFavorites">
                    <span class="nav-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>
                        </svg>
                    </span>
                    <span class="nav-label">Favorites</span>
                    <span class="nav-badge" id="sidebarFavoritesCount">0</span>
                </button>

                <button class="nav-item" data-view="recent" id="navRecent">
                    <span class="nav-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="12" cy="12" r="10"/>
                            <polyline points="12 6 12 12 16 14"/>
                        </svg>
                    </span>
                    <span class="nav-label">Recent Files</span>
                </button>

                <button class="nav-item" data-view="recycle_bin" id="navRecycleBin">
                    <span class="nav-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <polyline points="3 6 5 6 21 6"/>
                            <path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/>
                            <path d="M10 11v6M14 11v6"/>
                            <path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/>
                        </svg>
                    </span>
                    <span class="nav-label">Recycle Bin</span>
                    <span class="nav-badge" id="sidebarRecycleCount">0</span>
                </button>

                <div class="nav-section-header">
                    <span class="nav-section-label">Categories</span>
                    <button class="btn-icon-sm" id="btnOpenCategoryModal" title="Add Category" aria-label="Add Category">+</button>
                </div>
                <div id="sidebarCategories" class="category-nav-list"></div>
            </nav>

            <div class="sidebar-footer">
                <div class="storage-widget">
                    <div class="storage-header">
                        <span>Storage Used</span>
                        <span id="sidebarStoragePercent">0%</span>
                    </div>
                    <div class="storage-bar">
                        <div class="storage-bar-fill" id="sidebarStorageBar" style="width: 0%;"></div>
                    </div>
                    <div class="storage-meta">
                        <span id="sidebarStorageUsed">0 B</span> of <span id="sidebarStorageQuota">1 GB</span>
                    </div>
                </div>
            </div>
        </aside>

        <!-- Main Workspace -->
        <div class="main-wrapper">
            <header class="topbar">
                <div class="topbar-left">
                    <button class="menu-toggle" id="menuToggle" aria-label="Toggle menu">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <line x1="3" y1="6" x2="21" y2="6"/>
                            <line x1="3" y1="12" x2="21" y2="12"/>
                            <line x1="3" y1="18" x2="21" y2="18"/>
                        </svg>
                    </button>
                    <div class="search-box">
                        <svg class="search-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="11" cy="11" r="8"/>
                            <line x1="21" y1="21" x2="16.65" y2="16.65"/>
                        </svg>
                        <input type="search" id="searchInput" placeholder="Search files by filename..." autocomplete="off">
                    </div>
                </div>
                <div class="topbar-actions">
                    <button class="btn btn-outline" id="btnNewFolder">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/>
                            <line x1="12" y1="11" x2="12" y2="17"/>
                            <line x1="9" y1="14" x2="15" y2="14"/>
                        </svg>
                        New Folder
                    </button>
                    <button class="btn btn-primary" id="btnQuickUpload">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                            <polyline points="17 8 12 3 7 8"/>
                            <line x1="12" y1="3" x2="12" y2="15"/>
                        </svg>
                        Upload Files
                    </button>
                </div>
            </header>

            <main class="content">
                <div class="alert-banner hidden" id="dbErrorBanner">
                    <strong>Connection Notice:</strong> <span id="dbErrorText"></span>
                </div>

                <!-- Dashboard Overview Section -->
                <div id="dashboardOverviewSection">
                    <section class="stats-grid" aria-label="Dashboard statistics">
                        <div class="stat-card">
                            <div class="stat-icon stat-icon-blue">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                    <polyline points="14 2 14 8 20 8"/>
                                </svg>
                            </div>
                            <div class="stat-info">
                                <div class="stat-label">Total Files</div>
                                <div class="stat-value" id="statTotalFiles">0</div>
                            </div>
                        </div>

                        <div class="stat-card">
                            <div class="stat-icon stat-icon-emerald">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <ellipse cx="12" cy="5" rx="9" ry="3"/>
                                    <path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/>
                                    <path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/>
                                </svg>
                            </div>
                            <div class="stat-info">
                                <div class="stat-label">Storage Used</div>
                                <div class="stat-value" id="statTotalStorage">0 B</div>
                            </div>
                        </div>

                        <div class="stat-card">
                            <div class="stat-icon stat-icon-amber">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/>
                                </svg>
                            </div>
                            <div class="stat-info">
                                <div class="stat-label">Folders</div>
                                <div class="stat-value" id="statTotalFolders">0</div>
                            </div>
                        </div>

                        <div class="stat-card">
                            <div class="stat-icon stat-icon-indigo">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>
                                </svg>
                            </div>
                            <div class="stat-info">
                                <div class="stat-label">Favorites</div>
                                <div class="stat-value" id="statFavoritesCount">0</div>
                            </div>
                        </div>
                    </section>

                    <!-- Upload & Recent Activity Grid -->
                    <section class="middle-grid">
                        <div class="card upload-card">
                            <div class="card-header">
                                <h2>Upload Files</h2>
                                <span class="card-hint">PDF, DOCX, TXT, JPG, JPEG, PNG, ZIP &bull; Max 25 MB</span>
                            </div>
                            <div class="upload-controls">
                                <label for="uploadCategorySelect" class="field-label">Category</label>
                                <select id="uploadCategorySelect" class="form-select">
                                    <option value="">Auto-detect by file type</option>
                                </select>
                                <span class="upload-target-folder" id="uploadTargetFolderLabel">Target: Home</span>
                            </div>
                            <div class="dropzone" id="dropzone" tabindex="0" role="button" aria-label="Drop files here or click to browse">
                                <input type="file" id="fileInput" multiple accept=".pdf,.docx,.txt,.jpg,.jpeg,.png,.zip" hidden>
                                <div class="dropzone-icon">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                        <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                                        <polyline points="17 8 12 3 7 8"/>
                                        <line x1="12" y1="3" x2="12" y2="15"/>
                                    </svg>
                                </div>
                                <p class="dropzone-title">Drag &amp; drop files here, or <span class="link-accent">browse</span></p>
                                <p class="dropzone-sub">Duplicate filenames are automatically preserved without overwriting</p>
                            </div>
                            <div class="upload-progress hidden" id="uploadProgress">
                                <div class="progress-text" id="uploadProgressText">Uploading...</div>
                                <div class="progress-bar">
                                    <div class="progress-bar-fill" id="uploadProgressBar"></div>
                                </div>
                            </div>
                        </div>

                        <div class="card recent-card">
                            <div class="card-header">
                                <h2>Recently Uploaded</h2>
                                <span class="card-hint">Latest 5 files</span>
                            </div>
                            <div class="recent-list" id="recentFilesList">
                                <div class="empty-mini">No files uploaded yet.</div>
                            </div>
                        </div>
                    </section>
                </div>

                <!-- Main File / Folder Explorer Card -->
                <section class="card files-card" id="explorerSection">
                    <!-- Breadcrumbs (shown in My Folders view) -->
                    <nav class="breadcrumbs hidden" id="folderBreadcrumbs" aria-label="Folder breadcrumbs"></nav>

                    <!-- Bulk Action Toolbar -->
                    <div class="bulk-toolbar hidden" id="bulkToolbar">
                        <div class="bulk-info">
                            <strong id="bulkSelectedCount">0</strong> selected
                            <button class="btn-link" id="btnClearSelection">Clear</button>
                        </div>
                        <div class="bulk-actions">
                            <button class="btn btn-outline btn-sm" id="btnBulkDownload">Download ZIP</button>
                            <button class="btn btn-outline btn-sm" id="btnBulkMove">Move to Folder</button>
                            <button class="btn btn-outline btn-sm" id="btnBulkFav">Add to Favorites</button>
                            <button class="btn btn-outline btn-sm" id="btnBulkUnfav">Remove Favorite</button>
                            <button class="btn btn-danger btn-sm" id="btnBulkDelete">Move to Recycle Bin</button>
                        </div>
                    </div>

                    <div class="files-toolbar">
                        <div class="toolbar-title">
                            <h2 id="filesSectionTitle">All Files</h2>
                            <span class="count-pill" id="filteredFilesCount">0 items</span>
                        </div>
                        <div class="toolbar-filters" id="standardFilters">
                            <select id="filterType" class="form-select" aria-label="Filter by file type">
                                <option value="all">All Types</option>
                                <option value="pdf">PDF</option>
                                <option value="docx">DOCX</option>
                                <option value="txt">TXT</option>
                                <option value="jpg">JPG</option>
                                <option value="jpeg">JPEG</option>
                                <option value="png">PNG</option>
                                <option value="zip">ZIP</option>
                            </select>

                            <select id="filterCategory" class="form-select" aria-label="Filter by category">
                                <option value="all">All Categories</option>
                            </select>

                            <select id="sortBy" class="form-select" aria-label="Sort by">
                                <option value="date">Sort by Date</option>
                                <option value="name">Sort by Name</option>
                                <option value="size">Sort by Size</option>
                            </select>

                            <button class="btn btn-outline" id="sortDirBtn" title="Toggle sort order" data-dir="DESC">
                                <span id="sortDirLabel">Newest</span>
                            </button>
                        </div>
                        <div class="toolbar-filters hidden" id="recycleBinActions">
                            <button class="btn btn-danger btn-sm" id="btnEmptyRecycleBin">Empty Recycle Bin</button>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="files-table">
                            <thead id="filesTableHead">
                                <tr>
                                    <th class="col-check"><input type="checkbox" id="selectAllCheckbox" aria-label="Select all files"></th>
                                    <th class="col-star" aria-label="Favorite"></th>
                                    <th>Name</th>
                                    <th>Category</th>
                                    <th>Type</th>
                                    <th>Size</th>
                                    <th>Date</th>
                                    <th class="text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody id="filesTableBody">
                                <tr>
                                    <td colspan="8" class="table-empty">Loading...</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </main>
        </div>
    </div>

    <!-- Preview Modal -->
    <div class="modal-backdrop hidden" id="previewModal" role="dialog" aria-modal="true" aria-labelledby="previewModalTitle">
        <div class="modal modal-lg">
            <div class="modal-header">
                <h3 id="previewModalTitle">File Preview</h3>
                <button class="modal-close" data-close="previewModal" aria-label="Close">&times;</button>
            </div>
            <div class="modal-body preview-body" id="previewModalBody"></div>
            <div class="modal-footer">
                <a href="#" class="btn btn-primary" id="previewDownloadBtn">Download</a>
                <button class="btn btn-outline" data-close="previewModal">Close</button>
            </div>
        </div>
    </div>

    <!-- Rename / Edit File Modal -->
    <div class="modal-backdrop hidden" id="renameModal" role="dialog" aria-modal="true" aria-labelledby="renameModalTitle">
        <div class="modal modal-sm">
            <div class="modal-header">
                <h3 id="renameModalTitle">Edit File</h3>
                <button class="modal-close" data-close="renameModal" aria-label="Close">&times;</button>
            </div>
            <form id="renameForm">
                <div class="modal-body">
                    <input type="hidden" id="renameFileId">
                    <div class="form-group">
                        <label for="renameFileName" class="field-label">File Name (extension preserved)</label>
                        <div class="input-with-ext">
                            <input type="text" id="renameFileName" class="form-input" required maxlength="180">
                            <span class="ext-addon" id="renameFileExt">.pdf</span>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="renameFileCategory" class="field-label">Category</label>
                        <select id="renameFileCategory" class="form-select"></select>
                    </div>
                    <div class="form-group">
                        <label for="renameFileFolder" class="field-label">Folder</label>
                        <select id="renameFileFolder" class="form-select"></select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" data-close="renameModal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Changes</button>
                </div>
            </form>
        </div>
    </div>

    <!-- New / Rename Folder Modal -->
    <div class="modal-backdrop hidden" id="folderModal" role="dialog" aria-modal="true" aria-labelledby="folderModalTitle">
        <div class="modal modal-sm">
            <div class="modal-header">
                <h3 id="folderModalTitle">New Folder</h3>
                <button class="modal-close" data-close="folderModal" aria-label="Close">&times;</button>
            </div>
            <form id="folderForm">
                <div class="modal-body">
                    <input type="hidden" id="folderModalMode" value="create">
                    <input type="hidden" id="folderModalId" value="">
                    <div class="form-group">
                        <label for="folderNameInput" class="field-label">Folder Name</label>
                        <input type="text" id="folderNameInput" class="form-input" placeholder="e.g., Projects" required maxlength="100">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" data-close="folderModal">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="folderModalSubmitBtn">Create Folder</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Move Folder / Bulk Move Files Modal -->
    <div class="modal-backdrop hidden" id="moveModal" role="dialog" aria-modal="true" aria-labelledby="moveModalTitle">
        <div class="modal modal-sm">
            <div class="modal-header">
                <h3 id="moveModalTitle">Move to Folder</h3>
                <button class="modal-close" data-close="moveModal" aria-label="Close">&times;</button>
            </div>
            <form id="moveForm">
                <div class="modal-body">
                    <input type="hidden" id="moveMode" value="bulk_files">
                    <input type="hidden" id="moveTargetItemId" value="">
                    <div class="form-group">
                        <label for="moveDestinationSelect" class="field-label">Destination Folder</label>
                        <select id="moveDestinationSelect" class="form-select"></select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" data-close="moveModal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Move Here</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Confirmation Modal (Delete / Recycle Bin / Empty) -->
    <div class="modal-backdrop hidden" id="confirmModal" role="dialog" aria-modal="true" aria-labelledby="confirmModalTitle">
        <div class="modal modal-sm">
            <div class="modal-header">
                <h3 id="confirmModalTitle">Confirm Action</h3>
                <button class="modal-close" data-close="confirmModal" aria-label="Close">&times;</button>
            </div>
            <div class="modal-body">
                <p class="confirm-text" id="confirmModalMessage"></p>
                <p class="confirm-sub" id="confirmModalSub"></p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" data-close="confirmModal">Cancel</button>
                <button type="button" class="btn btn-danger" id="confirmModalOkBtn">Confirm</button>
            </div>
        </div>
    </div>

    <!-- Add Category Modal -->
    <div class="modal-backdrop hidden" id="categoryModal" role="dialog" aria-modal="true" aria-labelledby="categoryModalTitle">
        <div class="modal modal-sm">
            <div class="modal-header">
                <h3 id="categoryModalTitle">New Category</h3>
                <button class="modal-close" data-close="categoryModal" aria-label="Close">&times;</button>
            </div>
            <form id="categoryForm">
                <div class="modal-body">
                    <div class="form-group">
                        <label for="categoryNameInput" class="field-label">Category Name</label>
                        <input type="text" id="categoryNameInput" class="form-input" placeholder="e.g., Invoices" required maxlength="80">
                    </div>
                    <div class="form-group">
                        <label for="categoryColorInput" class="field-label">Badge Color</label>
                        <input type="color" id="categoryColorInput" class="form-color" value="#6366f1">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" data-close="categoryModal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Create Category</button>
                </div>
            </form>
        </div>
    </div>

    <div class="toast-container" id="toastContainer" aria-live="polite"></div>

    <script src="assets/js/app.js"></script>
</body>
</html>
