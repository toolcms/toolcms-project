# TOOLCMS 插件开发规范

## 1. 项目概述

TOOLCMS 是基于 WebMan Framework 开发的内容管理系统插件，提供文章、分类、标签、评论的完整管理功能。

### 1.1 核心功能模块

| 模块 | 功能说明 | 路由前缀 |
|------|----------|----------|
| 文章管理 | 文章的增删改查、置顶、推荐 | `/app/toolcms/admin/article` |
| 分类管理 | 分类树结构管理 | `/app/toolcms/admin/category` |
| 标签管理 | 标签的增删改查 | `/app/toolcms/admin/tag` |
| 评论管理 | 评论审核、回复管理 | `/app/toolcms/admin/comment` |
| 前台展示 | 文章列表、详情、评论 | `/app/toolcms` |
| 用户中心 | 收藏、历史、评论 | `/app/toolcms/user` |

### 1.2 技术栈

- **框架**: WebMan Framework (PHP 8.0+)
- **数据库**: MySQL 8.0+
- **前端**: LayUI 2.x + Editor.md
- **视图引擎**: Blade
- **ORM**: Illuminate Database

---

## 2. 目录结构规范

```
plugin/toolcms/
├── api/                    # 插件API接口（供系统调用）
│   ├── Category.php        # 分类相关API
│   └── Install.php         # 安装相关API
├── app/                    # 应用核心代码
│   ├── admin/              # 后台管理模块
│   │   ├── controller/     # 后台控制器
│   │   └── view/           # 后台视图
│   ├── controller/         # 前台控制器
│   ├── middleware/         # 中间件
│   ├── model/              # 数据模型
│   ├── service/            # 服务层
│   ├── view/               # 前台视图
│   │   └── user/           # 用户中心（沿用 user 插件模板）
│   └── functions.php       # 全局辅助函数
├── themes/                  # 前台主题目录（可放多套主题，支持 Blade 与 Smarty 语法两种引擎）
│   ├── default/            # 默认主题（纸白底极简阅读，Blade）
│   ├── nav/                # 导航主题（浅灰底 + 白色圆角卡片分区，Blade）
│   │   ├── theme.php           # 主题元信息 + 站点文案（brand/hero_*）
│   │   ├── layout.blade.php    # 页面骨架（含全站样式）
│   │   ├── index/              # list.blade.php / detail.blade.php
│   │   └── components/         # 评论组件
│   ├── smarty-default/        # CMS 默认主题（Smarty 语法，theme.php 里 engine => smarty）
│   │   ├── theme.php           # 元信息 + brand 等文案
│   │   ├── layout.php          # 页面骨架（head / nav / footer，片段输出作 $content）
│   │   ├── nav.php             # 顶部导航（{include file="nav"} 引入）
│   │   ├── footer.php          # 页脚
│   │   ├── index/              # list.php / detail.php（片段）
│   │   └── components/         # comment.php（递归渲染回复）
│   └── {新主题名}/          # 复制任一主题目录改名，后台「主题管理」自动扫描
├── plugins/                # TOOLCMS 专属插件目录（只对 toolcms 生效，见 PLUGIN-SYSTEM.md）
│   ├── seo_tools/          # 示例插件：SEO 工具
│   └── .trash/             # 删除插件的回收站（目录名带时间戳）
├── TEMPLATE-SYNTAX.md      # Smarty 语法主题写法与变量对照
├── PLUGIN-SYSTEM.md        # TOOLCMS 插件体系：清单、钩子、后台页面、安装与打包
├── config/                 # 配置文件
│   ├── app.php             # 插件基本配置
│   ├── route.php           # 路由配置
│   ├── middleware.php      # 中间件配置
│   ├── menu.php            # 菜单配置
│   ├── view.php            # 视图配置
│   ├── themes.json          # 当前启用主题（运行时写入）
│   ├── plugins.json        # 插件启用状态与插件设置（运行时写入）
│   ├── event.php           # 事件配置
│   ├── container.php       # 容器配置
│   ├── autoload.php        # 自动加载配置
│   ├── exception.php       # 异常处理配置
│   ├── process.php         # 进程配置
│   └── static.php          # 静态资源配置
├── public/                 # 静态资源
│   ├── css/                # 样式文件
│   └── editor/asset/       # 启用的编辑器插件自动发布的资源
├── plugins/markdown/       # Markdown 编辑器插件（含 editor.md 资源）
├── install.sql             # 数据库初始化脚本
└── .gitignore             # Git忽略规则
```

---

## 3. 命名规范

### 3.1 目录与文件命名

| 类型 | 规范 | 示例 |
|------|------|------|
| 目录名 | 小写蛇形命名 | `controller/`, `view/components/` |
| 类文件 | 大驼峰命名 | `ArticleController.php`, `UserLike.php` |
| 视图文件 | 小写蛇形命名 | `index.blade.php`, `edit.blade.php` |
| 配置文件 | 小写蛇形命名 | `route.php`, `middleware.php` |

### 3.2 类与方法命名

| 类型 | 规范 | 示例 |
|------|------|------|
| 控制器类 | 大驼峰 + Controller 后缀 | `ArticleController` |
| 模型类 | 大驼峰（单数形式） | `Article`, `Category` |
| 服务类 | 大驼峰 + Service 后缀 | `UserEvent` |
| 方法名 | 小驼峰命名 | `getList()`, `changeStatus()` |
| 动作方法 | RESTful 风格 | `index()`, `show()`, `store()`, `update()`, `destroy()` |

### 3.3 数据库命名

| 类型 | 规范 | 示例 |
|------|------|------|
| 表名 | `toolcms_` 前缀 + 小写蛇形（复数） | `toolcms_articles`, `toolcms_categories` |
| 字段名 | 小写蛇形命名 | `article_id`, `created_at` |
| 主键 | `id`（自增整型） | `id INT UNSIGNED AUTO_INCREMENT` |
| 外键 | `{表名}_id` | `category_id`, `user_id` |

---

## 4. 代码风格规范

### 4.1 PHP 代码规范

**基础规则：**
- 使用 PHP 8.0+ 特性（类型声明、箭头函数、空合并运算符）
- 文件编码：UTF-8（无 BOM）
- 行尾：LF
- 缩进：4 个空格

**类定义规范：**

```php
<?php

namespace plugin\toolcms\app\controller;

use plugin\toolcms\app\model\Article;
use support\Request;
use support\Response;

class ArticleController
{
    /**
     * 文章列表
     * @param Request $request
     * @return Response
     */
    public function index(Request $request): Response
    {
        // 业务逻辑
    }
}
```

**方法参数规范：**

| 参数类型 | 说明 |
|----------|------|
| `$request` | 必须为 `support\Request` 类型 |
| `$id` | 资源ID，必须为 `int` 类型 |
| 返回值 | 必须声明返回类型 `Response` |

### 4.2 控制器规范

**RESTful 资源控制器方法：**

| 方法 | HTTP 方法 | 路由 | 功能说明 |
|------|----------|------|----------|
| `index()` | GET | `/article/index` | 列表页/数据接口 |
| `add()` | GET | `/article/add` | 添加页面 |
| `save()` | POST | `/article/save` | 保存数据 |
| `edit(int $id)` | GET | `/article/edit/{id}` | 编辑页面 |
| `update(int $id)` | POST | `/article/update/{id}` | 更新数据 |
| `delete()` | POST | `/article/delete` | 删除数据 |

**响应格式规范：**

```php
// 成功响应
return json(['code' => 0, 'msg' => '操作成功', 'data' => $data]);

// 失败响应
return json(['code' => 1, 'msg' => '操作失败']);
```

### 4.3 模型规范

```php
<?php

namespace plugin\toolcms\app\model;

use support\Model;

/**
 * @property integer $id 主键
 * @property string $title 标题
 * @property string $content 内容
 * @property string $created_at 创建时间
 */
class Article extends Model
{
    protected $connection = 'plugin.admin.mysql';
    protected $table = 'toolcms_articles';
    protected $primaryKey = 'id';
    
    // 关联关系
    public function category()
    {
        return $this->belongsTo(Category::class, 'category_id', 'id');
    }
}
```

### 4.4 视图规范

**Blade 模板约定：**

```blade
{{-- 变量输出（自动转义） --}}
{{ $article->title }}

{{-- 原始HTML输出 --}}
{!! $article->content !!}

{{-- 条件判断 --}}
@if($article->status)
    <span>显示</span>
@else
    <span>隐藏</span>
@endif

{{-- 循环遍历 --}}
@foreach($articles as $article)
    <div>{{ $article->title }}</div>
@endforeach
```

**前台主题机制：**

主题放在插件根目录 `themes/{主题名}/`（不在 `app/view` 下），每套主题自带 `theme.php` 和模板文件。
主题有两套引擎，由 `theme.php` 的 `engine` 决定：

| engine | 骨架 | 模板文件 | 渲染方式 |
|---|---|---|---|
| `blade`（缺省） | `layout.blade.php` | `index/list.blade.php` … | `view()`，webman/blade |
| `smarty` | `layout.php` | `index/list.php` … | 插件内 `SmartyTemplate` 编译（Smarty 语法，缓存在 `runtime/toolcms/template`） |

```php
// 控制器统一走 ThemeService::render()，按主题引擎自动分发，不用判断是哪种主题
return \plugin\toolcms\app\admin\service\ThemeService::render('index/detail', [
    'themeBase' => \plugin\toolcms\app\admin\service\ThemeService::base(),
    'article' => $article,
    ...
]);
```

```blade
{{-- Blade 主题内继承与组件引用都用 $themeBase，切主题后自动指向新主题 --}}
@extends($themeBase . '/layout')
@include($themeBase . '/components/comment', [...])
```

```php
{* Smarty 语法主题：layout.php 提供 head/nav/footer，片段渲染结果作为 $content 传进去 *}
{foreach $articles as $item}
    <a href="{$item.link}">{$item.title}</a>
    <span>{$item.created_at|date_format:'%Y-%m-%d'}</span>
{/foreach}
```

- 当前主题存 `config/themes.json`（`{"active":"default"}`），切换后下次渲染立刻生效，不需要重启。
- 新增主题：复制 `themes/default`（Blade）或 `themes/smarty-default`（Smarty 语法）改名，改 `theme.php`
  的 name/description/version 与模板；后台「主题管理」会自动扫描到并可一键启用/回退。
- 主题目录名校验：不允许出现 `.`、`/`、`\`，且必须带 `layout.blade.php` 或 `layout.php` 才算有效主题。
- Smarty 语法速查、变量对照、与官方 Smarty 标签的差异见 `plugin/toolcms/TEMPLATE-SYNTAX.md`。

**已内置主题：**

| 目录 | 引擎 | 风格 | 适用 |
|------|------|------|------|
| `default` | Blade | 纸白底、圆角卡片、蓝色点缀 | 通用内容站 |
| `nav` | Blade | 浅灰底 `#f2f2f8`、白色 12px 圆角卡片、1px 细边框无阴影、48px 图标、工具导航式「分类分区 + 卡片网格」 | 工具导航 / 资源站 |
| `smarty-default` | Smarty | 纸白底 `#fcfcfa`、单栏阅读流、等宽数字、无渐变无阴影 | 习惯 Smarty 模板写法的内容站 |

`nav` 主题的视觉基线：主色 `#3280fc`，正文 `#1a1a2e`，次要 `#5a5a78`，弱化 `#9898b0`，
搜索框底色 `#eeeef6`、16px 圆角、50px 高，卡片内边距 18px、日期徽章 4px 圆角。
站点标识与首页文案写在 `themes/nav/theme.php`：

```php
return [
    'name' => '导航主题',
    'brand' => 'AI 导航',          // 顶栏站点名
    'brand_sub' => '精选国内外热门工具',  // 顶栏副标题（留空则不显示）
    'brand_mark' => 'A',           // 顶栏左侧方块字母
    'hero_title' => '发现好用的',     // 首页标题前半段
    'hero_highlight' => '工具与内容',  // 首页标题高亮后半段（主色）
    'hero_sub' => '精选优质站点、工具与内容，持续更新',
];
```

主题配置是运行时 `include` 读取的，改完刷新即可生效，不需要清缓存或重启。
`nav` 主题首页按 `category_id` 把当前页文章分组，每区显示「分类名 + 条数 + 查看全部 +」，
右侧卡片网格为 `repeat(auto-fill, minmax(330px, 1fr))`：1240 容器下 3 列，≤640px 单列。

---

## 5. 数据库设计规范

### 5.1 表结构设计原则

| 原则 | 说明 |
|------|------|
| 前缀统一 | 所有表使用 `toolcms_` 前缀 |
| 字段类型 | 使用合适的数据类型（`VARCHAR` 限长，`TEXT` 存大文本） |
| 索引优化 | 外键、查询字段必须建索引 |
| 时间字段 | 统一使用 `timestamp(0)` 类型 |
| 软删除 | 不使用软删除，直接物理删除 |

### 5.2 核心表结构

**文章表 (`toolcms_articles`)：**

| 字段 | 类型 | 约束 | 说明 |
|------|------|------|------|
| `id` | INT UNSIGNED | PRIMARY KEY AUTO_INCREMENT | 主键 |
| `title` | VARCHAR(255) | NOT NULL | 文章标题 |
| `content` | TEXT | NOT NULL | 文章内容 |
| `summary` | VARCHAR(500) | NULL | 文章摘要 |
| `category_id` | INT | NOT NULL DEFAULT 0 | 分类ID |
| `views` | INT | NOT NULL DEFAULT 0 | 浏览量 |
| `likes` | INT | NOT NULL DEFAULT 0 | 点赞数 |
| `is_top` | TINYINT(1) | NOT NULL DEFAULT 0 | 是否置顶 |
| `status` | TINYINT(1) | NOT NULL DEFAULT 1 | 状态 |
| `created_at` | TIMESTAMP(0) | NULL | 创建时间 |
| `updated_at` | TIMESTAMP(0) | NULL | 更新时间 |

**分类表 (`toolcms_categories`)：**

| 字段 | 类型 | 约束 | 说明 |
|------|------|------|------|
| `id` | INT UNSIGNED | PRIMARY KEY AUTO_INCREMENT | 主键 |
| `name` | VARCHAR(100) | NOT NULL UNIQUE | 分类名称 |
| `slug` | VARCHAR(100) | NULL UNIQUE | 分类别名 |
| `parent_id` | INT | NOT NULL DEFAULT 0 | 父级ID |
| `sort` | INT | NOT NULL DEFAULT 0 | 排序值 |
| `status` | TINYINT(1) | NOT NULL DEFAULT 1 | 状态 |

**评论表 (`toolcms_comments`)：**

| 字段 | 类型 | 约束 | 说明 |
|------|------|------|------|
| `id` | BIGINT UNSIGNED | PRIMARY KEY AUTO_INCREMENT | 主键 |
| `content` | TEXT | NOT NULL | 评论内容 |
| `user_id` | BIGINT UNSIGNED | NOT NULL | 用户ID |
| `article_id` | BIGINT UNSIGNED | NOT NULL | 文章ID |
| `parent_id` | BIGINT UNSIGNED | NOT NULL DEFAULT 0 | 父评论ID |
| `status` | TINYINT | NOT NULL DEFAULT 0 | 状态（0待审核，1已审核） |

---

## 6. 路由规范

### 6.1 路由分组

```php
<?php

// 前台路由
Route::group('/app/toolcms', function () {
    Route::get('', [IndexController::class, 'list']);
    Route::get('/article/{key}.html', [IndexController::class, 'detail']);
});

// 后台路由
Route::group('/app/toolcms/admin', function () {
    Route::group('/article', function () {
        Route::get('/index', [ArticleController::class, 'index']);
        Route::post('/save', [ArticleController::class, 'save']);
    });
});
```

### 6.2 前台地址结构（后台「系统设置」可改）

配置写在 `config/routing.php`，由 `Tag::link()` / `Category::link()` / `Article::link()`
与 `IndexController` 的路径路由共同消费，保存后 webman 自动重载生效。

| 键 | 取值 | 说明 |
|---|---|---|
| `home_mode` | `root` / `app` | 首页是 `/` 还是 `/app/toolcms` |
| `category_prefix` | 字符串 | 栏目前缀，留空即 `/栏目地址/` |
| `category_key` | `slug` / `id` | 栏目地址放什么：`/blockchain/` 或 `/12/` |
| `tag_prefix` | 字符串 | 标签前缀，默认 `tags` |
| `tag_key` | `slug` / `id` / `name` | 标签地址放什么：`/tags/php/`、`/tags/12/`、`/tags/区块链/`（名称会 URL 编码） |
| `article_in_category` | bool | 文章地址是否带分类目录 |
| `article_suffix` | `.html` / `.htm` / 空 | 文章后缀 |
| `enable_301` | bool | 非规范地址（?page=2、缺尾斜杠等）是否 301 到规范地址 |

标签三种模式共用同一段路由 `/{tag_prefix}/{tagSlug}/`：`IndexController::findTag()`
严格按 `tag_key` 指定的字段查，不做跨字段兜底；
`enable_301` 开启时非规范形式会 301 到 `Tag::link()` 给出的规范地址。
名称模式的两个边界：名称含 `/` 时回退到别名，名称为空时回退到 ID。

栏目两种模式共用 `/{栏目地址}/` 与 `/{栏目地址}/{文章}.html`：`IndexController::findCategory()`
先按 `category_key` 指定的字段查，未命中再兜底另一种；文章详情里的栏目段与
`Category::routeKey()` 不一致时直接 301 到 `Article::link()`。栏目别名为空时自动回退到栏目 ID。

### 6.3 命名约定

| 场景 | 约定 |
|------|------|
| 列表页 | `GET /{module}/index` |
| 添加页 | `GET /{module}/add` |
| 保存 | `POST /{module}/save` |
| 编辑页 | `GET /{module}/edit/{id}` |
| 更新 | `POST /{module}/update/{id}` |
| 删除 | `POST /{module}/delete` |

---

## 7. 安全规范

### 7.1 输入验证

```php
public function save(Request $request): Response
{
    $data = $request->post();
    
    // 必填字段验证
    if (empty($data['title'])) {
        return json(['code' => 1, 'msg' => '标题不能为空']);
    }
    
    // 字段过滤（仅允许指定字段）
    $allowedFields = ['title', 'content', 'category_id', ...];
    foreach ($data as $key => $value) {
        if (!in_array($key, $allowedFields)) {
            unset($data[$key]);
        }
    }
}
```

### 7.2 SQL 注入防护

- 必须使用 ORM 提供的参数绑定
- 禁止拼接 SQL

```php
// 正确做法
$query->where('title', 'like', "%{$keyword}%");

// 错误做法（禁止）
$query->whereRaw("title LIKE '%$keyword%'");
```

### 7.3 XSS 防护

- 前端渲染使用 `{{ }}` 自动转义
- 富文本内容需使用 HTML 过滤

```blade
{{-- 自动转义（安全） --}}
{{ $article->title }}

{{-- 原始输出（需确保内容安全） --}}
{!! $article->content !!}
```

### 7.4 CSRF 防护

已通过中间件 `CsrfTokenCheck` 自动处理，无需手动添加。

---

## 8. 最佳实践

### 8.1 代码复用

**使用服务层处理复杂业务：**

```php
// app/service/UserEvent.php
class UserEvent
{
    public static function recordHistory($userId, $articleId)
    {
        UserHistory::updateOrCreate(
            ['user_id' => $userId, 'article_id' => $articleId],
            ['updated_at' => date('Y-m-d H:i:s')]
        );
    }
}
```

### 8.2 性能优化

- 使用 `select()` 指定查询字段，避免 `SELECT *`
- 使用 `with()` 预加载关联数据，避免 N+1 查询

```php
// 正确做法：预加载关联
$articles = Article::with(['category', 'tags'])
    ->select(['id', 'title', 'category_id', 'created_at'])
    ->paginate();

// 避免：循环中查询关联
foreach ($articles as $article) {
    $category = $article->category; // N+1 查询
}
```

### 8.3 错误处理

```php
try {
    $article->save();
    return json(['code' => 0, 'msg' => '操作成功']);
} catch (\Exception $e) {
    // 记录日志（生产环境）
    // Log::error($e->getMessage());
    return json(['code' => 1, 'msg' => '操作失败: ' . $e->getMessage()]);
}
```

### 8.4 日志规范

```php
use support\Log;

Log::info('文章创建成功', ['article_id' => $article->id]);
Log::error('文章保存失败', ['error' => $e->getMessage(), 'data' => $data]);
```

---

## 9. 开发流程

```
1. 需求分析 → 2. 数据库设计 → 3. 模型开发 → 4. 控制器开发 → 5. 视图开发 → 6. 测试验证
```

### 9.1 Git 提交规范

| 类型 | 说明 | 示例 |
|------|------|------|
| `feat` | 新增功能 | `feat: 添加文章点赞功能` |
| `fix` | 修复 bug | `fix: 修复评论审核状态不更新` |
| `docs` | 文档更新 | `docs: 更新 API 文档` |
| `style` | 代码格式调整 | `style: 格式化代码` |
| `refactor` | 代码重构 | `refactor: 重构文章列表查询` |
| `test` | 测试用例 | `test: 添加文章单元测试` |

---

## 10. 部署与维护

### 10.1 环境要求

| 环境 | 版本要求 |
|------|----------|
| PHP | 8.0+ |
| MySQL | 8.0+ |
| WebMan | 1.5+ |

### 10.2 安装步骤

1. 将插件目录放入 `plugin/`
2. 执行数据库初始化脚本 `install.sql`
3. 配置数据库连接信息
4. 重启 WebMan 服务

### 10.3 目录权限

```bash
chmod -R 755 plugin/toolcms/
chown -R www-data:www-data plugin/toolcms/public/
```

---

## 附录：核心配置示例

### A. 路由配置 (`config/route.php`)

```php
use plugin\toolcms\app\admin\controller\ArticleController;
use Webman\Route;

Route::group('/app/toolcms/admin', function () {
    Route::group('/article', function () {
        Route::get('/index', [ArticleController::class, 'index']);
        Route::post('/save', [ArticleController::class, 'save']);
        Route::post('/delete', [ArticleController::class, 'delete']);
    });
});
```

### B. 中间件配置 (`config/middleware.php`)

```php
use plugin\toolcms\app\middleware\CsrfTokenCheck;
use plugin\toolcms\app\middleware\ToolcmsAdminAuth;

return [
    '' => [
        new CsrfTokenCheck(['admin']),
        ToolcmsAdminAuth::class,
    ],
];
```

---

**版本**: v1.0.1  
**最后更新**: 2025-04-29  
**作者**: Jason