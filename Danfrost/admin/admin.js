(function () {
    'use strict';

    const apiUrl = '/backend/admin-api.php';
    const sections = [
        { id: 'overview', label: 'Dashboard Overview', icon: '▦' },
        { id: 'pages', label: 'Page Management', icon: '▤' },
        { id: 'media', label: 'Media / Image Library', icon: '▧' },
        { id: 'products', label: 'Product Management', icon: '◇' },
        { id: 'navigation', label: 'Header, Footer & Menu', icon: '☷' },
        { id: 'enquiries', label: 'Enquiry / Lead Management', icon: '✉' },
        { id: 'seo', label: 'SEO Management', icon: '⌕' },
        { id: 'users', label: 'User and Role Management', icon: '♙' },
        { id: 'settings', label: 'Website Settings', icon: '⚙' }
    ];

    const definitions = {
        pages: {
            label: 'Pages',
            addLabel: 'page',
            description: 'Manage page content, publishing status and search metadata.',
            columns: [['title', 'Page'], ['slug', 'URL slug'], ['status', 'Status'], ['updatedAt', 'Last updated']],
            fields: [
                { name: 'title', label: 'Page title', required: true },
                { name: 'slug', label: 'URL slug', required: true },
                { name: 'status', label: 'Status', type: 'select', options: ['draft', 'published'] },
                { name: 'metaTitle', label: 'SEO title' },
                { name: 'metaDescription', label: 'SEO description', type: 'textarea', full: true },
                { name: 'content', label: 'Page content', type: 'textarea', full: true }
            ]
        },
        products: {
            label: 'Products',
            addLabel: 'product',
            description: 'Manage product name, main category and optional subcategory, descriptions, features, images, price and visibility.',
            columns: [['title', 'Product'], ['category', 'Category'], ['price', 'Price'], ['status', 'Status'], ['updatedAt', 'Last updated']],
            fields: [
                { name: 'title', label: 'Product name', required: true },
                { name: 'category', label: 'Main category', type: 'select', required: true },
                { name: 'subcategory', label: 'Subcategory (optional)', type: 'select' },
                { name: 'status', label: 'Status', type: 'select', options: [
                    { value: 'draft', label: 'Draft / Unpublished' },
                    { value: 'published', label: 'Published' },
                    { value: 'inactive', label: 'Inactive' },
                    { value: 'archived', label: 'Archived' }
                ] },
                { name: 'shortDescription', label: 'Short description', type: 'textarea', full: true },
                { name: 'description', label: 'Detailed description', type: 'textarea', full: true },
                { name: 'keyFeatures', label: 'Key features (one per line)', type: 'textarea', full: true },
                { name: 'images', label: 'Product images (first is the main image; reorder or remove lines to change the gallery)', type: 'textarea', full: true },
                { name: 'price', label: 'Price (optional)', type: 'number', min: '0', step: '0.01' }
            ]
        },
        categories: {
            label: 'Product categories',
            addLabel: 'category',
            description: 'Create main categories and subcategories, then edit their names, URLs, imagery, SEO and publication status.',
            columns: [['title', 'Category'], ['parentId', 'Main category'], ['slug', 'URL slug'], ['status', 'Status'], ['updatedAt', 'Last updated']],
            fields: [
                { name: 'title', label: 'Category name', required: true },
                { name: 'slug', label: 'URL slug', required: true },
                { name: 'parentId', label: 'Parent category (leave blank for a main category)', type: 'select' },
                { name: 'status', label: 'Status', type: 'select', options: [
                    { value: 'draft', label: 'Draft / Unpublished' },
                    { value: 'published', label: 'Published' },
                    { value: 'inactive', label: 'Inactive' },
                    { value: 'archived', label: 'Archived' }
                ] },
                { name: 'image', label: 'Category image' },
                { name: 'imageAlt', label: 'Category image alt text' },
                { name: 'description', label: 'Description', type: 'textarea', full: true },
                { name: 'metaTitle', label: 'SEO title' },
                { name: 'robots', label: 'Search indexing', type: 'select', options: [
                    { value: 'index', label: 'Index this category' },
                    { value: 'noindex', label: 'Noindex this category' }
                ] },
                { name: 'metaDescription', label: 'SEO description', type: 'textarea', full: true },
                { name: 'canonicalUrl', label: 'Canonical URL (optional)', type: 'url', maxLength: 2048 },
                { name: 'ogTitle', label: 'Open Graph title' },
                { name: 'ogDescription', label: 'Open Graph description', type: 'textarea', full: true },
                { name: 'ogImage', label: 'Open Graph image', maxLength: 2000 },
                { name: 'ogImageAlt', label: 'Open Graph image alt text' },
                { name: 'schemaJson', label: 'Structured data (JSON-LD, optional)', type: 'textarea', full: true, maxLength: 20000 }
            ]
        },
        enquiries: {
            label: 'Enquiries and leads',
            description: 'Search and filter website leads, assign follow-ups, record internal notes, and export results.'
        },
        seo: {
            label: 'SEO settings',
            description: 'Review SEO settings for every page, product and category here, or edit the item directly in its management section.',
            columns: [['type', 'Type'], ['title', 'Content'], ['slug', 'URL slug'], ['metaTitle', 'SEO title'], ['robots', 'Indexing'], ['canonicalUrl', 'Canonical URL']]
        },
        users: {
            label: 'Users and roles',
            addLabel: 'user',
            description: 'Super Admins manage everything, including users, permissions, settings, enquiries and media. Editors manage pages, products, categories, navigation and SEO. Read-only users can view non-sensitive sections.',
            columns: [['name', 'Name'], ['username', 'Username'], ['email', 'Email'], ['role', 'Role'], ['active', 'Access']],
            fields: [
                { name: 'name', label: 'Full name', required: true },
                { name: 'username', label: 'Username', required: true },
                { name: 'email', label: 'Email', type: 'email', required: true },
                {
                    name: 'role',
                    label: 'Role',
                    type: 'select',
                    options: [
                        { value: 'admin', label: 'Super Admin' },
                        { value: 'editor', label: 'Editor' },
                        { value: 'viewer', label: 'Read-only' }
                    ]
                },
                { name: 'active', label: 'Account active', type: 'checkbox' },
                { name: 'password', label: 'Password (12+ characters)', type: 'password', full: true }
            ]
        },
        settings: {
            label: 'Website settings',
            addLabel: 'settings record',
            description: 'Maintain the core website identity and contact information.',
            columns: [['siteName', 'Website'], ['contactEmail', 'Contact email'], ['phone', 'Phone'], ['updatedAt', 'Last updated']],
            fields: [
                { name: 'siteName', label: 'Website name', required: true },
                { name: 'contactEmail', label: 'Contact email', type: 'email' },
                { name: 'phone', label: 'Phone' },
                { name: 'logo', label: 'Logo URL' },
                { name: 'address', label: 'Address', type: 'textarea', full: true },
                { name: 'header', label: 'Header content or notes', type: 'textarea', full: true },
                { name: 'footer', label: 'Footer notes (not displayed on the website)', type: 'textarea', full: true }
            ]
        }
    };

    const loginScreen = document.getElementById('login-screen');
    const loginForm = document.getElementById('login-form');
    const app = document.getElementById('app');
    const pageContent = document.getElementById('page-content');
    const pageTitle = document.getElementById('page-title');
    const nav = document.getElementById('primary-nav');
    const dialog = document.getElementById('record-dialog');
    const form = document.getElementById('record-form');
    const pageDialog = document.getElementById('page-dialog');
    const pageForm = document.getElementById('page-form');
    const pageEditorFrame = document.getElementById('page-editor-frame');
    const pagePreviewLink = document.getElementById('page-preview-link');
    let csrf = '';
    let siteOrigin = '';
    let currentUser = null;
    let mediaPickerDialog = null;
    let activeSection = 'overview';
    let currentRecords = [];
    let categoryRecords = [];
    let enquiryTeamMembers = [];
    let activePageRecord = null;
    let selectedPageSection = null;
    let selectedPageImage = null;
    let mediaPreviewUrls = [];
    let toastTimer;

    function element(tag, className, text) {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined && text !== null) node.textContent = text;
        return node;
    }

    async function request(action, payload, options) {
        const settings = options || {};
        const isFormData = settings.body instanceof FormData;
        const body = settings.body || Object.assign({ csrf: csrf }, payload || {});
        const response = await fetch(apiUrl + '?action=' + encodeURIComponent(action), {
            method: 'POST',
            credentials: 'same-origin',
            headers: isFormData ? {} : { 'Content-Type': 'application/json' },
            body: isFormData ? body : JSON.stringify(body)
        });
        const result = await response.json().catch(function () { return {}; });
        if (result.csrf) csrf = result.csrf;
        if (result.sessionExpired || (response.status === 401 && currentUser)) showExpiredSession();
        if (!response.ok) throw new Error(result.error || 'The request could not be completed.');
        return result;
    }

    function showExpiredSession() {
        currentUser = null;
        app.hidden = true;
        loginScreen.hidden = false;
        document.getElementById('login-error').textContent = 'Your session has expired. Please sign in again.';
    }

    function showToast(message) {
        const toast = document.getElementById('toast');
        toast.textContent = message;
        toast.classList.add('visible');
        clearTimeout(toastTimer);
        toastTimer = setTimeout(function () { toast.classList.remove('visible'); }, 2800);
    }

    function showNotice(message) {
        const area = document.getElementById('notice-area');
        area.replaceChildren();
        const notice = element('div', 'notice', message);
        area.appendChild(notice);
        setTimeout(function () {
            if (notice.parentNode === area) notice.remove();
        }, 5000);
    }

    function setLoggedIn(user) {
        currentUser = user;
        loginScreen.hidden = true;
        app.hidden = false;
        document.getElementById('user-name').textContent = user.username;
        document.getElementById('user-role').textContent = roleLabel(user.role);
        document.getElementById('user-avatar').textContent = user.username.slice(0, 1).toUpperCase();
        renderNavigation();
        loadSection('overview');
    }

    function automaticPageCanonicalUrl(slug) {
        if (!siteOrigin || !slug) return '';
        return siteOrigin + (slug === 'index' ? '/' : '/' + encodeURIComponent(slug));
    }

    function roleLabel(role) {
        return {
            admin: 'Super Admin',
            editor: 'Editor',
            viewer: 'Read-only'
        }[role] || role;
    }

    function renderNavigation() {
        nav.replaceChildren();
        sections.forEach(function (section) {
            if (currentUser.role !== 'admin' && ['users', 'settings', 'enquiries'].includes(section.id)) return;
            const button = element('button', 'nav-item' + (activeSection === section.id ? ' active' : ''));
            button.type = 'button';
            button.dataset.section = section.id;
            button.appendChild(element('span', 'nav-icon', section.icon));
            button.appendChild(element('span', '', section.label));
            nav.appendChild(button);
        });
    }

    function formatDate(value) {
        if (!value) return '—';
        const date = new Date(value);
        return Number.isNaN(date.getTime()) ? String(value) : date.toLocaleDateString();
    }

    function categoryDisplayName(category) {
        const parent = category.parentId && categoryRecords.find(function (item) {
            return item.id === category.parentId;
        });
        return parent ? parent.title + ' / ' + category.title : category.title;
    }

    function findCategoryRecord(value) {
        return categoryRecords.find(function (item) {
            return item.id === value || item.slug === value || item.title === value;
        });
    }

    function productCategorySelection(value) {
        const category = findCategoryRecord(value);
        if (!category) return { mainId: value || '', subcategoryId: '' };
        return category.parentId
            ? { mainId: category.parentId, subcategoryId: category.id }
            : { mainId: category.id, subcategoryId: '' };
    }

    function populateProductSubcategories(select, mainCategoryId, selectedSubcategoryId) {
        const options = categoryRecords.filter(function (category) {
            return category.parentId === mainCategoryId
                && category.status !== 'archived'
                && category.navigationHidden !== '1';
        });
        const selectedCategory = findCategoryRecord(selectedSubcategoryId);
        if (selectedCategory && selectedCategory.parentId === mainCategoryId
            && selectedCategory.status === 'archived'
            && selectedCategory.navigationHidden !== '1'
            && !options.some(function (category) { return category.id === selectedCategory.id; })) {
            options.push(selectedCategory);
        }

        select.replaceChildren();
        const placeholder = element(
            'option',
            '',
            !mainCategoryId
                ? 'Choose a main category first'
                : options.length ? 'Select a subcategory (optional)' : 'No subcategories - add one in Product Categories'
        );
        placeholder.value = '';
        select.appendChild(placeholder);
        options.forEach(function (category) {
            const option = element(
                'option',
                '',
                category.title + (category.status === 'archived' ? ' (archived)' : '')
            );
            option.value = category.id;
            select.appendChild(option);
        });
        select.value = selectedSubcategoryId || '';
        select.disabled = !mainCategoryId || options.length === 0;
    }

    function cellValue(record, key) {
        if (key === 'updatedAt' || key === 'createdAt') return formatDate(record[key]);
        if (key === 'active') return record[key] === '1' ? 'Active' : 'Inactive';
        if (key === 'robots') return record[key] || 'index';
        if (key === 'canonicalUrl') return record[key] || 'Automatic';
        if (key === 'parentId') {
            const parent = categoryRecords.find(function (item) { return item.id === record.parentId; });
            return parent ? parent.title : 'Main category';
        }
        if (key === 'category') {
            const category = findCategoryRecord(record[key]);
            return category ? categoryDisplayName(category) : record[key];
        }
        return record[key] || '—';
    }

    function createTable(records, columns, actions, emptyMessage) {
        const wrapper = element('div', 'table-panel table-scroll');
        if (!records.length) {
            const empty = element('div', 'empty-state');
            empty.appendChild(element('strong', '', emptyMessage ? 'No matching products' : 'Nothing here yet'));
            empty.appendChild(element('span', '', emptyMessage || 'Add your first item to get started.'));
            wrapper.appendChild(empty);
            return wrapper;
        }
        const table = element('table');
        const head = element('thead');
        const headerRow = element('tr');
        columns.forEach(function (column) { headerRow.appendChild(element('th', '', column[1])); });
        if (actions) headerRow.appendChild(element('th', '', 'Actions'));
        head.appendChild(headerRow);
        table.appendChild(head);
        const body = element('tbody');
        records.forEach(function (record) {
            const row = element('tr');
            columns.forEach(function (column, index) {
                const td = element('td');
                const value = cellValue(record, column[0]);
                if (column[0] === 'status' || column[0] === 'role') {
                    const label = column[0] === 'role' ? roleLabel(value) : value;
                    const status = element('span', 'status ' + String(value).toLowerCase(), label);
                    td.appendChild(status);
                } else if (index === 0) {
                    td.appendChild(element('strong', '', String(value)));
                } else {
                    td.textContent = String(value);
                }
                row.appendChild(td);
            });
            if (actions) {
                const td = element('td');
                const buttonGroup = element('div', 'table-actions');
                const recordCollection = activeSection === 'seo' ? record.seoCollection : activeSection;
                if (['pages', 'products', 'categories'].includes(recordCollection)) {
                    const previewType = recordCollection === 'pages'
                        ? 'page'
                        : recordCollection === 'products' ? 'product' : 'category';
                    const preview = element('a', 'small-button', 'Preview');
                    preview.href = '/backend/public-page.php?slug='
                        + encodeURIComponent(record.slug)
                        + '&preview=1&type=' + previewType;
                    preview.target = '_blank';
                    preview.rel = 'noopener';
                    buttonGroup.appendChild(preview);
                }
                const edit = element('button', 'small-button', 'Edit');
                edit.type = 'button';
                edit.dataset.editId = record.id;
                if (activeSection === 'seo') edit.dataset.editCollection = record.seoCollection;
                buttonGroup.appendChild(edit);
                if (activeSection === 'pages' && currentUser.role !== 'viewer') {
                    const clone = element('button', 'small-button', 'Clone');
                    clone.type = 'button';
                    clone.dataset.clonePageId = record.id;
                    clone.setAttribute('aria-label', 'Clone page ' + record.title);
                    buttonGroup.appendChild(clone);
                }
                if (currentUser.role === 'admin' && !['enquiries', 'settings', 'seo'].includes(activeSection)
                    && !(activeSection === 'users' && record.username === currentUser.username)) {
                    const remove = element('button', 'small-button delete', 'Delete');
                    remove.type = 'button';
                    remove.dataset.deleteId = record.id;
                    buttonGroup.appendChild(remove);
                }
                td.appendChild(buttonGroup);
                row.appendChild(td);
            }
            body.appendChild(row);
        });
        table.appendChild(body);
        wrapper.appendChild(table);
        return wrapper;
    }

    function sectionIntro(definition, addButton) {
        const intro = element('div', 'page-intro');
        const copy = element('div');
        copy.appendChild(element('h2', '', definition.label));
        copy.appendChild(element('p', '', definition.description));
        intro.appendChild(copy);
        if (addButton) {
            const add = element('button', 'button button-primary', '+ Add ' + (definition.addLabel || definition.label.replace(/s$/, '')));
            add.type = 'button';
            add.dataset.add = 'true';
            intro.appendChild(add);
        }
        return intro;
    }

    async function loadSection(sectionId) {
        activeSection = sectionId;
        renderNavigation();
        const section = sections.find(function (item) { return item.id === sectionId; });
        pageTitle.textContent = section ? section.label : 'Dashboard Overview';
        pageContent.replaceChildren(element('div', 'empty-state', 'Loading…'));
        try {
            if (sectionId === 'overview') {
                const data = await request('dashboard');
                renderDashboard(data);
                return;
            }
            if (sectionId === 'media') {
                const data = await request('list', { collection: 'media' });
                currentRecords = data.records;
                renderMedia();
                return;
            }
            if (sectionId === 'navigation') {
                const results = await Promise.all([
                    request('get-navigation'),
                    request('get-footer')
                ]);
                renderNavigationEditor(results[0].record, results[1].record);
                return;
            }
            const definition = definitions[sectionId];
            if (sectionId === 'products') {
                const results = await Promise.all([
                    request('list', { collection: 'products' }),
                    request('list', { collection: 'categories' })
                ]);
                currentRecords = results[0].records;
                categoryRecords = results[1].records;
                renderCollection(sectionId, definition);
                return;
            }
            if (sectionId === 'enquiries') {
                const results = await Promise.all([
                    request('list', { collection: 'enquiries' }),
                    request('list-assignees')
                ]);
                currentRecords = results[0].records;
                enquiryTeamMembers = results[1].records;
                renderEnquiries();
                return;
            }
            if (sectionId === 'seo') {
                const results = await Promise.all([
                    request('list', { collection: 'pages' }),
                    request('list', { collection: 'products' }),
                    request('list', { collection: 'categories' })
                ]);
                categoryRecords = results[2].records;
                currentRecords = results.reduce(function (records, result, index) {
                    const collection = ['pages', 'products', 'categories'][index];
                    return records.concat(result.records.map(function (record) {
                        return Object.assign({}, record, {
                            type: { pages: 'Page', products: 'Product', categories: 'Category' }[collection],
                            seoCollection: collection
                        });
                    }));
                }, []);
                renderCollection(sectionId, definition);
                return;
            }
            const data = await request('list', { collection: sectionId });
            currentRecords = data.records;
            if (sectionId === 'categories') categoryRecords = data.records;
            renderCollection(sectionId, definition);
        } catch (error) {
            pageContent.replaceChildren(element('div', 'notice', error.message));
        }
    }

    function renderDashboard(data) {
        pageContent.replaceChildren();
        const intro = element('div', 'page-intro');
        const copy = element('div');
        copy.appendChild(element('h2', '', 'Good day, ' + currentUser.username));
        copy.appendChild(element('p', '', 'Here is what is happening across your website.'));
        intro.appendChild(copy);
        pageContent.appendChild(intro);

        const stats = [
            ['Total enquiries', data.stats.enquiries, 'All website leads', '✉'],
            ['New enquiries', data.stats.newEnquiries, 'Awaiting review', '＋'],
            ['Pending enquiries', data.stats.pendingEnquiries, 'Follow-up needed', '◷'],
            ['Published pages', data.stats.publishedPages, 'Visible content pages', '▤'],
            ['Total products', data.stats.products, 'In the product catalogue', '◇']
        ];
        const grid = element('div', 'stats-grid');
        stats.forEach(function (stat) {
            const card = element('article', 'stat-card');
            const heading = element('div', 'stat-heading');
            heading.appendChild(element('span', '', stat[0]));
            heading.appendChild(element('span', 'stat-icon', stat[3]));
            card.appendChild(heading);
            card.appendChild(element('strong', 'stat-value', String(stat[1])));
            card.appendChild(element('p', 'stat-caption', stat[2]));
            grid.appendChild(card);
        });
        pageContent.appendChild(grid);

        const dashboardGrid = element('div', 'dashboard-grid');
        dashboardGrid.appendChild(panelWithTable(
            'Recently added products',
            data.recentProducts,
            [['title', 'Product'], ['status', 'Status']],
            'No products have been added yet.'
        ));
        const activityPanel = element('section', 'panel');
        const panelHeading = element('div', 'panel-heading');
        panelHeading.appendChild(element('h3', '', 'Recent admin activity'));
        activityPanel.appendChild(panelHeading);
        const activityBody = element('div', 'panel-body');
        if (!data.activity.length) {
            activityBody.appendChild(element('div', 'empty-state', 'Admin activity will appear here.'));
        } else {
            data.activity.forEach(function (item) {
                const row = element('div', 'activity-row');
                row.appendChild(element('span', 'activity-dot'));
                const text = element('div', 'activity-copy');
                const strong = element('strong', '', item.user || 'Admin');
                text.appendChild(strong);
                text.appendChild(document.createTextNode(' ' + (item.action || 'updated') + ' ' + (item.item || 'content')));
                row.appendChild(text);
                row.appendChild(element('time', 'activity-time', formatDate(item.createdAt)));
                activityBody.appendChild(row);
            });
        }
        activityPanel.appendChild(activityBody);
        dashboardGrid.appendChild(activityPanel);
        pageContent.appendChild(dashboardGrid);
    }

    function panelWithTable(title, records, columns, emptyMessage) {
        const panel = element('section', 'panel');
        panel.appendChild(element('div', 'panel-heading', title));
        const body = element('div', 'panel-body');
        if (!records.length) {
            body.appendChild(element('div', 'empty-state', emptyMessage));
        } else {
            const table = createTable(records, columns, false);
            table.classList.remove('table-panel');
            table.classList.add('table-scroll');
            body.appendChild(table);
        }
        panel.appendChild(body);
        return panel;
    }

    function renderCollection(sectionId, definition) {
        if (sectionId === 'enquiries') {
            renderEnquiries();
            return;
        }
        pageContent.replaceChildren();
        const canAdd = sectionId !== 'enquiries' && sectionId !== 'seo' && currentUser.role !== 'viewer'
            && (sectionId !== 'settings' || currentRecords.length === 0);
        pageContent.appendChild(sectionIntro(definition, canAdd));
        if (sectionId === 'products') {
            const searchLabel = element('label', 'enquiry-filter product-search');
            searchLabel.appendChild(element('span', '', 'Search products'));
            const search = element('input');
            search.type = 'search';
            search.placeholder = 'Name, category, description…';
            search.setAttribute('aria-label', 'Search products by name, category or description');
            searchLabel.appendChild(search);
            pageContent.appendChild(searchLabel);

            let table = createTable(currentRecords, definition.columns, currentUser.role !== 'viewer');
            pageContent.appendChild(table);
            search.addEventListener('input', function () {
                const query = search.value.trim().toLocaleLowerCase();
                const filtered = query ? currentRecords.filter(function (product) {
                    const category = findCategoryRecord(product.category);
                    const subcategory = findCategoryRecord(product.subcategory);
                    const searchable = [
                        product.title,
                        product.slug,
                        product.category,
                        product.subcategory,
                        category ? categoryDisplayName(category) : '',
                        subcategory ? categoryDisplayName(subcategory) : '',
                        product.shortDescription,
                        product.description,
                        product.keyFeatures
                    ].join(' ').toLocaleLowerCase();
                    return searchable.includes(query);
                }) : currentRecords;
                const nextTable = createTable(
                    filtered,
                    definition.columns,
                    currentUser.role !== 'viewer',
                    query ? 'Try a different name, category or description.' : ''
                );
                table.replaceWith(nextTable);
                table = nextTable;
            });
            return;
        }
        pageContent.appendChild(createTable(currentRecords, definition.columns, currentUser.role !== 'viewer'));
    }

    function enquiryHistory(record) {
        let history = record.followUps || [];
        if (typeof history === 'string') {
            try {
                history = JSON.parse(history);
            } catch (error) {
                history = [];
            }
        }
        return Array.isArray(history) ? history : [];
    }

    function enquiryAssignee(id) {
        const member = enquiryTeamMembers.find(function (item) { return item.id === id; });
        if (member) return member.name || member.username;
        if (id && id.indexOf('configured-admin:') === 0) return 'Super Admin (' + id.slice(17) + ')';
        return id || 'Unassigned';
    }

    function enquirySelect(labelText, name, values, selected, allLabel) {
        const label = element('label', 'enquiry-filter');
        label.appendChild(element('span', '', labelText));
        const select = element('select');
        select.name = name;
        if (allLabel) {
            const allOption = element('option', '', allLabel);
            allOption.value = '';
            select.appendChild(allOption);
        }
        values.forEach(function (item) {
            const option = element('option', '', item.label);
            option.value = item.value;
            select.appendChild(option);
        });
        select.value = selected || '';
        label.appendChild(select);
        return label;
    }

    function renderEnquiries() {
        pageContent.replaceChildren();
        const intro = sectionIntro(definitions.enquiries, false);
        const exportButton = element('button', 'button button-primary', 'Export CSV');
        exportButton.type = 'button';
        exportButton.addEventListener('click', function () {
            downloadEnquiriesCsv(filteredEnquiries());
        });
        intro.appendChild(exportButton);
        pageContent.appendChild(intro);

        const filters = element('div', 'enquiry-filters');
        const searchLabel = element('label', 'enquiry-filter enquiry-search');
        searchLabel.appendChild(element('span', '', 'Search'));
        const search = element('input');
        search.type = 'search';
        search.name = 'search';
        search.placeholder = 'Name, email, product, message…';
        searchLabel.appendChild(search);
        filters.appendChild(searchLabel);
        filters.appendChild(enquirySelect('Status', 'status', [
            { value: 'new', label: 'New' },
            { value: 'pending', label: 'Pending' },
            { value: 'resolved', label: 'Resolved' }
        ], '', 'All statuses'));
        filters.appendChild(enquirySelect('Product', 'product', Array.from(new Set(currentRecords
            .map(function (record) { return record.product || record.subject || ''; })
            .filter(Boolean))).sort().map(function (value) {
            return { value: value, label: value };
        }), '', 'All products'));
        filters.appendChild(enquirySelect('Source', 'source', Array.from(new Set(currentRecords
            .map(function (record) { return record.source || record.page || ''; })
            .filter(Boolean))).sort().map(function (value) {
            return { value: value, label: value };
        }), '', 'All sources'));
        filters.appendChild(enquirySelect('Assigned to', 'assignedTo', enquiryTeamMembers.map(function (member) {
            return { value: member.id, label: member.name || member.username };
        }), '', 'Anyone'));
        filters.appendChild(enquirySelect('Date range', 'dateRange', [
            { value: 'today', label: 'Today' },
            { value: '7', label: 'Last 7 days' },
            { value: '30', label: 'Last 30 days' }
        ], '', 'Any time'));
        filters.appendChild(enquirySelect('Spam', 'spam', [
            { value: 'no', label: 'Not spam' },
            { value: 'yes', label: 'Spam' }
        ], '', 'All enquiries'));
        filters.addEventListener('input', updateEnquiryTable);
        filters.addEventListener('change', updateEnquiryTable);
        pageContent.appendChild(filters);

        const panel = element('section', 'table-panel');
        const tableScroll = element('div', 'table-scroll');
        const table = element('table', 'enquiry-table');
        const header = element('thead');
        const headerRow = element('tr');
        ['Contact', 'Product', 'Source', 'Assigned to', 'Status', 'Received', 'Actions'].forEach(function (label) {
            headerRow.appendChild(element('th', '', label));
        });
        header.appendChild(headerRow);
        table.appendChild(header);
        const body = element('tbody');
        body.id = 'enquiry-table-body';
        table.appendChild(body);
        tableScroll.appendChild(table);
        panel.appendChild(tableScroll);
        pageContent.appendChild(panel);
        const count = element('p', 'enquiry-result-count');
        count.id = 'enquiry-result-count';
        pageContent.appendChild(count);
        updateEnquiryTable();
    }

    function filteredEnquiries() {
        const filters = pageContent.querySelector('.enquiry-filters');
        if (!filters) return [];
        const values = {};
        filters.querySelectorAll('input[name], select[name]').forEach(function (control) {
            values[control.name] = control.value.trim();
        });
        const query = (values.search || '').toLowerCase();
        const today = new Date();
        today.setHours(0, 0, 0, 0);
        const selectedDays = values.dateRange === 'today' ? 1 : Number(values.dateRange);
        const dateLimit = values.dateRange
            ? new Date(today.getTime() - (selectedDays - 1) * 86400000)
            : null;

        return currentRecords.filter(function (record) {
            const statusMatches = !values.status || record.status === values.status;
            const product = record.product || record.subject || '';
            const productMatches = !values.product || product === values.product;
            const source = record.source || record.page || '';
            const sourceMatches = !values.source || source === values.source;
            const assignedMatches = !values.assignedTo || record.assignedTo === values.assignedTo;
            const spamMatches = !values.spam || (values.spam === 'yes') === (record.isSpam === '1' || record.isSpam === true);
            const haystack = [
                record.name, record.company, record.email, record.phone, record.subject, product,
                record.productId, record.message, source, record.pageUrl
            ].join(' ').toLowerCase();
            const queryMatches = !query || haystack.indexOf(query) !== -1;
            let dateMatches = true;
            if (dateLimit && record.createdAt) {
                const received = new Date(record.createdAt);
                received.setHours(0, 0, 0, 0);
                dateMatches = received >= dateLimit && received <= today;
            }
            return statusMatches && productMatches && sourceMatches && assignedMatches
                && spamMatches && queryMatches && dateMatches;
        });
    }

    function updateEnquiryTable() {
        const body = document.getElementById('enquiry-table-body');
        if (!body) return;
        const records = filteredEnquiries();
        body.replaceChildren();
        records.forEach(function (record) {
            const row = element('tr');
            const contact = element('td');
            contact.appendChild(element('strong', '', record.name || 'Unknown'));
            if (record.company) contact.appendChild(element('small', 'enquiry-company', record.company));
            contact.appendChild(element('small', 'enquiry-email', record.email || ''));
            row.appendChild(contact);
            row.appendChild(element('td', '', record.product || record.subject || '—'));
            const sourceCell = element('td');
            sourceCell.appendChild(element('span', '', record.source || record.page || 'Website'));
            if (record.pageUrl) sourceCell.appendChild(element('small', 'enquiry-page-url', record.page || record.pageUrl));
            row.appendChild(sourceCell);
            row.appendChild(element('td', '', enquiryAssignee(record.assignedTo)));
            const statusCell = element('td');
            statusCell.appendChild(element('span', 'status ' + (record.isSpam === '1' ? 'spam' : (record.status || 'new')), record.isSpam === '1' ? 'Spam' : (record.status || 'new')));
            row.appendChild(statusCell);
            row.appendChild(element('td', '', formatDate(record.createdAt)));
            const actions = element('td', 'table-actions');
            const viewButton = element('button', 'small-button', 'View');
            viewButton.type = 'button';
            viewButton.dataset.enquiryView = record.id;
            actions.appendChild(viewButton);
            const spamButton = element('button', 'small-button', record.isSpam === '1' ? 'Unmark spam' : 'Mark spam');
            spamButton.type = 'button';
            spamButton.dataset.enquirySpam = record.id;
            actions.appendChild(spamButton);
            const deleteButton = element('button', 'small-button delete', 'Delete');
            deleteButton.type = 'button';
            deleteButton.dataset.enquiryDelete = record.id;
            actions.appendChild(deleteButton);
            row.appendChild(actions);
            body.appendChild(row);
        });
        if (!records.length) {
            const emptyRow = element('tr');
            const emptyCell = element('td', 'empty-state', currentRecords.length
                ? 'No enquiries match these filters.' : 'No website enquiries have been received yet.');
            emptyCell.colSpan = 7;
            emptyRow.appendChild(emptyCell);
            body.appendChild(emptyRow);
        }
        const count = document.getElementById('enquiry-result-count');
        if (count) count.textContent = 'Showing ' + records.length + ' of ' + currentRecords.length + ' enquiries.';
    }

    function downloadEnquiriesCsv(records) {
        const columns = [
            ['Name', 'name'], ['Company', 'company'], ['Email', 'email'], ['Phone', 'phone'],
            ['Product', 'product'], ['Product ID', 'productId'], ['Message', 'message'],
            ['Source', 'source'], ['Page URL', 'pageUrl'], ['Status', 'status'],
            ['Assigned to', 'assignedTo'], ['Spam', 'isSpam'], ['Received', 'createdAt']
        ];
        function escapeCsv(value) {
            let text = String(value === undefined || value === null ? '' : value);
            if (/^\s*[=+\-@]/.test(text)) text = "'" + text;
            return '"' + text.replace(/"/g, '""') + '"';
        }
        const rows = [columns.map(function (column) { return escapeCsv(column[0]); }).join(',')];
        records.forEach(function (record) {
            rows.push(columns.map(function (column) {
                const value = column[1] === 'assignedTo'
                    ? enquiryAssignee(record.assignedTo)
                    : column[1] === 'source'
                        ? (record.source || record.page || '')
                        : column[1] === 'isSpam'
                            ? (record.isSpam === '1' ? 'Yes' : 'No')
                            : record[column[1]];
                return escapeCsv(value);
            }).join(','));
        });
        const blob = new Blob(['\uFEFF' + rows.join('\r\n')], { type: 'text/csv;charset=utf-8' });
        const url = URL.createObjectURL(blob);
        const link = element('a');
        link.href = url;
        link.download = 'danfrost-enquiries-' + new Date().toISOString().slice(0, 10) + '.csv';
        document.body.appendChild(link);
        link.click();
        link.remove();
        URL.revokeObjectURL(url);
    }

    function openEnquiryDialog(record) {
        let dialog = document.getElementById('enquiry-detail-dialog');
        if (!dialog) {
            dialog = element('dialog', 'record-dialog enquiry-dialog');
            dialog.id = 'enquiry-detail-dialog';
            const form = element('form');
            form.id = 'enquiry-detail-form';
            const header = element('div', 'dialog-header');
            const title = element('div');
            title.appendChild(element('p', 'eyebrow', 'ENQUIRY DETAILS'));
            title.appendChild(element('h2', '', 'Website enquiry'));
            header.appendChild(title);
            const close = element('button', 'icon-button', '×');
            close.type = 'button';
            close.setAttribute('aria-label', 'Close');
            close.addEventListener('click', function () { dialog.close(); });
            header.appendChild(close);
            form.appendChild(header);
            form.appendChild(element('div', 'enquiry-detail-grid')).id = 'enquiry-detail-grid';
            form.appendChild(element('h3', 'enquiry-history-title', 'Follow-up history'));
            form.appendChild(element('div', 'enquiry-history')).id = 'enquiry-history';
            const controls = element('div', 'dialog-fields');
            const statusLabel = element('label', 'field');
            statusLabel.appendChild(element('span', '', 'Status'));
            const status = element('select');
            status.name = 'status';
            ['new', 'pending', 'resolved'].forEach(function (value) {
                const option = element('option', '', value.charAt(0).toUpperCase() + value.slice(1));
                option.value = value;
                status.appendChild(option);
            });
            statusLabel.appendChild(status);
            controls.appendChild(statusLabel);
            const assigneeLabel = element('label', 'field');
            assigneeLabel.appendChild(element('span', '', 'Assigned team member'));
            const assignee = element('select');
            assignee.name = 'assignedTo';
            assigneeLabel.appendChild(assignee);
            controls.appendChild(assigneeLabel);
            const followUpLabel = element('label', 'field full');
            followUpLabel.appendChild(element('span', '', 'Add internal follow-up note'));
            const followUp = element('textarea');
            followUp.name = 'followUp';
            followUp.maxLength = 2000;
            followUpLabel.appendChild(followUp);
            controls.appendChild(followUpLabel);
            form.appendChild(controls);
            const error = element('p', 'error-message');
            error.id = 'enquiry-detail-error';
            error.setAttribute('role', 'alert');
            form.appendChild(error);
            const actions = element('div', 'dialog-actions');
            const spam = element('button', 'button button-light', 'Mark spam');
            spam.type = 'button';
            spam.id = 'enquiry-detail-spam';
            spam.addEventListener('click', async function () {
                const activeForm = document.getElementById('enquiry-detail-form');
                try {
                    await request('update-enquiry', {
                        id: activeForm.dataset.recordId,
                        status: activeForm.elements.status.value,
                        assignedTo: activeForm.elements.assignedTo.value,
                        isSpam: activeForm.dataset.isSpam !== '1'
                    });
                    dialog.close();
                    await loadSection('enquiries');
                    showToast('Spam status updated.');
                } catch (error) {
                    document.getElementById('enquiry-detail-error').textContent = error.message;
                }
            });
            actions.appendChild(spam);
            const cancel = element('button', 'button button-light', 'Close');
            cancel.type = 'button';
            cancel.addEventListener('click', function () { dialog.close(); });
            actions.appendChild(cancel);
            const save = element('button', 'button button-primary', 'Save changes');
            save.type = 'submit';
            actions.appendChild(save);
            form.appendChild(actions);
            form.addEventListener('submit', async function (event) {
                event.preventDefault();
                const submit = form.querySelector('button[type="submit"]');
                const errorNode = document.getElementById('enquiry-detail-error');
                submit.disabled = true;
                errorNode.textContent = '';
                try {
                    await request('update-enquiry', {
                        id: form.dataset.recordId,
                        status: form.elements.status.value,
                        assignedTo: form.elements.assignedTo.value,
                        isSpam: form.dataset.isSpam === '1',
                        followUp: form.elements.followUp.value
                    });
                    dialog.close();
                    await loadSection('enquiries');
                    showToast('Enquiry updated.');
                } catch (error) {
                    errorNode.textContent = error.message;
                } finally {
                    submit.disabled = false;
                }
            });
            dialog.appendChild(form);
            document.body.appendChild(dialog);
        }

        const form = dialog.querySelector('form');
        const details = document.getElementById('enquiry-detail-grid');
        details.replaceChildren();
        [
            ['Name', record.name], ['Company', record.company], ['Email', record.email],
            ['Phone', record.phone], ['Product', record.product || record.subject],
            ['Product ID', record.productId], ['Source', record.source || record.page],
            ['Page URL', record.pageUrl || record.page], ['Received', formatDate(record.createdAt)],
            ['Message', record.message]
        ].forEach(function (item) {
            const cell = element('div', 'enquiry-detail-item');
            cell.appendChild(element('span', '', item[0]));
            cell.appendChild(element('strong', '', item[1] || '—'));
            details.appendChild(cell);
        });
        const history = document.getElementById('enquiry-history');
        history.replaceChildren();
        const entries = enquiryHistory(record);
        if (!entries.length && record.note) entries.push({ note: record.note, user: 'Admin', createdAt: record.updatedAt || record.createdAt });
        if (!entries.length) history.appendChild(element('p', 'enquiry-empty-history', 'No follow-up notes have been added.'));
        entries.slice().reverse().forEach(function (item) {
            const entry = element('article', 'enquiry-history-entry');
            entry.appendChild(element('p', '', item.note || ''));
            entry.appendChild(element('small', '', (item.user || 'Admin') + ' · ' + formatDate(item.createdAt)));
            history.appendChild(entry);
        });
        form.dataset.recordId = record.id;
        form.dataset.isSpam = record.isSpam === '1' ? '1' : '0';
        form.elements.status.value = record.status || 'new';
        const assignee = form.elements.assignedTo;
        assignee.replaceChildren();
        const unassigned = element('option', '', 'Unassigned');
        unassigned.value = '';
        assignee.appendChild(unassigned);
        enquiryTeamMembers.forEach(function (member) {
            const option = element('option', '', member.name || member.username);
            option.value = member.id;
            assignee.appendChild(option);
        });
        assignee.value = record.assignedTo || '';
        form.elements.followUp.value = '';
        document.getElementById('enquiry-detail-error').textContent = '';
        document.getElementById('enquiry-detail-spam').textContent = record.isSpam === '1' ? 'Unmark spam' : 'Mark spam';
        dialog.showModal();
    }

    function navigationField(name, labelText, value) {
        const label = element('label', 'field');
        label.appendChild(element('span', '', labelText));
        const input = element('input');
        input.type = 'text';
        input.name = name;
        input.value = value || '';
        label.appendChild(input);
        return label;
    }

    function navigationTextarea(name, labelText, value, maxLength) {
        const label = element('label', 'field full');
        label.appendChild(element('span', '', labelText));
        const textarea = element('textarea');
        textarea.name = name;
        if (maxLength) textarea.maxLength = maxLength;
        textarea.value = value || '';
        label.appendChild(textarea);
        return label;
    }

    function setImageInputValue(input, url, multiple) {
        if (!multiple) {
            input.value = url;
            input.dispatchEvent(new Event('input', { bubbles: true }));
            return;
        }
        const urls = input.value.split(/\r?\n/).map(function (item) { return item.trim(); }).filter(Boolean);
        if (urls.indexOf(url) === -1) urls.push(url);
        input.value = urls.join('\n');
        input.dispatchEvent(new Event('input', { bubbles: true }));
    }

    async function openMediaPicker(multiple, onSelect) {
        const result = await request('list', { collection: 'media' });
        const records = result.records.filter(function (record) { return record.deleted !== '1'; });
        if (mediaPickerDialog) mediaPickerDialog.remove();

        const picker = element('dialog', 'record-dialog image-picker-dialog');
        picker.setAttribute('aria-labelledby', 'image-picker-title');
        const content = element('div', 'image-picker-content');
        const heading = element('div', 'dialog-header');
        const title = element('h2', '', 'Choose from Media Library');
        title.id = 'image-picker-title';
        heading.appendChild(title);
        const close = element('button', 'icon-button', '×');
        close.type = 'button';
        close.setAttribute('aria-label', 'Close image picker');
        close.addEventListener('click', function () { picker.close(); });
        heading.appendChild(close);
        content.appendChild(heading);

        const search = element('input');
        search.type = 'search';
        search.className = 'image-picker-search';
        search.placeholder = 'Search images by filename or alt text';
        search.setAttribute('aria-label', search.placeholder);
        content.appendChild(search);

        const grid = element('div', 'image-picker-grid');
        content.appendChild(grid);
        const error = element('p', 'error-message');
        content.appendChild(error);
        const actions = element('div', 'dialog-actions');
        const cancel = element('button', 'button button-light', 'Cancel');
        cancel.type = 'button';
        cancel.addEventListener('click', function () { picker.close(); });
        actions.appendChild(cancel);
        let addSelected = null;
        const selected = new Set();
        if (multiple) {
            addSelected = element('button', 'button button-primary', 'Add selected images');
            addSelected.type = 'button';
            addSelected.addEventListener('click', function () {
                if (!selected.size) {
                    error.textContent = 'Select at least one image.';
                    return;
                }
                selected.forEach(function (url) { onSelect(url); });
                picker.close();
            });
            actions.appendChild(addSelected);
        }
        content.appendChild(actions);
        picker.appendChild(content);
        document.body.appendChild(picker);
        mediaPickerDialog = picker;

        function renderImages() {
            const query = search.value.trim().toLowerCase();
            const filtered = records.filter(function (record) {
                return [record.filename, record.alt, record.folder].join(' ').toLowerCase().includes(query);
            });
            grid.replaceChildren();
            if (!filtered.length) {
                grid.appendChild(element('div', 'empty-state', records.length
                    ? 'No images match your search.'
                    : 'No images are available yet. Upload images in the Media Library first.'));
                return;
            }
            filtered.forEach(function (record) {
                const url = mediaAssetUrl(record);
                const card = element('label', 'image-picker-card');
                const image = element('img');
                image.src = url;
                image.alt = record.alt || '';
                image.loading = 'lazy';
                card.appendChild(image);
                if (multiple) {
                    const checkbox = element('input');
                    checkbox.type = 'checkbox';
                    checkbox.checked = selected.has(url);
                    checkbox.addEventListener('change', function () {
                        if (checkbox.checked) selected.add(url);
                        else selected.delete(url);
                        error.textContent = '';
                    });
                    card.appendChild(checkbox);
                }
                card.appendChild(element('span', '', record.filename || 'Image'));
                if (!multiple) {
                    card.tabIndex = 0;
                    card.setAttribute('role', 'button');
                    card.addEventListener('click', function () {
                        onSelect(url);
                        picker.close();
                    });
                    card.addEventListener('keydown', function (event) {
                        if (event.key === 'Enter' || event.key === ' ') {
                            event.preventDefault();
                            onSelect(url);
                            picker.close();
                        }
                    });
                }
                grid.appendChild(card);
            });
        }

        search.addEventListener('input', renderImages);
        picker.addEventListener('close', function () {
            picker.remove();
            if (mediaPickerDialog === picker) mediaPickerDialog = null;
        }, { once: true });
        renderImages();
        picker.showModal();
    }

    function uploadMediaFile(file, folder) {
        return prepareMediaUpload(file).then(function (prepared) {
            const data = new FormData();
            data.append('csrf', csrf);
            data.append('folder', folder);
            data.append('file', prepared, prepared.name);
            return request('upload', null, { body: data });
        }).then(function (result) {
            return result.record;
        });
    }

    function imageInputTools(input, options) {
        const settings = options || {};
        const multiple = settings.multiple === true;
        const tools = element('div', 'image-input-tools');
        const choose = element('button', 'small-button', multiple ? 'Choose from library' : 'Choose image');
        choose.type = 'button';
        choose.addEventListener('click', function () {
            openMediaPicker(multiple, function (url) {
                setImageInputValue(input, url, multiple);
            }).catch(function (error) {
                showNotice(error.message);
            });
        });
        tools.appendChild(choose);

        const fileInput = element('input');
        fileInput.type = 'file';
        fileInput.accept = '.jpg,.jpeg,.png,.webp,.svg,.gif,image/jpeg,image/png,image/webp,image/svg+xml,image/gif';
        fileInput.multiple = multiple;
        fileInput.hidden = true;
        fileInput.dataset.imageUpload = 'true';
        fileInput.dataset.imageTarget = input.id;
        fileInput.dataset.imageFolder = settings.folder || 'Website images';
        const upload = element('button', 'small-button', multiple ? 'Upload images' : 'Upload image');
        upload.type = 'button';
        upload.disabled = !currentUser || currentUser.role !== 'admin';
        upload.title = upload.disabled ? 'Only Super Admins can upload media.' : '';
        upload.addEventListener('click', function () { fileInput.click(); });
        tools.appendChild(upload);
        tools.appendChild(fileInput);
        if (upload.disabled) {
            tools.appendChild(element('small', 'muted', 'Upload requires Super Admin access.'));
        }
        return tools;
    }

    function imageFieldEditor(label, input, options) {
        const wrapper = element('div', 'image-field-editor' + (label.classList.contains('full') ? ' full' : ''));
        wrapper.appendChild(label);
        wrapper.appendChild(imageInputTools(input, options));
        return wrapper;
    }

    function navigationImageField(name, labelText, value, folder) {
        const label = navigationField(name, labelText, value);
        const input = label.querySelector('input');
        input.id = 'field-' + String(folder || 'website').toLowerCase() + '-' + name;
        return imageFieldEditor(label, input, { folder: folder });
    }

    function navigationMenuItem(item, depth) {
        const menuItem = element('div', 'navigation-menu-item');
        const fields = element('div', 'navigation-item-fields');
        const label = element('label', 'field');
        label.appendChild(element('span', '', 'Menu label'));
        const labelInput = element('input');
        labelInput.type = 'text';
        labelInput.maxLength = 100;
        labelInput.dataset.navigationLabel = 'true';
        labelInput.value = item.label || '';
        label.appendChild(labelInput);
        fields.appendChild(label);

        const destination = element('label', 'field');
        destination.appendChild(element('span', '', 'Destination URL'));
        const destinationInput = element('input');
        destinationInput.type = 'text';
        destinationInput.dataset.navigationUrl = 'true';
        destinationInput.value = item.url || '#';
        destination.appendChild(destinationInput);
        fields.appendChild(destination);

        const visibility = element('label', 'checkbox-field navigation-visibility');
        const visibilityInput = element('input');
        visibilityInput.type = 'checkbox';
        visibilityInput.dataset.navigationVisible = 'true';
        visibilityInput.checked = item.visible !== false;
        visibility.appendChild(visibilityInput);
        visibility.appendChild(element('span', '', 'Visible'));
        fields.appendChild(visibility);
        menuItem.appendChild(fields);

        const actions = element('div', 'navigation-item-actions');
        [
            ['up', 'Move up'],
            ['down', 'Move down'],
            ['add-child', 'Add submenu'],
            ['remove', 'Remove']
        ].forEach(function (action) {
            const button = element('button', 'small-button' + (action[0] === 'remove' ? ' delete' : ''), action[1]);
            button.type = 'button';
            button.dataset.navigationAction = action[0];
            if (action[0] === 'add-child' && depth >= 2) button.disabled = true;
            actions.appendChild(button);
        });
        menuItem.appendChild(actions);

        const children = element('div', 'navigation-children');
        (Array.isArray(item.children) ? item.children : []).forEach(function (child) {
            children.appendChild(navigationMenuItem(child, depth + 1));
        });
        menuItem.appendChild(children);

        menuItem.addEventListener('click', function (event) {
            const button = event.target.closest('[data-navigation-action]');
            if (!button || button.closest('.navigation-menu-item') !== menuItem) return;
            const action = button.dataset.navigationAction;
            const parent = menuItem.parentElement;
            if (action === 'up' && menuItem.previousElementSibling) {
                parent.insertBefore(menuItem, menuItem.previousElementSibling);
            } else if (action === 'down' && menuItem.nextElementSibling) {
                parent.insertBefore(menuItem.nextElementSibling, menuItem);
            } else if (action === 'add-child' && depth < 2) {
                children.appendChild(navigationMenuItem({
                    label: 'New submenu item',
                    url: '#',
                    visible: true,
                    children: []
                }, depth + 1));
            } else if (action === 'remove') {
                menuItem.remove();
            }
        });
        return menuItem;
    }

    function collectNavigationItems(container) {
        return Array.from(container.children)
            .filter(function (child) { return child.classList.contains('navigation-menu-item'); })
            .map(function (item) {
                const childContainer = item.querySelector('.navigation-children');
                return {
                    label: item.querySelector('[data-navigation-label]').value.trim(),
                    url: item.querySelector('[data-navigation-url]').value.trim(),
                    visible: item.querySelector('[data-navigation-visible]').checked,
                    children: childContainer ? collectNavigationItems(childContainer) : []
                };
            });
    }

    function footerLinkEditor(link) {
        const row = element('div', 'footer-link-row');
        const fields = element('div', 'navigation-item-fields');
        const label = navigationField('footerLinkLabel', 'Link label', link.label);
        label.querySelector('input').maxLength = 100;
        fields.appendChild(label);
        const url = navigationField('footerLinkUrl', 'Destination URL', link.url);
        url.querySelector('input').maxLength = 2048;
        fields.appendChild(url);
        row.appendChild(fields);

        const actions = element('div', 'navigation-item-actions');
        [['up', 'Move up'], ['down', 'Move down'], ['remove', 'Remove']].forEach(function (action) {
            const button = element('button', 'small-button' + (action[0] === 'remove' ? ' delete' : ''), action[1]);
            button.type = 'button';
            button.dataset.footerLinkAction = action[0];
            actions.appendChild(button);
        });
        row.appendChild(actions);
        row.addEventListener('click', function (event) {
            const button = event.target.closest('[data-footer-link-action]');
            if (!button) return;
            const parent = row.parentElement;
            if (button.dataset.footerLinkAction === 'up' && row.previousElementSibling) {
                parent.insertBefore(row, row.previousElementSibling);
            } else if (button.dataset.footerLinkAction === 'down' && row.nextElementSibling) {
                parent.insertBefore(row.nextElementSibling, row);
            } else if (button.dataset.footerLinkAction === 'remove') {
                row.remove();
            }
        });
        return row;
    }

    function footerLinkGroupEditor(group) {
        const panel = element('section', 'footer-link-group');
        const fields = element('div', 'navigation-settings-fields');
        const heading = navigationField('footerGroupHeading', 'Column heading', group.heading);
        heading.querySelector('input').maxLength = 100;
        fields.appendChild(heading);
        panel.appendChild(fields);

        const links = element('div', 'footer-link-rows');
        (Array.isArray(group.links) ? group.links : []).forEach(function (link) {
            links.appendChild(footerLinkEditor(link));
        });
        panel.appendChild(links);

        const actions = element('div', 'navigation-item-actions footer-group-actions');
        const addLink = element('button', 'small-button', 'Add link');
        addLink.type = 'button';
        addLink.addEventListener('click', function () {
            links.appendChild(footerLinkEditor({ label: '', url: '/' }));
        });
        actions.appendChild(addLink);
        const moveUp = element('button', 'small-button', 'Move column up');
        moveUp.type = 'button';
        moveUp.dataset.footerGroupAction = 'up';
        actions.appendChild(moveUp);
        const moveDown = element('button', 'small-button', 'Move column down');
        moveDown.type = 'button';
        moveDown.dataset.footerGroupAction = 'down';
        actions.appendChild(moveDown);
        const remove = element('button', 'small-button delete', 'Remove column');
        remove.type = 'button';
        remove.dataset.footerGroupAction = 'remove';
        actions.appendChild(remove);
        panel.appendChild(actions);
        panel.addEventListener('click', function (event) {
            const button = event.target.closest('[data-footer-group-action]');
            if (!button) return;
            const parent = panel.parentElement;
            if (button.dataset.footerGroupAction === 'up' && panel.previousElementSibling) {
                parent.insertBefore(panel, panel.previousElementSibling);
            } else if (button.dataset.footerGroupAction === 'down' && panel.nextElementSibling) {
                parent.insertBefore(panel.nextElementSibling, panel);
            } else if (button.dataset.footerGroupAction === 'remove') {
                panel.remove();
            }
        });
        return panel;
    }

    function footerSocialLinkEditor(link) {
        const row = element('div', 'footer-social-row');
        const fields = element('div', 'navigation-item-fields');
        const label = navigationField('footerSocialLabel', 'Social link label', link.label);
        label.querySelector('input').maxLength = 50;
        fields.appendChild(label);
        const url = navigationField('footerSocialUrl', 'Destination URL', link.url);
        url.querySelector('input').maxLength = 2048;
        fields.appendChild(url);
        row.appendChild(fields);
        const remove = element('button', 'small-button delete', 'Remove social link');
        remove.type = 'button';
        remove.addEventListener('click', function () { row.remove(); });
        row.appendChild(remove);
        return row;
    }

    function collectFooterGroups(container) {
        return Array.from(container.children)
            .filter(function (group) { return group.classList.contains('footer-link-group'); })
            .map(function (group) {
                return {
                    heading: group.querySelector('[name="footerGroupHeading"]').value.trim(),
                    links: Array.from(group.querySelectorAll('.footer-link-row')).map(function (row) {
                        return {
                            label: row.querySelector('[name="footerLinkLabel"]').value.trim(),
                            url: row.querySelector('[name="footerLinkUrl"]').value.trim()
                        };
                    })
                };
            });
    }

    function collectFooterSocialLinks(container) {
        return Array.from(container.querySelectorAll('.footer-social-row')).map(function (row) {
            return {
                label: row.querySelector('[name="footerSocialLabel"]').value.trim(),
                url: row.querySelector('[name="footerSocialUrl"]').value.trim()
            };
        });
    }

    function renderFooterEditor(record) {
        const form = element('form', 'navigation-settings-form');
        form.id = 'footer-settings-form';

        const brand = element('section', 'panel navigation-settings-panel');
        brand.appendChild(element('div', 'panel-heading', 'Footer brand and copyright'));
        const brandFields = element('div', 'navigation-settings-fields');
        brandFields.appendChild(navigationImageField('logoUrl', 'Footer logo image URL', record.logoUrl, 'Footer'));
        brandFields.appendChild(navigationTextarea('description', 'Footer description', record.description, 2000));
        const copyright = navigationField('copyright', 'Copyright text', record.copyright);
        copyright.querySelector('input').maxLength = 300;
        brandFields.appendChild(copyright);
        brand.appendChild(brandFields);
        form.appendChild(brand);

        const contact = element('section', 'panel navigation-settings-panel');
        contact.appendChild(element('div', 'panel-heading', 'Footer contact details'));
        const contactFields = element('div', 'navigation-settings-fields');
        contactFields.appendChild(navigationTextarea('address', 'Address', record.address, 500));
        contactFields.appendChild(navigationField('phone', 'Phone number', record.phone));
        contactFields.appendChild(navigationField('email', 'Email address', record.email));
        contactFields.appendChild(navigationField('hours', 'Business hours', record.hours));
        contact.appendChild(contactFields);
        form.appendChild(contact);

        const groupsPanel = element('section', 'panel navigation-settings-panel');
        groupsPanel.appendChild(element('div', 'panel-heading', 'Footer link columns'));
        groupsPanel.appendChild(element('p', 'navigation-menu-help', 'Edit the headings and links, then use Move up/down to change their order. Up to three link columns are supported.'));
        const groups = element('div', 'footer-link-groups');
        (Array.isArray(record.groups) ? record.groups : []).forEach(function (group) {
            groups.appendChild(footerLinkGroupEditor(group));
        });
        groupsPanel.appendChild(groups);
        const addGroup = element('button', 'small-button navigation-add-item', 'Add link column');
        addGroup.type = 'button';
        addGroup.addEventListener('click', function () {
            if (groups.children.length >= 3) {
                showNotice('The footer supports up to three link columns.');
                return;
            }
            groups.appendChild(footerLinkGroupEditor({ heading: 'New column', links: [] }));
        });
        groupsPanel.appendChild(addGroup);
        form.appendChild(groupsPanel);

        const socialPanel = element('section', 'panel navigation-settings-panel');
        socialPanel.appendChild(element('div', 'panel-heading', 'Footer social links'));
        socialPanel.appendChild(element('p', 'navigation-menu-help', 'Provide the accessible label and destination URL for each social link.'));
        const socialLinks = element('div', 'footer-social-links');
        (Array.isArray(record.socialLinks) ? record.socialLinks : []).forEach(function (link) {
            socialLinks.appendChild(footerSocialLinkEditor(link));
        });
        socialPanel.appendChild(socialLinks);
        const addSocial = element('button', 'small-button navigation-add-item', 'Add social link');
        addSocial.type = 'button';
        addSocial.addEventListener('click', function () {
            if (socialLinks.children.length >= 10) {
                showNotice('The footer supports up to 10 social links.');
                return;
            }
            socialLinks.appendChild(footerSocialLinkEditor({ label: '', url: 'https://' }));
        });
        socialPanel.appendChild(addSocial);
        form.appendChild(socialPanel);

        const error = element('p', 'error-message');
        error.id = 'footer-error';
        error.setAttribute('role', 'alert');
        form.appendChild(error);
        const actions = element('div', 'dialog-actions');
        const save = element('button', 'button button-primary', 'Save footer');
        save.type = 'submit';
        actions.appendChild(save);
        form.appendChild(actions);
        if (currentUser.role === 'viewer') {
            form.querySelectorAll('input, textarea, button').forEach(function (control) {
                control.disabled = true;
            });
        }
        return form;
    }

    function renderNavigationEditor(record, footerRecord) {
        pageContent.replaceChildren();
        const intro = sectionIntro({
            label: 'Header, footer and navigation',
            description: 'Manage the shared website header, footer content, contact information, and menu links.'
        }, false);
        pageContent.appendChild(intro);

        const form = element('form', 'navigation-settings-form');
        form.id = 'navigation-settings-form';
        const details = element('section', 'panel navigation-settings-panel');
        details.appendChild(element('div', 'panel-heading', 'Header details'));
        const fields = element('div', 'navigation-settings-fields');
        fields.appendChild(navigationImageField('logoUrl', 'Logo image URL', record.logoUrl, 'Header'));
        fields.appendChild(navigationField('phoneNumber', 'Header phone number', record.phoneNumber));
        fields.appendChild(navigationField('whatsappNumber', 'WhatsApp number (country code included)', record.whatsappNumber));
        fields.appendChild(navigationField('enquiryLabel', 'Enquiry button label', record.enquiryLabel));
        fields.appendChild(navigationField('enquiryUrl', 'Enquiry button destination', record.enquiryUrl));
        details.appendChild(fields);
        form.appendChild(details);

        const menuPanel = element('section', 'panel navigation-menu-panel');
        menuPanel.appendChild(element('div', 'panel-heading', 'Main menu'));
        const menuHelp = element('p', 'navigation-menu-help', 'Product category links are synchronized from Product Categories, and their published status controls visibility. Keep category entries here; use this editor for other links and menu ordering.');
        menuPanel.appendChild(menuHelp);
        const menuItems = element('div', 'navigation-menu-items');
        (Array.isArray(record.menuItems) ? record.menuItems : []).forEach(function (item) {
            menuItems.appendChild(navigationMenuItem(item, 0));
        });
        menuPanel.appendChild(menuItems);
        const addItem = element('button', 'small-button navigation-add-item', 'Add menu item');
        addItem.type = 'button';
        addItem.addEventListener('click', function () {
            menuItems.appendChild(navigationMenuItem({
                label: 'New menu item',
                url: '#',
                visible: true,
                children: []
            }, 0));
        });
        menuPanel.appendChild(addItem);
        form.appendChild(menuPanel);

        const error = element('p', 'error-message');
        error.id = 'navigation-error';
        error.setAttribute('role', 'alert');
        form.appendChild(error);
        const actions = element('div', 'dialog-actions');
        const save = element('button', 'button button-primary', 'Save header and menu');
        save.type = 'submit';
        actions.appendChild(save);
        form.appendChild(actions);
        if (currentUser.role === 'viewer') {
            form.querySelectorAll('input, button').forEach(function (control) {
                control.disabled = true;
            });
        }
        pageContent.appendChild(form);
        pageContent.appendChild(renderFooterEditor(footerRecord));
    }

    function pageEditorDocument(content, styleLinks, sourceFile) {
        const title = document.getElementById('page-title-field').value || 'Page editor';
        const escapedTitle = title.replace(/[&<>"']/g, function (character) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[character];
        });
        const sourceStylesheet = /^[a-z0-9][a-z0-9-]*\.html$/i.test(sourceFile || '')
            ? '<link rel="stylesheet" href="/backend/page-editor-styles.php?sourceFile='
                + encodeURIComponent(sourceFile) + '">'
            : '';
        return '<!doctype html><html lang="en"><head><meta charset="utf-8">' +
            '<meta name="viewport" content="width=device-width, initial-scale=1">' +
            '<title>' + escapedTitle + '</title><base href="' + window.location.origin + '/frontend/">' +
            '<link rel="stylesheet" href="/admin/page-editor.css">' +
            styleLinks.map(function (href) {
                return '<link rel="stylesheet" href="' + href + '">';
            }).join('') + sourceStylesheet + '</head><body>' +
            '<main id="page-edit-content" class="cms-page-content" contenteditable="true">' +
            content + '</main></body></html>';
    }

    function pageEditorStyles(sourceStylesheets) {
        const styles = new Set([
            '/frontend/assets/css/header.css',
            '/frontend/assets/css/header-footer.css',
            '/frontend/assets/css/responsive.css',
            '/frontend/assets/css/cms-page-sections.css'
        ]);
        (Array.isArray(sourceStylesheets) ? sourceStylesheets : []).forEach(function (href) {
            if (typeof href === 'string'
                && /^\/frontend\/assets\/css\/[a-z0-9._/-]+\.css$/i.test(href)
                && !/(?:^|\/)\.\.(?:\/|$)/.test(href)) {
                styles.add(href);
            }
        });
        return Array.from(styles);
    }

    function pageContentWithoutSharedChrome(content) {
        const parsed = new DOMParser().parseFromString(
            '<!doctype html><html><body>' + content + '</body></html>',
            'text/html'
        );
        parsed.querySelectorAll(
            'header.main-header, .main-header, footer.main-footer, .main-footer, #cms-site-header, #cms-site-footer'
        ).forEach(function (node) {
            node.remove();
        });
        return parsed.body.innerHTML;
    }

    function setPageEditorImage(url) {
        if (selectedPageImage && selectedPageImage.isConnected) {
            selectedPageImage.setAttribute('src', url);
            selectedPageImage.removeAttribute('srcset');
            selectedPageImage.removeAttribute('sizes');
            return;
        }
        pageEditorFrame.contentDocument.execCommand('insertImage', false, url);
    }

    function setPageEditorContent(content, sourceStylesheets, sourceFile) {
        const styleLinks = pageEditorStyles(sourceStylesheets);
        selectedPageSection = null;
        selectedPageImage = null;
        pageEditorFrame.onload = function () {
            const editorDocument = pageEditorFrame.contentDocument;
            const editable = editorDocument && editorDocument.getElementById('page-edit-content');
            if (!editorDocument || !editable) return;
            editable.setAttribute('contenteditable', 'true');
            editorDocument.addEventListener('click', function (event) {
                if (!editable.contains(event.target)) return;
                selectedPageImage = event.target.nodeType === 1 && event.target.tagName === 'IMG'
                    ? event.target
                    : null;
                if (selectedPageSection) selectedPageSection.classList.remove('cms-editor-selected');
                let section = event.target.nodeType === 1 ? event.target : event.target.parentElement;
                while (section && section.parentElement !== editable) section = section.parentElement;
                selectedPageSection = section;
                if (selectedPageSection) selectedPageSection.classList.add('cms-editor-selected');
            });
        };
        pageEditorFrame.srcdoc = pageEditorDocument(
            pageContentWithoutSharedChrome(content),
            styleLinks,
            sourceFile
        );
    }

    function mediaMimeForExtension(extension) {
        return {
            jpg: 'image/jpeg',
            jpeg: 'image/jpeg',
            png: 'image/png',
            webp: 'image/webp',
            gif: 'image/gif',
            svg: 'image/svg+xml'
        }[String(extension).toLowerCase()] || '';
    }

    function canvasBlob(canvas, mime, quality) {
        return new Promise(function (resolve, reject) {
            canvas.toBlob(function (blob) {
                if (blob) resolve(blob);
                else reject(new Error('The image could not be optimized in this browser.'));
            }, mime, quality);
        });
    }

    async function prepareMediaUpload(file, targetName) {
        const sourceExtension = file.name.split('.').pop().toLowerCase();
        const targetExtension = targetName ? targetName.split('.').pop().toLowerCase() : '';
        const targetMime = targetName ? mediaMimeForExtension(targetExtension) : '';
        if (!['jpg', 'jpeg', 'png', 'webp', 'svg', 'gif'].includes(sourceExtension)) {
            throw new Error(file.name + ' is not a supported image format.');
        }
        if (file.size > 15 * 1024 * 1024) {
            throw new Error(file.name + ' is over the 15 MB source limit.');
        }
        if (sourceExtension === 'svg' || sourceExtension === 'gif') {
            if (file.size > (sourceExtension === 'svg' ? 1024 * 1024 : 4 * 1024 * 1024)) {
                throw new Error(file.name + ' exceeds its file size limit.');
            }
            if (targetMime && mediaMimeForExtension(sourceExtension) !== targetMime) {
                throw new Error('Replace this image with a file in the same format.');
            }
            return file;
        }

        const bitmap = await createImageBitmap(file);
        const scale = Math.min(1, 2400 / Math.max(bitmap.width, bitmap.height));
        const width = Math.max(1, Math.round(bitmap.width * scale));
        const height = Math.max(1, Math.round(bitmap.height * scale));
        const canvas = document.createElement('canvas');
        canvas.width = width;
        canvas.height = height;
        const context = canvas.getContext('2d');
        if (!context) {
            bitmap.close();
            throw new Error(file.name + ' could not be prepared for upload.');
        }
        context.drawImage(bitmap, 0, 0, width, height);
        bitmap.close();

        const originalMime = file.type || mediaMimeForExtension(sourceExtension);
        const outputTypes = targetMime ? [targetMime] : ['image/webp', originalMime];
        let bestBlob = null;
        for (const mime of outputTypes) {
            if (!['image/jpeg', 'image/png', 'image/webp'].includes(mime)) continue;
            const blob = await canvasBlob(canvas, mime, mime === 'image/png' ? undefined : 0.84);
            if (blob.type !== mime) continue;
            if (!bestBlob || blob.size < bestBlob.size) bestBlob = blob;
        }

        if (!bestBlob || (!targetMime && bestBlob.size >= file.size && scale === 1)) {
            if (targetMime && originalMime !== targetMime) {
                throw new Error('This browser could not prepare the replacement in the required format.');
            }
            if (file.size > 4 * 1024 * 1024) {
                throw new Error(file.name + ' remains over 4 MB after optimization.');
            }
            return file;
        }
        if (bestBlob.size > 4 * 1024 * 1024) {
            throw new Error(file.name + ' remains over 4 MB after optimization.');
        }

        const extension = targetMime
            ? targetExtension
            : bestBlob.type === 'image/webp' ? 'webp' : sourceExtension;
        const baseName = file.name.replace(/\.[^.]+$/, '');
        return new File([bestBlob], baseName + '.' + extension, {
            type: bestBlob.type,
            lastModified: file.lastModified
        });
    }

    async function openPageEditor(record) {
        const ogImageInput = document.getElementById('page-og-image');
        if (!ogImageInput.dataset.imageToolsAttached) {
            document.querySelector('.page-image-field').appendChild(imageInputTools(ogImageInput, {
                folder: 'SEO images'
            }));
            ogImageInput.dataset.imageToolsAttached = 'true';
        }
        document.querySelector('[data-page-upload-image]').disabled = currentUser.role !== 'admin';
        document.querySelector('[data-page-upload-image]').title = currentUser.role === 'admin'
            ? ''
            : 'Only Super Admins can upload media.';
        let pageRecord = record;
        if (record && record.id) {
            const result = await request('get-page', { id: record.id });
            pageRecord = result.record;
        }
        activePageRecord = pageRecord ? Object.assign({}, pageRecord) : null;
        pageForm.dataset.recordId = activePageRecord ? activePageRecord.id : '';
        document.getElementById('page-dialog-title').textContent = activePageRecord ? 'Edit page' : 'Create page';
        document.getElementById('page-title-field').value = activePageRecord ? activePageRecord.title : '';
        document.getElementById('page-slug-field').value = activePageRecord ? activePageRecord.slug : '';
        document.getElementById('page-slug-field').dataset.edited = '';
        document.getElementById('page-meta-title').value = activePageRecord ? activePageRecord.metaTitle || '' : '';
        document.getElementById('page-meta-description').value = activePageRecord ? activePageRecord.metaDescription || '' : '';
        const canonicalInput = document.getElementById('page-canonical-url');
        canonicalInput.dataset.automatic = activePageRecord && activePageRecord.canonicalUrl ? '' : 'true';
        canonicalInput.value = activePageRecord && activePageRecord.canonicalUrl
            ? activePageRecord.canonicalUrl
            : automaticPageCanonicalUrl(activePageRecord ? activePageRecord.slug : '');
        document.getElementById('page-robots').value = activePageRecord ? activePageRecord.robots || 'index' : 'index';
        document.getElementById('page-og-title').value = activePageRecord ? activePageRecord.ogTitle || '' : '';
        document.getElementById('page-og-description').value = activePageRecord ? activePageRecord.ogDescription || '' : '';
        document.getElementById('page-og-image').value = activePageRecord ? activePageRecord.ogImage || '' : '';
        document.getElementById('page-og-image-alt').value = activePageRecord ? activePageRecord.ogImageAlt || '' : '';
        document.getElementById('page-schema-json').value = activePageRecord ? activePageRecord.schemaJson || '' : '';
        document.getElementById('page-status-field').value = activePageRecord ? activePageRecord.status : 'draft';
        document.getElementById('page-dialog-error').textContent = '';
        pagePreviewLink.hidden = true;
        document.getElementById('section-template').value = '';
        setPageEditorContent(activePageRecord
            ? activePageRecord.content
            : '<section class="cms-block cms-hero"><h1>Page heading</h1><p>Introduce this page and the information visitors will find here.</p></section>',
            activePageRecord ? activePageRecord.sourceStylesheets : [],
            activePageRecord ? activePageRecord.sourceFile : '');
        pageDialog.showModal();
    }

    async function savePage() {
        const editorDocument = pageEditorFrame.contentDocument;
        const editable = editorDocument && editorDocument.getElementById('page-edit-content');
        if (!editable) throw new Error('The page editor is not ready. Please try again.');
        if (selectedPageSection) selectedPageSection.classList.remove('cms-editor-selected');
        const record = {
            title: document.getElementById('page-title-field').value,
            slug: document.getElementById('page-slug-field').value,
            metaTitle: document.getElementById('page-meta-title').value,
            metaDescription: document.getElementById('page-meta-description').value,
            canonicalUrl: document.getElementById('page-canonical-url').dataset.automatic === 'true'
                ? ''
                : document.getElementById('page-canonical-url').value,
            robots: document.getElementById('page-robots').value,
            ogTitle: document.getElementById('page-og-title').value,
            ogDescription: document.getElementById('page-og-description').value,
            ogImage: document.getElementById('page-og-image').value,
            ogImageAlt: document.getElementById('page-og-image-alt').value,
            schemaJson: document.getElementById('page-schema-json').value,
            status: document.getElementById('page-status-field').value,
            content: editable.innerHTML
        };
        if (pageForm.dataset.recordId) record.id = pageForm.dataset.recordId;
        const result = await request('save', { collection: 'pages', record: record });
        activePageRecord = result.record;
        pageForm.dataset.recordId = result.record.id;
        pagePreviewLink.href = '/backend/public-page.php?slug='
            + encodeURIComponent(result.record.slug) + '&preview=1';
        pagePreviewLink.hidden = false;
        return result.record;
    }

    function mediaAssetUrl(record) {
        const path = record.sourcePath || (record.filename ? 'uploads/' + record.filename : '');
        return path
            ? '/frontend/' + path.split('/').map(encodeURIComponent).join('/')
            : record.url;
    }

    function renderMedia() {
        pageContent.replaceChildren();
        const intro = sectionIntro({
            label: 'Media library',
            description: 'Manage existing site images and uploads. JPG, JPEG, PNG, WebP and GIF are limited to 5 MB; SVG is limited to 1 MB. Raster images are resized to a 2,400 px maximum edge and compressed where smaller.',
        }, false);

        const uploadPanel = element('section', 'panel media-upload-panel');
        uploadPanel.appendChild(element('div', 'panel-heading', 'Add images'));
        const upload = element('form', 'upload-row');
        upload.id = 'media-upload';
        const fileLabel = element('label', 'media-input-field');
        fileLabel.appendChild(element('span', '', 'Choose one or more images'));
        const file = element('input');
        file.type = 'file';
        file.name = 'file';
        file.id = 'media-upload-files';
        file.accept = '.jpg,.jpeg,.png,.webp,.svg,.gif,image/jpeg,image/png,image/webp,image/svg+xml,image/gif';
        file.multiple = true;
        file.required = true;
        file.setAttribute('aria-label', 'Choose images');
        fileLabel.appendChild(file);
        upload.appendChild(fileLabel);

        const folderLabel = element('label', 'media-input-field media-folder-input');
        folderLabel.appendChild(element('span', '', 'Folder / collection'));
        const folder = element('input');
        folder.type = 'text';
        folder.name = 'folder';
        folder.maxLength = 80;
        folder.placeholder = 'e.g. Product catalogue';
        folderLabel.appendChild(folder);
        upload.appendChild(folderLabel);

        const button = element('button', 'button button-primary', 'Upload images');
        button.type = 'submit';
        button.disabled = currentUser.role !== 'admin';
        upload.appendChild(button);
        if (currentUser.role !== 'admin') {
            upload.appendChild(element('span', 'muted', 'Administrator access is required to upload.'));
        }
        uploadPanel.appendChild(upload);
        const uploadStatus = element('p', 'media-upload-status');
        uploadStatus.id = 'media-upload-status';
        uploadPanel.appendChild(uploadStatus);
        const uploadPreview = element('div', 'media-upload-preview');
        uploadPreview.id = 'media-upload-preview';
        uploadPanel.appendChild(uploadPreview);

        const panel = element('section', 'panel');
        const heading = element('div', 'panel-heading');
        heading.appendChild(element('h3', '', 'Image library'));
        const filters = element('div', 'media-filters');
        const search = element('input');
        search.id = 'media-search';
        search.type = 'search';
        search.placeholder = 'Search filename, alt text or folder';
        search.setAttribute('aria-label', 'Search media');
        filters.appendChild(search);
        const folderFilter = element('select');
        folderFilter.id = 'media-folder-filter';
        folderFilter.setAttribute('aria-label', 'Filter by folder');
        folderFilter.appendChild(element('option', '', 'All folders'));
        Array.from(new Set(currentRecords.map(function (record) { return record.folder || 'Uncategorized'; })))
            .sort(function (a, b) { return a.localeCompare(b); })
            .forEach(function (name) { folderFilter.appendChild(element('option', '', name)); });
        filters.appendChild(folderFilter);
        heading.appendChild(filters);
        panel.appendChild(heading);
        const grid = element('div', 'media-grid');
        panel.appendChild(grid);

        pageContent.appendChild(intro);
        pageContent.appendChild(uploadPanel);
        pageContent.appendChild(panel);

        function renderGrid() {
            const query = search.value.trim().toLowerCase();
            const selectedFolder = folderFilter.value;
            const filtered = currentRecords.filter(function (record) {
                const text = [record.filename, record.alt, record.folder, record.type].join(' ').toLowerCase();
                return (!query || text.includes(query))
                    && (selectedFolder === 'All folders' || (record.folder || 'Uncategorized') === selectedFolder);
            });
            grid.replaceChildren();
            if (!filtered.length) {
                grid.appendChild(element('div', 'empty-state', currentRecords.length
                    ? 'No media matches your search.'
                    : 'Your image library is empty.'));
                return;
            }
            filtered.forEach(function (record) {
                const card = element('article', 'media-card');
                const img = element('img');
                img.src = mediaAssetUrl(record);
                img.alt = record.alt || '';
                img.loading = 'lazy';
                card.appendChild(img);
                const caption = element('div', 'media-caption');
                caption.appendChild(element('strong', '', record.filename || 'Image'));
                caption.appendChild(element('span', 'media-details',
                    (record.width && record.height ? record.width + ' × ' + record.height + ' px · ' : '')
                    + formatBytes(record.size) + ' · ' + (record.folder || 'Uncategorized')));

                const altLabel = element('label', 'media-meta-field');
                altLabel.appendChild(element('span', '', 'Alt text'));
                const altInput = element('input');
                altInput.type = 'text';
                altInput.maxLength = 500;
                altInput.value = record.alt || '';
                altInput.dataset.mediaAlt = record.id;
                altInput.setAttribute('aria-label', 'Alt text for ' + record.filename);
                altLabel.appendChild(altInput);
                caption.appendChild(altLabel);

                const folderLabel = element('label', 'media-meta-field');
                folderLabel.appendChild(element('span', '', 'Folder'));
                const folderInput = element('input');
                folderInput.type = 'text';
                folderInput.maxLength = 80;
                folderInput.value = record.folder || '';
                folderInput.dataset.mediaFolder = record.id;
                folderInput.setAttribute('aria-label', 'Folder for ' + record.filename);
                folderLabel.appendChild(folderInput);
                caption.appendChild(folderLabel);

                const usageCount = Number(record.usageCount) || 0;
                caption.appendChild(element('span', 'media-usage' + (usageCount ? ' in-use' : ''),
                    usageCount ? usageCount + ' use' + (usageCount === 1 ? '' : 's') : 'Unused'));
                if (record.usedBy && record.usedBy.length) {
                    caption.appendChild(element('small', 'media-used-by', record.usedBy.slice(0, 3).join(' · ')
                        + (record.usedBy.length > 3 ? ' · +' + (record.usedBy.length - 3) + ' more' : '')));
                }

                const copy = element('button', 'small-button', 'Copy image URL');
                copy.type = 'button';
                copy.dataset.copyUrl = mediaAssetUrl(record);
                caption.appendChild(copy);
                if (currentUser.role === 'admin') {
                    const saveDetails = element('button', 'small-button', 'Save details');
                    saveDetails.type = 'button';
                    saveDetails.dataset.saveMediaId = record.id;
                    caption.appendChild(saveDetails);

                    const replaceInput = element('input');
                    replaceInput.type = 'file';
                    replaceInput.accept = file.accept;
                    replaceInput.hidden = true;
                    replaceInput.dataset.replaceMedia = record.id;
                    replaceInput.setAttribute('aria-label', 'Choose replacement for ' + record.filename);
                    const replace = element('button', 'small-button', 'Replace');
                    replace.type = 'button';
                    replace.dataset.replaceFor = record.id;
                    caption.appendChild(replace);
                    caption.appendChild(replaceInput);

                    const remove = element('button', 'small-button delete', 'Delete');
                    remove.type = 'button';
                    remove.dataset.deleteId = record.id;
                    remove.disabled = usageCount > 0;
                    remove.title = usageCount
                        ? 'Remove references from the listed pages or products before deleting.'
                        : 'Delete unused media.';
                    caption.appendChild(remove);
                }
                card.appendChild(caption);
                grid.appendChild(card);
            });
        }

        search.addEventListener('input', renderGrid);
        folderFilter.addEventListener('change', renderGrid);
        renderGrid();
    }

    function formatBytes(value) {
        const bytes = Number(value) || 0;
        if (bytes < 1024) return bytes + ' B';
        if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + ' KB';
        return (bytes / (1024 * 1024)).toFixed(1) + ' MB';
    }

    function openEditor(record, collectionOverride) {
        const collection = collectionOverride || activeSection;
        const definition = definitions[collection];
        const fieldsContainer = document.getElementById('dialog-fields');
        const existing = record || {};
        const selectedProductCategory = collection === 'products'
            ? productCategorySelection(existing.category)
            : { mainId: '', subcategoryId: '' };
        const itemLabel = definition.addLabel || definition.label.replace(/s$/, '');
        document.getElementById('dialog-title').textContent = (record ? 'Edit ' : 'Add ') + itemLabel;
        document.getElementById('dialog-eyebrow').textContent = record ? 'UPDATE ITEM' : 'NEW ITEM';
        document.getElementById('dialog-error').textContent = '';
        fieldsContainer.replaceChildren();
        definition.fields.forEach(function (field) {
            const label = element('label', 'field' + (field.full ? ' full' : ''));
            label.appendChild(element('span', '', field.label));
            let input;
            if (field.type === 'textarea') {
                input = element('textarea');
            } else if (field.type === 'select') {
                input = element('select');
                if (field.name === 'subcategory' && collection === 'products') {
                    populateProductSubcategories(
                        input,
                        selectedProductCategory.mainId,
                        selectedProductCategory.subcategoryId
                    );
                } else {
                    const categoryHasChildren = field.name === 'parentId'
                        && Boolean(existing.id)
                        && categoryRecords.some(function (category) { return category.parentId === existing.id; });
                    const options = field.name === 'category' && collection === 'products'
                        ? categoryRecords.filter(function (category) {
                            return category.status !== 'archived'
                                && category.navigationHidden !== '1'
                                && !category.parentId;
                        }).map(function (category) { return { value: category.id, label: category.title }; })
                        : field.name === 'parentId'
                            ? categoryRecords.filter(function (category) {
                                return category.status !== 'archived'
                                    && !category.parentId
                                    && category.id !== existing.id
                                    && !categoryHasChildren;
                            }).map(function (category) { return { value: category.id, label: category.title }; })
                            : field.options;
                    if (field.name === 'category' || field.name === 'parentId') {
                        input.appendChild(element(
                            'option',
                            '',
                            field.name === 'category' ? 'Select a main category' : 'Main category (no parent)'
                        ));
                        input.options[0].value = '';
                    }
                    (options || []).forEach(function (option) {
                        const value = typeof option === 'string' ? option : option.value;
                        const label = typeof option === 'string' ? option : option.label;
                        const choice = element('option', '', label);
                        choice.value = value;
                        input.appendChild(choice);
                    });
                    if (field.name === 'category' && collection === 'products'
                        && selectedProductCategory.mainId
                        && !categoryRecords.some(function (category) {
                            return category.id === selectedProductCategory.mainId
                                && category.navigationHidden === '1';
                        })
                        && !Array.from(input.options).some(function (option) {
                            return option.value === selectedProductCategory.mainId;
                        })) {
                        const selectedMainCategory = categoryRecords.find(function (category) {
                            return category.id === selectedProductCategory.mainId;
                        });
                        const fallbackLabel = selectedMainCategory
                            ? selectedMainCategory.title + (selectedMainCategory.status === 'archived' ? ' (archived)' : '')
                            : existing.category;
                        const legacyCategory = element('option', '', fallbackLabel);
                        legacyCategory.value = selectedProductCategory.mainId;
                        input.appendChild(legacyCategory);
                    }
                }
            } else if (field.type === 'checkbox') {
                input = element('input');
                input.type = 'checkbox';
                input.checked = record ? existing[field.name] === '1' : true;
                label.classList.add('checkbox-field');
                label.replaceChildren(input, element('span', '', field.label));
            } else {
                input = element('input');
                input.type = field.type || 'text';
                if (field.type === 'password') input.autocomplete = 'new-password';
            }
            input.name = field.name;
            input.id = 'field-' + field.name;
            if (field.required) input.required = true;
            if (field.type !== 'checkbox') {
                if (field.type === 'select') {
                    if (collection === 'products' && field.name === 'category') {
                        input.value = selectedProductCategory.mainId;
                    } else if (collection === 'products' && field.name === 'subcategory') {
                        input.value = selectedProductCategory.subcategoryId;
                    } else if (existing[field.name]) input.value = existing[field.name];
                    else if (field.name === 'role') input.value = 'editor';
                } else {
                    let value = existing[field.name] || '';
                    if (field.name === 'images') {
                        if (Array.isArray(value)) {
                            value = value.join('\n');
                        } else if (typeof value === 'string' && value.charAt(0) === '[') {
                            try {
                                const parsed = JSON.parse(value);
                                if (Array.isArray(parsed)) value = parsed.join('\n');
                            } catch (error) {
                                value = existing.image || value;
                            }
                        }
                        if (!value) value = existing.image || '';
                    }
                    input.value = value;
                }
            }
            if (field.min !== undefined) input.min = field.min;
            if (field.step !== undefined) input.step = field.step;
            if (field.maxLength !== undefined) input.maxLength = field.maxLength;
            if (field.name === 'password' && record) input.required = false;
            if (field.name === 'password') input.placeholder = record ? 'Leave blank to keep current password' : '';
            label.appendChild(input);
            if (['image', 'images', 'ogImage'].includes(field.name)) {
                fieldsContainer.appendChild(imageFieldEditor(label, input, {
                    multiple: field.name === 'images',
                    folder: collection === 'products' ? 'Products' : collection === 'categories' ? 'Categories' : 'SEO images'
                }));
            } else {
                fieldsContainer.appendChild(label);
            }
        });
        if (collection === 'products') {
            const mainCategorySelect = form.querySelector('[name="category"]');
            const subcategorySelect = form.querySelector('[name="subcategory"]');
            mainCategorySelect.addEventListener('change', function () {
                populateProductSubcategories(subcategorySelect, mainCategorySelect.value, '');
            });
        }
        form.dataset.recordId = record ? record.id : '';
        form.dataset.collection = collection;
        dialog.showModal();
    }

    async function saveRecord(event) {
        event.preventDefault();
        const collection = form.dataset.collection || activeSection;
        const returnSection = activeSection;
        const record = {};
        if (form.dataset.recordId) record.id = form.dataset.recordId;
        new FormData(form).forEach(function (value, key) { record[key] = value; });
        if (collection === 'products') {
            record.category = record.subcategory || record.category;
            delete record.subcategory;
            const images = String(record.images || '').split(/\r?\n/)
                .map(function (image) { return image.trim(); })
                .filter(Boolean);
            record.images = images.join('\n');
            record.image = images[0] || '';
        }
        const activeInput = form.querySelector('[name="active"]');
        if (activeInput) record.active = activeInput.checked ? '1' : '0';
        try {
            await request('save', { collection: collection, record: record });
            dialog.close();
            showToast('Changes saved.');
            await loadSection(returnSection);
        } catch (error) {
            document.getElementById('dialog-error').textContent = error.message;
        }
    }

    async function deleteRecord(id) {
        if (!window.confirm('Delete this item? This cannot be undone.')) return;
        try {
            await request('delete', { collection: activeSection, id: id });
            showToast('Item deleted.');
            await loadSection(activeSection);
        } catch (error) {
            showNotice(error.message);
        }
    }

    nav.addEventListener('click', function (event) {
        const button = event.target.closest('[data-section]');
        if (button) {
            document.querySelector('.sidebar').classList.remove('open');
            loadSection(button.dataset.section);
        }
    });

    pageContent.addEventListener('click', function (event) {
        const enquiryView = event.target.closest('[data-enquiry-view]');
        if (enquiryView) {
            const record = currentRecords.find(function (item) { return item.id === enquiryView.dataset.enquiryView; });
            if (record) openEnquiryDialog(record);
            return;
        }
        const enquirySpam = event.target.closest('[data-enquiry-spam]');
        if (enquirySpam) {
            const record = currentRecords.find(function (item) { return item.id === enquirySpam.dataset.enquirySpam; });
            if (!record) return;
            request('update-enquiry', {
                id: record.id,
                status: record.status || 'new',
                assignedTo: record.assignedTo || '',
                isSpam: record.isSpam !== '1'
            }).then(function () {
                showToast(record.isSpam === '1' ? 'Enquiry removed from spam.' : 'Enquiry marked as spam.');
                return loadSection('enquiries');
            }).catch(function (error) {
                showNotice(error.message);
            });
            return;
        }
        const enquiryDelete = event.target.closest('[data-enquiry-delete]');
        if (enquiryDelete) {
            deleteRecord(enquiryDelete.dataset.enquiryDelete);
            return;
        }
        const addButton = event.target.closest('[data-add]');
        if (addButton) {
            if (activeSection === 'pages') {
                openPageEditor(null).catch(function (error) { showNotice(error.message); });
                return;
            }
            openEditor(null);
            return;
        }
        const cloneButton = event.target.closest('[data-clone-page-id]');
        if (cloneButton) {
            const source = currentRecords.find(function (record) {
                return record.id === cloneButton.dataset.clonePageId;
            });
            if (!source || !window.confirm('Create a draft copy of "' + source.title + '"?')) return;
            cloneButton.disabled = true;
            request('clone-page', { id: source.id }).then(function (result) {
                showToast('Draft copy created: ' + result.record.title);
                return loadSection('pages');
            }).catch(function (error) {
                showNotice(error.message);
            }).finally(function () {
                cloneButton.disabled = false;
            });
            return;
        }
        const editButton = event.target.closest('[data-edit-id]');
        if (editButton) {
            const record = currentRecords.find(function (item) {
                return item.id === editButton.dataset.editId
                    && (activeSection !== 'seo' || item.seoCollection === editButton.dataset.editCollection);
            });
            const collection = activeSection === 'seo' ? editButton.dataset.editCollection : activeSection;
            if (record && collection === 'pages') {
                openPageEditor(record).catch(function (error) { showNotice(error.message); });
            } else if (record) {
                openEditor(record, collection);
            }
            return;
        }
        const deleteButton = event.target.closest('[data-delete-id]');
        if (deleteButton) {
            deleteRecord(deleteButton.dataset.deleteId);
            return;
        }
        const saveMediaButton = event.target.closest('[data-save-media-id]');
        if (saveMediaButton) {
            const card = saveMediaButton.closest('.media-card');
            const altInput = card.querySelector('[data-media-alt]');
            const folderInput = card.querySelector('[data-media-folder]');
            saveMediaButton.disabled = true;
            request('update-media', {
                id: saveMediaButton.dataset.saveMediaId,
                alt: altInput.value,
                folder: folderInput.value
            }).then(function () {
                showToast('Image details saved.');
                return loadSection('media');
            }).catch(function (error) {
                showNotice(error.message);
            }).finally(function () {
                saveMediaButton.disabled = false;
            });
            return;
        }
        const replaceButton = event.target.closest('[data-replace-for]');
        if (replaceButton) {
            const input = replaceButton.closest('.media-card').querySelector('[data-replace-media]');
            input.click();
            return;
        }
        const copyButton = event.target.closest('[data-copy-url]');
        if (copyButton) {
            navigator.clipboard.writeText(new URL(copyButton.dataset.copyUrl, window.location.origin).href)
                .then(function () { showToast('Image URL copied.'); })
                .catch(function () { showNotice('Could not access the clipboard. Copy the URL manually: ' + copyButton.dataset.copyUrl); });
        }
    });

    pageDialog.addEventListener('click', function (event) {
        const formatButton = event.target.closest('[data-format]');
        if (formatButton) {
            pageEditorFrame.contentDocument.execCommand(formatButton.dataset.format, false, null);
            return;
        }
        if (event.target.closest('[data-page-link]')) {
            const url = window.prompt('Enter a link URL (https://, /, #, mailto: or tel:):');
            if (!url) return;
            if (!/^(https?:\/\/|\/|#|mailto:|tel:)/i.test(url) || /^\s*\/\//.test(url)) {
                showNotice('Enter a safe website, email or phone link.');
                return;
            }
            pageEditorFrame.contentDocument.execCommand('createLink', false, url);
            return;
        }
        if (event.target.closest('[data-page-image]')) {
            openMediaPicker(false, function (url) {
                setPageEditorImage(url);
            }).catch(function (error) {
                showNotice(error.message);
            });
            return;
        }
        if (event.target.closest('[data-page-upload-image]')) {
            document.getElementById('page-image-upload').click();
            return;
        }
        if (event.target.closest('[data-page-image-alt]')) {
            if (!selectedPageImage || !selectedPageImage.isConnected) {
                showNotice('Select an image in the page preview first.');
                return;
            }
            const alt = window.prompt('Describe this image for visitors using screen readers:', selectedPageImage.getAttribute('alt') || '');
            if (alt !== null) selectedPageImage.setAttribute('alt', alt.trim());
            return;
        }
        const moveButton = event.target.closest('[data-section-move]');
        if (moveButton && selectedPageSection) {
            const editable = pageEditorFrame.contentDocument.getElementById('page-edit-content');
            if (moveButton.dataset.sectionMove === 'up' && selectedPageSection.previousElementSibling) {
                editable.insertBefore(selectedPageSection, selectedPageSection.previousElementSibling);
            } else if (moveButton.dataset.sectionMove === 'down' && selectedPageSection.nextElementSibling) {
                editable.insertBefore(selectedPageSection.nextElementSibling, selectedPageSection);
            }
            return;
        }
        if (event.target.closest('[data-section-remove]') && selectedPageSection) {
            selectedPageSection.remove();
            selectedPageSection = null;
        }
    });

    document.getElementById('section-template').addEventListener('change', function (event) {
        const templates = {
            hero: '<section class="cms-block cms-hero"><h1>Page heading</h1><p>Write an introduction for this page.</p></section>',
            text: '<section class="cms-block"><h2>Section heading</h2><p>Add your text here.</p></section>',
            'image-text': '<section class="cms-block cms-image-text"><img src="/images/your-image.jpg" alt="Describe the image"><div><h2>Section heading</h2><p>Add supporting text here.</p></div></section>',
            products: '<section class="cms-block"><h2>Featured products</h2><div class="cms-product-grid"><article class="cms-product-card"><h3>Product name</h3><p>Short product description.</p></article><article class="cms-product-card"><h3>Product name</h3><p>Short product description.</p></article></div></section>',
            faq: '<section class="cms-block"><h2>Frequently asked questions</h2><details><summary>Question</summary><p>Answer</p></details><details><summary>Question</summary><p>Answer</p></details></section>',
            testimonials: '<section class="cms-block"><h2>Customer testimonials</h2><div class="cms-testimonial-grid"><blockquote class="cms-testimonial-card"><p>Customer feedback goes here.</p><cite>Customer name</cite></blockquote><blockquote class="cms-testimonial-card"><p>Customer feedback goes here.</p><cite>Customer name</cite></blockquote></div></section>',
            cta: '<section class="cms-block cms-cta"><h2>How can we help?</h2><p>Contact our team for more information.</p><a class="cms-button" href="/contact">Make an enquiry</a></section>'
        };
        const markup = templates[event.target.value];
        if (!markup) return;
        const editable = pageEditorFrame.contentDocument.getElementById('page-edit-content');
        editable.insertAdjacentHTML('beforeend', markup);
        event.target.value = '';
    });

    document.getElementById('page-title-field').addEventListener('input', function (event) {
        const slug = document.getElementById('page-slug-field');
        if (!pageForm.dataset.recordId && !slug.dataset.edited) {
            slug.value = event.target.value.toLowerCase().trim()
                .replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '').slice(0, 120);
            const canonicalInput = document.getElementById('page-canonical-url');
            if (canonicalInput.dataset.automatic === 'true') {
                canonicalInput.value = automaticPageCanonicalUrl(slug.value);
            }
        }
    });
    document.getElementById('page-slug-field').addEventListener('input', function (event) {
        event.target.dataset.edited = 'true';
        const canonicalInput = document.getElementById('page-canonical-url');
        if (canonicalInput.dataset.automatic === 'true') {
            canonicalInput.value = automaticPageCanonicalUrl(event.target.value);
        }
    });
    document.getElementById('page-canonical-url').addEventListener('input', function (event) {
        const automaticUrl = automaticPageCanonicalUrl(document.getElementById('page-slug-field').value);
        if (!event.target.value.trim() || event.target.value === automaticUrl) {
            event.target.dataset.automatic = 'true';
            event.target.value = automaticUrl;
            return;
        }
        event.target.dataset.automatic = '';
    });

    pageForm.addEventListener('submit', async function (event) {
        event.preventDefault();
        const saveButton = document.getElementById('page-save');
        saveButton.disabled = true;
        document.getElementById('page-dialog-error').textContent = '';
        try {
            await savePage();
            pageDialog.close();
            showToast('Page saved.');
            await loadSection(activeSection);
        } catch (error) {
            document.getElementById('page-dialog-error').textContent = error.message;
        } finally {
            saveButton.disabled = false;
        }
    });
    document.getElementById('page-save-preview').addEventListener('click', async function () {
        if (!pageForm.reportValidity()) return;
        const previewButton = document.getElementById('page-save-preview');
        const previewWindow = window.open('about:blank', '_blank');
        if (previewWindow) previewWindow.opener = null;
        previewButton.disabled = true;
        document.getElementById('page-dialog-error').textContent = '';
        try {
            await savePage();
            await loadSection(activeSection);
            if (previewWindow) {
                pageDialog.close();
                previewWindow.location.href = pagePreviewLink.href;
            } else {
                showNotice('Page saved. Pop-up was blocked; use Open preview to view your changes.');
            }
        } catch (error) {
            if (previewWindow) previewWindow.close();
            document.getElementById('page-dialog-error').textContent = error.message;
        } finally {
            previewButton.disabled = false;
        }
    });
    document.getElementById('page-dialog-close').addEventListener('click', function () { pageDialog.close(); });
    document.getElementById('page-dialog-cancel').addEventListener('click', function () { pageDialog.close(); });

    pageContent.addEventListener('submit', async function (event) {
        if (event.target.id !== 'navigation-settings-form') return;
        event.preventDefault();
        const form = event.target;
        const save = form.querySelector('button[type="submit"]');
        const error = form.querySelector('#navigation-error');
        save.disabled = true;
        error.textContent = '';
        try {
            await request('save-navigation', {
                record: {
                    logoUrl: form.querySelector('[name="logoUrl"]').value,
                    phoneNumber: form.querySelector('[name="phoneNumber"]').value,
                    whatsappNumber: form.querySelector('[name="whatsappNumber"]').value,
                    enquiryLabel: form.querySelector('[name="enquiryLabel"]').value,
                    enquiryUrl: form.querySelector('[name="enquiryUrl"]').value,
                    menuItems: JSON.stringify(collectNavigationItems(form.querySelector('.navigation-menu-items')))
                }
            });
            showToast('Header and navigation saved.');
        } catch (saveError) {
            error.textContent = saveError.message;
        } finally {
            if (save.isConnected) save.disabled = false;
        }
    });

    pageContent.addEventListener('submit', async function (event) {
        if (event.target.id !== 'footer-settings-form') return;
        event.preventDefault();
        const form = event.target;
        const save = form.querySelector('button[type="submit"]');
        const error = form.querySelector('#footer-error');
        save.disabled = true;
        error.textContent = '';
        try {
            await request('save-footer', {
                record: {
                    logoUrl: form.querySelector('[name="logoUrl"]').value,
                    description: form.querySelector('[name="description"]').value,
                    socialLinks: collectFooterSocialLinks(form.querySelector('.footer-social-links')),
                    groups: collectFooterGroups(form.querySelector('.footer-link-groups')),
                    address: form.querySelector('[name="address"]').value,
                    phone: form.querySelector('[name="phone"]').value,
                    email: form.querySelector('[name="email"]').value,
                    hours: form.querySelector('[name="hours"]').value,
                    copyright: form.querySelector('[name="copyright"]').value
                }
            });
            showToast('Footer saved.');
        } catch (saveError) {
            error.textContent = saveError.message;
        } finally {
            if (save.isConnected) save.disabled = false;
        }
    });

    pageContent.addEventListener('submit', async function (event) {
        if (event.target.id !== 'media-upload') return;
        event.preventDefault();
        const files = Array.from(event.target.querySelector('[name="file"]').files);
        const folder = event.target.querySelector('[name="folder"]').value;
        const submitButton = event.target.querySelector('[type="submit"]');
        const status = document.getElementById('media-upload-status');
        if (!files.length) return;
        if (files.length > 10) {
            showNotice('Upload up to 10 images at a time.');
            return;
        }
        submitButton.disabled = true;
        let uploaded = 0;
        const failures = [];
        for (let index = 0; index < files.length; index++) {
            status.textContent = 'Preparing ' + (index + 1) + ' of ' + files.length + ': ' + files[index].name;
            try {
                const prepared = await prepareMediaUpload(files[index]);
                const data = new FormData();
                data.append('csrf', csrf);
                data.append('folder', folder);
                data.append('file', prepared, prepared.name);
                await request('upload', null, { body: data });
                uploaded++;
            } catch (error) {
                failures.push(files[index].name + ': ' + error.message);
            }
        }
        submitButton.disabled = false;
        status.textContent = uploaded ? uploaded + ' image' + (uploaded === 1 ? '' : 's') + ' uploaded.' : '';
        mediaPreviewUrls.forEach(function (url) { URL.revokeObjectURL(url); });
        mediaPreviewUrls = [];
        await loadSection('media');
        if (uploaded) showToast(uploaded + ' image' + (uploaded === 1 ? '' : 's') + ' uploaded.');
        if (failures.length) showNotice(failures.join(' | '));
    });

    document.body.addEventListener('change', async function (event) {
        const pageImageInput = event.target.closest('[data-page-editor-upload]');
        if (pageImageInput && pageImageInput.files && pageImageInput.files.length) {
            const imageFile = pageImageInput.files[0];
            pageImageInput.value = '';
            try {
                const record = await uploadMediaFile(imageFile, 'Page content');
                setPageEditorImage(mediaAssetUrl(record));
                showToast('Image uploaded and inserted into the page.');
            } catch (error) {
                showNotice(error.message);
            }
            return;
        }
        const input = event.target.closest('[data-image-upload]');
        if (!input || !input.files || !input.files.length) return;
        const target = document.getElementById(input.dataset.imageTarget);
        const files = Array.from(input.files);
        input.value = '';
        if (!target) {
            showNotice('The image field is no longer available. Reopen the editor and try again.');
            return;
        }
        if (files.length > 10) {
            showNotice('Upload up to 10 images at a time.');
            return;
        }

        const uploadButton = input.parentElement.querySelector('button:last-of-type');
        if (uploadButton) uploadButton.disabled = true;
        const uploadedUrls = [];
        const failures = [];
        for (let index = 0; index < files.length; index++) {
            try {
                const record = await uploadMediaFile(files[index], input.dataset.imageFolder || 'Website images');
                uploadedUrls.push(mediaAssetUrl(record));
            } catch (error) {
                failures.push(files[index].name + ': ' + error.message);
            }
        }
        uploadedUrls.forEach(function (url) {
            setImageInputValue(target, url, input.multiple);
        });
        if (uploadButton) uploadButton.disabled = false;
        if (uploadedUrls.length) {
            showToast(uploadedUrls.length + ' image' + (uploadedUrls.length === 1 ? '' : 's') + ' uploaded and added.');
        }
        if (failures.length) showNotice(failures.join(' | '));
    });

    pageContent.addEventListener('change', async function (event) {
        const input = event.target.closest('[data-replace-media]');
        if (input && input.files && input.files.length) {
            const record = currentRecords.find(function (item) { return item.id === input.dataset.replaceMedia; });
            const replaceButton = input.closest('.media-card').querySelector('[data-replace-for]');
            replaceButton.disabled = true;
            try {
                const prepared = await prepareMediaUpload(input.files[0], record.filename);
                const data = new FormData();
                data.append('csrf', csrf);
                data.append('id', record.id);
                data.append('file', prepared, prepared.name);
                await request('replace', null, { body: data });
                showToast('Image replaced. Existing page and product references remain intact.');
                await loadSection('media');
            } catch (error) {
                showNotice(error.message);
                replaceButton.disabled = false;
            }
            return;
        }

        if (event.target.id !== 'media-upload-files') return;
        mediaPreviewUrls.forEach(function (url) { URL.revokeObjectURL(url); });
        mediaPreviewUrls = [];
        const preview = document.getElementById('media-upload-preview');
        const status = document.getElementById('media-upload-status');
        preview.replaceChildren();
        const files = Array.from(event.target.files || []);
        status.textContent = files.length > 10 ? 'Select no more than 10 images per batch.' : '';
        files.slice(0, 10).forEach(function (file) {
            const item = element('div', 'media-preview-item');
            const image = element('img');
            const url = URL.createObjectURL(file);
            mediaPreviewUrls.push(url);
            image.src = url;
            image.alt = '';
            item.appendChild(image);
            const details = element('span', '', file.name + ' · ' + formatBytes(file.size));
            item.appendChild(details);
            preview.appendChild(item);
        });
    });

    loginForm.addEventListener('submit', async function (event) {
        event.preventDefault();
        const errorElement = document.getElementById('login-error');
        errorElement.textContent = '';
        const data = new FormData(loginForm);
        try {
            const result = await request('login', {
                username: data.get('username'),
                password: data.get('password')
            });
            csrf = result.csrf;
            siteOrigin = result.siteOrigin;
            loginForm.reset();
            setLoggedIn(result.user);
        } catch (error) {
            errorElement.textContent = error.message;
        }
    });

    form.addEventListener('submit', saveRecord);
    document.getElementById('dialog-close').addEventListener('click', function () { dialog.close(); });
    document.getElementById('dialog-cancel').addEventListener('click', function () { dialog.close(); });
    document.getElementById('logout-button').addEventListener('click', async function () {
        try {
            const result = await request('logout');
            csrf = result.csrf;
            currentUser = null;
            loginScreen.hidden = false;
            app.hidden = true;
        } catch (error) {
            showNotice(error.message);
        }
    });
    document.getElementById('mobile-menu').addEventListener('click', function () {
        document.querySelector('.sidebar').classList.toggle('open');
    });

    async function start() {
        try {
            const bootstrap = await request('bootstrap');
            csrf = bootstrap.csrf;
            siteOrigin = bootstrap.siteOrigin;
            document.getElementById('setup-notice').hidden = bootstrap.configured;
            if (bootstrap.sessionExpired) showExpiredSession();
            if (bootstrap.user) {
                setLoggedIn(bootstrap.user);
            } else {
                loginScreen.hidden = false;
            }
        } catch (error) {
            loginScreen.hidden = false;
            document.getElementById('login-error').textContent = error.message;
        }
    }

    start();
}());
