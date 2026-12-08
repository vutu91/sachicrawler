<!-- D:\laragon\www\1-sachicrawler\index.php -->
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SachiCrawler Engine - JSON Config</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-100 text-slate-800 p-6 min-h-screen">
    <div class="max-w-6xl mx-auto space-y-5">
        <header class="border-b border-slate-200 pb-3 flex justify-between items-center">
            <div>
                <h1 class="text-2xl font-bold text-emerald-600">SachiCrawler Engine (PHP 8.3)</h1>
                <p class="text-slate-500 text-xs">Chạy trên: <code class="bg-slate-200 text-emerald-800 px-1.5 py-0.5 rounded font-mono">http://1-sachicrawler.l/</code></p>
            </div>
            
            <div class="flex items-center gap-3">
                <div class="flex items-center gap-2 bg-white px-3 py-1.5 rounded-lg border border-slate-300 shadow-sm">
                    <label for="project_select" class="text-xs font-bold text-slate-600">📂 Dự án cũ:</label>
                    <select id="project_select" onchange="loadProjectConfig(this.value)" class="bg-slate-50 border border-slate-300 rounded px-2 py-1 text-xs font-semibold text-emerald-700 focus:outline-none">
                        <option value="">-- Chọn dự án --</option>
                    </select>
                </div>
                <button type="button" onclick="formatJsonEditor()" class="px-3 py-1.5 bg-slate-200 hover:bg-slate-300 text-slate-700 rounded-lg text-xs font-semibold">
                    ✨ Format JSON
                </button>
            </div>
        </header>

        <details class="group bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden" open>
            <summary class="flex justify-between items-center px-4 py-3 bg-slate-50 border-b border-slate-200 cursor-pointer select-none">
                <span class="font-bold text-sm text-slate-800 flex items-center gap-2">
                    <span>💡 Hướng dẫn & Câu lệnh sinh Config cho AI</span>
                </span>
                <div class="flex items-center gap-2">
                    <button type="button" onclick="copyPromptToClipboard(event)" class="px-3 py-1 bg-emerald-600 hover:bg-emerald-700 text-white rounded text-xs font-semibold transition-colors flex items-center gap-1">
                        <span>📋 Sao chép câu lệnh AI</span>
                    </button>
                    <span class="text-slate-400 text-xs transition-transform group-open:rotate-180">▼</span>
                </div>
            </summary>
            
            <div class="p-4 space-y-3">
                <p class="text-xs text-slate-600">
                    Chỉ cần copy câu lệnh dưới đây dán vào AI (ChatGPT / Claude / Gemini), kèm theo <strong>OuterHTML</strong> của trang danh sách và trang chi tiết (ấn F12 trên trình duyệt để copy). AI sẽ tạo chuẩn xác block JSON để dán thẳng vào ô cấu hình bên dưới.
                </p>
                <div class="relative">
                    <textarea id="aiPromptTemplate" readonly rows="11" class="w-full bg-slate-900 text-sky-300 p-3 rounded-lg text-xs font-mono leading-relaxed focus:outline-none shadow-inner select-all">Bạn là chuyên gia phân tích DOM và cấu hình Web Scraping cho engine SachiCrawler (chạy PHP Symfony DomCrawler & Guzzle).

Nhiệm vụ của bạn:
Phân tích cấu trúc HTML của 2 trang web được cung cấp dưới đây:
1. HTML Trang Danh Sách (Chứa danh sách bài viết & phân trang)
2. HTML Trang Chi Tiết (Nội dung chi tiết 1 bài viết)

Yêu cầu bóc tách:
1. `categories`:
   - `main_url`: Điền URL gốc của trang danh sách.
   - `page_pattern`: Định dạng pattern URL phân trang dùng dấu `*` đại diện cho số trang (ví dụ: `https://site.com/tin-tuc?page=*`). Nếu không có phân trang thì để `""`.
   - `article_pattern`: Định dạng pattern URL link bài viết dùng dấu `*` (ví dụ: `https://site.com/tin-tuc/*.html`).
   - `list_box_selector`: CSS selector trỏ đúng vùng khung bao quanh danh sách bài (ví dụ: `.list-news`, `.main-content`).
   - `list_thumb_selector`: CSS selector thẻ `<img>` ảnh đại diện nằm trong từng item ở trang list.
   - `list_date_selector`: CSS selector thẻ chứa ngày đăng ở trang list (nếu có, không có để `""`).
   - `list_summary_selector`: CSS selector thẻ chứa mô tả ngắn/sapo ở trang list (nếu có, không có để `""`).

2. `fields`:
   - `title`: Selector lấy chính xác thẻ tiêu đề bài viết (thường là `h1` hoặc `.entry-title`).
   - `image[main]`: Ưu tiên `meta[property="og:image"]` hoặc selector ảnh đại diện đầu bài viết.
   - `summary`: Selector trỏ vào đoạn tóm tắt/sapo ở trang chi tiết (nếu có, không có để `""`).
   - `content`: Selector bao quanh vùng toàn bộ nội dung bài viết.
   - `exclude` (trong content): Liệt kê các class/id rác nằm bên trong vùng content cần gỡ bỏ, ngăn cách bằng dấu phẩy (ví dụ: `.related-posts, .social-share, .ads, .author-box, .tags`).

ĐỊNH DẠNG ĐẦU RA:
Chỉ xuất ra DUY NHẤT một khối code JSON hợp lệ (không giải thích thêm, không chào hỏi, không bọc markdown phụ):

```json
{
  "project_code": "ma-du-an",
  "mode": "mode2",
  "categories": [
    {
      "category": 1,
      "main_url": "URL_trang_danh_sach",
      "page_pattern": "URL_pattern_phan_trang_*",
      "article_pattern": "URL_pattern_bai_viet_*",
      "list_box_selector": "",
      "list_thumb_selector": "",
      "list_date_selector": "",
      "list_summary_selector": ""
    }
  ],
  "manual_links": {
    "category": 1,
    "urls": []
  },
  "fields": [
    {
      "key": "title",
      "selector": "",
      "exclude": ""
    },
    {
      "key": "image[main]",
      "selector": "meta[property=\"og:image\"]",
      "exclude": ""
    },
    {
      "key": "summary",
      "selector": "",
      "exclude": ""
    },
    {
      "key": "content",
      "selector": "",
      "exclude": ""
    }
  ]
}

--- DƯỚI ĐÂY LÀ HTML TRANG DANH SÁCH (kèm URL thật nếu có) ---
URL: [Điền URL trang list vào đây nếu có]
[Dán HTML trang list vào đây]

--- DƯỚI ĐÂY LÀ HTML TRANG CHI TIẾT (kèm URL thật nếu có) ---
URL: [Điền URL trang chi tiết vào đây nếu có]
[Dán HTML trang chi tiết vào đây]

</textarea>
</div>
</div>
</details>
<form id="crawlerForm" class="space-y-4">
        <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-sm space-y-3">
            <div class="flex justify-between items-center">
                <label for="json_config" class="font-semibold text-base text-slate-900 flex items-center gap-2">
                    <span>⚙️ Cấu hình JSON thu thập:</span>
                </label>
                <span class="text-xs text-slate-400 font-mono">mode1 (nhập link) / mode2 (quét tự động)</span>
            </div>
            
            <textarea name="json_config" id="json_config" rows="18" oninput="saveDraftConfig()"
                class="w-full bg-slate-950 text-emerald-400 border border-slate-800 rounded-lg p-3 text-xs md:text-sm font-mono focus:ring-2 focus:ring-emerald-500 focus:outline-none shadow-inner"
                placeholder="Dán cấu hình JSON vào đây..."></textarea>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 bg-white p-3.5 rounded-xl border border-slate-200 shadow-sm">
            <div class="flex flex-wrap gap-2.5 items-center">
                <button type="button" onclick="runProcess('list_links')" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg font-semibold text-sm shadow-sm transition-colors">
                    1. Liệt kê link
                </button>
                <button type="button" onclick="runProcess('crawl_test')" class="px-4 py-2 bg-amber-600 hover:bg-amber-700 text-white rounded-lg font-semibold text-sm shadow-sm transition-colors">
                    2. Chạy TEST 5 trang
                </button>
                <button type="button" onclick="runProcess('crawl_all')" class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg font-semibold text-sm shadow-sm transition-colors">
                    3. Chạy TOÀN BỘ bài viết
                </button>
                <button type="button" onclick="runS3Upload()" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg font-semibold text-sm shadow-sm transition-colors flex items-center gap-1.5">
                    ☁️ 4. Upload lên S3
                </button>
            </div>
        </div>
    </form>

    <div class="bg-slate-900 border border-slate-800 rounded-xl p-4 font-mono text-xs md:text-sm space-y-2 h-[26rem] overflow-y-auto text-slate-100 shadow-inner" id="terminalLog">
        <div class="text-slate-500">// Terminal sẵn sàng. Dán config JSON và bấm nút để bắt đầu...</div>
    </div>
</div>

<script>
    const STORAGE_KEY = 'sachicrawler_json_draft';

    const DEFAULT_CONFIG = {
        "project_code": "0-demo",
        "mode": "mode2",
        "categories": [
            {
                "category": 1,
                "main_url": "https://viettronics.edu.vn/tin-tuc-su-kien.html",
                "page_pattern": "https://viettronics.edu.vn/home/pages/tin-tuc-su-kien/*",
                "article_pattern": "https://viettronics.edu.vn/tin-tuc/*.html",
                "list_box_selector": ".chi_tiet",
                "list_thumb_selector": ".box-image img",
                "list_date_selector": ".col-md-8 em",
                "list_summary_selector": ".post-excerpt"
            }
        ],
        "manual_links": {
            "category": 1,
            "urls": []
        },
        "fields": [
            { "key": "title", "selector": "h1.article-title", "exclude": "" },
            { "key": "image[main]", "selector": "meta[property=\"og:image\"]", "exclude": "" },
            { "key": "content", "selector": "div#content", "exclude": ".related-posts, .ads-box" }
        ]
    };

    document.addEventListener('DOMContentLoaded', () => {
        restoreDraftConfig();
        fetchProjectList();
    });

    function copyPromptToClipboard(event) {
        event.stopPropagation();
        const textarea = document.getElementById('aiPromptTemplate');
        textarea.select();
        textarea.setSelectionRange(0, 99999);
        navigator.clipboard.writeText(textarea.value).then(() => {
            const btn = event.currentTarget;
            const oldText = btn.innerHTML;
            btn.innerHTML = '<span>✅ Đã chép prompt!</span>';
            btn.classList.replace('bg-emerald-600', 'bg-slate-700');
            setTimeout(() => {
                btn.innerHTML = oldText;
                btn.classList.replace('bg-slate-700', 'bg-emerald-600');
            }, 2000);
        }).catch(err => {
            alert('Không thể tự sao chép, hãy chọn thủ công trong ô!');
        });
    }

    function saveDraftConfig() {
        const val = document.getElementById('json_config').value;
        localStorage.setItem(STORAGE_KEY, val);
    }

    function restoreDraftConfig() {
        const draft = localStorage.getItem(STORAGE_KEY);
        if (draft && draft.trim()) {
            document.getElementById('json_config').value = draft;
        } else {
            document.getElementById('json_config').value = JSON.stringify(DEFAULT_CONFIG, null, 2);
        }
    }

    function formatJsonEditor() {
        try {
            const el = document.getElementById('json_config');
            const parsed = JSON.parse(el.value);
            el.value = JSON.stringify(parsed, null, 2);
            saveDraftConfig();
        } catch (e) {
            alert('JSON không hợp lệ: ' + e.message);
        }
    }

    function fetchProjectList() {
        fetch('process.php?action=get_configs')
            .then(res => res.json())
            .then(data => {
                if (data.success && data.projects) {
                    const select = document.getElementById('project_select');
                    select.innerHTML = '<option value="">-- Chọn dự án --</option>';
                    data.projects.forEach(code => {
                        const option = document.createElement('option');
                        option.value = code;
                        option.textContent = code;
                        select.appendChild(option);
                    });
                }
            }).catch(e => console.error('Lỗi danh sách dự án:', e));
    }

    function loadProjectConfig(projectCode) {
        if (!projectCode) return;
        fetch(`process.php?action=load_config&code=${encodeURIComponent(projectCode)}`)
            .then(res => res.json())
            .then(data => {
                document.getElementById('json_config').value = JSON.stringify(data, null, 2);
                saveDraftConfig();
                appendLog(`Đã tải cấu hình dự án [${projectCode}] thành công!`, 'success');
            }).catch(e => alert('Không thể tải cấu hình dự án này!'));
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
            linkListContainer.className = 'my-2 pl-4 border-l-2 border-emerald-500 space-y-1 text-xs text-sky-300 font-mono';
            data.links.forEach((item, idx) => {
                const linkUrl = typeof item === 'object' ? item.url : item;
                const catVal = typeof item === 'object' ? (Array.isArray(item.categories) ? item.categories.join(',') : (item.category || 1)) : '';
                const itemDiv = document.createElement('div');
                itemDiv.innerHTML = `<span class="text-slate-500">${idx + 1}.</span> <span class="text-amber-400 font-bold">[Category #${catVal}]</span> <a href="${linkUrl}" target="_blank" class="hover:underline">${linkUrl}</a>`;
                linkListContainer.appendChild(itemDiv);
            });
            div.appendChild(linkListContainer);
        } else if (data && typeof data === 'object') {
            const resultBox = document.createElement('div');
            resultBox.className = 'my-2 p-3 bg-slate-950 border border-slate-800 rounded-lg space-y-1.5 text-xs font-mono';
            for (const [key, value] of Object.entries(data)) {
                const row = document.createElement('div');
                let displayValue = value === null ? '<null>' : value;
                let valColor = 'text-emerald-300';
                if (value === null) valColor = 'text-rose-400 italic';
                else if (key === '_url') valColor = 'text-sky-300 underline';

                if (typeof displayValue === 'string' && displayValue.length > 250) {
                    displayValue = displayValue.substring(0, 250) + '... [Đã rút gọn hiển thị]';
                }
                row.innerHTML = `<span class="text-amber-400 font-bold mr-2">${key}:</span><span class="${valColor} break-all">${escapeHtml(displayValue)}</span>`;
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
        saveDraftConfig();
        const terminal = document.getElementById('terminalLog');
        terminal.innerHTML = '<div class="text-slate-500">// Đang khởi chạy tiến trình mới...</div>';
        appendLog(`--- Khởi chạy tiến trình: ${actionName} ---`, 'info');

        fetch(targetUrl, { method: 'POST', body: postData })
            .then(response => {
                const reader = response.body.getReader();
                const decoder = new TextDecoder();
                function read() {
                    reader.read().then(({ done, value }) => {
                        if (done) {
                            fetchProjectList();
                            return;
                        }
                        const lines = decoder.decode(value).split("\n\n");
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
            }).catch(err => appendLog('Lỗi kết nối Server: ' + err.message, 'error'));
    }

    function runProcess(action) {
        const rawJson = document.getElementById('json_config').value;
        try {
            JSON.parse(rawJson);
        } catch (e) {
            alert('JSON cấu hình bị sai cú pháp!\n' + e.message);
            return;
        }
        const formData = new FormData();
        formData.append('json_config', rawJson);
        runStreamUrl(`process.php?action=${action}`, formData, action);
    }

    function runS3Upload() {
        const rawJson = document.getElementById('json_config').value;
        let projectCode = '0-demo';
        try {
            const parsed = JSON.parse(rawJson);
            if (parsed.project_code) projectCode = parsed.project_code;
        } catch (e) {}

        const formData = new FormData();
        formData.append('project_code', projectCode);
        runStreamUrl('s3_stream.php', formData, 'upload_s3');
    }
</script>