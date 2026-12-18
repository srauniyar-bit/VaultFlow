(() => {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    const state = {
        view: 'dashboard', // 'dashboard' | 'all' | 'folders' | 'favorites' | 'recent' | 'recycle_bin' | 'category'
        activeCategory: 'all',
        currentFolderId: null, // null = root
        search: '',
        type: 'all',
        sortBy: 'date',
        sortDir: 'DESC',
        categories: [],
        allFolders: [],
        folders: [],
        breadcrumbs: [{ id: null, name: 'Home' }],
        files: [],
        recycleFiles: [],
        recycleFolders: [],
        selectedIds: new Set(),
        confirmHandler: null,
    };

    const el = {
        sidebar: document.getElementById('sidebar'),
        menuToggle: document.getElementById('menuToggle'),
        sidebarClose: document.getElementById('sidebarClose'),
        navDashboard: document.getElementById('navDashboard'),
        navAllFiles: document.getElementById('navAllFiles'),
        navFolders: document.getElementById('navFolders'),
        navFavorites: document.getElementById('navFavorites'),
        navRecent: document.getElementById('navRecent'),
        navRecycleBin: document.getElementById('navRecycleBin'),
        sidebarTotalCount: document.getElementById('sidebarTotalCount'),
        sidebarFoldersCount: document.getElementById('sidebarFoldersCount'),
        sidebarFavoritesCount: document.getElementById('sidebarFavoritesCount'),
        sidebarRecycleCount: document.getElementById('sidebarRecycleCount'),
        sidebarCategories: document.getElementById('sidebarCategories'),
        sidebarStoragePercent: document.getElementById('sidebarStoragePercent'),
        sidebarStorageBar: document.getElementById('sidebarStorageBar'),
        sidebarStorageUsed: document.getElementById('sidebarStorageUsed'),
        sidebarStorageQuota: document.getElementById('sidebarStorageQuota'),
        dbErrorBanner: document.getElementById('dbErrorBanner'),
        dbErrorText: document.getElementById('dbErrorText'),
        dashboardOverviewSection: document.getElementById('dashboardOverviewSection'),
        statTotalFiles: document.getElementById('statTotalFiles'),
        statTotalStorage: document.getElementById('statTotalStorage'),
        statTotalFolders: document.getElementById('statTotalFolders'),
        statFavoritesCount: document.getElementById('statFavoritesCount'),
        searchInput: document.getElementById('searchInput'),
        btnNewFolder: document.getElementById('btnNewFolder'),
        btnQuickUpload: document.getElementById('btnQuickUpload'),
        dropzone: document.getElementById('dropzone'),
        fileInput: document.getElementById('fileInput'),
        uploadCategorySelect: document.getElementById('uploadCategorySelect'),
        uploadTargetFolderLabel: document.getElementById('uploadTargetFolderLabel'),
        uploadProgress: document.getElementById('uploadProgress'),
        uploadProgressText: document.getElementById('uploadProgressText'),
        uploadProgressBar: document.getElementById('uploadProgressBar'),
        recentFilesList: document.getElementById('recentFilesList'),
        folderBreadcrumbs: document.getElementById('folderBreadcrumbs'),
        bulkToolbar: document.getElementById('bulkToolbar'),
        bulkSelectedCount: document.getElementById('bulkSelectedCount'),
        btnClearSelection: document.getElementById('btnClearSelection'),
        btnBulkDownload: document.getElementById('btnBulkDownload'),
        btnBulkMove: document.getElementById('btnBulkMove'),
        btnBulkFav: document.getElementById('btnBulkFav'),
        btnBulkUnfav: document.getElementById('btnBulkUnfav'),
        btnBulkDelete: document.getElementById('btnBulkDelete'),
        filesSectionTitle: document.getElementById('filesSectionTitle'),
        filteredFilesCount: document.getElementById('filteredFilesCount'),
        standardFilters: document.getElementById('standardFilters'),
        recycleBinActions: document.getElementById('recycleBinActions'),
        btnEmptyRecycleBin: document.getElementById('btnEmptyRecycleBin'),
        filterType: document.getElementById('filterType'),
        filterCategory: document.getElementById('filterCategory'),
        sortBy: document.getElementById('sortBy'),
        sortDirBtn: document.getElementById('sortDirBtn'),
        sortDirLabel: document.getElementById('sortDirLabel'),
        filesTableHead: document.getElementById('filesTableHead'),
        filesTableBody: document.getElementById('filesTableBody'),
        previewModal: document.getElementById('previewModal'),
        previewModalTitle: document.getElementById('previewModalTitle'),
        previewModalBody: document.getElementById('previewModalBody'),
        previewDownloadBtn: document.getElementById('previewDownloadBtn'),
        renameModal: document.getElementById('renameModal'),
        renameForm: document.getElementById('renameForm'),
        renameFileId: document.getElementById('renameFileId'),
        renameFileName: document.getElementById('renameFileName'),
        renameFileExt: document.getElementById('renameFileExt'),
        renameFileCategory: document.getElementById('renameFileCategory'),
        renameFileFolder: document.getElementById('renameFileFolder'),
        folderModal: document.getElementById('folderModal'),
        folderModalTitle: document.getElementById('folderModalTitle'),
        folderForm: document.getElementById('folderForm'),
        folderModalMode: document.getElementById('folderModalMode'),
        folderModalId: document.getElementById('folderModalId'),
        folderNameInput: document.getElementById('folderNameInput'),
        folderModalSubmitBtn: document.getElementById('folderModalSubmitBtn'),
        moveModal: document.getElementById('moveModal'),
        moveModalTitle: document.getElementById('moveModalTitle'),
        moveForm: document.getElementById('moveForm'),
        moveMode: document.getElementById('moveMode'),
        moveTargetItemId: document.getElementById('moveTargetItemId'),
        moveDestinationSelect: document.getElementById('moveDestinationSelect'),
        confirmModal: document.getElementById('confirmModal'),
        confirmModalTitle: document.getElementById('confirmModalTitle'),
        confirmModalMessage: document.getElementById('confirmModalMessage'),
        confirmModalSub: document.getElementById('confirmModalSub'),
        confirmModalOkBtn: document.getElementById('confirmModalOkBtn'),
        btnOpenCategoryModal: document.getElementById('btnOpenCategoryModal'),
        categoryModal: document.getElementById('categoryModal'),
        categoryForm: document.getElementById('categoryForm'),
        categoryNameInput: document.getElementById('categoryNameInput'),
        categoryColorInput: document.getElementById('categoryColorInput'),
        toastContainer: document.getElementById('toastContainer'),
    };

    function escapeHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function formatDate(dateStr) {
        if (!dateStr) return '-';
        const d = new Date(dateStr.replace(' ', 'T'));
        if (Number.isNaN(d.getTime())) return dateStr;
        return d.toLocaleDateString(undefined, {
            year: 'numeric', month: 'short', day: 'numeric',
            hour: '2-digit', minute: '2-digit',
        });
    }

    function showToast(message, type = 'info') {
        const toast = document.createElement('div');
        toast.className = `toast toast-${type}`;
        toast.textContent = message;
        el.toastContainer.appendChild(toast);
        setTimeout(() => toast.remove(), 3800);
    }

    function openModal(modalId) {
        document.getElementById(modalId)?.classList.remove('hidden');
    }

    function closeModal(modalId) {
        document.getElementById(modalId)?.classList.add('hidden');
        if (modalId === 'previewModal') {
            el.previewModalBody.innerHTML = '';
        }
    }

    function askConfirm({ title, message, sub = 'This action cannot be undone.', okLabel = 'Confirm', onConfirm }) {
        el.confirmModalTitle.textContent = title;
        el.confirmModalMessage.textContent = message;
        el.confirmModalSub.textContent = sub;
        el.confirmModalOkBtn.textContent = okLabel;
        state.confirmHandler = onConfirm;
        openModal('confirmModal');
    }

    async function fetchJson(url, options = {}) {
        const headers = new Headers(options.headers || {});
        if ((options.method || 'GET').toUpperCase() !== 'GET') {
            headers.set('X-CSRF-Token', csrfToken);
        }
        const res = await fetch(url, { ...options, headers });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || data.success === false) {
            throw new Error(data.error || `Request failed (${res.status})`);
        }
        return data;
    }

    function updateSelectionUi() {
        const count = state.selectedIds.size;
        el.bulkSelectedCount.textContent = String(count);
        el.bulkToolbar.classList.toggle('hidden', count === 0 || state.view === 'recycle_bin');

        const selectAll = document.getElementById('selectAllCheckbox');
        if (selectAll) {
            const visibleIds = state.files.map((f) => f.id);
            selectAll.checked = visibleIds.length > 0 && visibleIds.every((id) => state.selectedIds.has(id));
        }
    }

    function clearSelection() {
        state.selectedIds.clear();
        updateSelectionUi();
    }

    function buildFolderOptionsHtml(includeRoot = true, excludeIds = []) {
        const byParent = new Map();
        state.allFolders.forEach((f) => {
            const pid = f.parent_id ?? 0;
            if (!byParent.has(pid)) byParent.set(pid, []);
            byParent.get(pid).push(f);
        });

        let html = includeRoot ? '<option value="0">Home (Root)</option>' : '';
        function walk(parentId, depth) {
            const children = byParent.get(parentId) || [];
            for (const folder of children) {
                if (excludeIds.includes(folder.id)) continue;
                const indent = '&nbsp;&nbsp;'.repeat(depth);
                html += `<option value="${folder.id}">${indent}${depth > 0 ? '└ ' : ''}${escapeHtml(folder.name)}</option>`;
                walk(folder.id, depth + 1);
            }
        }
        walk(0, 0);
        return html;
    }

    async function loadDashboard() {
        try {
            const { data } = await fetchJson('api/dashboard.php');
            el.dbErrorBanner.classList.add('hidden');

            state.categories = data.categories || [];
            el.statTotalFiles.textContent = data.total_files;
            el.statTotalStorage.textContent = data.formatted_storage;
            el.statTotalFolders.textContent = data.folders_count ?? 0;
            el.statFavoritesCount.textContent = data.favorites_count ?? 0;

            el.sidebarTotalCount.textContent = data.total_files;
            el.sidebarFoldersCount.textContent = data.folders_count ?? 0;
            el.sidebarFavoritesCount.textContent = data.favorites_count ?? 0;
            el.sidebarRecycleCount.textContent = data.recycle_bin_count ?? 0;

            el.sidebarStoragePercent.textContent = `${data.storage_percent}%`;
            el.sidebarStorageBar.style.width = `${data.storage_percent}%`;
            el.sidebarStorageUsed.textContent = data.formatted_storage;
            el.sidebarStorageQuota.textContent = data.formatted_quota;

            renderCategories();
            renderRecentFiles(data.recent_files || []);
        } catch (err) {
            el.dbErrorBanner.classList.remove('hidden');
            el.dbErrorText.textContent = err.message;
        }
    }

    function renderCategories() {
        el.sidebarCategories.innerHTML = state.categories.map((cat) => {
            const isActive = state.view === 'category' && String(state.activeCategory) === String(cat.id);
            return `
                <button class="nav-item ${isActive ? 'active' : ''}" data-view="category" data-category="${cat.id}">
                    <span class="cat-dot" style="background:${escapeHtml(cat.color)};"></span>
                    <span class="nav-label">${escapeHtml(cat.name)}</span>
                    <span class="nav-badge">${cat.file_count}</span>
                </button>
            `;
        }).join('');

        const uploadPrev = el.uploadCategorySelect.value;
        el.uploadCategorySelect.innerHTML = '<option value="">Auto-detect by file type</option>' +
            state.categories.map((c) => `<option value="${c.id}">${escapeHtml(c.name)}</option>`).join('');
        el.uploadCategorySelect.value = uploadPrev;

        const filterPrev = el.filterCategory.value;
        el.filterCategory.innerHTML = '<option value="all">All Categories</option>' +
            state.categories.map((c) => `<option value="${c.id}">${escapeHtml(c.name)}</option>`).join('');
        el.filterCategory.value = state.view === 'category' ? String(state.activeCategory) : (filterPrev || 'all');

        el.renameFileCategory.innerHTML = '<option value="0">Uncategorized</option>' +
            state.categories.map((c) => `<option value="${c.id}">${escapeHtml(c.name)}</option>`).join('');
    }

    function renderRecentFiles(files) {
        if (!files.length) {
            el.recentFilesList.innerHTML = '<div class="empty-mini">No files uploaded yet.</div>';
            return;
        }
        el.recentFilesList.innerHTML = files.map((file) => `
            <div class="recent-item">
                <span class="file-ext-icon ext-${escapeHtml(file.extension_lower)}">${escapeHtml(file.file_extension)}</span>
                <div class="recent-item-info">
                    <div class="recent-item-name" title="${escapeHtml(file.original_name)}">${escapeHtml(file.original_name)}</div>
                    <div class="recent-item-meta">${escapeHtml(file.formatted_size)} &bull; ${escapeHtml(formatDate(file.uploaded_at))}</div>
                </div>
                <div class="action-group">
                    ${file.is_previewable ? `<button class="action-btn" data-action="preview" data-id="${file.id}">Preview</button>` : ''}
                    <a class="action-btn" href="api/download.php?id=${file.id}">Download</a>
                </div>
            </div>
        `).join('');
    }

    function renderBreadcrumbs() {
        if (state.view !== 'folders') {
            el.folderBreadcrumbs.classList.add('hidden');
            el.uploadTargetFolderLabel.textContent = 'Target: Home';
            return;
        }
        el.folderBreadcrumbs.classList.remove('hidden');
        const crumbs = state.breadcrumbs || [{ id: null, name: 'Home' }];
        const last = crumbs[crumbs.length - 1];
        el.uploadTargetFolderLabel.textContent = `Target: ${last ? last.name : 'Home'}`;

        el.folderBreadcrumbs.innerHTML = crumbs.map((c, idx) => {
            const isLast = idx === crumbs.length - 1;
            const sep = idx > 0 ? '<span class="crumb-sep">/</span>' : '';
            return `${sep}<button class="crumb-btn ${isLast ? 'active' : ''}" data-crumb-id="${c.id === null ? '' : c.id}" ${isLast ? 'disabled' : ''}>${escapeHtml(c.name)}</button>`;
        }).join('');
    }

    async function loadExplorer() {
        clearSelection();

        el.dashboardOverviewSection.classList.toggle('hidden', state.view !== 'dashboard');
        el.standardFilters.classList.toggle('hidden', state.view === 'recycle_bin');
        el.recycleBinActions.classList.toggle('hidden', state.view !== 'recycle_bin');

        if (state.view === 'recycle_bin') {
            await loadRecycleBin();
            return;
        }

        // Always fetch folder list when in folders view (or refresh allFolders for move dialogs)
        try {
            const folderParam = state.view === 'folders' && state.currentFolderId !== null
                ? String(state.currentFolderId)
                : '';
            const folderRes = await fetchJson(`api/folders.php?parent_id=${encodeURIComponent(folderParam)}`);
            state.allFolders = folderRes.all_folders || [];
            state.folders = state.view === 'folders' ? (folderRes.data || []) : [];
            state.breadcrumbs = folderRes.breadcrumbs || [{ id: null, name: 'Home' }];
        } catch {
            state.folders = [];
        }

        renderBreadcrumbs();

        const params = new URLSearchParams({
            search: state.search,
            type: state.type,
            category: state.view === 'category' ? String(state.activeCategory) : el.filterCategory.value,
            sort_by: state.view === 'recent' ? 'date' : state.sortBy,
            sort_dir: state.view === 'recent' ? 'DESC' : state.sortDir,
        });

        if (state.view === 'favorites') {
            params.set('favorites', '1');
        }
        if (state.view === 'folders') {
            params.set('folder_id', state.currentFolderId === null ? 'root' : String(state.currentFolderId));
        }

        try {
            const { data } = await fetchJson(`api/files.php?${params.toString()}`);
            state.files = state.view === 'recent' ? (data || []).slice(0, 15) : (data || []);
            const totalItems = state.folders.length + state.files.length;
            el.filteredFilesCount.textContent = `${totalItems} ${totalItems === 1 ? 'item' : 'items'}`;
            renderStandardTable();
        } catch (err) {
            el.filesTableBody.innerHTML = `<tr><td colspan="8" class="table-empty">${escapeHtml(err.message)}</td></tr>`;
        }
    }

    function renderStandardTable() {
        el.filesTableHead.innerHTML = `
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
        `;

        const selectAll = document.getElementById('selectAllCheckbox');
        selectAll?.addEventListener('change', (e) => {
            if (e.target.checked) {
                state.files.forEach((f) => state.selectedIds.add(f.id));
            } else {
                state.selectedIds.clear();
            }
            renderStandardTable();
            updateSelectionUi();
        });

        const folderRows = state.folders.map((fo) => `
            <tr class="folder-row">
                <td class="col-check"></td>
                <td class="col-star"></td>
                <td>
                    <div class="file-name-cell">
                        <span class="folder-icon-badge" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/>
                            </svg>
                        </span>
                        <button class="folder-link-btn" data-action="open-folder" data-id="${fo.id}">${escapeHtml(fo.name)}</button>
                    </div>
                </td>
                <td><span class="badge badge-type">Folder</span></td>
                <td><span class="badge badge-type">DIR</span></td>
                <td>${fo.item_count} item(s)</td>
                <td>${escapeHtml(formatDate(fo.created_at))}</td>
                <td class="text-right">
                    <div class="action-group">
                        <button class="action-btn" data-action="open-folder" data-id="${fo.id}">Open</button>
                        <button class="action-btn" data-action="rename-folder" data-id="${fo.id}">Rename</button>
                        <button class="action-btn" data-action="move-folder" data-id="${fo.id}">Move</button>
                        <button class="action-btn action-danger" data-action="delete-folder" data-id="${fo.id}">Delete</button>
                    </div>
                </td>
            </tr>
        `).join('');

        const fileRows = state.files.map((file) => {
            const catColor = escapeHtml(file.category_color || '#64748b');
            const checked = state.selectedIds.has(file.id) ? 'checked' : '';
            const folderTag = file.folder_name ? `<div class="recent-item-meta">Folder: ${escapeHtml(file.folder_name)}</div>` : '';
            return `
                <tr>
                    <td class="col-check">
                        <input type="checkbox" class="file-checkbox" data-id="${file.id}" ${checked} aria-label="Select ${escapeHtml(file.original_name)}">
                    </td>
                    <td class="col-star">
                        <button class="star-btn ${file.is_favorite ? 'starred' : ''}" data-action="toggle-favorite" data-id="${file.id}" title="${file.is_favorite ? 'Remove from Favorites' : 'Add to Favorites'}">
                            ${file.is_favorite ? '&#9733;' : '&#9734;'}
                        </button>
                    </td>
                    <td>
                        <div class="file-name-cell">
                            <span class="file-ext-icon ext-${escapeHtml(file.extension_lower)}">${escapeHtml(file.file_extension)}</span>
                            <div>
                                <div class="file-title">${escapeHtml(file.original_name)}</div>
                                ${folderTag}
                            </div>
                        </div>
                    </td>
                    <td>
                        <span class="badge" style="background: ${catColor}18; color: ${catColor};">
                            <span class="cat-dot" style="background:${catColor}; width:7px; height:7px;"></span>
                            ${escapeHtml(file.category_name)}
                        </span>
                    </td>
                    <td><span class="badge badge-type">${escapeHtml(file.file_extension)}</span></td>
                    <td>${escapeHtml(file.formatted_size)}</td>
                    <td>${escapeHtml(formatDate(file.uploaded_at))}</td>
                    <td class="text-right">
                        <div class="action-group">
                            ${file.is_previewable ? `<button class="action-btn" data-action="preview" data-id="${file.id}">Preview</button>` : ''}
                            <a class="action-btn" href="api/download.php?id=${file.id}">Download</a>
                            <button class="action-btn" data-action="rename" data-id="${file.id}">Edit</button>
                            <button class="action-btn action-danger" data-action="delete" data-id="${file.id}">Delete</button>
                        </div>
                    </td>
                </tr>
            `;
        }).join('');

        if (!folderRows && !fileRows) {
            const emptyMsg = state.view === 'favorites'
                ? 'No starred files yet. Click the star icon on any file to add it to Favorites.'
                : 'No files or folders found here.';
            el.filesTableBody.innerHTML = `<tr><td colspan="8" class="table-empty">${emptyMsg}</td></tr>`;
        } else {
            el.filesTableBody.innerHTML = folderRows + fileRows;
        }
        updateSelectionUi();
    }

    async function loadRecycleBin() {
        el.folderBreadcrumbs.classList.add('hidden');
        try {
            const params = new URLSearchParams({ search: state.search });
            const data = await fetchJson(`api/recycle_bin.php?${params.toString()}`);
            state.recycleFiles = data.files || [];
            state.recycleFolders = data.folders || [];
            const total = state.recycleFiles.length + state.recycleFolders.length;
            el.filteredFilesCount.textContent = `${total} deleted`;
            renderRecycleTable();
        } catch (err) {
            el.filesTableBody.innerHTML = `<tr><td colspan="5" class="table-empty">${escapeHtml(err.message)}</td></tr>`;
        }
    }

    function renderRecycleTable() {
        el.filesTableHead.innerHTML = `
            <tr>
                <th>Name</th>
                <th>Type</th>
                <th>Size / Items</th>
                <th>Deleted Date</th>
                <th class="text-right">Actions</th>
            </tr>
        `;

        const folderRows = state.recycleFolders.map((fo) => `
            <tr class="folder-row">
                <td>
                    <div class="file-name-cell">
                        <span class="folder-icon-badge">&#128193;</span>
                        <span class="file-title">${escapeHtml(fo.name)}</span>
                    </div>
                </td>
                <td><span class="badge badge-type">Folder</span></td>
                <td>${fo.file_count} file(s)</td>
                <td>${escapeHtml(formatDate(fo.deleted_at))}</td>
                <td class="text-right">
                    <div class="action-group">
                        <button class="action-btn" data-action="restore-folder" data-id="${fo.id}">Restore</button>
                        <button class="action-btn action-danger" data-action="perm-delete-folder" data-id="${fo.id}">Delete Forever</button>
                    </div>
                </td>
            </tr>
        `).join('');

        const fileRows = state.recycleFiles.map((file) => `
            <tr>
                <td>
                    <div class="file-name-cell">
                        <span class="file-ext-icon ext-${escapeHtml(file.extension_lower)}">${escapeHtml(file.file_extension)}</span>
                        <div>
                            <div class="file-title">${escapeHtml(file.original_name)}</div>
                            ${file.folder_name ? `<div class="recent-item-meta">Original folder: ${escapeHtml(file.folder_name)}</div>` : ''}
                        </div>
                    </div>
                </td>
                <td><span class="badge badge-type">${escapeHtml(file.file_extension)}</span></td>
                <td>${escapeHtml(file.formatted_size)}</td>
                <td>${escapeHtml(formatDate(file.deleted_at))}</td>
                <td class="text-right">
                    <div class="action-group">
                        <button class="action-btn" data-action="restore-file" data-id="${file.id}">Restore</button>
                        <button class="action-btn action-danger" data-action="perm-delete-file" data-id="${file.id}">Delete Forever</button>
                    </div>
                </td>
            </tr>
        `).join('');

        if (!folderRows && !fileRows) {
            el.filesTableBody.innerHTML = '<tr><td colspan="5" class="table-empty">Recycle Bin is empty.</td></tr>';
        } else {
            el.filesTableBody.innerHTML = folderRows + fileRows;
        }
    }

    function setActiveView(view, categoryId = 'all', folderId = null) {
        state.view = view;
        state.activeCategory = categoryId;
        if (view === 'folders') {
            state.currentFolderId = folderId;
        } else {
            state.currentFolderId = null;
        }

        document.querySelectorAll('.sidebar .nav-item').forEach((b) => b.classList.remove('active'));
        if (view === 'dashboard') el.navDashboard.classList.add('active');
        if (view === 'all') el.navAllFiles.classList.add('active');
        if (view === 'folders') el.navFolders.classList.add('active');
        if (view === 'favorites') el.navFavorites.classList.add('active');
        if (view === 'recent') el.navRecent.classList.add('active');
        if (view === 'recycle_bin') el.navRecycleBin.classList.add('active');
        if (view === 'category') {
            document.querySelector(`.nav-item[data-category="${categoryId}"]`)?.classList.add('active');
        }

        const titles = {
            dashboard: 'All Files',
            all: 'All Files',
            folders: 'My Folders',
            favorites: 'Favorites',
            recent: 'Recent Files',
            recycle_bin: 'Recycle Bin',
        };
        if (view === 'category') {
            const cat = state.categories.find((c) => String(c.id) === String(categoryId));
            el.filesSectionTitle.textContent = cat ? `${cat.name} Files` : 'Category Files';
            el.filterCategory.value = String(categoryId);
        } else {
            el.filesSectionTitle.textContent = titles[view] || 'Files';
            if (view !== 'category') el.filterCategory.value = 'all';
        }

        el.sidebar.classList.remove('open');
        loadExplorer();
    }

    function updateSortLabel() {
        const labels = {
            date: state.sortDir === 'DESC' ? 'Newest' : 'Oldest',
            name: state.sortDir === 'ASC' ? 'A → Z' : 'Z → A',
            size: state.sortDir === 'DESC' ? 'Largest' : 'Smallest',
        };
        el.sortDirLabel.textContent = labels[state.sortBy] || state.sortDir;
    }

    async function handleFileUpload(fileList) {
        if (!fileList || !fileList.length) return;
        const formData = new FormData();
        for (const file of fileList) {
            formData.append('files[]', file);
        }
        if (el.uploadCategorySelect.value) {
            formData.append('category_id', el.uploadCategorySelect.value);
        }
        if (state.view === 'folders' && state.currentFolderId !== null) {
            formData.append('folder_id', String(state.currentFolderId));
        }

        el.uploadProgress.classList.remove('hidden');
        el.uploadProgressText.textContent = `Uploading ${fileList.length} file(s)...`;
        el.uploadProgressBar.style.width = '45%';

        try {
            const result = await fetchJson('api/upload.php', { method: 'POST', body: formData });
            el.uploadProgressBar.style.width = '100%';
            showToast(result.message || 'Upload complete!', 'success');
            if (result.errors?.length) {
                result.errors.forEach((e) => showToast(`${e.file}: ${e.error}`, 'error'));
            }
            await Promise.all([loadDashboard(), loadExplorer()]);
        } catch (err) {
            showToast(err.message, 'error');
        } finally {
            setTimeout(() => {
                el.uploadProgress.classList.add('hidden');
                el.uploadProgressBar.style.width = '0%';
            }, 600);
            el.fileInput.value = '';
        }
    }

    async function openPreview(fileId) {
        const file = state.files.find((f) => f.id === fileId) || null;
        const url = `api/preview.php?id=${fileId}`;
        el.previewModalTitle.textContent = file ? file.original_name : 'File Preview';
        el.previewDownloadBtn.href = `api/download.php?id=${fileId}`;
        el.previewModalBody.innerHTML = '<div style="color:#cbd5e1;">Loading preview...</div>';
        openModal('previewModal');

        const ext = file ? file.extension_lower : '';
        if (['jpg', 'jpeg', 'png'].includes(ext)) {
            el.previewModalBody.innerHTML = `<img src="${url}" alt="${escapeHtml(file.original_name)}">`;
        } else if (ext === 'pdf') {
            el.previewModalBody.innerHTML = `<iframe src="${url}" title="PDF Preview"></iframe>`;
        } else if (ext === 'txt') {
            try {
                const res = await fetch(url);
                const text = await res.text();
                const pre = document.createElement('pre');
                pre.textContent = text;
                el.previewModalBody.innerHTML = '';
                el.previewModalBody.appendChild(pre);
            } catch {
                el.previewModalBody.innerHTML = '<div style="color:#fca5a5;">Failed to load text preview.</div>';
            }
        }
    }

    function openRenameFile(fileId) {
        const file = state.files.find((f) => f.id === fileId);
        if (!file) return;
        const lastDot = file.original_name.lastIndexOf('.');
        const baseName = lastDot > 0 ? file.original_name.slice(0, lastDot) : file.original_name;

        el.renameFileId.value = file.id;
        el.renameFileName.value = baseName;
        el.renameFileExt.textContent = `.${file.extension_lower}`;
        el.renameFileCategory.value = file.category_id ? String(file.category_id) : '0';
        el.renameFileFolder.innerHTML = buildFolderOptionsHtml(true);
        el.renameFileFolder.value = file.folder_id ? String(file.folder_id) : '0';
        openModal('renameModal');
        setTimeout(() => el.renameFileName.focus(), 50);
    }

    async function toggleFavorite(fileId) {
        try {
            const res = await fetchJson('api/favorite.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ id: fileId }),
            });
            showToast(res.message, 'success');
            await Promise.all([loadDashboard(), loadExplorer()]);
        } catch (err) {
            showToast(err.message, 'error');
        }
    }

    async function bulkDownloadZip() {
        const ids = Array.from(state.selectedIds);
        if (!ids.length) return;
        try {
            const res = await fetch('api/bulk.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': csrfToken,
                },
                body: JSON.stringify({ action: 'download', ids }),
            });
            if (!res.ok) {
                const err = await res.json().catch(() => ({}));
                throw new Error(err.error || 'ZIP download failed.');
            }
            const blob = await res.blob();
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = `vaultflow_files_${Date.now()}.zip`;
            document.body.appendChild(a);
            a.click();
            a.remove();
            URL.revokeObjectURL(url);
            showToast(`Downloaded ${ids.length} file(s) as ZIP.`, 'success');
        } catch (err) {
            showToast(err.message, 'error');
        }
    }

    // Sidebar navigation events
    el.menuToggle.addEventListener('click', () => el.sidebar.classList.add('open'));
    el.sidebarClose.addEventListener('click', () => el.sidebar.classList.remove('open'));
    el.navDashboard.addEventListener('click', () => setActiveView('dashboard'));
    el.navAllFiles.addEventListener('click', () => setActiveView('all'));
    el.navFolders.addEventListener('click', () => setActiveView('folders', 'all', null));
    el.navFavorites.addEventListener('click', () => setActiveView('favorites'));
    el.navRecent.addEventListener('click', () => setActiveView('recent'));
    el.navRecycleBin.addEventListener('click', () => setActiveView('recycle_bin'));

    el.sidebarCategories.addEventListener('click', (e) => {
        const btn = e.target.closest('.nav-item[data-category]');
        if (btn) setActiveView('category', btn.dataset.category);
    });

    el.folderBreadcrumbs.addEventListener('click', (e) => {
        const btn = e.target.closest('.crumb-btn[data-crumb-id]');
        if (!btn || btn.disabled) return;
        const fid = btn.dataset.crumbId === '' ? null : Number(btn.dataset.crumbId);
        setActiveView('folders', 'all', fid);
    });

    // Search, Filter, Sort
    let searchTimer = null;
    el.searchInput.addEventListener('input', (e) => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => {
            state.search = e.target.value.trim();
            loadExplorer();
        }, 220);
    });

    el.filterType.addEventListener('change', (e) => {
        state.type = e.target.value;
        loadExplorer();
    });

    el.filterCategory.addEventListener('change', (e) => {
        if (e.target.value === 'all') {
            setActiveView(state.view === 'category' ? 'all' : state.view);
        } else {
            setActiveView('category', e.target.value);
        }
    });

    el.sortBy.addEventListener('change', (e) => {
        state.sortBy = e.target.value;
        state.sortDir = state.sortBy === 'name' ? 'ASC' : 'DESC';
        updateSortLabel();
        loadExplorer();
    });

    el.sortDirBtn.addEventListener('click', () => {
        state.sortDir = state.sortDir === 'ASC' ? 'DESC' : 'ASC';
        updateSortLabel();
        loadExplorer();
    });

    // Upload events
    el.btnQuickUpload.addEventListener('click', () => el.fileInput.click());
    el.dropzone.addEventListener('click', () => el.fileInput.click());
    el.dropzone.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            el.fileInput.click();
        }
    });
    el.fileInput.addEventListener('change', (e) => handleFileUpload(e.target.files));
    el.dropzone.addEventListener('dragover', (e) => {
        e.preventDefault();
        el.dropzone.classList.add('dragover');
    });
    el.dropzone.addEventListener('dragleave', () => el.dropzone.classList.remove('dragover'));
    el.dropzone.addEventListener('drop', (e) => {
        e.preventDefault();
        el.dropzone.classList.remove('dragover');
        handleFileUpload(e.dataTransfer.files);
    });

    // New Folder button
    el.btnNewFolder.addEventListener('click', () => {
        el.folderModalTitle.textContent = 'New Folder';
        el.folderModalMode.value = 'create';
        el.folderModalId.value = '';
        el.folderNameInput.value = '';
        el.folderModalSubmitBtn.textContent = 'Create Folder';
        openModal('folderModal');
        setTimeout(() => el.folderNameInput.focus(), 50);
    });

    // Bulk action buttons
    el.btnClearSelection.addEventListener('click', () => {
        clearSelection();
        renderStandardTable();
    });
    el.btnBulkDownload.addEventListener('click', bulkDownloadZip);
    el.btnBulkMove.addEventListener('click', () => {
        el.moveModalTitle.textContent = `Move ${state.selectedIds.size} File(s)`;
        el.moveMode.value = 'bulk_files';
        el.moveTargetItemId.value = '';
        el.moveDestinationSelect.innerHTML = buildFolderOptionsHtml(true);
        openModal('moveModal');
    });
    el.btnBulkFav.addEventListener('click', async () => {
        try {
            const res = await fetchJson('api/bulk.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'favorite', ids: Array.from(state.selectedIds) }),
            });
            showToast(res.message, 'success');
            await Promise.all([loadDashboard(), loadExplorer()]);
        } catch (err) {
            showToast(err.message, 'error');
        }
    });
    el.btnBulkUnfav.addEventListener('click', async () => {
        try {
            const res = await fetchJson('api/bulk.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'unfavorite', ids: Array.from(state.selectedIds) }),
            });
            showToast(res.message, 'success');
            await Promise.all([loadDashboard(), loadExplorer()]);
        } catch (err) {
            showToast(err.message, 'error');
        }
    });
    el.btnBulkDelete.addEventListener('click', () => {
        const count = state.selectedIds.size;
        askConfirm({
            title: 'Move to Recycle Bin',
            message: `Move ${count} selected file(s) to the Recycle Bin?`,
            sub: 'You can restore them later from the Recycle Bin.',
            okLabel: 'Move to Recycle Bin',
            onConfirm: async () => {
                const res = await fetchJson('api/bulk.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'delete', ids: Array.from(state.selectedIds) }),
                });
                showToast(res.message, 'success');
                await Promise.all([loadDashboard(), loadExplorer()]);
            },
        });
    });

    el.btnEmptyRecycleBin.addEventListener('click', () => {
        askConfirm({
            title: 'Empty Recycle Bin',
            message: 'Permanently delete all files and folders in the Recycle Bin?',
            sub: 'This will permanently remove all physical files from disk and cannot be undone.',
            okLabel: 'Empty Recycle Bin',
            onConfirm: async () => {
                const res = await fetchJson('api/recycle_bin.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'empty' }),
                });
                showToast(res.message, 'success');
                await Promise.all([loadDashboard(), loadExplorer()]);
            },
        });
    });

    // Checkbox delegation
    el.filesTableBody.addEventListener('change', (e) => {
        const cb = e.target.closest('.file-checkbox');
        if (!cb) return;
        const id = Number(cb.dataset.id);
        if (cb.checked) state.selectedIds.add(id);
        else state.selectedIds.delete(id);
        updateSelectionUi();
    });

    // Click delegation for modals & row actions
    document.addEventListener('click', async (e) => {
        const closeTarget = e.target.closest('[data-close]');
        if (closeTarget) {
            closeModal(closeTarget.dataset.close);
            return;
        }
        if (e.target.classList.contains('modal-backdrop')) {
            closeModal(e.target.id);
            return;
        }

        const actionBtn = e.target.closest('[data-action]');
        if (!actionBtn) return;

        const id = Number(actionBtn.dataset.id);
        const action = actionBtn.dataset.action;

        if (action === 'preview') openPreview(id);
        if (action === 'rename') openRenameFile(id);
        if (action === 'toggle-favorite') toggleFavorite(id);

        if (action === 'delete') {
            const file = state.files.find((f) => f.id === id);
            askConfirm({
                title: 'Move to Recycle Bin',
                message: `Move "${file ? file.original_name : 'this file'}" to the Recycle Bin?`,
                sub: 'You can restore it later from the Recycle Bin.',
                okLabel: 'Move to Recycle Bin',
                onConfirm: async () => {
                    const res = await fetchJson('api/delete.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ id }),
                    });
                    showToast(res.message, 'success');
                    await Promise.all([loadDashboard(), loadExplorer()]);
                },
            });
        }

        if (action === 'open-folder') {
            setActiveView('folders', 'all', id);
        }

        if (action === 'rename-folder') {
            const fo = state.folders.find((f) => f.id === id);
            if (!fo) return;
            el.folderModalTitle.textContent = 'Rename Folder';
            el.folderModalMode.value = 'rename';
            el.folderModalId.value = String(fo.id);
            el.folderNameInput.value = fo.name;
            el.folderModalSubmitBtn.textContent = 'Save Name';
            openModal('folderModal');
            setTimeout(() => el.folderNameInput.focus(), 50);
        }

        if (action === 'move-folder') {
            const fo = state.folders.find((f) => f.id === id);
            if (!fo) return;
            el.moveModalTitle.textContent = `Move Folder "${fo.name}"`;
            el.moveMode.value = 'folder';
            el.moveTargetItemId.value = String(fo.id);
            el.moveDestinationSelect.innerHTML = buildFolderOptionsHtml(true, [fo.id]);
            el.moveDestinationSelect.value = fo.parent_id ? String(fo.parent_id) : '0';
            openModal('moveModal');
        }

        if (action === 'delete-folder') {
            const fo = state.folders.find((f) => f.id === id);
            askConfirm({
                title: 'Delete Folder',
                message: `Move folder "${fo ? fo.name : 'this folder'}" and all its contents to the Recycle Bin?`,
                sub: 'Files and subfolders inside will be moved to the Recycle Bin together.',
                okLabel: 'Move to Recycle Bin',
                onConfirm: async () => {
                    const res = await fetchJson('api/folders.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ action: 'delete', id }),
                    });
                    showToast(res.message, 'success');
                    await Promise.all([loadDashboard(), loadExplorer()]);
                },
            });
        }

        if (action === 'restore-file') {
            try {
                const res = await fetchJson('api/recycle_bin.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'restore_file', id }),
                });
                showToast(res.message, 'success');
                await Promise.all([loadDashboard(), loadExplorer()]);
            } catch (err) {
                showToast(err.message, 'error');
            }
        }

        if (action === 'restore-folder') {
            try {
                const res = await fetchJson('api/recycle_bin.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'restore_folder', id }),
                });
                showToast(res.message, 'success');
                await Promise.all([loadDashboard(), loadExplorer()]);
            } catch (err) {
                showToast(err.message, 'error');
            }
        }

        if (action === 'perm-delete-file') {
            const file = state.recycleFiles.find((f) => f.id === id);
            askConfirm({
                title: 'Permanently Delete File',
                message: `Permanently delete "${file ? file.original_name : 'this file'}"?`,
                sub: 'The physical file will be permanently erased and cannot be recovered.',
                okLabel: 'Delete Forever',
                onConfirm: async () => {
                    const res = await fetchJson('api/recycle_bin.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ action: 'permanent_delete_file', id }),
                    });
                    showToast(res.message, 'success');
                    await Promise.all([loadDashboard(), loadExplorer()]);
                },
            });
        }

        if (action === 'perm-delete-folder') {
            const fo = state.recycleFolders.find((f) => f.id === id);
            askConfirm({
                title: 'Permanently Delete Folder',
                message: `Permanently delete folder "${fo ? fo.name : 'this folder'}" and all files inside it?`,
                sub: 'This permanently erases all files in this folder and cannot be recovered.',
                okLabel: 'Delete Forever',
                onConfirm: async () => {
                    const res = await fetchJson('api/recycle_bin.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ action: 'permanent_delete_folder', id }),
                    });
                    showToast(res.message, 'success');
                    await Promise.all([loadDashboard(), loadExplorer()]);
                },
            });
        }
    });

    // Form Submissions
    el.renameForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        try {
            await fetchJson('api/rename.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    id: Number(el.renameFileId.value),
                    new_name: el.renameFileName.value.trim(),
                    category_id: Number(el.renameFileCategory.value),
                    folder_id: Number(el.renameFileFolder.value),
                }),
            });
            closeModal('renameModal');
            showToast('File updated successfully.', 'success');
            await Promise.all([loadDashboard(), loadExplorer()]);
        } catch (err) {
            showToast(err.message, 'error');
        }
    });

    el.folderForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const mode = el.folderModalMode.value;
        const name = el.folderNameInput.value.trim();
        try {
            if (mode === 'create') {
                const res = await fetchJson('api/folders.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        action: 'create',
                        name,
                        parent_id: state.view === 'folders' ? state.currentFolderId : null,
                    }),
                });
                closeModal('folderModal');
                showToast(res.message, 'success');
                if (state.view !== 'folders') {
                    setActiveView('folders', 'all', null);
                } else {
                    await Promise.all([loadDashboard(), loadExplorer()]);
                }
            } else {
                const res = await fetchJson('api/folders.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        action: 'rename',
                        id: Number(el.folderModalId.value),
                        name,
                    }),
                });
                closeModal('folderModal');
                showToast(res.message, 'success');
                await Promise.all([loadDashboard(), loadExplorer()]);
            }
        } catch (err) {
            showToast(err.message, 'error');
        }
    });

    el.moveForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const mode = el.moveMode.value;
        const destVal = Number(el.moveDestinationSelect.value);
        try {
            if (mode === 'bulk_files') {
                const res = await fetchJson('api/bulk.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        action: 'move',
                        ids: Array.from(state.selectedIds),
                        folder_id: destVal === 0 ? null : destVal,
                    }),
                });
                closeModal('moveModal');
                showToast(res.message, 'success');
            } else if (mode === 'folder') {
                const res = await fetchJson('api/folders.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        action: 'move',
                        id: Number(el.moveTargetItemId.value),
                        target_parent_id: destVal === 0 ? null : destVal,
                    }),
                });
                closeModal('moveModal');
                showToast(res.message, 'success');
            }
            await Promise.all([loadDashboard(), loadExplorer()]);
        } catch (err) {
            showToast(err.message, 'error');
        }
    });

    el.confirmModalOkBtn.addEventListener('click', async () => {
        if (typeof state.confirmHandler !== 'function') return;
        const handler = state.confirmHandler;
        state.confirmHandler = null;
        closeModal('confirmModal');
        try {
            await handler();
        } catch (err) {
            showToast(err.message, 'error');
        }
    });

    el.btnOpenCategoryModal.addEventListener('click', () => {
        el.categoryNameInput.value = '';
        openModal('categoryModal');
        setTimeout(() => el.categoryNameInput.focus(), 50);
    });

    el.categoryForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        try {
            await fetchJson('api/categories.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    name: el.categoryNameInput.value.trim(),
                    color: el.categoryColorInput.value,
                }),
            });
            closeModal('categoryModal');
            showToast('Category created.', 'success');
            await loadDashboard();
        } catch (err) {
            showToast(err.message, 'error');
        }
    });

    // Initialize
    updateSortLabel();
    loadDashboard();
    loadExplorer();
})();
