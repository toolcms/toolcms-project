<?php

namespace plugin\toolcms\app\middleware;

use plugin\toolcms\app\admin\service\AdminAuth;
use plugin\toolcms\app\admin\service\InstallService;
use Webman\Http\Request;
use Webman\Http\Response;
use Webman\MiddlewareInterface;

/**
 * TOOLCMS standalone admin authentication.
 *
 * Only intercepts dynamic requests under /app/toolcms/admin; static assets are served directly by Webman.
 */
class ToolcmsAdminAuth implements MiddlewareInterface
{
    public function process(Request $request, callable $handler): Response
    {
        $path = (string)$request->path();
        if (!str_starts_with($path, '/app/toolcms/admin')) {
            return $handler($request);
        }

        $permission = AdminAuth::routePermission($path);
        if ($permission === 'public') {
            return $handler($request);
        }

        $installState = InstallService::state();
        if ($installState === InstallService::STATE_DB_ERROR) {
            // A database outage must not be mistaken for a fresh install: show a
            // 503 page instead of redirecting an installed site to the installer.
            return InstallService::databaseUnavailable($request);
        }
        if ($installState === InstallService::STATE_NOT_INSTALLED) {
            if ($request->expectsJson()) {
                return json(['code' => 401, 'msg' => 'TOOLCMS 尚未安装']);
            }
            return InstallService::redirectToInstall();
        }

        if (!AdminAuth::check()) {
            if ($request->expectsJson() || $request->method() !== 'GET') {
                return json(['code' => 401, 'msg' => '登录已过期，请重新登录']);
            }
            return response(<<<'HTML'
<script>
if (self !== top) { parent.location.href = '/app/toolcms/admin/login'; }
else { location.href = '/app/toolcms/admin/login'; }
</script>
HTML);
        }

        if ($permission !== '' && !AdminAuth::can($permission)) {
            if ($request->expectsJson()) {
                return json(['code' => 403, 'msg' => '当前角色没有该操作权限']);
            }
            return response('当前角色没有该操作权限', 403);
        }

        $action = AdminAuth::routeAction($path, (string)$request->method(), (array)$request->all());
        if ($action !== '' && !AdminAuth::can($action)) {
            if ($request->expectsJson()) {
                return json(['code' => 403, 'msg' => '当前角色没有该执行权限']);
            }
            return response('当前角色没有该执行权限', 403);
        }

        return $this->withActionGuard($handler($request));
    }

    /**
     * Inject button-level permission prechecks into admin HTML pages.
     *
     * Without the corresponding execute permission, clicking "Add/Edit/Delete/Move/Copy/Upload" shows a prompt immediately,
     * instead of opening the dialog first and only receiving 403 after submit.
     */
    protected function withActionGuard(Response $response): Response
    {
        $contentType = $response->getHeader('Content-Type');
        if (is_array($contentType)) {
            $contentType = implode('; ', $contentType);
        }
        $contentType = (string)$contentType;
        if ($contentType !== '' && stripos($contentType, 'text/html') === false) {
            return $response;
        }

        $body = $response->rawBody();
        if ($body === '' || stripos($body, '</body>') === false) {
            return $response;
        }

        $position = strripos($body, '</body>');
        if ($position === false) {
            return $response;
        }

        return $response->withBody(substr_replace($body, $this->actionGuardScript(), $position, 0));
    }

    protected function actionGuardScript(): string
    {
        $permissions = AdminAuth::permissions();
        $labels = [
            'create' => '新增',
            'edit' => '编辑',
            'delete' => '删除',
            'move' => '移动',
            'copy' => '复制',
            'upload' => '上传图片/文件',
        ];

        $permissionJson = json_encode(
            $permissions,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG
        );
        $labelJson = json_encode(
            $labels,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG
        );

        return <<<HTML
<script>
(function () {
    var permissions = {$permissionJson};
    var labels = {$labelJson};
    var eventMap = {
        add: 'create',
        create: 'create',
        edit: 'edit',
        tableEdit: 'edit',
        update: 'edit',
        enable: 'edit',
        disable: 'edit',
        remove: 'delete',
        'delete': 'delete',
        batchRemove: 'delete',
        tableRemove: 'delete',
        uninstall: 'delete',
        move: 'move',
        copyOne: 'copy',
        batchCopy: 'copy'
    };
    var classMap = {
        'btn-theme-copy': 'copy',
        'btn-theme-remove': 'delete',
        'btn-theme-active': 'edit',
        'btn-plugin-enable': 'edit',
        'btn-plugin-disable': 'edit',
        'btn-plugin-uninstall': 'delete',
        'btn-plugin-remove': 'delete',
        'layui-form-switch': 'edit'
    };
    var idMap = {
        'attachment-upload': 'upload',
        'thumb-upload': 'upload',
        'upload-plugin': 'upload',
        'cache-clear': 'delete',
        'cache-empty-dirs': 'delete',
        'cache-token': 'edit',
        'menu-order-save': 'edit',
        'menu-order-reset': 'edit'
    };
    var submitMap = {
        'article-save': 'create',
        'article-update': 'edit',
        'category-save': 'create',
        'category-update': 'edit',
        'comment-form': 'create',
        'comment-update': 'edit',
        'setting-save': 'edit',
        'global-field-save': 'edit',
        'tag-save': 'dynamic',
        'page-save': 'dynamic',
        'field-save': 'dynamic',
        'user-save': 'dynamic',
        'save': 'dynamic'
    };
    var nameMap = {
        image: 'upload',
        multiimage: 'upload',
        insertfile: 'upload'
    };

    function allowed(action) {
        return permissions.indexOf('*') !== -1 || permissions.indexOf('action.' + action) !== -1;
    }

    function actionOf(element) {
        var explicit = element.getAttribute('data-perm');
        if (explicit) {
            return explicit.replace(/^action\./, '');
        }
        var event = element.getAttribute('lay-event');
        if (event && eventMap[event]) {
            return eventMap[event];
        }
        var dataName = element.getAttribute('data-name');
        if (dataName && nameMap[dataName]) {
            return nameMap[dataName];
        }
        if (element.id && idMap[element.id]) {
            return idMap[element.id];
        }
        if (element.hasAttribute('lay-submit')) {
            var filter = element.getAttribute('lay-filter') || '';
            var submitAction = submitMap[filter];
            if (submitAction === 'dynamic') {
                if (/\/add(?:\/|$)/.test(window.location.pathname)) {
                    return 'create';
                }
                if (/\/edit(?:\/|$)/.test(window.location.pathname)) {
                    return 'edit';
                }
                return '';
            }
            if (submitAction) {
                return submitAction;
            }
        }
        for (var className in classMap) {
            if (element.classList.contains(className)) {
                return classMap[className];
            }
        }
        return '';
    }

    function notify(action) {
        var message = '无' + (labels[action] || action) + '权限';
        if (window.layui && layui.layer) {
            layui.layer.msg(message, {icon: 2, time: 1600});
        } else {
            window.alert(message);
        }
    }

    window.TOOLCMS_CAN_UPLOAD = allowed('upload');

    document.addEventListener('click', function (event) {
        var target = event.target;
        if (!target || !target.closest) {
            return;
        }
        var element = target.closest('[data-perm], [lay-event], [data-name], button, a, .layui-form-switch');
        if (!element) {
            return;
        }
        var action = actionOf(element);
        if (!action || allowed(action)) {
            return;
        }
        event.preventDefault();
        event.stopPropagation();
        event.stopImmediatePropagation();
        notify(action);
    }, true);
})();
</script>
HTML;
    }
}
