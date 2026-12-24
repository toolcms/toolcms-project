# TOOLCMS 插件体系

TOOLCMS 在 Webman 里本身是一个插件（`plugin/toolcms`）。这里说的「插件」是 **TOOLCMS 自己的插件**：
放在 `plugin/toolcms/plugins/` 下，由 TOOLCMS 后台「扩展管理 → 插件」统一启停、配置和加载钩子。

和 Webman 插件（`plugin/*` + `config/plugin/*`）的区别：

| | Webman 插件 | TOOLCMS 插件 |
| --- | --- | --- |
| 存放位置 | `plugin/{name}/` | `plugin/toolcms/plugins/{name}/` |
| 是否写进 `config/plugin` | 是 | 否 |
| 生命周期 | Composer / Webman 插件目录 | TOOLCMS 后台「扩展管理 → 插件」 |
| 生效范围 | 整个站点 | 只对 TOOLCMS 的前台和后台生效 |
| 菜单 | 自己的控制台 | 固定页面在「扩展管理」，插件设置动态挂「插件配置」 |

所以同一台机器上既可以用 TOOLCMS 做 CMS 核心，也可以继续用 Webman 的其它插件，互不影响。

## 1. 目录结构

```
plugin/toolcms/plugins/{name}/
├── plugin.php              # 清单（必填）
├── App.php                 # 插件类（可选）：boot() 注册钩子 + install/uninstall/enable/disable
├── install.sql             # 安装脚本（可选）
├── uninstall.sql           # 卸载脚本（可选，缺省时按 install.sql 生成 DROP TABLE）
├── routes.php              # 前台自定义路由（可选，重载 webman 后生效）
├── front.php               # 前台动作（可选，配合 /app/toolcms/plugins/{name}/{action} 使用）
├── admin/
│   └── view/
│       └── index.blade.php # 后台自定义页面（可选）
└── 其它自己的目录（model / service / assets …）
```

> **Windows 注意**：清单固定叫 `plugin.php`，Windows 文件系统大小写不敏感，
> 插件类不要再叫 `Plugin.php`，本项目的约定是 `App.php`（类名 `App`）。

插件目录名（`{name}`）规则：小写字母开头，只含小写字母、数字、下划线，2-30 位。
目录名就是插件唯一标识，后台页面、状态、设置菜单 key 都用它。

## 2. plugin.php 清单

```php
<?php
use plugin\toolcms\plugins\seo_tools\App;

return [
    'name'        => 'seo_tools',      // 必须与目录名一致
    'title'       => 'SEO 工具',
    'description' => '一句话说明',
    'author'      => 'TOOLCMS',
    'version'     => '1.0.0',
    'icon'        => 'layui-icon-set-fill',   // 「插件配置」里的分组图标

    'plugin'      => App::class,       // 插件类，可选
    'hooks'       => [],               // 声明式钩子，可选（推荐在 App::boot() 里注册）
    'admin'       => [                 // 后台菜单，可选
        ['title' => 'SEO 工具', 'view' => 'index', 'icon' => 'layui-icon-search', 'weight' => 0],
    ],
    'settings'    => [                 // 通用设置表单，可选
        ['key' => 'default_keywords', 'title' => '默认关键词', 'type' => 'textarea', 'default' => ''],
    ],
    'install_sql'   => 'install.sql',
    'uninstall_sql' => 'uninstall.sql',
    'routes'        => 'routes.php',
    'builtin'       => false,          // 内置插件不允许删除
];
```

`settings` 支持的 `type`：`text`、`textarea`、`number`、`switch`、`select`（`options` 为 `value => 文案`）。

### 编辑器插件

`type` 为 `editor` 时，插件会被内容编辑器系统识别；还需声明 `editor`：

```php
'type'   => 'editor',
'editor' => [
    'title'  => 'KindEditor',
    'assets' => [
        'js'  => ['kindeditor.js'],
        'css' => [],
    ],
],
```

插件类实现 `public static function render(string $name, string $value, array $options = []): string`。
资源由 `/app/toolcms/editor/asset/{插件目录}/{文件}` 输出；启用后字段类型里才会出现「富文本编辑器」。

编辑器插件互斥：启用一个编辑器插件时，系统会自动停用其它 `type=editor` 插件，并把新插件设为默认编辑器。
Markdown（editormd）也是编辑器插件，目录为 `plugins/markdown`；全部编辑器插件停用后，文章/单页退回普通文本域。

## 3. 生命周期

后台「扩展管理 → 插件」四个动作：

| 动作 | 做了什么 |
| --- | --- |
| 启用 | 未安装时先执行 `install.sql` 与 `App::install()`；写入启用状态；本进程立即重载钩子；设置页进入「插件配置」 |
| 停用 | 调用 `App::disable()`；关闭钩子；设置页从「插件配置」移除；**数据表与设置保留** |
| 卸载 | 停用 + `App::uninstall()` + 执行 `uninstall.sql`（缺省时按 `install.sql` 自动生成 DROP）；清空设置；**目录保留**，可再次启用 |
| 删除 | 已安装则先卸载；目录移到 `plugins/.trash/{name}-{时间戳}`，可手工恢复 |

状态文件 `plugin/toolcms/config/plugins.json`：

```json
{
    "state": {
        "seo_tools": {
            "installed": true,
            "installed_at": "2026-11-18 19:26:21",
            "version": "1.0.0",
            "enabled": true
        }
    },
    "settings": {
        "seo_tools": {"default_keywords": "webman,cms"}
    }
}
```

钩子加载会比对 `plugins.json` 的 mtime：启停插件只改这个文件，
各 worker 在下一次触发钩子时自动重载，**不需要重启**。
但插件 `routes.php` 是在 webman 载入路由时注册的，新增/改动路由需要重载 webman。

## 4. 钩子

两个 API（`plugin\toolcms\app\service\Hook`，只对 TOOLCMS 有效）：

```php
Hook::add('toolcms.front.output', [App::class, 'output'], 20);  // 注册，数字越大越后执行
Hook::listen('toolcms.admin.article.saved', $article, false);   // 动作
$data = Hook::filter('toolcms.front.list.data', $data);         // 过滤器：回调返回值替换原值
```

TOOLCMS 目前触发的钩子：

| 钩子 | 类型 | 触发位置 | 回调参数 |
| --- | --- | --- | --- |
| `toolcms.front.output` | filter | 主题输出 HTML 后（Blade / Smarty 都经过） | `($html, $context)`，`$context` 含 `theme`、`template`、`data`、`url` |
| `toolcms.front.list.data` | filter | 首页/列表/分类/标签/搜索渲染前 | `($data, $request)` |
| `toolcms.front.detail.data` | filter | 文章详情渲染前 | `($data, $request)` |
| `toolcms.front.comment.created` | action | 前台评论提交后 | `($comment, $request)` |
| `toolcms.admin.article.saved` | action | 后台新增/编辑文章后 | `($article, bool $isUpdate)` |
| `toolcms.admin.article.deleted` | action | 后台删除文章后 | `(array $ids)` |
| `toolcms.admin.dashboard.data` | filter | 数据看板渲染前 | `($data)` |

约定：

- 插件异常会被 `Hook` 捕获并写 `runtime/log`，不会把前台变 500；排查插件问题先看日志里的
  `toolcms hook [...] failed`。
- `toolcms.front.output` 里改动 HTML 一定要**幂等**：同一段内容不要重复注入（示例插件用
  `str_contains` 判断已有 meta）。
- 钩子回调不要做重活（循环查库、远程请求见 `toolcms.admin.*` 这类后台钩子）。

## 5. 后台页面

三种挂载方式，全部登录后访问，统一按 `system.plugin` 权限判断：

**a. 纯页面**：`admin/view/{view}.blade.php`，地址

```
/app/toolcms/admin/plugins/page?name={name}&view={view}
```

页面里可直接用 `$plugin`（清单）、`$settings`（当前设置）、`$name` 三个变量。

后台菜单项可以写 `'icon' => 'layui-icon-xxx'` 指定二级菜单图标；不写时按 `view` 给默认图标，仍然没有匹配就用通用圆点图标。

**b. 页面带逻辑**：清单里给菜单项加 `'action' => 'pageIndex'`，由 `App::pageIndex(Request $request, array $manifest)` 返回响应，
适合需要先查数据再渲染的页面。

**c. 接口**：

```
POST /app/toolcms/admin/plugins/api?name={name}&action={method}
```

调用 `App::{method}(Request $request, array $manifest)`，返回 `Response` 或数组（自动转 JSON）。
后台页面里的 AJAX 全部走这个地址，不用另开控制器。

**设置页**由插件自己维护，声明了 `settings` 的插件必须提供：

```
plugin/toolcms/plugins/{name}/admin/view/settings.blade.php
```

访问地址：

```
/app/toolcms/admin/plugins/settings?name={name}
```

TOOLCMS 只负责加载页面、传入 `$fields`（清单字段）、`$values`（当前值）、`$plugin`、`$name`，不再提供通用设置页。保存时只接收清单里声明过的 key，`switch` 统一存 `'1' / '0'`。

后台菜单不落数据库：固定页面写在 `config/admin_menu.php`；已启用、声明了 `settings` 且提供 `settings.blade.php` 的插件，会在 `AdminMenu::tree()` 里动态生成一级「插件配置」，没有符合条件的插件时整组不显示。插件功能页不单独挂菜单，从「扩展管理 → 插件」列表的「打开」进入。

## 6. 前台入口

不需要为每个插件注册路由，启用后即可访问：

```
/app/toolcms/plugins/{name}/{action}
```

`front.php` 返回动作表：

```php
return [
    'index' => function (\support\Request $request, array $plugin) {
        return '<h1>hello</h1>';   // string / Response / array 都可以
    },
    'feed'  => [\plugin\toolcms\plugins\demo\Feed::class, 'build'],
];
```

这条路在 webman 启动时就注册好了，新增动作不用重启。
插件前台页面默认**公开访问**（控制器 `$noNeedLogin = '*'`），适合 sitemap、feed、
统计回调这类场景；需要登录才能看的页面，在 `front.php` 里自行判断 `session('user')`，
没有登录就返回 `redirect('/app/toolcms/member/login')`。
如果插件需要自己的 URL 形态（例如 `/sitemap.xml`），再写 `routes.php` 注册，
那种情况下新路由要重载 webman 才生效。

## 7. 数据表

- 表名统一加插件前缀：`toolcms_plugin_{name}_xxx`，避免和 TOOLCMS 核心表冲突。
- 建表写在 `install.sql`，删除写在 `uninstall.sql`（不写也能卸载，会按 install.sql 的
  `CREATE TABLE` 自动生成 DROP）。
- 建表语句用 `CREATE TABLE IF NOT EXISTS`，便于重复安装。
- 卸载默认会删表，插件如果存了用户数据，建议在后台提示文案里说明，或在 `App::uninstall()` 里自行决定保留。

## 8. 打包与上传

后台「扩展管理 → 插件 → 上传插件包」接受 `.zip`（≤30MB）：

```
seo_tools.zip
└── seo_tools/
    ├── plugin.php
    ├── App.php
    └── admin/view/index.blade.php
```

包里可以多套一层目录，系统会自动找到 `plugin.php`。
有 `../`、绝对路径、反斜杠路径的包直接拒绝；同名目录已存在时不会覆盖。

## 9. 示例插件 seo_tools

`plugin/toolcms/plugins/seo_tools` 是一个可直接启用的完整示例：

- `plugin.php`：菜单 + 4 个设置项
- `App.php`：`boot()` 注册 `toolcms.front.output`，按模板类型注入 keywords / description / JSON-LD
- `admin/view/index.blade.php`：插件自己的后台页面

启用后到「扩展管理 → 插件」找到 SEO 工具，点「打开」进入功能页，点「设置」或在「插件配置 → SEO 工具 设置」修改配置。
复制这个目录改名即可作为新插件起点（记得同步改 `plugin.php` 的 `name`、`title`、命名空间）。

## 10. 排查

| 现象 | 排查 |
| --- | --- |
| 插件列表里状态是「未安装」 | 目录下没有 `plugin.php`，或清单 `return` 的不是数组 |
| 启用后「插件配置」没有该插件 | 清单要有 `settings`，且存在 `admin/view/settings.blade.php`；未启用插件不会出现 |
| 钩子不生效 | 日志搜索 `toolcms plugin boot failed`；确认插件状态 `enabled` 且 `plugins.json` 可写 |
| 页面 403 | 当前角色没有 `system.plugin` 权限，或插件已停用；超级管理员不受限制 |
| 前台路由 404 | `routes.php` 新增后要重载 webman；临时入口用 `front.php` |
