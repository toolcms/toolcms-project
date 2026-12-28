<?php

use plugin\toolcms\app\admin\controller\AdminController;
use plugin\toolcms\app\admin\controller\AuthController;
use plugin\toolcms\app\admin\controller\InstallController;
use plugin\toolcms\app\admin\controller\ProfileController;
use plugin\toolcms\app\admin\controller\RoleController;
use plugin\toolcms\app\middleware\ToolcmsAdminAuth;
use plugin\toolcms\app\admin\controller\ArticleController;
use plugin\toolcms\app\admin\controller\CategoryController;
use plugin\toolcms\app\admin\controller\CommentController;
use plugin\toolcms\app\admin\controller\PageController;
use plugin\toolcms\app\admin\controller\TagController;
use plugin\toolcms\app\admin\controller\UploadController;
use plugin\toolcms\app\admin\controller\AttachmentController;
use plugin\toolcms\app\admin\controller\DashboardController;
use plugin\toolcms\app\admin\controller\SettingController;
use plugin\toolcms\app\admin\controller\CacheController as AdminCacheController;
use plugin\toolcms\app\admin\controller\MenuOrderController;
use plugin\toolcms\app\admin\controller\FieldController;
use plugin\toolcms\app\admin\controller\ThemeController;
use plugin\toolcms\app\admin\controller\PluginController;
use plugin\toolcms\app\admin\controller\EditorUploadController;
use plugin\toolcms\app\controller\EditorAssetController;
use plugin\toolcms\app\controller\CacheController as PublicCacheController;
use plugin\toolcms\app\controller\PluginFrontController;
use plugin\toolcms\app\controller\CommentController as IndexCommentController;
use plugin\toolcms\app\controller\IndexController;
use plugin\toolcms\app\controller\MemberAuthController;
use plugin\toolcms\app\admin\controller\UserController as ToolcmsUserAdminController;
use plugin\toolcms\app\controller\UserController;
use Webman\Route;
use Webman\Http\Request;

// 系统设置（后台「CMS管理 → 系统设置」，改动后需重启 webman）
$toolcmsRouting = (array) config('plugin.toolcms.routing', []);
$toolcmsHomeRoot = ($toolcmsRouting['home_mode'] ?? 'app') === 'root';
$toolcmsSuffix = (string) ($toolcmsRouting['article_suffix'] ?? '.html');
$toolcmsTagPrefix = trim((string) ($toolcmsRouting['tag_prefix'] ?? 'tags'), '/');

// 与 ACMS 或被设为主应用的本地应用（占用根目录 /）共存时不注册根路径路由：
// Webman 对重复路由直接抛异常，会让整个服务起不来。
// 主应用由「本地应用」页设置，同一时刻只有一个，存 plugin/toolcms/config/apps.json 的 root_app。
$toolcmsLocalRootApp = false;
try {
    $toolcmsLocalRootApp = \plugin\toolcms\app\admin\service\LocalApps::rootApp() !== '';
} catch (\Throwable $e) {
    $toolcmsLocalRootApp = false;
}
$toolcmsStandalone = !is_dir(base_path('plugin/acms')) && !$toolcmsLocalRootApp;

// 未安装（数据表还没建）时前台路由一律不注册，否则请求会打到不存在的表，把站点变成 500。
$toolcmsInstalled = false;
try {
    $toolcmsInstalled = \support\Db::connection('mysql')
        ->getSchemaBuilder()
        ->hasTable('toolcms_articles');
} catch (\Throwable $e) {
    $toolcmsInstalled = false;
}

// 前台路由（安装后才注册）
if ($toolcmsInstalled) {
Route::group('/app/toolcms', function () use ($toolcmsHomeRoot, $toolcmsSuffix, $toolcmsTagPrefix) {
    // 首页：首页设为根域名时，旧入口 301 到 /
    if ($toolcmsHomeRoot) {
        Route::get('', function () {
            return redirect('/', 301);
        });
        Route::get('/', function () {
            return redirect('/', 301);
        });
    } else {
        Route::get('', [IndexController::class, 'list']);
        Route::get('/', [IndexController::class, 'list']);
    }

    // 文章详情（slug + 后缀）
    Route::get('/article/{key}.html', [IndexController::class, 'detail']);

    // 统一文章列表入口，所有参数通过url传递
    Route::get('/list', [IndexController::class, 'list']);

    // 搜索页 / 作者页 / 分类目录 / 标签云（应用模式下的入口，根域名模式另有一份）
    Route::get('/search', [IndexController::class, 'searchJump']);
    Route::get('/search/', [IndexController::class, 'searchJump']);
    Route::get('/search/{keyword}', [IndexController::class, 'search']);
    Route::get('/search/{keyword}/', [IndexController::class, 'search']);
    Route::get('/search/{keyword}/page/{page}/', [IndexController::class, 'searchPage']);
    Route::get('/author/{author}', [IndexController::class, 'author']);
    Route::get('/author/{author}/', [IndexController::class, 'author']);
    Route::get('/author/{author}/page/{page}/', [IndexController::class, 'authorPage']);
    Route::get('/tags', [IndexController::class, 'tags']);
    Route::get('/tags/', [IndexController::class, 'tags']);

    // 标签页：应用模式下 /app/toolcms/tag/{标签}/，必须放在栏目变量路由之前
    if ($toolcmsTagPrefix !== '') {
        if ($toolcmsHomeRoot) {
            // 首页已在根域名时，旧的 /app/toolcms/tag/* 入口统一 301 到根域名标签页
            Route::get('/' . $toolcmsTagPrefix . '/{tagSlug}/', function ($tagSlug) use ($toolcmsTagPrefix) {
                return redirect('/' . $toolcmsTagPrefix . '/' . rawurlencode(rawurldecode($tagSlug)) . '/', 301);
            });
            Route::get('/' . $toolcmsTagPrefix . '/{tagSlug}', function ($tagSlug) use ($toolcmsTagPrefix) {
                return redirect('/' . $toolcmsTagPrefix . '/' . rawurlencode(rawurldecode($tagSlug)) . '/', 301);
            });
            Route::get('/' . $toolcmsTagPrefix . '/{tagSlug}/page/{page}/', function ($tagSlug, $page) use ($toolcmsTagPrefix) {
                return redirect('/' . $toolcmsTagPrefix . '/' . rawurlencode(rawurldecode($tagSlug)) . '/page/' . (int) $page . '/', 301);
            });
            Route::get('/' . $toolcmsTagPrefix . '/{tagSlug}/page/{page}', function ($tagSlug, $page) use ($toolcmsTagPrefix) {
                return redirect('/' . $toolcmsTagPrefix . '/' . rawurlencode(rawurldecode($tagSlug)) . '/page/' . (int) $page . '/', 301);
            });
        } else {
            Route::get('/' . $toolcmsTagPrefix . '/{tagSlug}/', [IndexController::class, 'tag']);
            Route::get('/' . $toolcmsTagPrefix . '/{tagSlug}', [IndexController::class, 'tag']);
            Route::get('/' . $toolcmsTagPrefix . '/{tagSlug}/page/{page}/', [IndexController::class, 'tagPage']);
            Route::get('/' . $toolcmsTagPrefix . '/{tagSlug}/page/{page}', [IndexController::class, 'tagPage']);
        }
    }

    // 站外免登录清理缓存：固定地址，必须放在单页/栏目变量路由之前
    Route::get('/cache/clear', [PublicCacheController::class, 'clear']);
    Route::post('/cache/clear', [PublicCacheController::class, 'clear']);

    // 单页（关于我们、联系方式等）：应用模式下 /app/toolcms/别名.html
    Route::get('/{slug}' . $toolcmsSuffix, [IndexController::class, 'page']);

    // 添加评论
    Route::post('/comment/add', [IndexCommentController::class, 'add']);
    
    // 用户中心：登录、注册、资料、收藏、历史、评论
    Route::group('/member', function () use ($toolcmsSuffix) {
        Route::get('/login', [MemberAuthController::class, 'login']);
        Route::post('/login', [MemberAuthController::class, 'login']);
        Route::get('/register', [MemberAuthController::class, 'register']);
        Route::post('/register', [MemberAuthController::class, 'register']);
        Route::get('/captcha', [MemberAuthController::class, 'captcha']);
        Route::get('/logout', [MemberAuthController::class, 'logout']);
        Route::get('', [MemberAuthController::class, 'index']);
        Route::get('/', [MemberAuthController::class, 'index']);
        Route::get('/index', [MemberAuthController::class, 'index']);
        Route::post('/save', [MemberAuthController::class, 'save']);
        Route::post('/password', [MemberAuthController::class, 'password']);
        Route::post('/avatar', [MemberAuthController::class, 'avatar']);
        Route::get('/likes', [UserController::class, 'likes']);
        Route::get('/favorite', [UserController::class, 'likes']);
        Route::get('/commented', [UserController::class, 'commented']);
        Route::post('/comment/like', [UserController::class, 'likeComment']);
        Route::post('/favorite/toggle', [UserController::class, 'favorite']);
        Route::get('/history', [UserController::class, 'history']);
    });

    // 旧用户中心地址别名，保持已有链接可用
    Route::group('/user', function () {
        Route::get('/likes', [UserController::class, 'likes']);
        Route::get('/commented', [UserController::class, 'commented']);
        Route::post('/comment/like', [UserController::class, 'likeComment']);
        Route::post('/favorite/toggle', [UserController::class, 'favorite']);
        Route::get('/history', [UserController::class, 'history']);
    });
});
}

// 后台路由：TOOLCMS 唯一后台入口
Route::group('/app/toolcms/admin', function () {
    // 登录 / 安装 / 注销
    Route::get('', [AdminController::class, 'index']);
    Route::get('/', [AdminController::class, 'index']);
    Route::get('/index', [AdminController::class, 'index']);
    Route::get('/config', [AdminController::class, 'config']);
    Route::get('/menu', [AdminController::class, 'menu']);
    Route::get('/info', [AdminController::class, 'info']);
    Route::get('/login', [AuthController::class, 'index']);
    Route::post('/login', [AuthController::class, 'login']);
    Route::get('/logout', [AuthController::class, 'logout']);
    Route::get('/captcha', [AuthController::class, 'captcha']);
    Route::get('/install', [InstallController::class, 'index']);
    Route::post('/install/test', [InstallController::class, 'test']);
    Route::post('/install/run', [InstallController::class, 'run']);

    // 个人资料
    Route::group('/profile', function () {
        Route::get('/index', [ProfileController::class, 'index']);
        Route::post('/save', [ProfileController::class, 'save']);
        Route::post('/password', [ProfileController::class, 'password']);
    });

    // 旧管理员入口统一到用户管理
    Route::get('/admin-user/index', function () {
        return redirect('/app/toolcms/admin/user/index');
    });
    Route::group('/role', function () {
        Route::get('/index', [RoleController::class, 'index']);
        Route::get('/add', [RoleController::class, 'add']);
        Route::get('/edit/{id}', [RoleController::class, 'edit']);
        Route::post('/save', [RoleController::class, 'save']);
        Route::post('/delete', [RoleController::class, 'delete']);
    });

    // 文章管理
    Route::group('/article', function () {
        Route::get('/index', [ArticleController::class, 'index']);
        Route::get('/add', [ArticleController::class, 'add']);
        Route::post('/save', [ArticleController::class, 'save']);
        Route::get('/edit/{id}', [ArticleController::class, 'edit']);
        Route::post('/update/{id}', [ArticleController::class, 'update']);
        Route::post('/delete', [ArticleController::class, 'delete']);
        Route::post('/move', [ArticleController::class, 'move']);
        Route::post('/change-status', [ArticleController::class, 'changeStatus']);
    });

    // 非默认模型内容管理，复用文章控制器，按 {model} 切换内容表与字段对象
    Route::group('/content', function () {
        Route::get('/{model}/index', [ArticleController::class, 'index']);
        Route::get('/{model}/add', [ArticleController::class, 'add']);
        Route::post('/{model}/save', [ArticleController::class, 'save']);
        Route::get('/{model}/edit/{id}', [ArticleController::class, 'edit']);
        Route::post('/{model}/update/{id}', [ArticleController::class, 'update']);
        Route::post('/{model}/delete', [ArticleController::class, 'delete']);
        Route::post('/{model}/move', [ArticleController::class, 'move']);
        Route::post('/{model}/change-status', [ArticleController::class, 'changeStatus']);
    });

    // 模型管理
    Route::group('/model', function () {
        Route::get('/index', [\plugin\toolcms\app\admin\controller\ModelController::class, 'index']);
        Route::get('/getList', [\plugin\toolcms\app\admin\controller\ModelController::class, 'getList']);
        Route::post('/save', [\plugin\toolcms\app\admin\controller\ModelController::class, 'save']);
        Route::post('/update', [\plugin\toolcms\app\admin\controller\ModelController::class, 'update']);
        Route::post('/status', [\plugin\toolcms\app\admin\controller\ModelController::class, 'status']);
        Route::post('/delete', [\plugin\toolcms\app\admin\controller\ModelController::class, 'delete']);
    });

    // 单页管理
    Route::group('/page', function () {
        Route::get('/index', [PageController::class, 'index']);
        Route::get('/add', [PageController::class, 'add']);
        Route::post('/save', [PageController::class, 'save']);
        Route::get('/edit/{id}', [PageController::class, 'edit']);
        Route::post('/update/{id}', [PageController::class, 'update']);
        Route::post('/delete', [PageController::class, 'delete']);
        Route::post('/change-status', [PageController::class, 'changeStatus']);
    });

    // 分类管理
    Route::group('/category', function () {
        Route::get('/index', [CategoryController::class, 'index']);
        Route::get('/add', [CategoryController::class, 'add']);
        Route::post('/save', [CategoryController::class, 'save']);
        Route::get('/edit/{id}', [CategoryController::class, 'edit']);
        Route::post('/update/{id}', [CategoryController::class, 'update']);
        Route::post('/delete', [CategoryController::class, 'delete']);
        Route::post('/change-status', [CategoryController::class, 'changeStatus']);
    });

    // 非默认模型分类管理
    Route::group('/category', function () {
        Route::get('/{model}/index', [CategoryController::class, 'index']);
        Route::get('/{model}/add', [CategoryController::class, 'add']);
        Route::post('/{model}/save', [CategoryController::class, 'save']);
        Route::get('/{model}/edit/{id}', [CategoryController::class, 'edit']);
        Route::post('/{model}/update/{id}', [CategoryController::class, 'update']);
        Route::post('/{model}/delete', [CategoryController::class, 'delete']);
        Route::post('/{model}/change-status', [CategoryController::class, 'changeStatus']);
    });

    // 标签管理
    Route::group('/tag', function () {
        Route::get('/index', [TagController::class, 'index']);
        Route::get('/add', [TagController::class, 'add']);
        Route::post('/save', [TagController::class, 'save']);
        Route::get('/edit/{id}', [TagController::class, 'edit']);
        Route::post('/update/{id}', [TagController::class, 'update']);
        Route::post('/delete', [TagController::class, 'delete']);
        Route::post('/status', [TagController::class, 'status']);
    });

    // 用户管理
    Route::group('/user', function () {
        Route::get('/index', [ToolcmsUserAdminController::class, 'index']);
        Route::get('/add', [ToolcmsUserAdminController::class, 'add']);
        Route::get('/edit/{id}', [ToolcmsUserAdminController::class, 'edit']);
        Route::post('/save', [ToolcmsUserAdminController::class, 'save']);
        Route::post('/delete', [ToolcmsUserAdminController::class, 'delete']);
    });
    // 旧会员入口统一到用户管理
    Route::get('/member/index', function () {
        return redirect('/app/toolcms/admin/user/index');
    });

    // 评论管理
    Route::group('/comment', function () {
        Route::get('/index', [CommentController::class, 'index']);
        Route::get('/edit/{id}', [CommentController::class, 'edit']);
        Route::post('/update/{id}', [CommentController::class, 'update']);
        Route::post('/delete', [CommentController::class, 'delete']);
        Route::post('/audit', [CommentController::class, 'audit']);
    });

    // 上传管理
    Route::post('/upload/image', [UploadController::class, 'image']);
    Route::post('/upload/file', [UploadController::class, 'file']);

    // TOOLCMS 附件管理（只管理 plugin/toolcms/public/upload，与 admin 附件分开）
    Route::group('/attachment', function () {
        Route::get('/index', [AttachmentController::class, 'index']);
        Route::get('/files', [AttachmentController::class, 'files']);
        Route::post('/upload', [AttachmentController::class, 'upload']);
        Route::post('/delete', [AttachmentController::class, 'delete']);
    });

    // 编辑器插件图片上传适配（KindEditor / TinyMCE）
    Route::post('/editor/upload/{format}', [EditorUploadController::class, 'upload']);

    // 字段
    Route::group('/field', function () {
        Route::get('/index', [FieldController::class, 'index']);
        Route::get('/add', [FieldController::class, 'add']);
        Route::get('/edit/{id}', [FieldController::class, 'edit']);
        Route::get('/editTable', [FieldController::class, 'editTable']);
        Route::post('/saveTable', [FieldController::class, 'saveTable']);
        Route::post('/sort', [FieldController::class, 'sort']);
        Route::post('/deleteTable', [FieldController::class, 'deleteTable']);
        Route::post('/save', [FieldController::class, 'save']);
        Route::post('/update/{id}', [FieldController::class, 'save']);
        Route::post('/delete', [FieldController::class, 'delete']);
        Route::post('/copy', [FieldController::class, 'copy']);
        Route::post('/status', [FieldController::class, 'status']);
        Route::post('/toggle', [FieldController::class, 'toggle']);
        Route::get('/options', [FieldController::class, 'options']);
        Route::get('/global', [FieldController::class, 'globals']);
        Route::post('/global', [FieldController::class, 'globalsSave']);
        Route::get('/types', [FieldController::class, 'types']);
    });

    // 主题管理
    $themeAdminRoutes = function () {
        Route::get('/index', [ThemeController::class, 'index']);
        Route::post('/active', [ThemeController::class, 'active']);
        Route::post('/copy', [ThemeController::class, 'copy']);
        Route::post('/remove', [ThemeController::class, 'remove']);
    };
    Route::group('/themes', $themeAdminRoutes);

    // 系统设置
    Route::group('/setting', function () {
        Route::get('/index', [SettingController::class, 'index']);
        Route::post('/save', [SettingController::class, 'save']);
        Route::get('/ping', [SettingController::class, 'ping']);
    });

    Route::group('/cache', function () {
        Route::get('/index', [AdminCacheController::class, 'index']);
        Route::post('/clear', [AdminCacheController::class, 'clear']);
        Route::post('/empty-dirs', [AdminCacheController::class, 'emptyDirs']);
        Route::post('/token', [AdminCacheController::class, 'token']);
    });

    Route::group('/menu-order', function () {
        Route::get('/index', [MenuOrderController::class, 'index']);
        Route::post('/save', [MenuOrderController::class, 'save']);
        Route::post('/reset', [MenuOrderController::class, 'reset']);
    });

    // 插件管理（TOOLCMS 专属插件：plugin/toolcms/plugins）
    $pluginAdminRoutes = function () {
        Route::get('/index', [PluginController::class, 'index']);
        Route::post('/enable', [PluginController::class, 'enable']);
        Route::post('/disable', [PluginController::class, 'disable']);
        Route::post('/uninstall', [PluginController::class, 'uninstall']);
        Route::post('/remove', [PluginController::class, 'remove']);
        Route::post('/upload', [PluginController::class, 'upload']);
        Route::any('/settings', [PluginController::class, 'settings']);
        Route::get('/page', [PluginController::class, 'page']);
        Route::any('/api', [PluginController::class, 'api']);
    };
    Route::group('/plugins', $pluginAdminRoutes);

    // 仪表盘
    Route::group('/dashboard', function () {
        Route::get('/index', [DashboardController::class, 'index']);
    });
})->middleware(new \plugin\toolcms\app\middleware\CsrfGuard('/app/toolcms/admin', [
    // 登录/安装/验证码/登出由各自控制器校验独立 token 或为 GET，整体跳过以免出现重复 _token
    '/app/toolcms/admin/login',
    '/app/toolcms/admin/logout',
    '/app/toolcms/admin/captcha',
    '/app/toolcms/admin/install',
], \plugin\toolcms\app\admin\service\AdminAuth::SESSION_KEY));

// TOOLCMS 插件自带的前台路由（插件目录里的 routes.php）
// 必须放在栏目/文章动态路由之前，否则 /sitemap.xml 这类静态地址会被 /{catSlug} 抢先匹配。
foreach (\plugin\toolcms\app\service\PluginLoader::enabledManifests() as $toolcmsPluginName => $toolcmsPlugin) {
    try {
        $toolcmsPluginRoutes = \plugin\toolcms\app\service\PluginLoader::pluginPath($toolcmsPluginName)
            . '/' . (((string)($toolcmsPlugin['routes'] ?? '')) ?: 'routes.php');
        if (is_file($toolcmsPluginRoutes)) {
            require_once $toolcmsPluginRoutes;
        }
    } catch (\Throwable $e) {
        \support\Log::error('toolcms plugin routes failed [' . $toolcmsPluginName . ']: ' . $e->getMessage());
    }
}

// 应用模式下的栏目页与栏目内文章。
// 必须放在全部静态路由（后台、用户中心、插件）之后，FastRoute 不允许静态路由被前面的变量路由遮蔽。
if ($toolcmsInstalled) {
    Route::get('/app/toolcms/{catSlug}/', [IndexController::class, 'category']);
    Route::get('/app/toolcms/{catSlug}', [IndexController::class, 'category']);
    Route::get('/app/toolcms/{catSlug}/page/{page}/', [IndexController::class, 'categoryPage']);
    Route::get('/app/toolcms/{catSlug}/page/{page}', [IndexController::class, 'categoryPage']);
    Route::get('/app/toolcms/{catSlug}/{key}' . $toolcmsSuffix, [IndexController::class, 'categoryDetail']);
}

// 前台栏目与文章路径（路由配置已在文件顶部读取）
$toolcmsPrefix = trim((string) ($toolcmsRouting['category_prefix'] ?? ''), '/');
$toolcmsBase = $toolcmsPrefix !== '' ? '/' . $toolcmsPrefix : '';

// 根路径 / 栏目 / 标签路由：只在独立部署且已安装时注册
if ($toolcmsStandalone && $toolcmsInstalled) {
    // 首页入口设在根域名时，根路径就是 CMS 首页，分页 /page/{num}/
    if ($toolcmsHomeRoot) {
        Route::get('/', [IndexController::class, 'list']);
        Route::get('/page/{page}/', [IndexController::class, 'listPage']);
        Route::get('/page/{page}', [IndexController::class, 'listPage']);
    }

    // 静态前台页：搜索、作者、分类目录、标签云（放在动态栏目路由之前）
    Route::get('/search/', [IndexController::class, 'searchJump']);
    Route::get('/search', [IndexController::class, 'searchJump']);
    Route::get('/search/{keyword}/', [IndexController::class, 'search']);
    Route::get('/search/{keyword}', [IndexController::class, 'search']);
    Route::get('/search/{keyword}/page/{page}/', [IndexController::class, 'searchPage']);
    Route::get('/search/{keyword}/page/{page}', [IndexController::class, 'searchPage']);
    Route::get('/author/{author}/', [IndexController::class, 'author']);
    Route::get('/author/{author}', [IndexController::class, 'author']);
    Route::get('/author/{author}/page/{page}/', [IndexController::class, 'authorPage']);
    Route::get('/author/{author}/page/{page}', [IndexController::class, 'authorPage']);
    Route::get('/tags/', [IndexController::class, 'tags']);
    Route::get('/tags', [IndexController::class, 'tags']);

    // 单页（关于我们、联系方式等）：根域名下 /别名.html，放在栏目动态路由之前
    Route::get('/{slug}' . $toolcmsSuffix, [IndexController::class, 'page']);

    // 标签页 /{标签前缀}/{标签别名}/ 与分页 /{标签前缀}/{标签别名}/page/{页码}/
    if ($toolcmsTagPrefix !== '') {
        Route::get('/' . $toolcmsTagPrefix . '/{tagSlug}/', [IndexController::class, 'tag']);
        Route::get('/' . $toolcmsTagPrefix . '/{tagSlug}', [IndexController::class, 'tag']);
        Route::get('/' . $toolcmsTagPrefix . '/{tagSlug}/page/{page}/', [IndexController::class, 'tagPage']);
        Route::get('/' . $toolcmsTagPrefix . '/{tagSlug}/page/{page}', [IndexController::class, 'tagPage']);
    }

    Route::get($toolcmsBase . '/{catSlug}/', [IndexController::class, 'category']);
    Route::get($toolcmsBase . '/{catSlug}', [IndexController::class, 'category']);
    Route::get($toolcmsBase . '/{catSlug}/page/{page}/', [IndexController::class, 'categoryPage']);
    Route::get($toolcmsBase . '/{catSlug}/page/{page}', [IndexController::class, 'categoryPage']);
    if ((bool) ($toolcmsRouting['article_in_category'] ?? true)) {
        Route::get($toolcmsBase . '/{catSlug}/{key}' . $toolcmsSuffix, [IndexController::class, 'categoryDetail']);
    } else {
        Route::get($toolcmsBase . '/{key}' . $toolcmsSuffix, [IndexController::class, 'categoryDetail']);
    }
}

// 统一兜底路由：根路径下未被任何显式路由命中的请求都在这里分流。
// 优先级：本地主应用前台 → 目录模式分站（站群）→ 404。
//
// 必须用 Route::fallback（路由不进 FastRoute 收集器）。历史上这里用的是
// Route::get('/{sgPathPrefix}/{sgPathRest:.*}') 这种根级通配变量路由：
// FastRoute 不允许静态路由排在变量路由之后，只要插件加载顺序一变
// （RecursiveDirectoryIterator 在 NTFS 上的返回顺序并不固定），
// 后注册的 /nav/、/weather/ 等静态路由就会命中
// “Static route ... is shadowed by previously defined variable route” 而让 Webman 启动直接崩溃。
Route::fallback(function (\support\Request $request) {
    // 防采集兜底：fallback 闭包由框架直接调用、不经过 '@' 全局中间件，
    // 这里用通用 visitguard 的 Guard::handle 把整个分发过程包一层，
    // 一次覆盖根模式本地应用（tool_*）与站群分站；插件未安装/未启用时内部直接放行。
    $run = function (\support\Request $request) {
        $rootApp = '';
        try {
            $rootApp = \plugin\toolcms\app\admin\service\LocalApps::rootApp();
        } catch (\Throwable $e) {
            $rootApp = '';
        }

        // 本地主应用接管根目录：交给它的前台分发器解析剩余路径。
        if ($rootApp !== '') {
            $class = 'plugin\\' . $rootApp . '\\app\\controller\\FrontController';
            if (class_exists($class)) {
                $controller = new $class();
                // 只调用公开实例方法：部分应用把 run()/dispatch() 写成 protected，
                // 用 method_exists 判断后直接调用会抛「Call to protected method」致命错误。
                foreach (['dispatch', 'fallback', 'run'] as $method) {
                    if (!method_exists($controller, $method)) {
                        continue;
                    }
                    $reflection = new \ReflectionMethod($controller, $method);
                    if (!$reflection->isPublic() || $reflection->isStatic()) {
                        continue;
                    }
                    // 分发器带第二个「相对路径」参数时（如时间应用的 dispatch($request, $path)），
                    // 兜底路由要把当前路径传进去，否则它永远渲染首页，任何路径都返回 200。
                    $args = [$request];
                    if ($reflection->getNumberOfParameters() >= 2 && $reflection->getNumberOfRequiredParameters() <= 1) {
                        $args[] = '/' . ltrim((string) $request->path(), '/');
                    }
                    return $controller->$method(...$args);
                }
            }
            return response('Not Found', 404);
        }

        // 目录模式分站 /prefix/aa/ 这类多段路径：交给站群插件按 path_prefix 分发，
        // 插件未启用时由它自己返回 404。
        $sitegroup = 'plugin\\toolcms\\plugins\\sitegroup\\App';
        if (class_exists($sitegroup)) {
            return $sitegroup::pathFallback($request);
        }

        return response('Not Found', 404);
    };

    // 输出过滤兜底：fallback 由框架直接调用、不经过 '@' 全局中间件，FrontOutputFilter 与
    // compress_html 等 toolcms.front.output 插件在此会缺失。这里复用同一个过滤器，让根模式
    // 本地应用（tool_*）与站群分站和显式路由走完全一致的输出处理（HTML 一行压缩、SEO/Schema
    // 注入、换词、客服挂件等）。放在 visitguard Guard 的 $next 内：防护拦截响应不经过输出过滤；
    // 已自行过滤并打 toolcms.front.filtered / X-Toolcms-Rendered 标记的应用（如 tool_fcanfa、
    // toolcms 主题）会在 shouldFilter() 内跳过，避免重复注入。
    $filteredRun = function (\support\Request $request) use ($run) {
        $response = $run($request);
        if ($response instanceof \Webman\Http\Response) {
            $response = (new \plugin\toolcms\app\middleware\FrontOutputFilter())
                ->filter($request, $response);
        }
        return $response;
    };

    if (class_exists(\plugin\toolcms\plugins\visitguard\src\Guard::class)) {
        return \plugin\toolcms\plugins\visitguard\src\Guard::handle($request, $filteredRun);
    }

    return $filteredRun($request);
});

