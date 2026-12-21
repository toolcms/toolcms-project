<!DOCTYPE html>
<html lang="zh-cn">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1">
    <meta name="robots" content="noindex">
    <title>安装 TOOLCMS</title>
    <link rel="stylesheet" href="/app/toolcms/component/pear/css/pear.css" />
    <style>
        .install-wrapper,.install-wrapper *,.install-wrapper *::before,.install-wrapper *::after{box-sizing:border-box}
        body.install-body{margin:0;padding:0;background:#f0f4f8;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,'PingFang SC','Microsoft YaHei',sans-serif;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:30px 20px;box-sizing:border-box}
        .install-wrapper{display:flex;max-width:1080px;width:100%;background:#fff;border-radius:16px;box-shadow:0 20px 60px rgba(0,20,50,0.12);overflow:hidden;min-height:790px;position:relative}
        .install-sidebar{width:280px;min-height:100%;background:linear-gradient(160deg,#0b1a33 0%,#1a3a6b 100%);padding:36px 28px 30px;flex-shrink:0;position:relative;overflow:hidden}
        .install-sidebar::after{content:'';position:absolute;bottom:-60px;right:-60px;width:200px;height:200px;border-radius:50%;background:rgba(255,255,255,0.03)}
        .install-sidebar .install-logo-area{margin-bottom:40px;position:relative;z-index:1}
        .install-sidebar .install-logo-area .install-brand{font-size:28px;font-weight:700;color:#fff;letter-spacing:2px}
        .install-sidebar .install-logo-area .install-brand span{color:#5b9cf5}
        .install-sidebar .install-logo-area .install-sub-brand{color:#fff;font-size:12px;letter-spacing:3px;margin-top:2px}
        .install-sidebar .install-logo-area .install-guide{display:inline-block;background:rgba(255,255,255,0.08);color:rgba(255,255,255,0.5);font-size:11px;padding:2px 12px;border-radius:10px;margin-top:10px}
        .install-step-list{position:relative;z-index:1;margin-top:10px}
        .install-step-list .install-step-item{display:flex;align-items:center;padding:14px 0 14px 6px;border-left:3px solid transparent;color:rgba(255,255,255,0.3);font-size:14px;font-weight:500;transition:all 0.4s ease;cursor:pointer;position:relative;border-radius:0 6px 6px 0}
        .install-step-list .install-step-item .install-num{display:inline-flex;align-items:center;justify-content:center;width:30px;height:30px;border-radius:50%;background:rgba(255,255,255,0.06);color:rgba(255,255,255,0.2);font-size:12px;font-weight:600;margin-right:14px;flex-shrink:0;transition:all 0.4s ease;font-variant-numeric:tabular-nums}
        .install-step-list .install-step-item .install-step-label{font-size:13px}
        .install-step-list .install-step-item .install-step-desc{font-size:11px;color:#6f7682;font-weight:400;margin-left:6px}
        .install-step-list .install-step-item.active{color:#fff;border-left-color:#4a8fe0;background:rgba(74,143,224,0.08)}
        .install-step-list .install-step-item.active .install-num{background:linear-gradient(135deg,#4a8fe0,#2d6bb8);color:#fff;box-shadow:0 4px 16px rgba(74,143,224,0.35)}
        .install-step-list .install-step-item.done{color:rgba(255,255,255,0.5);cursor:default}
        .install-step-list .install-step-item.done .install-num{background:rgba(74,143,224,0.2);color:#4a8fe0}
        .install-step-list .install-step-item.done::after{content:'✓';position:absolute;right:8px;color:#4a8fe0;font-size:14px}
        .install-step-list .install-step-item.disabled{cursor:not-allowed;opacity:0.5}
        .install-sidebar-footer{position:absolute;bottom:30px;left:28px;right:28px;z-index:1;color:rgba(255,255,255,0.65);font-size:12px;letter-spacing:1px}
        .install-content{flex:1;padding:36px 42px 30px;background:#fff;min-width:0;display:flex;flex-direction:column}
        .install-step-page{display:none;flex-direction:column;flex:1;animation:fadeInUp 0.4s ease}
        .install-step-page.active{display:flex}
        @keyframes fadeInUp{from{opacity:0;transform:translateY(12px)}to{opacity:1;transform:translateY(0)}}
        .install-step-page .install-page-title{font-size:22px;font-weight:600;color:#1a2a4a;margin-bottom:4px}
        .install-step-page .install-page-desc{color:#8899aa;font-size:13px;margin-bottom:20px;border-bottom:1px solid #f0f2f5;padding-bottom:14px}
        .install-step-page .install-page-body{flex:1}
        .install-license-box{background:#f7f9fc;border:1px solid #e8ecf0;border-radius:10px;padding:18px 22px;max-height:520px;overflow-y:auto;font-size:13px;line-height:2;color:#4a5a6a;scrollbar-width:thin;box-sizing:border-box}
        .install-license-box::-webkit-scrollbar{width:4px}
        .install-license-box::-webkit-scrollbar-thumb{background:#d0d8e0;border-radius:4px}
        .install-license-box .install-license-title{font-size:15px;font-weight:600;color:#1a2a4a;margin-bottom:6px}
        .install-license-box strong{color:#1a2a4a}
        .install-license-box p{margin:6px 0}
        .install-license-box .install-license-intro{color:#6a7a8a}
        .install-license-box .install-license-section{margin-top:18px;padding-top:16px;border-top:1px solid #e8ecf0}
        .install-license-box .install-agree-hint{color:#8899aa;font-size:14px;border-top:1px solid #e8ecf0;padding-top:10px;margin-top:8px}
        .install-step-page[data-step="1"] .install-page-body{display:block;min-height:0}
        .install-step-page[data-step="1"] .install-license-box{width:100%;max-height:600px}
        .install-step-page .install-form-item{margin-bottom:12px}
        .install-step-page .install-input{border:1px solid #dce0e6;border-radius:8px;height:42px;padding:0 14px;font-size:13px;color:#1a2a4a;background:#fff;transition:all 0.25s;width:100%;box-sizing:border-box;outline:none}
        .install-step-page .install-input:focus{border-color:#4a8fe0;box-shadow:0 0 0 3px rgba(74,143,224,0.08)}
        .install-step-page .install-input::placeholder{color:#b0bcc8}
        .install-form-row{display:flex;gap:12px}
        .install-form-row > .install-form-item{flex:1;min-width:0}
        .install-step-page .install-field-label{display:block;font-size:12px;color:#6a7a8a;margin:0 0 6px 2px}
        .install-select-actions{display:flex;align-items:center;gap:12px;margin:4px 0 0}
        .install-select-actions .install-sel-btn{background:#f7f9fc;border:1px solid #e8ecf0;border-radius:6px;padding:7px 16px;font-size:13px;color:#6a7a8a;cursor:pointer;transition:all 0.2s;line-height:1.4}
        .install-select-actions .install-sel-btn:hover{background:#e8ecf0;color:#1a2a4a}
        .install-select-actions .install-sel-btn:disabled{cursor:not-allowed;opacity:0.6}
        .install-state-text{font-size:13px;color:#8899aa}
        .install-state-text.ok{color:#5b9cf5}
        .install-state-text.err{color:#e74c5e}
        .install-step-footer{display:flex;justify-content:space-between;align-items:center;margin-top:20px;padding-top:16px;border-top:1px solid #f0f2f5}
        .install-step-footer .install-btn-prev{background:#dfe5ee;border:1px solid #e8ecf0;border-radius:8px;padding:0 28px;height:40px;line-height:40px;color:#6a7a8a;font-size:13px;cursor:pointer;transition:all 0.2s;border:none}
        .install-step-footer .install-btn-prev:hover{background:#e8ecf0;color:#1a2a4a}
        .install-step-footer .install-btn-next{background:linear-gradient(135deg,#4a8fe0,#2d6bb8);border:none;border-radius:8px;padding:0 36px;height:40px;line-height:40px;color:#fff;font-size:14px;font-weight:500;cursor:pointer;transition:all 0.3s;box-shadow:0 4px 16px rgba(74,143,224,0.25)}
        .install-step-footer .install-btn-next:hover{transform:translateY(-2px);box-shadow:0 8px 30px rgba(74,143,224,0.35)}
        .install-step-footer .install-btn-next:active{transform:translateY(0)}
        .install-step-footer .install-btn-next:disabled{opacity:0.65;cursor:not-allowed;transform:none;box-shadow:none}
        .install-step-footer .install-btn-next .install-icon-right{margin-left:6px}
        .install-env-status{display:inline-block;padding:2px 10px;border-radius:12px;font-size:12px;font-weight:500}
        .install-env-status.pass{background:#e8f5e9;color:#5b9cf5}
        .install-env-status.fail{background:#fde8e8;color:#e74c5e}
        .install-env-status.warn{background:#fff3e0;color:#f39c12}
        .install-progress-bar{width:100%;max-width:500px;height:6px;background:#e8ecf0;border-radius:3px;overflow:hidden;margin:16px auto 0}
        .install-progress-bar .install-bar{height:100%;width:0%;background:linear-gradient(90deg,#4a8fe0,#2d6bb8);border-radius:3px;transition:width 0.3s ease}
        .install-status-item{padding:6px 0;font-size:13px;color:#6a7a8a;text-align:left}
        .install-status-item.done{color:#5b9cf5}
        .install-status-item.error{color:#e74c5e}
        .install-center{display:flex;flex-direction:column;align-items:center;justify-content:center;min-height:320px;padding:20px 0}
        @media(max-width:820px){.install-wrapper{flex-direction:column;max-width:560px}.install-sidebar{width:100%;padding:20px 24px 14px;min-height:auto}.install-sidebar .install-logo-area{margin-bottom:10px}.install-step-list{display:flex;flex-wrap:wrap;gap:2px 0;margin-top:0}.install-step-list .install-step-item{padding:6px 10px 6px 12px;border-left:none;border-bottom:2px solid transparent;font-size:12px}.install-step-list .install-step-item .install-num{width:22px;height:22px;font-size:10px;margin-right:8px}.install-step-list .install-step-item .install-step-desc{display:none}.install-step-list .install-step-item.active{border-bottom-color:#4a8fe0;border-left-color:transparent}.install-step-list .install-step-item.done::after{right:4px;font-size:12px}.install-sidebar-footer{display:none}.install-content{padding:20px 20px 24px}.install-step-page .install-page-title{font-size:18px}.install-license-box{max-height:320px;font-size:12px}.install-step-page[data-step="1"] .install-license-box{flex:none;max-height:320px}.install-form-row{flex-direction:column;gap:0}}
        @media(max-width:480px){.install-content{padding:16px 14px 20px}.install-step-footer .install-btn-next{padding:0 20px;font-size:13px}.install-step-footer .install-btn-prev{padding:0 16px;font-size:12px}.install-step-page .install-page-title{font-size:17px}}
    </style>
</head>
<body class="install-body">
<div class="install-wrapper">
    <aside class="install-sidebar">
        <div class="install-logo-area">
            <div class="install-brand">TOOL<span>CMS</span></div>
            <div class="install-sub-brand">独立内容管理系统</div>
            <div class="install-guide">安装向导</div>
        </div>
        <div class="install-step-list" id="stepList">
            <div class="install-step-item active" data-step="1"><span class="install-num">01</span><span class="install-step-label">安装须知</span><span class="install-step-desc">· 环境确认</span></div>
            <div class="install-step-item disabled" data-step="2"><span class="install-num">02</span><span class="install-step-label">数据库</span><span class="install-step-desc">· 连接配置</span></div>
            <div class="install-step-item disabled" data-step="3"><span class="install-num">03</span><span class="install-step-label">管理员</span><span class="install-step-desc">· 首个账号</span></div>
            <div class="install-step-item disabled" data-step="4"><span class="install-num">04</span><span class="install-step-label">执行安装</span><span class="install-step-desc">· 写入数据</span></div>
        </div>
        <div class="install-sidebar-footer">© TOOLCMS</div>
    </aside>

    <main class="install-content">
        <form class="layui-form" id="installForm" onsubmit="return false;">
            <input type="hidden" name="_token" value="{{ $csrf }}">

            <div class="install-step-page active" data-step="1">
                <div class="install-page-title">安装须知</div>
                <div class="install-page-desc">请先阅读安装要求与软件许可协议，确认无误后再继续安装。</div>
                <div class="install-page-body">
                    <div class="install-license-box">
                        <div class="install-license-title">安装前请确认</div>
                        <p><strong>独立运行：</strong>TOOLCMS 使用自己的后台、路由、用户表和权限体系，不依赖其他后台程序。</p>
                        <p><strong>数据库：</strong>安装会创建全部 <strong>toolcms_</strong> 前缀的数据表。请确认目标数据库中没有需要保留的同名表。</p>
                        <p><strong>环境要求：</strong>PHP 8.1 及以上，MySQL 5.7 及以上，已安装 PDO MySQL 扩展；Webman 项目可正常启动。</p>
                        <p><strong>目录权限：</strong>Webman 进程需要对 <strong>plugin/toolcms/config</strong> 和 <strong>runtime</strong> 目录有写入权限，安装器要写入数据库配置。</p>
                        <p><strong>安装完成后：</strong>需要重启 Webman 进程，配置才会在新进程中生效。</p>
                        <p><strong>源码与数据：</strong>安装只创建 TOOLCMS 数据表和首个管理员，不会导入示例文章；主题与插件可在后台启用。</p>
                        <p><strong>安全：</strong>安装器只允许在未安装状态下使用；安装完成后会自动锁定，避免被重复执行。</p>

                        <div class="install-license-section">
                            <div class="install-license-title">TOOLCMS 软件许可协议</div>
                            <p class="install-license-intro">在安装或使用 TOOLCMS 前，请阅读以下条款。继续安装即表示你已理解并同意本协议；如不同意，请停止安装并删除安装文件。</p>
                            <p><strong>1. 授权范围：</strong>TOOLCMS 授予你在自有或有权管理的服务器上安装、使用和修改本软件的非独占权利，用于搭建和运营网站。未经授权，不得将源码作为独立产品转售、出租或向第三方分发。</p>
                            <p><strong>2. 项目交付：</strong>向客户交付基于 TOOLCMS 搭建的网站、二次开发成果或模板时，应确保客户获得相应授权，并保留软件及第三方组件的版权和许可声明。</p>
                            <p><strong>3. 使用限制：</strong>不得利用本软件发布违法信息、侵害他人合法权益、传播恶意代码，或实施未授权访问、干扰、攻击等行为。</p>
                            <p><strong>4. 第三方组件：</strong>TOOLCMS 使用的 Webman、Layui/Pear、TinyMCE 等组件分别遵循其原始许可证；本协议不改变这些组件原有的授权条件。</p>
                            <p><strong>5. 数据与备份：</strong>网站内容、数据库和配置文件由你自行负责备份。安装、升级、启用插件或切换主题前，应先完成备份并在测试环境验证。</p>
                            <p><strong>6. 更新与兼容：</strong>软件按现状提供。版本升级、插件或第三方服务可能改变功能或兼容性，生产环境使用前应自行评估并保留回退方案。</p>
                            <p><strong>7. 免责声明：</strong>在适用法律允许的范围内，TOOLCMS 不对因使用或无法使用本软件造成的间接损失、数据丢失、业务中断或第三方索赔承担责任。</p>
                            <p><strong>8. 协议终止：</strong>违反本协议、超出授权范围使用或侵犯软件著作权的，授权自动终止；你应停止使用并删除相关源码及部署实例。</p>
                            <p><strong>9. 其他：</strong>本协议未尽事项，以你获取 TOOLCMS 时获得的授权说明或单独签署的书面协议为准。</p>
                        </div>

                        <div class="install-agree-hint">继续安装即表示你已确认数据库、运行环境和目录权限符合要求，并同意上述软件许可协议。</div>
                    </div>
                </div>
                <div class="install-step-footer">
                    <span></span>
                    <button type="button" class="install-btn-next" data-next="2">同意并继续 <span class="install-icon-right">→</span></button>
                </div>
            </div>

            <div class="install-step-page" data-step="2">
                <div class="install-page-title">数据库</div>
                <div class="install-page-desc">填写 MySQL 连接信息。目标库不存在时，安装器会尝试自动创建。</div>
                <div class="install-page-body">
                    <div class="install-form-item">
                        <label class="install-field-label" for="db-host">数据库地址</label>
                        <input class="install-input" id="db-host" name="host" value="{{ $defaults['host'] }}" placeholder="例如 127.0.0.1">
                    </div>
                    <div class="install-form-row">
                        <div class="install-form-item">
                            <label class="install-field-label" for="db-port">端口</label>
                            <input class="install-input" id="db-port" name="port" value="{{ $defaults['port'] }}" placeholder="3306" inputmode="numeric">
                        </div>
                        <div class="install-form-item">
                            <label class="install-field-label" for="db-user">数据库账号</label>
                            <input class="install-input" id="db-user" name="username" value="{{ $defaults['username'] }}" placeholder="数据库账号">
                        </div>
                    </div>
                    <div class="install-form-item">
                        <label class="install-field-label" for="db-name">数据库名</label>
                        <input class="install-input" id="db-name" name="database" value="{{ $defaults['database'] }}" placeholder="例如 toolcms">
                    </div>
                    <div class="install-form-item">
                        <label class="install-field-label" for="db-password">数据库密码</label>
                        <input class="install-input" id="db-password" name="password" type="password" value="{{ $defaults['password'] }}" placeholder="没有密码可留空">
                    </div>
                    <div class="install-select-actions">
                        <button type="button" class="install-sel-btn" id="testBtn">测试连接</button>
                        <span class="install-state-text" id="testState">建议先测试连接，再进入下一步。</span>
                    </div>
                </div>
                <div class="install-step-footer">
                    <button type="button" class="install-btn-prev" data-prev="1">← 上一步</button>
                    <button type="button" class="install-btn-next" data-next="3">下一步：管理员 <span class="install-icon-right">→</span></button>
                </div>
            </div>

            <div class="install-step-page" data-step="3">
                <div class="install-page-title">管理员</div>
                <div class="install-page-desc">创建首个管理员账号。安装完成后，这个账号会绑定超级管理员角色。</div>
                <div class="install-page-body">
                    <div class="install-form-item">
                        <label class="install-field-label" for="admin-username">管理员账号</label>
                        <input class="install-input" id="admin-username" name="admin_username" value="admin" placeholder="管理员账号">
                    </div>
                    <div class="install-form-row">
                        <div class="install-form-item">
                            <label class="install-field-label" for="admin-password">登录密码</label>
                            <input class="install-input" id="admin-password" name="admin_password" type="password" placeholder="至少 6 位">
                        </div>
                        <div class="install-form-item">
                            <label class="install-field-label" for="admin-password2">确认密码</label>
                            <input class="install-input" id="admin-password2" name="admin_password2" type="password" placeholder="再次输入密码">
                        </div>
                    </div>
                    <div class="install-form-item">
                        <label class="install-field-label" for="admin-nickname">显示名称</label>
                        <input class="install-input" id="admin-nickname" name="admin_nickname" placeholder="可选">
                    </div>
                    <div class="install-license-box" style="max-height:none;line-height:1.9;">
                        <div class="install-license-title">安装摘要</div>
                        <p>数据库：<strong id="summaryDatabase">未填写</strong></p>
                        <p>管理员：<strong id="summaryAdmin">admin</strong></p>
                        <p>安装完成后需要重启 Webman 进程，再访问后台登录页。</p>
                    </div>
                </div>
                <div class="install-step-footer">
                    <button type="button" class="install-btn-prev" data-prev="2">← 上一步</button>
                    <button type="button" class="install-btn-next" id="installBtn">执行安装 <span class="install-icon-right">→</span></button>
                </div>
            </div>

            <div class="install-step-page" data-step="4">
                <div class="install-page-title">执行安装</div>
                <div class="install-page-desc">正在创建数据表并写入配置，请不要关闭页面。</div>
                <div class="install-page-body install-center">
                    <div style="width:100%;max-width:500px;">
                        <div class="install-status-item" id="statusDatabase">创建 TOOLCMS 数据表</div>
                        <div class="install-status-item" id="statusAdmin">创建首个管理员</div>
                        <div class="install-status-item" id="statusConfig">写入数据库配置</div>
                    </div>
                    <div class="install-progress-bar"><div class="install-bar" id="installProgressBar"></div></div>
                    <div style="margin-top:16px;color:#6a7a8a;font-size:14px;" id="installStatusText">准备开始安装…</div>
                </div>
                <div class="install-step-footer">
                    <button type="button" class="install-btn-prev" id="backToAdminBtn" style="display:none;">← 返回修改</button>
                    <span></span>
                    <button type="button" class="install-btn-next" id="doneBtn" style="display:none;">访问后台</button>
                </div>
            </div>
        </form>
    </main>
</div>

<script src="/app/toolcms/component/layui/layui.js?v=2.8.12"></script>
<script src="/app/toolcms/component/pear/pear.js"></script>
<script>
    layui.use(['jquery', 'layer'], function () {
        var $ = layui.$;
        var layer = layui.layer;

        function payload() {
            return $('#installForm').serialize();
        }

        function setStep(step) {
            $('.install-step-page').removeClass('active');
            $('.install-step-page[data-step="' + step + '"]').addClass('active');
            $('#stepList .install-step-item').removeClass('active done disabled');
            $('#stepList .install-step-item').each(function () {
                var itemStep = parseInt($(this).data('step'), 10);
                if (itemStep === step) {
                    $(this).addClass('active');
                } else if (itemStep < step) {
                    $(this).addClass('done');
                } else {
                    $(this).addClass('disabled');
                }
            });
            if (step === 2) {
                $('#testState').removeClass('ok err').text('建议先测试连接，再进入下一步。');
            }
            if (step === 3) {
                $('#summaryDatabase').text(($('input[name="database"]').val() || '').trim() || '未填写');
                $('#summaryAdmin').text(($('input[name="admin_username"]').val() || '').trim() || 'admin');
            }
            window.scrollTo(0, 0);
        }

        function goStep(step) {
            if (step < 1 || step > 4) {
                return;
            }
            if (step === 4 && !window._installingDone) {
                return;
            }
            var current = parseInt($('.install-step-page.active').data('step'), 10);
            if (step > current && current === 2) {
                var host = ($('input[name="host"]').val() || '').trim();
                var database = ($('input[name="database"]').val() || '').trim();
                var username = ($('input[name="username"]').val() || '').trim();
                if (!host) { layer.msg('请填写数据库地址', { icon: 2 }); return; }
                if (!database) { layer.msg('请填写数据库名', { icon: 2 }); return; }
                if (!username) { layer.msg('请填写数据库账号', { icon: 2 }); return; }
            }
            if (step > current && current === 3) {
                var admin = ($('input[name="admin_username"]').val() || '').trim();
                var password = $('input[name="admin_password"]').val() || '';
                var password2 = $('input[name="admin_password2"]').val() || '';
                if (!admin) { layer.msg('请填写管理员账号', { icon: 2 }); return; }
                if (password.length < 6) { layer.msg('管理员密码至少 6 位', { icon: 2 }); return; }
                if (password !== password2) { layer.msg('两次输入的密码不一致', { icon: 2 }); return; }
            }
            setStep(step);
        }

        function resetInstallView() {
            window._installingDone = false;
            $('#statusDatabase, #statusAdmin, #statusConfig').removeClass('done error');
            $('#installProgressBar').css('width', '0%');
            $('#installStatusText').text('准备开始安装…');
            $('#doneBtn, #backToAdminBtn').hide();
            $('#installBtn').prop('disabled', false).html('执行安装 <span class="install-icon-right">→</span>');
            layer.closeAll('loading');
        }

        function startInstall() {
            resetInstallView();
            window._installing = true;
            $('#statusDatabase').addClass('done');
            $('#installProgressBar').css('width', '35%');
            $('#installStatusText').text('正在创建数据表…');
            $('#installBtn').prop('disabled', true).text('安装中…');

            $.ajax({
                url: '/app/toolcms/admin/install/run',
                type: 'post',
                data: payload(),
                dataType: 'json'
            }).done(function (res) {
                window._installing = false;
                if (res.code === 0) {
                    window._installingDone = true;
                    $('#statusDatabase, #statusAdmin, #statusConfig').addClass('done');
                    $('#installProgressBar').css('width', '100%');
                    $('#installStatusText').html('安装完成。数据库配置已写入，重启 Webman 后即可登录。');
                    $('#doneBtn').show();
                    $('#backToAdminBtn').hide();
                    layer.msg('TOOLCMS 安装完成', { icon: 1, time: 3000 });
                } else {
                    $('#statusConfig').addClass('error');
                    $('#installStatusText').html('<span style="color:#e74c5e;">' + res.msg + '</span>');
                    $('#backToAdminBtn').show();
                    $('#installBtn').prop('disabled', false).html('重新安装 <span class="install-icon-right">→</span>');
                    layer.msg(res.msg, { icon: 2, time: 8000 });
                }
            }).fail(function () {
                window._installing = false;
                $('#installStatusText').html('<span style="color:#e74c5e;">网络异常，请检查服务是否正常后重试。</span>');
                $('#backToAdminBtn').show();
                $('#installBtn').prop('disabled', false).html('重新安装 <span class="install-icon-right">→</span>');
                layer.msg('网络异常，请稍后重试', { icon: 2 });
            });
        }

        $('#stepList').on('click', '.install-step-item', function () {
            var step = parseInt($(this).data('step'), 10);
            if ($(this).hasClass('disabled') || step === 4) {
                return;
            }
            goStep(step);
        });

        $(document).on('click', '.install-btn-next[data-next]', function () {
            goStep(parseInt($(this).data('next'), 10));
        });

        $(document).on('click', '.install-btn-prev[data-prev]', function () {
            goStep(parseInt($(this).data('prev'), 10));
        });

        $('#testBtn').on('click', function () {
            var btn = $(this);
            var host = ($('input[name="host"]').val() || '').trim();
            var database = ($('input[name="database"]').val() || '').trim();
            var username = ($('input[name="username"]').val() || '').trim();
            if (!host || !database || !username) {
                layer.msg('请先填写数据库地址、库名和账号', { icon: 2 });
                return;
            }
            btn.prop('disabled', true).text('测试中…');
            $('#testState').removeClass('ok err').text('正在连接数据库…');
            layer.load();
            $.post('/app/toolcms/admin/install/test', payload(), null, 'json')
                .done(function (res) {
                    if (res.code === 0) {
                        $('#testState').addClass('ok').text(res.msg);
                        layer.msg(res.msg, { icon: 1 });
                    } else {
                        $('#testState').addClass('err').text(res.msg);
                        layer.msg(res.msg, { icon: 2, time: 8000 });
                    }
                })
                .fail(function () {
                    $('#testState').addClass('err').text('网络异常，请稍后重试');
                    layer.msg('网络异常，请稍后重试', { icon: 2 });
                })
                .always(function () {
                    layer.closeAll('loading');
                    btn.prop('disabled', false).text('测试连接');
                });
        });

        $('#installBtn').on('click', function () {
            var admin = ($('input[name="admin_username"]').val() || '').trim();
            var password = $('input[name="admin_password"]').val() || '';
            var password2 = $('input[name="admin_password2"]').val() || '';
            if (!admin) { layer.msg('请填写管理员账号', { icon: 2 }); return; }
            if (password.length < 6) { layer.msg('管理员密码至少 6 位', { icon: 2 }); return; }
            if (password !== password2) { layer.msg('两次输入的密码不一致', { icon: 2 }); return; }

            layer.confirm('安装会创建 TOOLCMS 全部数据表并写入数据库配置，请确认目标库中没有需要保留的同名表。', {
                title: '确认安装',
                btn: ['确认安装', '取消']
            }, function () {
                layer.closeAll('dialog');
                setStep(4);
                startInstall();
            });
        });

        $('#backToAdminBtn').on('click', function () {
            resetInstallView();
            setStep(3);
        });

        $('#doneBtn').on('click', function () {
            location.href = '/app/toolcms/admin/login';
        });
    });
</script>
</body>
</html>
