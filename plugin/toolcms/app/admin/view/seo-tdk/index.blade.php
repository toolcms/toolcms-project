<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>页面 TDK 中心 - TOOLCMS</title>
    <link rel="stylesheet" href="/app/toolcms/component/pear/css/pear.css">
</head>
<body class="pear-container">

<div style="display:flex;gap:14px;align-items:flex-start;flex-wrap:wrap;">

    <!-- 左：应用列表 -->
    <div class="layui-card" style="flex:1 1 230px;max-width:280px;min-width:220px;margin:0;">
        <div class="layui-card-header" style="display:flex;align-items:center;justify-content:space-between;gap:8px;height:auto;min-height:44px;padding:12px 14px;font-size:14px;font-weight:600;">
            <span>应用列表</span>
            <span class="layui-badge layui-bg-gray" id="appCount" style="font-variant-numeric:tabular-nums;">{{ $appCount ?? 0 }}</span>
        </div>
        <div class="layui-card-body" style="padding:12px;">
            <input type="text" id="appSearch" class="layui-input" placeholder="搜索应用 / 标识" autocomplete="off" style="height:34px;margin-bottom:10px;">
            <div id="appList" style="display:flex;flex-direction:column;gap:6px;max-height:calc(100vh - 170px);overflow-y:auto;padding-right:2px;"></div>
        </div>
    </div>

    <!-- 右：TDK 管理主卡 -->
    <div class="layui-card" style="flex:999 1 460px;min-width:0;margin:0;">
        <div class="layui-card-header" style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;height:auto;min-height:48px;padding:12px 16px;">
            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;min-width:0;">
                <span id="appTitle" style="font-size:15px;font-weight:600;color:#1f2329;">页面 TDK 中心</span>
                <code id="appMeta" style="font-size:12px;color:#8a919b;background:#f4f5f7;padding:2px 7px;border-radius:3px;font-family:ui-monospace,SFMono-Regular,Consolas,Menlo,monospace;"></code>
                <span id="appState"></span>
            </div>
            <div style="display:flex;gap:8px;flex-wrap:wrap;">
                <button type="button" id="btnAdd" class="layui-btn layui-btn-normal layui-btn-sm"><i class="layui-icon layui-icon-add-1"></i> 新增规则</button>
                <button type="button" id="btnImport" class="layui-btn layui-btn-primary layui-btn-sm"><i class="layui-icon layui-icon-upload"></i> 导入</button>
                <button type="button" id="btnExport" class="layui-btn layui-btn-primary layui-btn-sm"><i class="layui-icon layui-icon-export"></i> 导出</button>
                <button type="button" id="btnReset" class="layui-btn layui-btn-primary layui-btn-sm"><i class="layui-icon layui-icon-refresh"></i> 恢复默认</button>
                <input type="file" id="importFile" accept=".json,application/json" style="display:none;">
            </div>
        </div>

        <div class="layui-card-body" style="padding:14px 16px 18px;">

            <!-- 前台访问地址：随左侧选中应用切换，可新窗口打开 / 复制；多频道以芯片列出 -->
            <div id="frontBar" style="display:none;align-items:center;gap:8px 10px;flex-wrap:wrap;padding:9px 12px;margin:0 0 12px;border:1px solid #eef0f2;border-radius:4px;background:#fafbfc;">
                <span style="font-size:12px;color:#8a919b;flex-shrink:0;display:inline-flex;align-items:center;gap:5px;">
                    <i class="layui-icon layui-icon-link" style="font-size:13px;"></i>前台地址
                </span>
                <a id="frontHome" target="_blank" rel="noopener"
                   style="font-family:ui-monospace,SFMono-Regular,Consolas,Menlo,monospace;font-size:12.5px;color:#1e9fff;background:#fff;border:1px solid #d9ecff;border-radius:3px;padding:3px 9px;text-decoration:none;white-space:nowrap;"></a>
                <button type="button" id="frontCopy" class="layui-btn layui-btn-primary layui-btn-sm" style="height:26px;line-height:26px;padding:0 10px;font-size:12px;margin:0;">复制</button>
                <span id="frontRootTag" class="layui-badge layui-bg-gray" style="font-weight:normal;"></span>
                <span id="frontChannels" style="display:inline-flex;gap:6px;flex-wrap:wrap;align-items:center;"></span>
            </div>

            <!-- 分组页签（多组应用如 guoxue 显示） -->
            <div class="layui-tab layui-tab-brief" style="margin:0 0 12px;">
                <ul class="layui-tab-title" id="groupTabs" style="margin-bottom:0;"></ul>
            </div>

            <!-- 当前组状态 + 占位符 -->
            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                <span id="groupLabel" style="font-size:13px;font-weight:600;color:#1f2329;"></span>
                <span id="groupCount" class="layui-badge layui-bg-gray" style="font-variant-numeric:tabular-nums;"></span>
                <span id="customFlag"></span>
                <span id="customHint" class="layui-word-aux" style="font-size:12px;"></span>
            </div>
            <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;margin-top:9px;">
                <span class="layui-word-aux" style="flex-shrink:0;font-size:12px;">可用变量（点击复制）：</span>
                <span id="phCopy" style="display:inline-flex;gap:6px;flex-wrap:wrap;"></span>
            </div>

            <!-- 工具行 -->
            <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;justify-content:space-between;margin:14px 0 10px;">
                <div style="position:relative;flex:1 1 240px;max-width:360px;min-width:200px;">
                    <i class="layui-icon layui-icon-search" style="position:absolute;left:10px;top:50%;transform:translateY(-50%);color:#9aa0a6;font-size:14px;pointer-events:none;"></i>
                    <input type="text" id="ruleSearch" class="layui-input" placeholder="搜索标识 / 标题 / 关键词 / 描述" autocomplete="off" style="height:34px;padding-left:32px;">
                </div>
                <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                    <button type="button" id="tplToggle" class="layui-btn layui-btn-primary layui-btn-sm"><i class="layui-icon layui-icon-template-1"></i> 模板候选</button>
                    <div class="layui-btn-group">
                        <button type="button" id="modeTable" class="layui-btn layui-btn-sm layui-btn-normal"><i class="layui-icon layui-icon-list"></i> 表格</button>
                        <button type="button" id="modeJson" class="layui-btn layui-btn-sm layui-btn-primary"><i class="layui-icon layui-icon-code"></i> JSON</button>
                    </div>
                </div>
            </div>

            <!-- 模板候选面板 -->
            <div id="tplPanel" style="display:none;margin:0 0 12px;border:1px solid #eef0f2;border-radius:4px;background:#fafbfc;padding:12px;">
                <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-bottom:10px;">
                    <input type="text" id="tplSearch" class="layui-input" style="height:32px;max-width:280px;" placeholder="筛选模板名 / 路径" autocomplete="off">
                    <span class="layui-word-aux" id="tplCount" style="font-size:12px;"></span>
                </div>
                <div id="tplChips" style="display:flex;flex-wrap:wrap;gap:6px;max-height:220px;overflow-y:auto;padding-right:2px;"></div>
            </div>

            <!-- 表格视图 -->
            <div id="tableView">
                <div style="overflow-x:auto;border:1px solid #eef0f2;border-radius:4px;">
                    <table class="layui-table" style="margin:0;table-layout:fixed;min-width:900px;font-size:12.5px;">
                        <colgroup>
                            <col style="width:215px;">
                            <col style="width:25%;">
                            <col style="width:23%;">
                            <col>
                            <col style="width:92px;">
                        </colgroup>
                        <thead>
                            <tr style="background:#fafbfc;">
                                <th style="padding:10px 12px;">页面标识 / 模板</th>
                                <th style="padding:10px 12px;">标题 Title</th>
                                <th style="padding:10px 12px;">关键词 Keywords</th>
                                <th style="padding:10px 12px;">描述 Description</th>
                                <th style="padding:10px 8px;text-align:center;">操作</th>
                            </tr>
                        </thead>
                        <tbody id="ruleTbody"></tbody>
                    </table>
                </div>
            </div>

            <!-- JSON 高级视图 -->
            <div id="jsonView" style="display:none;">
                <textarea id="jsonEditor" class="layui-textarea" spellcheck="false" autocomplete="off"
                          style="height:440px;font-family:ui-monospace,SFMono-Regular,Consolas,Menlo,monospace;font-size:12px;line-height:1.7;tab-size:2;"></textarea>
                <div style="margin-top:10px;display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                    <button type="button" id="jsonFormat" class="layui-btn layui-btn-primary layui-btn-sm">格式化</button>
                    <button type="button" id="jsonApply" class="layui-btn layui-btn-normal layui-btn-sm">校验并保存 JSON</button>
                    <span class="layui-word-aux" style="font-size:12px;">可直接粘贴规则列表（数组），或 <code>{"fields":{...}}</code> 格式；把内容清空后保存，即恢复系统默认、不再自定义。</span>
                </div>
            </div>

            <!-- 说明 -->
            <details style="margin-top:16px;border-top:1px solid #f0f1f3;padding-top:12px;color:#8a919b;font-size:12.5px;line-height:1.9;">
                <summary style="cursor:pointer;color:#5f6672;outline:none;">怎么填？两种模式有什么区别？（点击展开）</summary>
                <div style="margin-top:8px;">
                    1. 这里用来统一管理各个应用在搜索引擎结果中显示的<b>标题、关键词和描述</b>。左边选择应用，上方页签切换该应用的不同页面分组（例如首页、字典、成语等），表格里每一行对应一类页面。<br>
                    2. <b>两种模式，区别在于要不要替换系统自动生成的内容</b>：<b>系统默认（只补空白）</b>——还没点过编辑「保存」时就是这个模式，系统优先保留每个页面自动生成的标题和描述（城市名、成语、文章名、年份等详情页各不相同），只有页面本身缺失某项时，才用这里的内容补上，不会把成千上万个详情页改成同一个标题；<b>自定义（填写即覆盖）</b>——点过一次「保存」后进入此模式，表格里填了内容的项会替换对应页面的原内容，留空的项不替换、仍由系统自动生成。<br>
                    3. 每行最左边的<b>页面标识</b>用来说明这条内容应用到哪些页面，有两种填法：① 填<b>页面代号（模板名）</b>，如 <code>index</code>、<code>home</code>、<code>zh/home</code>，系统按名称精确匹配；② 填以 <code>/</code> 开头的<b>网址片段</b>，如 <code>/zidian/zi/</code>，当前网址包含这段文字就会命中，适合按栏目或详情类型统一设置。拿不准时可点上方「模板候选」挑选，也可以在「新增规则」里手动填写，无需改代码，保存后立即生效。<br>
                    4. 标题、关键词和描述里可以插入花括号<b>变量</b>，页面打开时会自动换成实际内容：<code>{webname}</code> 网站名、<code>{title}</code> 当前页面标题、<code>{name}</code> 词条或对象名称、<code>{cate_name}</code> 栏目名、<code>{page}</code> 分页页码。点上方变量按钮可复制，在编辑弹窗里点按钮可插入到光标处；如果某个页面没有对应数据，该变量会自动留空，不会把花括号显示出来。<br>
                    5. 保存的内容按「应用 + 页面分组」存为服务器上的配置文件（<code>plugin/toolcms/data/tdk/</code> 目录下的 JSON 文件），<b>不改动数据库</b>；点「恢复默认」会清除当前这一组保存的自定义内容，让系统自带的配置重新生效，不影响其他应用和其他分组。<br>
                    6. 填写建议：标题 30 字以内，关键词 3～8 个并用英文逗号分隔，描述 80～160 字并自然包含关键词。以后新增的工具类应用会自动出现在左侧列表；所有内容保存时都会做安全处理，特殊符号不会破坏页面。
                </div>
            </details>

        </div>
    </div>
</div>

<!-- 新增 / 编辑规则弹层 -->
<div id="ruleDialog" style="display:none;padding:20px 22px 6px;">
    <form class="layui-form" onsubmit="return false;">
        <div class="layui-form-item">
            <label class="layui-form-label">页面标识</label>
            <div class="layui-input-block">
                <input type="text" id="fName" class="layui-input" list="tplDatalist" autocomplete="off"
                       placeholder="模板名（index、home、zh/home）或 /URL片段（/zidian/zi/）">
                <datalist id="tplDatalist"></datalist>
                <div class="layui-word-aux" style="line-height:18px;margin-top:5px;">填模板名（如 index、home）会精确匹配对应页面；填以 / 开头的网址片段（如 /zidian/zi/），网址包含该片段就生效；列表里没有的标识也可以手动填写。</div>
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">标题</label>
            <div class="layui-input-block">
                <input type="text" id="fTitle" class="layui-input" maxlength="200" autocomplete="off" placeholder="建议 30 字以内，可插入变量">
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">关键词</label>
            <div class="layui-input-block">
                <input type="text" id="fKeywords" class="layui-input" maxlength="500" autocomplete="off" placeholder="多个关键词用英文逗号分隔，建议 3-8 个">
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">描述</label>
            <div class="layui-input-block">
                <textarea id="fDesc" class="layui-textarea" rows="4" maxlength="1000" placeholder="建议 80-160 字，自然包含关键词"></textarea>
            </div>
        </div>
        <div class="layui-form-item">
            <label class="layui-form-label">插入变量</label>
            <div class="layui-input-block">
                <div id="phInsert" style="display:flex;flex-wrap:wrap;gap:6px;"></div>
                <div class="layui-word-aux" style="margin-top:6px;">点击可插入到当前光标所在的输入框（默认是标题）；页面打开时会自动替换成实际内容，特殊符号也不会破坏页面。</div>
            </div>
        </div>
    </form>
</div>

<script src="/app/toolcms/component/layui/layui.js"></script>
<script src="/app/toolcms/component/pear/pear.js"></script>
<script>window.TDK_PAYLOAD = {!! $payloadJson !!};</script>
<script>
layui.use(['jquery', 'layer'], function () {
    var $ = layui.jquery;
    var layer = layui.layer;

    var SAVE_URL = '/app/toolcms/admin/setting/tdk/save';
    var PAYLOAD = window.TDK_PAYLOAD || { apps: [] };
    var apps = PAYLOAD.apps || [];

    var state = {
        app: '', group: '', mode: 'table',
        kw: '', tplKw: '',
        rules: [], editingUid: null, lastFocus: null
    };
    var uidSeq = 1;

    /* ---------- 基础工具 ---------- */

    function esc(v) {
        return String(v == null ? '' : v)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function findApp(app) {
        for (var i = 0; i < apps.length; i++) {
            if (apps[i].app === app) { return apps[i]; }
        }
        return null;
    }

    function groupObj() {
        var a = findApp(state.app);
        return (a && a.groups && a.groups[state.group]) ? a.groups[state.group] : null;
    }

    function groupKeys(a) {
        return (a && a.groups) ? Object.keys(a.groups) : [];
    }

    // 后端 fields 可能是 map（f1..）、索引数组或空对象，统一成规则数组并分配本地 uid
    function toRules(fields) {
        var out = [];
        if (!fields) { return out; }
        var arr = Array.isArray(fields) ? fields : Object.keys(fields).map(function (k) { return fields[k]; });
        arr.forEach(function (f) {
            if (f && typeof f === 'object' && String(f.name || '').trim() !== '') {
                out.push({
                    _uid: uidSeq++,
                    name: String(f.name || ''),
                    title: String(f.title || ''),
                    keywords: String(f.keywords || ''),
                    description: String(f.description || '')
                });
            }
        });
        return out;
    }

    function stripUid(rules) {
        return rules.map(function (r) {
            return { name: r.name, title: r.title, keywords: r.keywords, description: r.description };
        });
    }

    function dedupe(rules) {
        var map = {};
        var order = [];
        rules.forEach(function (r) {
            if (!Object.prototype.hasOwnProperty.call(map, r.name)) { order.push(r.name); }
            map[r.name] = r;
        });
        return order.map(function (n) { return map[n]; });
    }

    function copyText(text) {
        function ok() { layer.msg('已复制 ' + text, { icon: 1, time: 1200 }); }
        function fallback() {
            var ta = document.createElement('textarea');
            ta.value = text;
            ta.style.position = 'fixed';
            ta.style.opacity = '0';
            document.body.appendChild(ta);
            ta.select();
            try { document.execCommand('copy'); ok(); }
            catch (e) { layer.msg('复制失败，请手动选择', { icon: 2 }); }
            document.body.removeChild(ta);
        }
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(ok, fallback);
        } else { fallback(); }
    }

    function insertAtCursor(el, text) {
        if (!el) { return; }
        el.focus();
        if (typeof el.setRangeText === 'function') {
            var s = el.selectionStart != null ? el.selectionStart : el.value.length;
            var e = el.selectionEnd != null ? el.selectionEnd : el.value.length;
            el.setRangeText(text, s, e, 'end');
        } else {
            el.value = (el.value || '') + text;
        }
        $(el).trigger('input');
    }

    /* ---------- 左：应用列表 ---------- */

    function renderAppList(filter) {
        filter = (filter || '').trim().toLowerCase();
        var html = '';
        var shown = 0;
        apps.forEach(function (a) {
            var hay = (a.label + ' ' + a.app + ' ' + (a.description || '')).toLowerCase();
            if (filter && hay.indexOf(filter) === -1) { return; }
            shown++;
            var active = a.app === state.app;
            var gcount = groupKeys(a).length;
            html += '<button type="button" class="layui-btn layui-btn-fluid layui-btn-sm app-item '
                + (active ? 'layui-btn-normal' : 'layui-btn-primary')
                + '" data-app="' + esc(a.app) + '" title="' + esc(a.app) + '" '
                + 'style="display:flex;align-items:center;justify-content:space-between;gap:8px;height:38px;line-height:38px;padding:0 12px;margin:0;text-align:left;">'
                + '<span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">' + esc(a.label) + '</span>'
                + '<span class="layui-badge layui-bg-gray" style="flex-shrink:0;font-weight:normal;">' + gcount + '</span>'
                + '</button>';
        });
        if (!shown) {
            html = '<div class="layui-word-aux" style="padding:16px 6px;text-align:center;line-height:1.8;">没有匹配的应用</div>';
        }
        $('#appList').html(html);
        $('#appCount').text(apps.length);
    }

    /* ---------- 右：头部 / 页签 / 状态 ---------- */

    function renderHeader() {
        var a = findApp(state.app);
        if (!a) {
            $('#appTitle').text('暂未发现可配置的应用');
            $('#appMeta').text('');
            $('#appState').html('');
            $('#frontBar').hide();
            return;
        }
        $('#appTitle').text(a.label);
        $('#appMeta').text(a.app);
        var stateHtml = a.enabled === false
            ? '<span class="layui-badge layui-bg-orange">已停用</span>'
            : '<span class="layui-badge layui-bg-green">已启用</span>';
        if (!a.has_manifest) {
            stateHtml += '<span class="layui-badge layui-bg-gray" style="margin-left:6px;">通用默认</span>';
        }
        $('#appState').html(stateHtml);
        renderFront(a);
    }

    /* ---------- 前台访问地址（相对路径展示，域名取当前后台 origin） ---------- */

    function renderFront(a) {
        var $bar = $('#frontBar');
        if (!a || !a.front) { $bar.hide(); return; }
        $bar.css('display', 'flex');

        var origin = location.origin;
        var homePath = a.front.home || '/';
        var homeAbs = origin + homePath;

        $('#frontHome')
            .attr('href', homeAbs)
            .attr('title', '新窗口打开 ' + homeAbs)
            .text(homePath);
        $('#frontRootTag').text(a.front.root
            ? '网站首页'
            : ('子目录 ' + (a.front.base || '')));
        $('#frontCopy').off('click').on('click', function () { copyText(homeAbs); });

        var chs = (a.front.channels || []).filter(function (c) { return c.path !== homePath; });
        var html = '';
        chs.forEach(function (c) {
            var abs = origin + c.path;
            var label = c.label ? esc(c.label) + ' ' : '';
            html += '<a target="_blank" rel="noopener" href="' + esc(abs) + '" title="' + esc(abs) + '" '
                + 'style="font-family:ui-monospace,SFMono-Regular,Consolas,Menlo,monospace;font-size:12px;color:#1e9fff;background:#fff;border:1px solid #d9ecff;border-radius:3px;padding:2px 8px;text-decoration:none;white-space:nowrap;">'
                + label + esc(c.path) + '</a>';
        });
        $('#frontChannels').html(html);
    }

    function renderTabs() {
        var a = findApp(state.app);
        var keys = groupKeys(a);
        var html = '';
        keys.forEach(function (k) {
            var g = a.groups[k];
            var n = (g.current && g.current.fields) ? Object.keys(g.current.fields).length : 0;
            var active = k === state.group;
            html += '<li class="group-tab ' + (active ? 'layui-this' : '') + '" data-group="' + esc(k) + '" '
                + 'style="cursor:pointer;display:inline-flex;align-items:center;gap:6px;">'
                + esc(g.label || k)
                + '<span class="layui-badge layui-bg-gray" style="font-weight:normal;">' + n + '</span></li>';
        });
        $('#groupTabs').html(html);
    }

    function renderGroupMeta() {
        var g = groupObj();
        if (!g) { return; }
        $('#groupLabel').text(g.label || state.group);
        $('#groupCount').text(state.rules.length + ' 条规则');
        $('#customFlag').html(g.custom
            ? '<span class="layui-badge layui-bg-orange">已自定义 · 填写即覆盖</span>'
            : '<span class="layui-badge layui-bg-blue">系统默认 · 只补空白</span>');
        $('#customHint').text(g.custom
            ? '你已经保存过自定义内容：下面填写了的标题、关键词或描述，会替换对应页面上原来的内容；哪一项留空，哪一项就仍由系统自动生成。想回到「只补空白」的默认模式，点右上角「恢复默认」即可。'
            : '当前是系统默认模式：优先使用每个应用config文件夹里面的tdk.php文件的标题、关键词和描述（例如具体的城市、成语、文章名、年份），只有页面本身缺了某项时，新增或者编辑规则补上「保存」即可，以后想还原，点「恢复默认」就能回到默认模式。');

        var ph = g.placeholders || {};
        var tokens = Object.keys(ph);
        var copyHtml = '';
        var insertHtml = '';
        tokens.forEach(function (tok) {
            copyHtml += '<button type="button" class="layui-btn layui-btn-xs layui-btn-primary ph-copy" data-token="' + esc(tok)
                + '" title="' + esc(ph[tok]) + '">' + esc(tok) + '</button>';
            insertHtml += '<button type="button" class="layui-btn layui-btn-xs layui-btn-primary ph-insert" data-token="'
                + esc(tok) + '">' + esc(tok) + '</button>';
        });
        $('#phCopy').html(copyHtml || '<span class="layui-word-aux">无</span>');
        $('#phInsert').html(insertHtml);

        var dl = '';
        (g.templates || []).forEach(function (t) {
            dl += '<option value="' + esc(t) + '"></option>';
        });
        $('#tplDatalist').html(dl);
    }

    /* ---------- 模板候选 ---------- */

    function renderTemplates() {
        var g = groupObj();
        if (!g) { return; }
        var all = g.templates || [];
        var kw = state.tplKw.trim().toLowerCase();
        var list = all.filter(function (t) {
            return !kw || t.toLowerCase().indexOf(kw) !== -1;
        });
        var MAX = 150;
        var shown = list.slice(0, MAX);
        var html = '';
        shown.forEach(function (t) {
            html += '<button type="button" class="layui-btn layui-btn-xs layui-btn-primary tpl-chip" data-tpl="'
                + esc(t) + '" title="点击作为新规则标识">' + esc(t) + '</button>';
        });
        if (!shown.length) {
            html = '<span class="layui-word-aux">没有匹配的页面代号，可直接在「新增规则」里手动填写。</span>';
        }
        $('#tplChips').html(html);
        $('#tplCount').text('共 ' + all.length + ' 个可选页面代号'
            + (list.length > MAX ? ('，筛选后 ' + list.length + ' 个，仅显示前 ' + MAX + ' 个，请用搜索缩小范围') : ''));
    }

    /* ---------- 规则表格 ---------- */

    function renderTable() {
        var kw = state.kw.trim().toLowerCase();
        var list = state.rules.filter(function (r) {
            if (!kw) { return true; }
            return [r.name, r.title, r.keywords, r.description].join(' ').toLowerCase().indexOf(kw) !== -1;
        });

        var html = '';
        if (!state.rules.length) {
            html = '<tr><td colspan="5" style="text-align:center;color:#9aa0a6;padding:42px 12px;line-height:2;">'
                + '这里还没有规则。点右上角「新增规则」添加，或展开「模板候选」点选页面代号。<br>没有自定义规则时，前台完全沿用各页面原来的标题与描述，不会被改动。</td></tr>';
        } else if (!list.length) {
            html = '<tr><td colspan="5" style="text-align:center;color:#9aa0a6;padding:36px 12px;">没有匹配「' + esc(state.kw) + '」的规则</td></tr>';
        } else {
            list.forEach(function (r) {
                var isUrl = r.name.charAt(0) === '/';
                var badge = isUrl
                    ? '<span class="layui-badge layui-bg-blue" style="flex-shrink:0;">URL</span>'
                    : '<span class="layui-badge layui-bg-gray" style="flex-shrink:0;">模板</span>';
                html += '<tr data-uid="' + r._uid + '">'
                    + '<td style="padding:9px 12px;"><div style="display:flex;gap:6px;align-items:flex-start;flex-wrap:wrap;">'
                    + badge + '<code style="font-size:12px;line-height:18px;word-break:break-all;white-space:normal;font-family:ui-monospace,SFMono-Regular,Consolas,Menlo,monospace;">' + esc(r.name) + '</code></div></td>'
                    + '<td title="' + esc(r.title) + '" style="padding:9px 12px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">' + esc(r.title) + '</td>'
                    + '<td title="' + esc(r.keywords) + '" style="padding:9px 12px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">' + esc(r.keywords) + '</td>'
                    + '<td title="' + esc(r.description) + '" style="padding:9px 12px;"><div style="display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;white-space:normal;word-break:break-word;line-height:1.6;">' + esc(r.description) + '</div></td>'
                    + '<td style="padding:9px 8px;text-align:center;white-space:nowrap;">'
                    + '<button type="button" class="layui-btn layui-btn-xs layui-btn-normal" data-act="edit" data-uid="' + r._uid + '" title="编辑"><i class="layui-icon layui-icon-edit"></i></button> '
                    + '<button type="button" class="layui-btn layui-btn-xs layui-btn-danger" data-act="del" data-uid="' + r._uid + '" title="删除"><i class="layui-icon layui-icon-delete"></i></button>'
                    + '</td></tr>';
            });
        }
        $('#ruleTbody').html(html);
    }

    /* ---------- JSON 模式 ---------- */

    function renderJson() {
        $('#jsonEditor').val(JSON.stringify(stripUid(state.rules), null, 2));
    }

    function parseJsonEditor() {
        var raw = $('#jsonEditor').val();
        var data;
        try {
            data = JSON.parse(raw || '[]');
        } catch (e) {
            layer.msg('JSON 解析失败：' + e.message, { icon: 2 });
            return null;
        }
        // 兼容直接提交规则数组，或 {"fields":{...}} / {"fields":[...]}
        var fields = (data && typeof data === 'object' && !Array.isArray(data) && data.fields) ? data.fields : data;
        var isArr = Array.isArray(fields);
        var isObj = fields && typeof fields === 'object';
        if (!isArr && !isObj) {
            layer.msg('JSON 结构不正确：应为规则数组，或 {"fields":{...}}', { icon: 2 });
            return null;
        }
        var rawCount = isArr ? fields.length : Object.keys(fields).length;
        var rules = toRules(fields);

        // 合法空集合（[]、{}、{"fields":{}}）：允许切回表格，也允许保存以停用本组、恢复出厂
        if (rawCount === 0) { return []; }
        // 有条目却没有任何含 name 的有效规则：阻止，避免把粘贴内容误清空
        if (!rules.length) {
            layer.msg('未解析到有效规则（每条需含 name）', { icon: 2 });
            return null;
        }
        return rules;
    }

    function syncJson() {
        var rules = parseJsonEditor();
        if (rules === null) { return false; }
        state.rules = rules;
        renderTable();
        renderGroupMeta();
        return true;
    }

    function setMode(m) {
        if (m === 'table' && state.mode === 'json' && !syncJson()) { return; }
        state.mode = m;
        $('#tableView').toggle(m === 'table');
        $('#jsonView').toggle(m === 'json');
        $('#modeTable').removeClass('layui-btn-normal').addClass('layui-btn-primary');
        $('#modeJson').removeClass('layui-btn-normal').addClass('layui-btn-primary');
        $('#mode' + (m === 'table' ? 'Table' : 'Json')).removeClass('layui-btn-primary').addClass('layui-btn-normal');
        if (m === 'json') { renderJson(); }
    }

    /* ---------- 选择应用 / 分组 ---------- */

    function loadRules() {
        var g = groupObj();
        state.rules = g ? toRules(g.current && g.current.fields) : [];
    }

    function renderAll() {
        renderGroupMeta();
        renderTemplates();
        renderTable();
        renderJson();
    }

    function selectApp(app) {
        state.app = app;
        var a = findApp(app);
        var keys = groupKeys(a);
        state.group = keys.length ? keys[0] : '';
        state.kw = '';
        state.tplKw = '';
        $('#ruleSearch').val('');
        $('#tplSearch').val('');
        loadRules();
        renderAppList($('#appSearch').val());
        renderHeader();
        renderTabs();
        renderAll();
    }

    function selectGroup(g) {
        if (state.mode === 'json' && !syncJson()) {
            layer.msg('请先修正 JSON，或切回表格视图', { icon: 2 });
            return;
        }
        state.group = g;
        state.kw = '';
        state.tplKw = '';
        $('#ruleSearch').val('');
        $('#tplSearch').val('');
        loadRules();
        renderTabs();
        renderAll();
    }

    /* ---------- 保存 / 重置 ---------- */

    function persist(okMsg) {
        var g = groupObj();
        var dfd = $.Deferred();
        if (!g) { return dfd.reject().promise(); }

        var load = layer.load(2);
        $.ajax({
            url: SAVE_URL,
            type: 'POST',
            dataType: 'json',
            data: {
                app: state.app,
                group: state.group,
                action: 'save',
                json: JSON.stringify(stripUid(state.rules))
            }
        }).done(function (res) {
            layer.close(load);
            if (res.code === 0) {
                g.current = { fields: (res.data && res.data.fields) ? res.data.fields : {} };
                var n = (res.data && res.data.fields)
                    ? (Array.isArray(res.data.fields) ? res.data.fields.length : Object.keys(res.data.fields).length)
                    : 0;
                g.custom = n > 0;
                loadRules();
                renderTabs();
                renderGroupMeta();
                renderTemplates();
                renderTable();
                renderJson();
                layer.msg(res.msg || okMsg || '已保存', { icon: 1, time: 1400 });
                dfd.resolve(res);
            } else {
                layer.msg(res.msg || '保存失败', { icon: 2 });
                dfd.reject(res);
            }
        }).fail(function (xhr) {
            layer.close(load);
            layer.msg('请求失败（HTTP ' + xhr.status + '）' + (xhr.status === 419 ? '，会话过期请刷新页面' : ''), { icon: 2 });
            dfd.reject();
        });
        return dfd.promise();
    }

    function resetDefault() {
        var g = groupObj();
        if (!g) { return; }
        layer.confirm('确定把「' + (g.label || state.group) + '」恢复成系统自带的默认标题、关键词和描述吗？这一组保存的自定义内容会被清除，其他应用和分组不受影响。', {
            title: '恢复默认', icon: 3
        }, function (idx) {
            var load = layer.load(2);
            $.ajax({
                url: SAVE_URL,
                type: 'POST',
                dataType: 'json',
                data: { app: state.app, group: state.group, action: 'reset' }
            }).done(function (res) {
                layer.close(load);
                layer.close(idx);
                if (res.code === 0) {
                    g.current = { fields: (res.data && res.data.fields) ? res.data.fields : {} };
                    g.custom = false;
                    loadRules();
                    renderTabs();
                    renderAll();
                    layer.msg(res.msg || '已恢复成系统默认内容', { icon: 1 });
                } else {
                    layer.msg(res.msg || '操作失败', { icon: 2 });
                }
            }).fail(function (xhr) {
                layer.close(load);
                layer.msg('请求失败（HTTP ' + xhr.status + '）', { icon: 2 });
            });
        });
    }

    /* ---------- 导入 / 导出 ---------- */

    function exportGroup() {
        var g = groupObj();
        if (!g) { return; }
        var payload = {
            app: state.app,
            group: state.group,
            exported_at: new Date().toISOString(),
            fields: stripUid(state.rules)
        };
        var blob = new Blob([JSON.stringify(payload, null, 2)], { type: 'application/json;charset=utf-8' });
        var url = URL.createObjectURL(blob);
        var a = document.createElement('a');
        a.href = url;
        a.download = 'tdk_' + state.app + '_' + state.group + '.json';
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
    }

    function importFile(file) {
        if (!file) { return; }
        var reader = new FileReader();
        reader.onload = function () {
            try {
                var data = JSON.parse(String(reader.result || ''));
                var fields = (data && typeof data === 'object' && !Array.isArray(data) && data.fields) ? data.fields : data;
                var rules = toRules(fields);
                if (!rules.length) {
                    layer.msg('文件中没有有效规则（每条需含 name）', { icon: 2 });
                    return;
                }
                state.rules = rules;
                persist('导入成功并已保存');
            } catch (e) {
                layer.msg('JSON 解析失败：' + e.message, { icon: 2 });
            }
        };
        reader.readAsText(file, 'UTF-8');
    }

    /* ---------- 新增 / 编辑弹层 ---------- */

    function openDialog(rule) {
        state.editingUid = rule ? rule._uid : null;
        $('#fName').val(rule ? rule.name : '');
        $('#fTitle').val(rule ? rule.title : '');
        $('#fKeywords').val(rule ? rule.keywords : '');
        $('#fDesc').val(rule ? rule.description : '');

        layer.open({
            type: 1,
            title: rule ? '编辑规则' : '新增规则',
            area: ['780px', 'auto'],
            shadeClose: false,
            btn: ['保存', '取消'],
            content: $('#ruleDialog'),
            success: function () {
                setTimeout(function () { $('#fName').trigger('focus'); }, 60);
            },
            yes: function (index) {
                var name = $.trim($('#fName').val());
                var title = $.trim($('#fTitle').val());
                var kw = $.trim($('#fKeywords').val());
                var desc = $.trim($('#fDesc').val());

                if (!name) { layer.msg('请填写页面标识（页面代号，或以 / 开头的网址片段）', { icon: 2 }); return; }
                if (name.indexOf(' ') !== -1) { layer.msg('标识不能包含空格', { icon: 2 }); return; }
                if (!title && !kw && !desc) { layer.msg('标题、关键词、描述至少填写一项', { icon: 2 }); return; }

                var item = {
                    _uid: state.editingUid || (uidSeq++),
                    name: name, title: title, keywords: kw, description: desc
                };

                if (state.editingUid != null) {
                    for (var i = 0; i < state.rules.length; i++) {
                        if (state.rules[i]._uid === state.editingUid) { state.rules[i] = item; break; }
                    }
                } else {
                    state.rules.push(item);
                }
                state.rules = dedupe(state.rules);

                persist('已保存').done(function () { layer.close(index); });
            }
        });
    }

    /* ---------- 事件委托 ---------- */

    $('#appSearch').on('input', function () { renderAppList($(this).val()); });
    $('#appList').on('click', '.app-item', function () { selectApp($(this).data('app')); });
    $('#groupTabs').on('click', '.group-tab', function () { selectGroup($(this).data('group')); });

    $('#ruleSearch').on('input', function () { state.kw = $(this).val(); renderTable(); });
    $('#tplSearch').on('input', function () { state.tplKw = $(this).val(); renderTemplates(); });

    $('#tplToggle').on('click', function () {
        var panel = $('#tplPanel');
        var open = panel.is(':visible');
        panel.toggle(!open);
        $(this).toggleClass('layui-btn-normal', !open).toggleClass('layui-btn-primary', open);
    });

    $('#modeTable').on('click', function () { setMode('table'); });
    $('#modeJson').on('click', function () { setMode('json'); });

    $('#btnAdd').on('click', function () { openDialog(null); });
    $('#btnReset').on('click', resetDefault);
    $('#btnExport').on('click', exportGroup);
    $('#btnImport').on('click', function () { $('#importFile').trigger('click'); });
    $('#importFile').on('change', function () {
        var f = this.files && this.files[0];
        importFile(f);
        this.value = '';
    });

    $('#jsonFormat').on('click', function () {
        var rules = parseJsonEditor();
        if (rules) {
            $('#jsonEditor').val(JSON.stringify(stripUid(rules), null, 2));
            layer.msg('已格式化', { icon: 1, time: 900 });
        }
    });
    $('#jsonApply').on('click', function () {
        var rules = parseJsonEditor();
        if (!rules) { return; }
        state.rules = rules;
        persist('JSON 已保存').done(function () { setMode('table'); });
    });

    $('#ruleTbody').on('click', 'button[data-act]', function () {
        var act = $(this).data('act');
        var uid = Number($(this).data('uid'));
        var rule = null;
        for (var i = 0; i < state.rules.length; i++) {
            if (state.rules[i]._uid === uid) { rule = state.rules[i]; break; }
        }
        if (!rule) { return; }

        if (act === 'edit') {
            openDialog(rule);
        } else if (act === 'del') {
            layer.confirm('确定删除标识「' + rule.name + '」的规则？', { title: '删除规则', icon: 3 }, function (idx) {
                state.rules = state.rules.filter(function (x) { return x._uid !== uid; });
                layer.close(idx);
                persist('已删除');
            });
        }
    });

    $('#phCopy').on('click', '.ph-copy', function () {
        copyText($(this).data('token'));
    });
    $('#phInsert').on('click', '.ph-insert', function () {
        var tok = $(this).data('token');
        insertAtCursor(state.lastFocus || $('#fTitle')[0], tok);
    });
    $('#ruleDialog').on('focusin', 'input,textarea', function () {
        state.lastFocus = this;
    });
    $('#tplChips').on('click', '.tpl-chip', function () {
        openDialog({ name: $(this).data('tpl') });
    });

    /* ---------- 初始化 ---------- */

    if (apps.length) {
        selectApp(apps[0].app);
    } else {
        renderAppList('');
        renderHeader();
        $('#ruleTbody').html('');
    }
});
</script>
</body>
</html>
