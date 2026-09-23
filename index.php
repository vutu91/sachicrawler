<!-- D:\laragon\www\1-sachicrawler\index.php -->

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SachiCrawler Engine - PHP 8.3</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-100 text-slate-800 p-6 min-h-screen">
    <div class="max-w-6xl mx-auto space-y-6">
        <header class="border-b border-slate-200 pb-4 flex justify-between items-center">
            <div>
                <h1 class="text-2xl font-bold text-emerald-600">SachiCrawler Engine (PHP 8.3)</h1>
                <p class="text-slate-500 text-sm">Chạy trên miền: <code class="bg-slate-200 text-emerald-800 px-2 py-0.5 rounded font-mono">http://1-sachicrawler.l/</code></p>
            </div>
            
            <div class="flex items-center gap-3">
                <div class="flex items-center gap-2 bg-white px-3 py-1.5 rounded-lg border border-slate-300 shadow-sm">
                    <label for="project_select" class="text-xs font-bold text-slate-600 whitespace-nowrap">📂 Chọn dự án:</label>
                    <select id="project_select" onchange="loadProjectConfig(this.value)" class="bg-slate-50 border border-slate-300 rounded px-2 py-1 text-xs font-semibold text-emerald-700 focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                        <option value="">-- Chọn dự án cũ --</option>
                    </select>
                </div>
                <button type="button" onclick="clearSavedData()" class="px-3 py-2 bg-slate-200 hover:bg-slate-300 text-slate-700 rounded-lg text-xs font-semibold transition-colors">
                    🔄 Xóa bộ nhớ đệm Form
                </button>
            </div>
        </header>

        <form id="crawlerForm" class="space-y-6">
            <div class="bg-white p-5 rounded-xl border border-slate-200 shadow-sm space-y-4">
                <h2 class="font-semibold text-lg text-slate-900 border-b border-slate-100 pb-2">1. Chế độ thu thập link</h2>
                
                <div class="flex gap-6">
                    <label class="flex items-center gap-2 cursor-pointer font-medium text-slate-700">
                        <input type="radio" name="mode" value="mode1" checked onchange="toggleMode(); saveFormState();" class="accent-emerald-600 w-4 h-4">
                        <span>Cách 1: Nhập danh sách Link trực tiếp</span>
                    </label>
                    <label class="flex items-center gap-2 cursor-pointer font-medium text-slate-700">
                        <input type="radio" name="mode" value="mode2" onchange="toggleMode(); saveFormState();" class="accent-emerald-600 w-4 h-4">
                        <span>Cách 2: Quét tự động theo Phân trang / Danh mục</span>
                    </label>
                </div>

                <div id="mode1_config" class="pt-2 space-y-3">
                    <div class="w-1/3">
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Category (ID danh mục):</label>
                        <input type="number" name="mode1_category" id="mode1_category" value="1" oninput="saveFormState()" class="w-full bg-slate-50 border border-slate-300 rounded p-2 text-sm text-slate-900 focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Danh sách URL bài viết (mỗi link 1 dòng):</label>
                        <textarea name="manual_links" id="manual_links" rows="5" oninput="saveFormState()" class="w-full bg-slate-50 border border-slate-300 rounded-lg p-2.5 text-sm text-slate-900 focus:ring-2 focus:ring-emerald-500 focus:outline-none font-mono" placeholder="https://imcs.vn/tin-tuc-imcs/bai-viet-1.html&#10;https://imcs.vn/tin-tuc-imcs/bai-viet-2.html"></textarea>
                    </div>
                </div>

                <div id="mode2_config" class="hidden pt-2 space-y-4">
                    <div class="flex justify-between items-center">
                        <span class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Danh sách các bộ danh mục cần quét:</span>
                        <button type="button" onclick="addCategoryGroup(); saveFormState();" class="px-3 py-1.5 bg-emerald-50 hover:bg-emerald-100 border border-emerald-300 text-emerald-700 rounded-lg text-xs font-medium transition-colors">
                            + Thêm bộ danh mục
                        </button>
                    </div>

                    <div id="categoryContainer" class="space-y-4"></div>
                </div>
            </div>

            <div class="bg-white p-5 rounded-xl border border-slate-200 shadow-sm space-y-4">
                <div class="flex justify-between items-center border-b border-slate-100 pb-2">
                    <h2 class="font-semibold text-lg text-slate-900">2. Cấu hình Bóc tách (Key - CSS Selector - Exclude Selectors)</h2>
                    <span class="text-xs text-slate-400">Tự động thêm ô mới khi điền vào ô trống ở cuối</span>
                </div>
                <div id="selectorContainer" class="space-y-3"></div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-4 bg-white p-4 rounded-xl border border-slate-200 shadow-sm">
                <div class="flex flex-wrap gap-3 items-center">
                    <button type="button" onclick="runProcess('list_links')" class="px-4 py-2.5 bg-blue-600 hover:bg-blue-700 text-white rounded-lg font-semibold text-sm shadow-sm transition-colors">
                        1. Liệt kê link
                    </button>
                    <button type="button" onclick="runProcess('crawl_test')" class="px-4 py-2.5 bg-amber-600 hover:bg-amber-700 text-white rounded-lg font-semibold text-sm shadow-sm transition-colors">
                        2. Chạy TEST 5 trang
                    </button>
                    <button type="button" onclick="runProcess('crawl_all')" class="px-4 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg font-semibold text-sm shadow-sm transition-colors">
                        3. Chạy TOÀN BỘ bài viết
                    </button>
                    <button type="button" onclick="runS3Upload()" class="px-4 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg font-semibold text-sm shadow-sm transition-colors flex items-center gap-1.5">
                        <span>☁️ 4. Upload lên S3</span>
                    </button>
                </div>

                <div class="flex items-center gap-2 bg-slate-50 px-3 py-1.5 rounded-lg border border-slate-200">
                    <label for="project_code" class="text-xs font-bold text-slate-600 whitespace-nowrap">Mã dự án:</label>
                    <input type="text" name="project_code" id="project_code" value="0-demo" oninput="saveFormState()" placeholder="0-demo" class="w-32 bg-white border border-slate-300 rounded px-2 py-1 text-sm text-emerald-700 font-bold focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                </div>
            </div>
        </form>

        <div class="bg-slate-900 border border-slate-800 rounded-xl p-5 font-mono text-sm md:text-base space-y-3 h-[32rem] overflow-y-auto text-slate-100 shadow-inner leading-relaxed" id="terminalLog">
            <div class="text-slate-500">// Terminal sẵn sàng. Bấm nút phía trên để bắt đầu...</div>
        </div>
    </div>

    <script>
        const STORAGE_KEY = 'sachicrawler_form_data_v6';

        document.addEventListener('DOMContentLoaded', () => {
            restoreFormState();
            fetchProjectList();
        });

        // Lấy danh sách dự án từ storage/configs
        function fetchProjectList() {
            fetch('process.php?action=get_configs')
                .then(res => res.json())
                .then(data => {
                    if (data.success && data.projects) {
                        const select = document.getElementById('project_select');
                        select.innerHTML = '<option value="">-- Chọn dự án cũ --</option>';
                        data.projects.forEach(code => {
                            const option = document.createElement('option');
                            option.value = code;
                            option.textContent = code;
                            select.appendChild(option);
                        });
                    }
                }).catch(e => console.error('Lỗi danh sách dự án:', e));
        }

        // Tải cấu hình khi chọn dự án từ Select
        function loadProjectConfig(projectCode) {
            if (!projectCode) return;

            fetch(`process.php?action=load_config&code=${encodeURIComponent(projectCode)}`)
                .then(res => res.json())
                .then(data => {
                    if (data.project_code) {
                        applyConfigToForm(data);
                        saveFormState();
                        appendLog(`Đã tải cấu hình dự án [${projectCode}] thành công!`, 'success');
                    }
                }).catch(e => alert('Không thể tải cấu hình dự án này!'));
        }

        // Gán dữ liệu cấu hình vào Form UI
        function applyConfigToForm(data) {
            if (data.project_code) document.getElementById('project_code').value = data.project_code;
            if (data.mode) {
                const radio = document.querySelector(`input[name="mode"][value="${data.mode}"]`);
                if (radio) radio.checked = true;
            }
            toggleMode();

            if (data.manual_links !== undefined) document.getElementById('manual_links').value = data.manual_links;
            if (data.mode1_category !== undefined) document.getElementById('mode1_category').value = data.mode1_category;

            const catContainer = document.getElementById('categoryContainer');
            catContainer.innerHTML = '';

            const categories = data.categories || [];
            const mainUrls = data.main_urls || [];
            const pagePatterns = data.page_patterns || [];
            const articlePatterns = data.article_patterns || [];
            const listBoxSel = data.list_box_selectors || [];
            const listThumbSel = data.list_thumb_selectors || [];
            const listDateSel = data.list_date_selectors || [];
            const listSummarySel = data.list_summary_selectors || [];

            if (mainUrls.length > 0) {
                for (let k = 0; k < mainUrls.length; k++) {
                    addCategoryGroup(
                        categories[k] || '1',
                        mainUrls[k] || '',
                        pagePatterns[k] || '',
                        articlePatterns[k] || '',
                        listBoxSel[k] || '',
                        listThumbSel[k] || '',
                        listDateSel[k] || '',
                        listSummarySel[k] || ''
                    );
                }
            } else {
                addCategoryGroup();
            }

            const selContainer = document.getElementById('selectorContainer');
            selContainer.innerHTML = '';

            const keys = data.field_keys || [];
            const selectors = data.field_selectors || [];
            const excludes = data.field_excludes || [];

            if (keys.length > 0) {
                for (let i = 0; i < keys.length; i++) {
                    if (keys[i] || selectors[i]) {
                        createFieldRow(keys[i], selectors[i], excludes[i] || '');
                    }
                }
            }
            ensureTrailingEmptyRow();
        }

        function toggleMode() {
            const mode = document.querySelector('input[name="mode"]:checked').value;
            document.getElementById('mode1_config').classList.toggle('hidden', mode !== 'mode1');
            document.getElementById('mode2_config').classList.toggle('hidden', mode !== 'mode2');
        }

        function saveFormState() {
            const mode = document.querySelector('input[name="mode"]:checked').value;
            const projectCode = document.getElementById('project_code').value;
            const manualLinks = document.getElementById('manual_links').value;
            const mode1Cat = document.getElementById('mode1_category').value;

            const categories = [];
            document.querySelectorAll('.category-group').forEach(group => {
                categories.push({
                    cat: group.querySelector('input[name="categories[]"]').value,
                    main_url: group.querySelector('input[name="main_urls[]"]').value,
                    page_pattern: group.querySelector('input[name="page_patterns[]"]').value,
                    article_pattern: group.querySelector('input[name="article_patterns[]"]').value,
                    list_box_selector: group.querySelector('input[name="list_box_selectors[]"]').value,
                    list_thumb_selector: group.querySelector('input[name="list_thumb_selectors[]"]').value,
                    list_date_selector: group.querySelector('input[name="list_date_selectors[]"]').value,
                    list_summary_selector: group.querySelector('input[name="list_summary_selectors[]"]').value
                });
            });

            const fields = [];
            document.querySelectorAll('.field-row').forEach(row => {
                const key = row.querySelector('input[name="field_keys[]"]').value;
                const selector = row.querySelector('input[name="field_selectors[]"]').value;
                const exclude = row.querySelector('input[name="field_excludes[]"]').value;
                fields.push({ key, selector, exclude });
            });

            const formData = { mode, projectCode, manualLinks, mode1Cat, categories, fields };
            localStorage.setItem(STORAGE_KEY, JSON.stringify(formData));
        }

        function restoreFormState() {
            const saved = localStorage.getItem(STORAGE_KEY);
            if (!saved) {
                addCategoryGroup('1', 'https://viettronics.edu.vn/tin-tuc-su-kien.html', 'https://viettronics.edu.vn/home/pages/tin-tuc-su-kien/*', 'https://viettronics.edu.vn/tin-tuc/*.html', '.chi_tiet', '.box-image img', '.col-md-8 em', '.post-excerpt');
                createFieldRow('title', 'h1.article-title', '');
                createFieldRow('image[main]', 'meta[property="og:image"]', '');
                createFieldRow('content', 'div#content', '.related-posts, .ads-box');
                ensureTrailingEmptyRow();
                return;
            }

            try {
                const data = JSON.parse(saved);

                if (data.projectCode !== undefined) document.getElementById('project_code').value = data.projectCode;

                if (data.mode) {
                    const radio = document.querySelector(`input[name="mode"][value="${data.mode}"]`);
                    if (radio) radio.checked = true;
                }
                toggleMode();

                if (data.manualLinks !== undefined) document.getElementById('manual_links').value = data.manualLinks;
                if (data.mode1Cat !== undefined) document.getElementById('mode1_category').value = data.mode1Cat;

                const catContainer = document.getElementById('categoryContainer');
                catContainer.innerHTML = '';
                if (data.categories && data.categories.length > 0) {
                    data.categories.forEach(cat => addCategoryGroup(
                        cat.cat || '1', 
                        cat.main_url, 
                        cat.page_pattern, 
                        cat.article_pattern, 
                        cat.list_box_selector || '',
                        cat.list_thumb_selector || '', 
                        cat.list_date_selector || '',
                        cat.list_summary_selector || ''
                    ));
                } else {
                    addCategoryGroup();
                }

                const selContainer = document.getElementById('selectorContainer');
                selContainer.innerHTML = '';
                if (data.fields && data.fields.length > 0) {
                    data.fields.forEach(f => createFieldRow(f.key, f.selector, f.exclude || ''));
                }
                ensureTrailingEmptyRow();

            } catch (e) {
                console.error('Lỗi khôi phục Form state:', e);
            }
        }

        function clearSavedData() {
            if (confirm('Bạn có chắc muốn xóa dữ liệu đã lưu trên Form không?')) {
                localStorage.removeItem(STORAGE_KEY);
                location.reload();
            }
        }

        function createFieldRow(key = '', selector = '', exclude = '') {
            const container = document.getElementById('selectorContainer');
            const div = document.createElement('div');
            div.className = 'flex gap-3 items-center field-row';
            div.innerHTML = `
                <input type="text" name="field_keys[]" value="${key}" placeholder="Key (ví dụ: content, title)" oninput="handleFieldInput(this); saveFormState();" class="w-1/4 bg-slate-50 border border-slate-300 rounded p-2.5 text-sm text-slate-900 focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                <input type="text" name="field_selectors[]" value="${selector}" placeholder="CSS Selector lấy dữ liệu" oninput="handleFieldInput(this); saveFormState();" class="w-2/4 bg-slate-50 border border-slate-300 rounded p-2.5 text-sm text-amber-700 font-mono focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                <input type="text" name="field_excludes[]" value="${exclude}" placeholder="Selector loại trừ (phân cách bằng dấu phẩy)" oninput="handleFieldInput(this); saveFormState();" class="w-1/4 bg-slate-50 border border-slate-300 rounded p-2.5 text-sm text-rose-700 font-mono focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                <button type="button" onclick="removeFieldRow(this)" class="px-3.5 py-2.5 bg-rose-50 hover:bg-rose-100 border border-rose-200 text-rose-600 rounded-lg text-xs font-semibold transition-colors">Xóa</button>
            `;
            container.appendChild(div);
        }

        function handleFieldInput(input) {
            const row = input.closest('.field-row');
            const container = document.getElementById('selectorContainer');
            const rows = container.querySelectorAll('.field-row');
            const lastRow = rows[rows.length - 1];

            if (row === lastRow && (input.value.trim() !== '')) {
                ensureTrailingEmptyRow();
            }
        }

        function ensureTrailingEmptyRow() {
            const container = document.getElementById('selectorContainer');
            const rows = container.querySelectorAll('.field-row');
            
            if (rows.length === 0) {
                createFieldRow('', '', '');
                return;
            }

            const lastRow = rows[rows.length - 1];
            const keyVal = lastRow.querySelector('input[name="field_keys[]"]').value.trim();
            const selectorVal = lastRow.querySelector('input[name="field_selectors[]"]').value.trim();
            const excludeVal = lastRow.querySelector('input[name="field_excludes[]"]').value.trim();

            if (keyVal !== '' || selectorVal !== '' || excludeVal !== '') {
                createFieldRow('', '', '');
            }
        }

        function removeFieldRow(btn) {
            const row = btn.closest('.field-row');
            row.remove();
            ensureTrailingEmptyRow();
            saveFormState();
        }

        function updateCategoryIndexes() {
            document.querySelectorAll('.category-group').forEach((group, index) => {
                group.querySelector('.category-index').textContent = `Bộ danh mục #${index + 1}`;
            });
        }

        function addCategoryGroup(cat = '1', mainUrl = '', pagePattern = '', articlePattern = '', listBoxSel = '', listThumbSel = '', listDateSel = '', listSummarySel = '') {
            const container = document.getElementById('categoryContainer');
            const div = document.createElement('div');
            div.className = 'category-group bg-slate-50 p-4 rounded-lg border border-slate-200 relative space-y-3';
            div.innerHTML = `
                <div class="flex justify-between items-center border-b border-slate-200 pb-2">
                    <span class="text-xs font-bold text-slate-600 category-index">Bộ danh mục</span>
                    <div class="flex gap-2">
                        <button type="button" onclick="duplicateCategoryGroup(this)" class="px-2.5 py-1 bg-sky-50 hover:bg-sky-100 border border-sky-300 text-sky-700 rounded text-xs font-medium transition-colors">
                            📋 Nhân bản bộ này
                        </button>
                        <button type="button" onclick="removeCategoryGroup(this)" class="px-2.5 py-1 bg-rose-50 hover:bg-rose-100 border border-rose-300 text-rose-600 rounded text-xs font-medium transition-colors">
                            Xóa
                        </button>
                    </div>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Category (ID)</label>
                        <input type="number" name="categories[]" value="${cat}" oninput="saveFormState()" class="w-full bg-white border border-slate-300 rounded p-2 text-sm text-emerald-700 font-bold focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Input 1: Trang tổng</label>
                        <input type="text" name="main_urls[]" value="${mainUrl}" oninput="saveFormState()" placeholder="https://..." class="w-full bg-white border border-slate-300 rounded p-2 text-sm text-slate-900 focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Input 2: Trang phân trang (*)</label>
                        <input type="text" name="page_patterns[]" value="${pagePattern}" oninput="saveFormState()" placeholder="https://...?page=*" class="w-full bg-white border border-slate-300 rounded p-2 text-sm text-slate-900 focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Input 3: Pattern bài chi tiết (*)</label>
                        <input type="text" name="article_patterns[]" value="${articlePattern}" oninput="saveFormState()" placeholder="https://.../*.html" class="w-full bg-white border border-slate-300 rounded p-2 text-sm text-slate-900 focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                    </div>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Selector Khung danh sách (Box List)</label>
                        <input type="text" name="list_box_selectors[]" value="${listBoxSel}" oninput="saveFormState()" placeholder="ví dụ: .chi_tiet, .main-content" class="w-full bg-white border border-slate-300 rounded p-2 text-sm text-emerald-700 font-mono focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Selector Ảnh thumb (Trang List)</label>
                        <input type="text" name="list_thumb_selectors[]" value="${listThumbSel}" oninput="saveFormState()" placeholder="ví dụ: .box-image img" class="w-full bg-white border border-slate-300 rounded p-2 text-sm text-amber-700 font-mono focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Selector Ngày đăng (Trang List)</label>
                        <input type="text" name="list_date_selectors[]" value="${listDateSel}" oninput="saveFormState()" placeholder="ví dụ: .col-md-8 em" class="w-full bg-white border border-slate-300 rounded p-2 text-sm text-amber-700 font-mono focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-600 mb-1">Selector Mô tả ngắn (Trang List)</label>
                        <input type="text" name="list_summary_selectors[]" value="${listSummarySel}" oninput="saveFormState()" placeholder="ví dụ: .post-excerpt" class="w-full bg-white border border-slate-300 rounded p-2 text-sm text-amber-700 font-mono focus:ring-2 focus:ring-emerald-500 focus:outline-none">
                    </div>
                </div>
            `;
            container.appendChild(div);
            updateCategoryIndexes();
        }

        function duplicateCategoryGroup(btn) {
            const group = btn.closest('.category-group');
            const cat = group.querySelector('input[name="categories[]"]').value;
            const mainUrl = group.querySelector('input[name="main_urls[]"]').value;
            const pagePattern = group.querySelector('input[name="page_patterns[]"]').value;
            const articlePattern = group.querySelector('input[name="article_patterns[]"]').value;
            const listBoxSel = group.querySelector('input[name="list_box_selectors[]"]').value;
            const listThumbSel = group.querySelector('input[name="list_thumb_selectors[]"]').value;
            const listDateSel = group.querySelector('input[name="list_date_selectors[]"]').value;
            const listSummarySel = group.querySelector('input[name="list_summary_selectors[]"]').value;

            addCategoryGroup(cat, mainUrl, pagePattern, articlePattern, listBoxSel, listThumbSel, listDateSel, listSummarySel);
            saveFormState();
        }

        function removeCategoryGroup(btn) {
            const groups = document.querySelectorAll('.category-group');
            if (groups.length > 1) {
                btn.closest('.category-group').remove();
                updateCategoryIndexes();
                saveFormState();
            } else {
                alert('Phải giữ lại ít nhất 1 bộ input danh mục!');
            }
        }

        function appendLog(msg, type = 'info', data = null) {
            const terminal = document.getElementById('terminalLog');
            const div = document.createElement('div');
            
            let colorClass = 'text-slate-200';
            if (type === 'success') colorClass = 'text-emerald-400 font-semibold';
            if (type === 'error') colorClass = 'text-rose-400 font-bold';

            div.className = colorClass;
            div.textContent = `[${new Date().toLocaleTimeString()}] ${msg}`;
            
            if (data && data.links && Array.isArray(data.links)) {
                const linkListContainer = document.createElement('div');
                linkListContainer.className = 'my-2 pl-4 border-l-2 border-emerald-500 space-y-1 text-xs md:text-sm text-sky-300 font-mono';
                
                data.links.forEach((item, idx) => {
                    const linkUrl = typeof item === 'object' ? item.url : item;
                    // Sửa cách lấy category trong JS Log
                    const catVal = typeof item === 'object' 
                        ? (Array.isArray(item.categories) ? item.categories.join(',') : (item.category || 1)) 
                        : '';
                    const itemDiv = document.createElement('div');
                    itemDiv.innerHTML = `<span class="text-slate-500">${idx + 1}.</span> <span class="text-amber-400 font-bold">[Category #${catVal}]</span> <a href="${linkUrl}" target="_blank" class="hover:underline">${linkUrl}</a>`;
                    linkListContainer.appendChild(itemDiv);
                });
                
                div.appendChild(linkListContainer);
            } 
            else if (data && typeof data === 'object') {
                const resultBox = document.createElement('div');
                resultBox.className = 'my-2 p-3 bg-slate-950 border border-slate-800 rounded-lg space-y-1.5 text-xs md:text-sm font-mono';

                for (const [key, value] of Object.entries(data)) {
                    const row = document.createElement('div');
                    row.className = 'flex flex-col md:flex-row gap-1 md:gap-3';
                    
                    let displayValue = value === null ? '<null>' : value;
                    let valColor = 'text-emerald-300';
                    
                    if (value === null) valColor = 'text-rose-400 italic';
                    else if (key === '_url') valColor = 'text-sky-300 underline';

                    if (typeof displayValue === 'string' && displayValue.length > 300) {
                        displayValue = displayValue.substring(0, 300) + '... [Đã rút gọn hiển thị]';
                    }

                    row.innerHTML = `<span class="text-amber-400 font-bold min-w-[120px]">${key}:</span> <span class="${valColor} break-all">${escapeHtml(displayValue)}</span>`;
                    resultBox.appendChild(row);
                }
                div.appendChild(resultBox);
            }

            terminal.appendChild(div);
            terminal.scrollTop = terminal.scrollHeight;
        }

        function escapeHtml(text) {
            if (typeof text !== 'string') return text;
            return text.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;");
        }

        function runStreamUrl(targetUrl, postData, actionName) {
            saveFormState();
            const terminal = document.getElementById('terminalLog');
            terminal.innerHTML = '<div class="text-slate-500">// Terminal đã được làm sạch. Đang khởi chạy tiến trình mới...</div>';

            appendLog(`--- Khởi chạy tiến trình: ${actionName} ---`, 'info');

            fetch(targetUrl, {
                method: 'POST',
                body: postData
            }).then(response => {
                const reader = response.body.getReader();
                const decoder = new TextDecoder();

                function read() {
                    reader.read().then(({ done, value }) => {
                        if (done) {
                            fetchProjectList(); // Cập nhật lại danh sách dự án khi chạy xong
                            return;
                        }
                        const text = decoder.decode(value);
                        const lines = text.split("\n\n");
                        lines.forEach(line => {
                            if (line.startsWith("data: ")) {
                                try {
                                    const json = JSON.parse(line.replace("data: ", ""));
                                    appendLog(json.message, json.type, json.data);
                                } catch (e) {}
                            }
                        });
                        read();
                    });
                }
                read();
            }).catch(err => {
                appendLog('Lỗi kết nối Server: ' + err.message, 'error');
            });
        }

        function runProcess(action) {
            const form = document.getElementById('crawlerForm');
            const formData = new FormData(form);
            runStreamUrl(`process.php?action=${action}`, formData, action);
        }

        function runS3Upload() {
            const form = document.getElementById('crawlerForm');
            const formData = new FormData(form);
            runStreamUrl('s3_stream.php', formData, 'upload_s3');
        }
    </script>
</body>
</html>