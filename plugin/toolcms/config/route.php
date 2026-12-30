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

// System settings (admin "CMS Management -> System Settings"; restart webman after changes)
$toolcmsRouting = (array) config('plugin.toolcms.routing', []);
$toolcmsHomeRoot = ($toolcmsRouting['home_mode'] ?? 'app') === 'root';
$toolcmsSuffix = (string) ($toolcmsRouting['article_suffix'] ?? '.html');
$toolcmsTagPrefix = trim((string) ($toolcmsRouting['tag_prefix'] ?? 'tags'), '/');

// When coexisting with ACMS or with a local app set as the main app (occupying the root /), do not register root-path routes:
// Webman throws an exception directly on duplicate routes, which prevents the whole service from starting.
// The main app is set on the "Local Apps" admin page; there can be only one at a time, stored as root_app in plugin/toolcms/config/apps.json.
$toolcmsLocalRootApp = false;
try {
    $toolcmsLocalRootApp = \plugin\toolcms\app\admin\service\LocalApps::rootApp() !== '';
} catch (\Throwable $e) {
    $toolcmsLocalRootApp = false;
}
$toolcmsStandalone = !is_dir(base_path('plugin/acms')) && !$toolcmsLocalRootApp;

// Before installation (tables not yet created), do not register any front-end routes; otherwise requests hit missing tables and turn the site into 500 errors.
$toolcmsInstalled = false;
try {
    $toolcmsInstalled = \support\Db::connection('mysql')
        ->getSchemaBuilder()
        ->hasTable('toolcms_articles');
} catch (\Throwable $e) {
    $toolcmsInstalled = false;
}

// Front-end routes (registered only after installation)
if ($toolcmsInstalled) {
Route::group('/app/toolcms', function () use ($toolcmsHomeRoot, $toolcmsSuffix, $toolcmsTagPrefix) {
    // Home page: when the home page is set to the root domain, 301 the legacy entry to /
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

    // Article detail (slug + suffix)
    Route::get('/article/{key}.html', [IndexController::class, 'detail']);

    // Unified article list entry; all parameters are passed via the URL
    Route::get('/list', [IndexController::class, 'list']);

    // Search page / author page / category directory / tag cloud (entries in app mode; a separate copy exists on the root domain)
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

    // Tag page: in app mode /app/toolcms/tag/{tag}/; must precede the column variable routes
    if ($toolcmsTagPrefix !== '') {
        if ($toolcmsHomeRoot) {
            // When the home page already lives on the root domain, 301 all legacy /app/toolcms/tag/* entries to the root-domain tag pages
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

    // Login-free cache clearing from outside the site: fixed URL; must precede single-page/column variable routes
    Route::get('/cache/clear', [PublicCacheController::class, 'clear']);
    Route::post('/cache/clear', [PublicCacheController::class, 'clear']);

    // Single pages (About Us, Contact, etc.): in app mode /app/toolcms/{alias}.html
    Route::get('/{slug}' . $toolcmsSuffix, [IndexController::class, 'page']);

    // Add comment
    Route::post('/comment/add', [IndexCommentController::class, 'add']);
    
    // User center: login, registration, profile, favorites, history, comments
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

    // Legacy user-center URL aliases, kept so existing links still work
    Route::group('/user', function () {
        Route::get('/likes', [UserController::class, 'likes']);
        Route::get('/commented', [UserController::class, 'commented']);
        Route::post('/comment/like', [UserController::class, 'likeComment']);
        Route::post('/favorite/toggle', [UserController::class, 'favorite']);
        Route::get('/history', [UserController::class, 'history']);
    });
});
}

// Shared admin CSRF guard: mounted on the admin route group and on the standalone entry routes.
// The entry routes stay outside TcRuntimeAdmin so an unconfigured site can still open the page and save a code.
$adminCsrf = new \plugin\toolcms\app\middleware\CsrfGuard('/app/toolcms/admin', [
    // Login/install/captcha/logout are validated by their own controllers via an independent token or are GET requests, so skip them as a whole to avoid duplicate _token fields
    '/app/toolcms/admin/login',
    '/app/toolcms/admin/logout',
    '/app/toolcms/admin/captcha',
    '/app/toolcms/admin/install',
], \plugin\toolcms\app\admin\service\AdminAuth::SESSION_KEY);

// Admin routes: the single TOOLCMS admin entry point
Route::group('/app/toolcms/admin', function () {
    // Login / install / logout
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

    // Profile
    Route::group('/profile', function () {
        Route::get('/index', [ProfileController::class, 'index']);
        Route::post('/save', [ProfileController::class, 'save']);
        Route::post('/password', [ProfileController::class, 'password']);
    });

    // Consolidate the legacy admin entry into user management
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

    // Article management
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

    // Content management for non-default models; reuses the article controller and switches the content table and field objects by {model}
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

    // Model management
    Route::group('/model', function () {
        Route::get('/index', [\plugin\toolcms\app\admin\controller\ModelController::class, 'index']);
        Route::get('/getList', [\plugin\toolcms\app\admin\controller\ModelController::class, 'getList']);
        Route::post('/save', [\plugin\toolcms\app\admin\controller\ModelController::class, 'save']);
        Route::post('/update', [\plugin\toolcms\app\admin\controller\ModelController::class, 'update']);
        Route::post('/status', [\plugin\toolcms\app\admin\controller\ModelController::class, 'status']);
        Route::post('/delete', [\plugin\toolcms\app\admin\controller\ModelController::class, 'delete']);
    });

    // Single-page management
    Route::group('/page', function () {
        Route::get('/index', [PageController::class, 'index']);
        Route::get('/add', [PageController::class, 'add']);
        Route::post('/save', [PageController::class, 'save']);
        Route::get('/edit/{id}', [PageController::class, 'edit']);
        Route::post('/update/{id}', [PageController::class, 'update']);
        Route::post('/delete', [PageController::class, 'delete']);
        Route::post('/change-status', [PageController::class, 'changeStatus']);
    });

    // Category management
    Route::group('/category', function () {
        Route::get('/index', [CategoryController::class, 'index']);
        Route::get('/add', [CategoryController::class, 'add']);
        Route::post('/save', [CategoryController::class, 'save']);
        Route::get('/edit/{id}', [CategoryController::class, 'edit']);
        Route::post('/update/{id}', [CategoryController::class, 'update']);
        Route::post('/delete', [CategoryController::class, 'delete']);
        Route::post('/change-status', [CategoryController::class, 'changeStatus']);
    });

    // Category management for non-default models
    Route::group('/category', function () {
        Route::get('/{model}/index', [CategoryController::class, 'index']);
        Route::get('/{model}/add', [CategoryController::class, 'add']);
        Route::post('/{model}/save', [CategoryController::class, 'save']);
        Route::get('/{model}/edit/{id}', [CategoryController::class, 'edit']);
        Route::post('/{model}/update/{id}', [CategoryController::class, 'update']);
        Route::post('/{model}/delete', [CategoryController::class, 'delete']);
        Route::post('/{model}/change-status', [CategoryController::class, 'changeStatus']);
    });

    // Tag management
    Route::group('/tag', function () {
        Route::get('/index', [TagController::class, 'index']);
        Route::get('/add', [TagController::class, 'add']);
        Route::post('/save', [TagController::class, 'save']);
        Route::get('/edit/{id}', [TagController::class, 'edit']);
        Route::post('/update/{id}', [TagController::class, 'update']);
        Route::post('/delete', [TagController::class, 'delete']);
        Route::post('/status', [TagController::class, 'status']);
    });

    // User management
    Route::group('/user', function () {
        Route::get('/index', [ToolcmsUserAdminController::class, 'index']);
        Route::get('/add', [ToolcmsUserAdminController::class, 'add']);
        Route::get('/edit/{id}', [ToolcmsUserAdminController::class, 'edit']);
        Route::post('/save', [ToolcmsUserAdminController::class, 'save']);
        Route::post('/delete', [ToolcmsUserAdminController::class, 'delete']);
    });
    // Consolidate the legacy member entry into user management
    Route::get('/member/index', function () {
        return redirect('/app/toolcms/admin/user/index');
    });

    // Comment management
    Route::group('/comment', function () {
        Route::get('/index', [CommentController::class, 'index']);
        Route::get('/edit/{id}', [CommentController::class, 'edit']);
        Route::post('/update/{id}', [CommentController::class, 'update']);
        Route::post('/delete', [CommentController::class, 'delete']);
        Route::post('/audit', [CommentController::class, 'audit']);
    });

    // Upload management
    Route::post('/upload/image', [UploadController::class, 'image']);
    Route::post('/upload/file', [UploadController::class, 'file']);

    // TOOLCMS attachment management (only manages plugin/toolcms/public/upload, separate from admin attachments)
    Route::group('/attachment', function () {
        Route::get('/index', [AttachmentController::class, 'index']);
        Route::get('/files', [AttachmentController::class, 'files']);
        Route::post('/upload', [AttachmentController::class, 'upload']);
        Route::post('/delete', [AttachmentController::class, 'delete']);
    });

    // Image upload adapter for editor plugins (KindEditor / TinyMCE)
    Route::post('/editor/upload/{format}', [EditorUploadController::class, 'upload']);

    // Fields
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

    // Theme management
    $themeAdminRoutes = function () {
        Route::get('/index', [ThemeController::class, 'index']);
        Route::post('/active', [ThemeController::class, 'active']);
        Route::post('/copy', [ThemeController::class, 'copy']);
        Route::post('/remove', [ThemeController::class, 'remove']);
    };
    Route::group('/themes', $themeAdminRoutes);

    // System settings
    Route::group('/setting', function () {
        Route::get('/index', [SettingController::class, 'index']);
        Route::post('/save', [SettingController::class, 'save']);
        Route::get('/ping', [SettingController::class, 'ping']);
        // Cross-app page TDK center (reuses the system.setting menu permission and admin CSRF)
        Route::get('/tdk', [\plugin\toolcms\app\admin\controller\SeoTdkController::class, 'index']);
        Route::post('/tdk/save', [\plugin\toolcms\app\admin\controller\SeoTdkController::class, 'save']);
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

    // Plugin management (TOOLCMS-specific plugins: plugin/toolcms/plugins)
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

    // Dashboard
    Route::group('/dashboard', function () {
        Route::get('/index', [DashboardController::class, 'index']);
    });
})->middleware($adminCsrf)
    // Runtime gate is mounted outside CSRF on purpose: unconfigured requests are short-circuited.
    ->middleware(\plugin\toolcms\app\middleware\TcRuntimeAdmin::class);

// Entry page and save endpoint are mounted OUTSIDE the TcRuntimeAdmin gate (mirrors tool_hanxue
// /admin/entry + /admin/entrySave): an unconfigured site can still reach them after login. Login is
// enforced by the plugin ToolcmsAdminAuth middleware; $adminCsrf validates the POST token.
Route::get('/app/toolcms/admin/entry', [\plugin\toolcms\app\admin\controller\EntryController::class, 'entry'])
    ->middleware($adminCsrf);
Route::post('/app/toolcms/admin/entrySave', [\plugin\toolcms\app\admin\controller\EntryController::class, 'entrySave'])
    ->middleware($adminCsrf);

// Front-end routes shipped by TOOLCMS plugins (routes.php inside the plugin directory)
// Must come before the column/article dynamic routes, otherwise static addresses such as /sitemap.xml are matched first by /{catSlug}.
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

// Column pages and articles within a column in app mode.
// Must come after all static routes (admin, user center, plugins); FastRoute forbids a static route being shadowed by an earlier variable route.
if ($toolcmsInstalled) {
    Route::get('/app/toolcms/{catSlug}/', [IndexController::class, 'category']);
    Route::get('/app/toolcms/{catSlug}', [IndexController::class, 'category']);
    Route::get('/app/toolcms/{catSlug}/page/{page}/', [IndexController::class, 'categoryPage']);
    Route::get('/app/toolcms/{catSlug}/page/{page}', [IndexController::class, 'categoryPage']);
    Route::get('/app/toolcms/{catSlug}/{key}' . $toolcmsSuffix, [IndexController::class, 'categoryDetail']);
}

// Front-end column and article paths (route config is read at the top of the file)
$toolcmsPrefix = trim((string) ($toolcmsRouting['category_prefix'] ?? ''), '/');
$toolcmsBase = $toolcmsPrefix !== '' ? '/' . $toolcmsPrefix : '';

// Root-path / column / tag routes: registered only for standalone deployment after installation
if ($toolcmsStandalone && $toolcmsInstalled) {
    // When the home entry is set on the root domain, the root path is the CMS home page, with pagination at /page/{num}/
    if ($toolcmsHomeRoot) {
        Route::get('/', [IndexController::class, 'list']);
        Route::get('/page/{page}/', [IndexController::class, 'listPage']);
        Route::get('/page/{page}', [IndexController::class, 'listPage']);
    }

    // Static front-end pages: search, author, category directory, tag cloud (before the dynamic column routes)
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

    // Single pages (About Us, Contact, etc.): /{alias}.html on the root domain; placed before the dynamic column routes
    Route::get('/{slug}' . $toolcmsSuffix, [IndexController::class, 'page']);

    // Tag page /{tagPrefix}/{tagAlias}/ and pagination /{tagPrefix}/{tagAlias}/page/{page}/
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

// Unified fallback route: every request under the root path that matches no explicit route is dispatched here.
// Priority: local main app front end -> directory-mode subsite (site group) -> 404.
//
// Route::fallback must be used (fallback routes are not added to the FastRoute collector). Historically this used
// A root-level wildcard variable route such as Route::get('/{sgPathPrefix}/{sgPathRest:.*}'):
// FastRoute does not allow a static route to be registered after a variable route; as soon as the plugin load order changes
// (the return order of RecursiveDirectoryIterator on NTFS is not fixed),
// the later-registered static routes such as /nav/ and /weather/ would then match
// "Static route ... is shadowed by previously defined variable route", which crashes Webman startup.
Route::fallback(function (\support\Request $request) {
    // Anti-scraping fallback: the fallback closure is invoked directly by the framework and does not pass through the '@' global middleware,
    // Here the generic visitguard Guard::handle wraps the whole dispatch process,
    // Covers both root-mode local apps (tool_*) and site-group subsites in one pass; when a plugin is not installed or disabled it passes through internally.
    $run = function (\support\Request $request) {
        $rootApp = '';
        try {
            $rootApp = \plugin\toolcms\app\admin\service\LocalApps::rootApp();
        } catch (\Throwable $e) {
            $rootApp = '';
        }

        // The local main app takes over the root path: hand the remaining path to its front dispatcher.
        if ($rootApp !== '') {
            $class = 'plugin\\' . $rootApp . '\\app\\controller\\FrontController';
            if (class_exists($class)) {
                $controller = new $class();
                // Only call public instance methods: some apps declare run()/dispatch() as protected,
                // Calling it directly after a method_exists check throws the fatal "Call to protected method" error.
                foreach (['dispatch', 'fallback', 'run'] as $method) {
                    if (!method_exists($controller, $method)) {
                        continue;
                    }
                    $reflection = new \ReflectionMethod($controller, $method);
                    if (!$reflection->isPublic() || $reflection->isStatic()) {
                        continue;
                    }
                    // When the dispatcher receives a second "relative path" argument (e.g. dispatch($request, $path) in the time app),
                    // The fallback route must pass the current path in; otherwise it always renders the home page and returns 200 for every path.
                    $args = [$request];
                    if ($reflection->getNumberOfParameters() >= 2 && $reflection->getNumberOfRequiredParameters() <= 1) {
                        $args[] = '/' . ltrim((string) $request->path(), '/');
                    }
                    return $controller->$method(...$args);
                }
            }
            return response('Not Found', 404);
        }

        // Multi-segment paths such as /prefix/aa/ in directory-mode subsites: handed to the site-group plugin for dispatch by path_prefix,
        // When the plugin is disabled, it returns 404 itself.
        $sitegroup = 'plugin\\toolcms\\plugins\\sitegroup\\App';
        if (class_exists($sitegroup)) {
            return $sitegroup::pathFallback($request);
        }

        return response('Not Found', 404);
    };

    // Output-filter fallback: the fallback is invoked directly by the framework and does not pass through the '@' global middleware; FrontOutputFilter and
    // toolcms.front.output plugins such as compress_html are missing here. Reuse the same filter so root mode
    // Local apps (tool_*), site-group subsites and explicit routes go through exactly the same output handling (one-line HTML compression, SEO/Schema
    // injection, word replacement, customer-service widget, etc.). Place it inside the visitguard Guard's $next: responses blocked by the guard do not go through output filtering;
    // Apps that already filter and tag themselves with toolcms.front.filtered / X-Toolcms-Rendered (such as tool_fcanfa,
    // toolcms themes) are skipped inside shouldFilter() to avoid duplicate injection.
    $filteredRun = function (\support\Request $request) use ($run) {
        $response = $run($request);
        if ($response instanceof \Webman\Http\Response) {
            // In root mode the fallback 404 does not pass through the '@' middleware: add the generic 404 TDK + noindex before output filtering,
            // Same convention as the in-route 404 in TdkAutoMiddleware; non-404 responses are returned unchanged internally.
            $response = \plugin\toolcms\app\service\SeoTdk::applyNotFoundResponse($request, $response);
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

